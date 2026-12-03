<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MovimentacaoEstoque;
use App\Models\Produto;
use App\Models\Variacao;
use App\Modulos\Estoque\Estoque;
use App\Modulos\Estoque\EstoqueInsuficienteException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Estoque dos produtos de pronta entrega: visão físico/reservado/disponível,
 * entrada em lote (remessa), entrada/perda/ajuste por contagem de uma variação e histórico.
 */
class EstoqueController extends Controller
{
    public function __construct(private readonly Estoque $estoque) {}

    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'busca' => ['nullable', 'string', 'max:80'],
            'alerta' => ['nullable', 'boolean'],
        ]);

        $emAlerta = $this->estoque->consultaEmAlerta()->pluck('variacoes.id')->flip();

        $produtos = Produto::query()
            ->where('tipo', 'estoque')->where('eh_kit', false)
            ->with(['variacoes' => fn ($q) => $q->orderBy('ordem'), 'imagens', 'categoria'])
            ->when($filtros['busca'] ?? null, fn (Builder $q, $busca) => $q->where('nome', 'like', '%'.addcslashes($busca, '%_\\').'%'))
            ->when($filtros['alerta'] ?? false, fn (Builder $q) => $q->whereHas('variacoes', fn (Builder $v) => $v->whereIn('id', $emAlerta->keys())))
            ->ordenados()
            ->get();

        return view('admin.estoque.index', [
            'produtos' => $produtos,
            'filtros' => $filtros,
            'filtrando' => array_filter($filtros) !== [],
            'emAlerta' => $emAlerta,
            'totalEmAlerta' => $emAlerta->count(),
            'estoque' => $this->estoque,
        ]);
    }

    /** Remessa: várias variações do mesmo produto de uma vez. */
    public function lote(Request $request, Produto $produto): RedirectResponse
    {
        $this->exigirProdutoComEstoque($produto);
        $bolsa = "lote{$produto->id}";

        $dados = $request->validateWithBag($bolsa, [
            'quantidades' => ['required', 'array'],
            'quantidades.*' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'observacao' => ['nullable', 'string', 'max:200'],
        ], [], ['quantidades.*' => 'quantidade', 'observacao' => 'observação']);

        $quantidades = array_map('intval', array_filter($dados['quantidades'], fn ($q) => (int) $q > 0));
        if ($quantidades === []) {
            throw ValidationException::withMessages(['quantidades' => 'Preencha a quantidade de pelo menos uma variação.'])->errorBag($bolsa);
        }

        $validas = $produto->variacoes()->whereKey(array_keys($quantidades))->count();
        if ($validas !== count($quantidades)) {
            throw ValidationException::withMessages(['quantidades' => 'Há variações que não são deste produto.'])->errorBag($bolsa);
        }

        $total = $this->estoque->entradaEmLote($produto, $quantidades, $dados['observacao'] ?? null);

        return $this->voltar($produto, "Entrada de {$total} peça(s) em {$produto->nome} registrada.");
    }

    /** Entrada, perda/avaria ou ajuste por contagem de uma variação. */
    public function movimentar(Request $request, Variacao $variacao): RedirectResponse
    {
        $produto = $variacao->produto()->firstOrFail();
        $this->exigirProdutoComEstoque($produto);
        $bolsa = "variacao{$variacao->id}";

        $dados = $request->validateWithBag($bolsa, [
            'tipo' => ['required', Rule::in(array_keys(MovimentacaoEstoque::MANUAIS))],
            'quantidade' => ['required', 'integer', $request->input('tipo') === 'ajuste' ? 'min:0' : 'min:1', 'max:9999'],
            'observacao' => ['nullable', 'string', 'max:200'],
        ], [], ['quantidade' => $request->input('tipo') === 'ajuste' ? 'contagem' : 'quantidade', 'observacao' => 'observação']);

        $quantidade = (int) $dados['quantidade'];
        $observacao = $dados['observacao'] ?? null;

        try {
            $movimentacao = match ($dados['tipo']) {
                'entrada' => $this->estoque->entrada($variacao, $quantidade, $observacao),
                'perda' => $this->estoque->perda($variacao, $quantidade, $observacao),
                'ajuste' => $this->estoque->ajustarParaContagem($variacao, $quantidade, $observacao),
            };
        } catch (EstoqueInsuficienteException $e) {
            throw ValidationException::withMessages(['quantidade' => $e->getMessage()])->errorBag($bolsa);
        }

        $nome = "{$produto->nome} ({$variacao->descricao()})";
        $mensagem = $movimentacao === null
            ? "A contagem de {$nome} já batia com o sistema: nada foi alterado."
            : sprintf('%s: %s de %+d. Agora são %d peça(s).', $nome, mb_strtolower($movimentacao->rotulo()), $movimentacao->quantidade, $movimentacao->estoque_apos);

        return $this->voltar($produto, $mensagem);
    }

    public function historico(Request $request, Produto $produto): View
    {
        $this->exigirProdutoComEstoque($produto);

        $variacaoId = $request->integer('variacao') ?: null;

        $movimentacoes = MovimentacaoEstoque::query()
            ->with(['variacao', 'usuario'])
            ->whereIn('variacao_id', $produto->variacoes()->select('id'))
            ->when($variacaoId, fn (Builder $q, $id) => $q->where('variacao_id', $id))
            ->latest('created_at')->latest('id')
            ->paginate(50)->withQueryString();

        return view('admin.estoque.historico', [
            'produto' => $produto,
            'variacoes' => $produto->variacoes()->orderBy('ordem')->get(),
            'variacaoId' => $variacaoId,
            'movimentacoes' => $movimentacoes,
        ]);
    }

    private function exigirProdutoComEstoque(Produto $produto): void
    {
        abort_if($produto->tipo !== 'estoque' || $produto->eh_kit || $produto->trashed(), 404);
    }

    private function voltar(Produto $produto, string $mensagem): RedirectResponse
    {
        return redirect()->to(url()->previous(route('admin.estoque.index')).'#produto-'.$produto->id)->with('sucesso', $mensagem);
    }
}
