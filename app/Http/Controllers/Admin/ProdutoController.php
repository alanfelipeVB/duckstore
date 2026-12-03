<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Campanha;
use App\Models\CampoPersonalizacao;
use App\Models\Categoria;
use App\Models\ItemPedido;
use App\Models\Produto;
use App\Models\TabelaMedidas;
use App\Support\Dinheiro;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Cadastro de produtos e kits. Variações e fotos ficam em controllers próprios.
 * O tipo (pronta entrega/encomenda) e "é kit" são escolhidos na criação e não mudam depois.
 */
class ProdutoController extends Controller
{
    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'tipo' => ['nullable', Rule::in(array_keys(Produto::TIPOS))],
            'categoria' => ['nullable', 'integer'],
            'busca' => ['nullable', 'string', 'max:80'],
        ]);

        $produtos = Produto::query()
            ->with(['categoria', 'imagens', 'variacoes', 'itensKit'])
            ->when($filtros['tipo'] ?? null, fn (Builder $q, $tipo) => $q->where('tipo', $tipo))
            ->when($filtros['categoria'] ?? null, fn (Builder $q, $id) => $q->where('categoria_id', $id))
            ->when($filtros['busca'] ?? null, fn (Builder $q, $busca) => $q->where('nome', 'like', '%'.addcslashes($busca, '%_\\').'%'))
            ->orderBy('tipo')->ordenados()
            ->get();

        return view('admin.produtos.index', [
            'produtos' => $produtos,
            'filtros' => $filtros,
            'filtrando' => array_filter($filtros) !== [],
            'categorias' => Categoria::query()->ordenados()->pluck('nome', 'id'),
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.produtos.create', [
            'produto' => new Produto([
                'tipo' => $request->query('tipo') === 'encomenda' ? 'encomenda' : 'estoque',
                'eh_kit' => $request->boolean('kit'),
                'limite_alerta_estoque' => 3,
            ]),
            ...$this->opcoes(),
            ...$this->travas(null),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $this->validar($request, novo: true);

        $produto = DB::transaction(function () use ($dados) {
            $produto = Produto::create($dados);

            // Produto simples começa com uma variação "Única"; o gerador substitui quando houver tamanhos/cores.
            if (! $produto->eh_kit) {
                $produto->variacoes()->create(['ordem' => 1]);
            }

            return $produto;
        });

        return redirect()->route('admin.produtos.edit', $produto)
            ->with('sucesso', 'Produto criado. Agora '.($produto->eh_kit ? 'escolha as peças do kit' : 'monte as variações').' e envie as fotos.');
    }

    public function edit(Produto $produto): View
    {
        $produto->load(['variacoes', 'imagens', 'camposPersonalizacao', 'itensKit.componente']);

        return view('admin.produtos.edit', [
            'produto' => $produto,
            'kitsQueUsam' => $produto->kitsQueUsam(),
            'componentesPossiveis' => $produto->eh_kit
                ? Produto::query()->where('tipo', $produto->tipo)->where('eh_kit', false)->ordenados()->pluck('nome', 'id')
                : collect(),
            ...$this->opcoes($produto),
            ...$this->travas($produto),
        ]);
    }

    public function update(Request $request, Produto $produto): RedirectResponse
    {
        $produto->update($this->validar($request, novo: false, produto: $produto));

        return back()->with('sucesso', 'Dados do produto salvos.');
    }

    public function destroy(Produto $produto): RedirectResponse
    {
        if ($produto->kitsQueUsam()->isNotEmpty()) {
            throw ValidationException::withMessages(['ativo' => 'Este produto é peça de um kit. Tire-o do kit antes de excluir.']);
        }

        // Exclusão lógica: some do painel e da loja, mas continua nos pedidos e relatórios.
        $produto->delete();

        return redirect()->route('admin.produtos.index')->with('sucesso', "“{$produto->nome}” excluído.");
    }

    public function mover(Request $request, Produto $produto): RedirectResponse
    {
        $produto->mover($request->validate(['direcao' => ['required', 'in:cima,baixo']])['direcao']);

        return back();
    }

    /** Campos de personalização (só encomenda, não kit) e acréscimo de preço. */
    public function personalizacao(Request $request, Produto $produto): RedirectResponse
    {
        abort_unless($produto->aceitaPersonalizacao(), 404);

        $dados = $request->validateWithBag('personalizacao', [
            'acrescimo' => ['nullable', 'regex:'.Dinheiro::REGEX],
            'campos' => ['array', 'max:10'],
            'campos.*.id' => ['nullable', 'integer'],
            'campos.*.rotulo' => ['required', 'string', 'max:80'],
            'campos.*.tipo' => ['required', Rule::in(array_keys(CampoPersonalizacao::TIPOS))],
            'campos.*.max_caracteres' => ['nullable', 'integer', 'min:1', 'max:200'],
            'campos.*.minimo' => ['nullable', 'integer'],
            'campos.*.maximo' => ['nullable', 'integer'],
            'campos.*.ajuda' => ['nullable', 'string', 'max:120'],
            'campos.*.obrigatorio' => ['boolean'],
        ], [
            'acrescimo.regex' => 'Informe um valor como 15,00.',
            'campos.*.rotulo.required' => 'Dê um nome a cada campo.',
        ]);

        foreach ($dados['campos'] ?? [] as $i => $campo) {
            if ($campo['tipo'] === 'numero' && isset($campo['minimo'], $campo['maximo']) && $campo['maximo'] < $campo['minimo']) {
                throw ValidationException::withMessages(["campos.{$i}.maximo" => 'O máximo precisa ser maior ou igual ao mínimo.'])->errorBag('personalizacao');
            }
        }

        DB::transaction(function () use ($produto, $dados) {
            $produto->update(['acrescimo_personalizacao_centavos' => Dinheiro::paraCentavos($dados['acrescimo'] ?? null) ?? 0]);

            $atuais = $produto->camposPersonalizacao()->get()->keyBy('id');
            $mantidos = [];

            foreach (array_values($dados['campos'] ?? []) as $ordem => $campo) {
                $texto = $campo['tipo'] === 'texto';
                $valores = [
                    'rotulo' => trim($campo['rotulo']),
                    'tipo' => $campo['tipo'],
                    'max_caracteres' => $texto ? ($campo['max_caracteres'] ?? null) : null,
                    'minimo' => $texto ? null : ($campo['minimo'] ?? null),
                    'maximo' => $texto ? null : ($campo['maximo'] ?? null),
                    'ajuda' => $campo['ajuda'] ?? null,
                    'obrigatorio' => (bool) ($campo['obrigatorio'] ?? false),
                    'ordem' => $ordem + 1,
                ];

                if (($id = $campo['id'] ?? null) && $atuais->has($id)) {
                    $atuais[$id]->update($valores);
                    $mantidos[] = (int) $id;
                } else {
                    $produto->camposPersonalizacao()->create($valores);
                }
            }

            $atuais->except($mantidos)->each->delete();
        });

        return redirect()->to(route('admin.produtos.edit', $produto).'#personalizacao')->with('sucesso', 'Personalização salva.');
    }

    /** Peças do kit (produtos do mesmo tipo, que não sejam kit). */
    public function kit(Request $request, Produto $produto): RedirectResponse
    {
        abort_unless($produto->eh_kit, 404);

        $dados = $request->validateWithBag('kit', [
            'itens' => ['array', 'max:10'],
            'itens.*.componente_produto_id' => [
                'required', 'distinct',
                Rule::exists('produtos', 'id')->where('tipo', $produto->tipo)->where('eh_kit', false)->whereNull('deleted_at'),
            ],
            'itens.*.quantidade' => ['required', 'integer', 'min:1', 'max:10'],
        ], [
            'itens.*.componente_produto_id.distinct' => 'A mesma peça aparece duas vezes: aumente a quantidade em vez disso.',
            'itens.*.componente_produto_id.exists' => 'Escolha peças do mesmo tipo do kit.',
        ]);

        DB::transaction(function () use ($produto, $dados) {
            $novos = collect($dados['itens'] ?? [])->keyBy('componente_produto_id');
            $atuais = $produto->itensKit()->get()->keyBy('componente_produto_id');

            // reject (e não except): em coleção do Eloquent, except() filtra pelo id do model, não pela chave do array.
            $atuais->reject(fn ($item) => $novos->has($item->componente_produto_id))->each->delete();

            foreach ($novos as $componenteId => $item) {
                if ($existente = $atuais->get($componenteId)) {
                    $existente->update(['quantidade' => $item['quantidade']]);
                } else {
                    $produto->itensKit()->create(['componente_produto_id' => $componenteId, 'quantidade' => $item['quantidade']]);
                }
            }
        });

        return redirect()->to(route('admin.produtos.edit', $produto).'#kit')->with('sucesso', 'Peças do kit salvas.');
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, bool $novo, ?Produto $produto = null): array
    {
        $tipo = $novo ? $request->input('tipo') : $produto->tipo;

        $dados = $request->validate([
            'tipo' => $novo ? ['required', Rule::in(array_keys(Produto::TIPOS))] : ['prohibited'],
            'eh_kit' => $novo ? ['boolean'] : ['prohibited'],
            'nome' => ['required', 'string', 'max:120'],
            'campanha_id' => $tipo === 'encomenda' ? ['nullable', 'integer', 'exists:campanhas,id'] : ['prohibited'],
            'categoria_id' => ['nullable', 'exists:categorias,id'],
            'tabela_medidas_id' => ['nullable', 'exists:tabelas_medidas,id'],
            'descricao' => ['nullable', 'string', 'max:3000'],
            'preco' => ['required', 'regex:'.Dinheiro::REGEX],
            'limite_alerta_estoque' => [$tipo === 'estoque' ? 'required' : 'nullable', 'integer', 'min:0', 'max:999'],
            'ativo' => ['boolean'],
        ], [
            'preco.regex' => 'Informe o preço como 59,90.',
            'tipo.prohibited' => 'O tipo do produto não pode ser alterado.',
            'eh_kit.prohibited' => 'Um produto não pode virar kit (nem deixar de ser) depois de criado.',
        ], [
            'categoria_id' => 'categoria',
            'tabela_medidas_id' => 'tabela de medidas',
            'descricao' => 'descrição',
            'preco' => 'preço',
            'limite_alerta_estoque' => 'alerta de estoque baixo',
        ]);

        $dados['preco_centavos'] = Dinheiro::paraCentavos($dados['preco']);
        $dados['ativo'] = $request->boolean('ativo');
        $dados['limite_alerta_estoque'] = (int) ($dados['limite_alerta_estoque'] ?? 3);
        unset($dados['preco']);

        if ($novo) {
            $dados['eh_kit'] = $request->boolean('eh_kit');
        }

        if ($dados['preco_centavos'] <= 0) {
            throw ValidationException::withMessages(['preco' => 'O preço precisa ser maior que zero.']);
        }

        if ($tipo === 'encomenda') {
            $this->conferirCampanha($dados, $produto);
        }

        return $dados;
    }

    /** RN-06 e RF-CMP-02: campanha fixa depois da 1ª reserva; preço travado depois da Data X. */
    private function conferirCampanha(array &$dados, ?Produto $produto): void
    {
        $dados['campanha_id'] = isset($dados['campanha_id']) ? (int) $dados['campanha_id'] : null;
        $travas = $this->travas($produto);

        if ($produto && $travas['campanhaTravada'] && $dados['campanha_id'] !== $produto->campanha_id) {
            throw ValidationException::withMessages(['campanha_id' => 'Este produto já tem reservas: não pode mudar de campanha.']);
        }
        if ($produto && $travas['precoTravado'] && $dados['preco_centavos'] !== $produto->preco_centavos) {
            throw ValidationException::withMessages(['preco' => 'A Data X da campanha passou: o preço está travado.']);
        }

        $mudou = $dados['campanha_id'] !== $produto?->campanha_id;
        $nova = $dados['campanha_id'] ? Campanha::find($dados['campanha_id']) : null;
        if ($mudou && $nova && ! $nova->datasEditaveis()) {
            throw ValidationException::withMessages(['campanha_id' => 'Essa campanha já fechou as reservas: não recebe produtos novos.']);
        }
    }

    /** @return array{campanhaTravada: bool, precoTravado: bool} */
    private function travas(?Produto $produto): array
    {
        $comReservas = $produto?->exists && ItemPedido::query()->where('produto_id', $produto->id)->exists();

        return [
            'campanhaTravada' => (bool) ($produto?->ehEncomenda() && $comReservas),
            'precoTravado' => (bool) ($produto?->ehEncomenda() && $produto->campanha?->precosTravados()),
        ];
    }

    /** @return array<string, mixed> */
    private function opcoes(?Produto $produto = null): array
    {
        return [
            'categorias' => Categoria::query()->ordenados()->pluck('nome', 'id'),
            'tabelas' => TabelaMedidas::query()->orderBy('nome')->pluck('nome', 'id'),
            // Só campanhas que ainda recebem produtos (e a atual, para não sumir do seletor).
            'campanhas' => Campanha::query()
                ->where(fn ($q) => $q->whereIn('status', ['rascunho', 'aberta'])->where('data_x', '>', now())
                    ->orWhere('id', $produto?->campanha_id))
                ->orderBy('data_x')->pluck('nome', 'id'),
        ];
    }
}
