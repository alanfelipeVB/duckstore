<?php

namespace App\Http\Controllers;

use App\Models\Banner;
use App\Models\Campanha;
use App\Models\Diretoria;
use App\Models\Pagina;
use App\Models\Produto;
use App\Modulos\Catalogo\Vitrine;
use App\Modulos\Pedidos\Carrinho;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Loja pública: início, catálogos, produto, carrinho, equipe e páginas institucionais. */
class LojaController extends Controller
{
    public function __construct(private readonly Vitrine $vitrine) {}

    public function inicio(): View
    {
        $produtos = $this->vitrine->produtos();

        return view('loja.inicio', [
            'banners' => Banner::query()->visiveis()->get(),
            'prontaEntrega' => $produtos->where('tipo', 'estoque')->where('eh_kit', false)->take(8),
            'totalProntaEntrega' => $produtos->where('tipo', 'estoque')->where('eh_kit', false)->count(),
            'kits' => $produtos->where('eh_kit', true)->take(4),
            ...$this->destaqueDeEncomenda($produtos),
            'temEquipe' => Diretoria::query()->whereHas('integrantes', fn ($q) => $q->where('ativo', true))->exists(),
        ]);
    }

    /**
     * Campanha em destaque na home: a que fecha primeiro entre as com reservas abertas ou ainda por abrir.
     *
     * @param  Collection<int, Produto>  $produtos
     */
    private function destaqueDeEncomenda(Collection $produtos): array
    {
        $porCampanha = $produtos->where('tipo', 'encomenda')->groupBy('campanha_id');
        $campanha = $porCampanha->map(fn ($lista) => $lista->first()->campanha)
            ->filter(fn (Campanha $c) => $c->reservasAbertas() || $c->reservasAindaNaoAbriram())
            ->sortBy(fn (Campanha $c) => [$c->reservasAbertas() ? 0 : 1, $c->data_x->timestamp])
            ->first();

        return [
            'campanha' => $campanha,
            'encomendas' => $campanha ? $porCampanha[$campanha->id]->sortBy('eh_kit')->take(4)->values() : collect(),
        ];
    }

    public function catalogo(Request $request, string $tipo): View
    {
        $filtros = $request->validate([
            'categoria' => ['nullable', 'string', 'max:100'],
            'tamanho' => ['nullable', 'string', 'max:40'],
            'busca' => ['nullable', 'string', 'max:80'],
            'kits' => ['nullable', 'boolean'],
            'ordem' => ['nullable', Rule::in(array_keys(Vitrine::ORDENS))],
        ]);
        $filtros['kits'] = $request->boolean('kits');

        $todos = $this->vitrine->produtos($tipo);
        $produtos = $this->vitrine->filtrar($todos, $filtros);

        return view('loja.catalogo', [
            'tipo' => $tipo,
            'produtos' => $produtos,
            'filtros' => $filtros,
            'filtrando' => collect($filtros)->except('ordem')->filter()->isNotEmpty(),
            'categorias' => $this->vitrine->categoriasDe($todos),
            'tamanhos' => $this->vitrine->tamanhosDe($todos),
            'temKits' => $todos->contains('eh_kit', true),
        ]);
    }

    public function produto(string $slug): View
    {
        $produto = $this->vitrine->porSlug($slug) ?? abort(404);

        $relacionados = $this->vitrine->produtos($produto->tipo)
            ->reject(fn (Produto $p) => $p->is($produto))
            ->sortByDesc(fn (Produto $p) => $p->categoria_id === $produto->categoria_id) // mesma categoria primeiro
            ->take(4);

        return view('loja.produto', [
            'produto' => $produto,
            'dados' => $this->vitrine->dadosDaPagina($produto),
            'situacao' => $this->vitrine->situacao($produto),
            'faixa' => $this->vitrine->faixaDePreco($produto),
            'capa' => $this->vitrine->capa($produto),
            'relacionados' => $relacionados,
        ]);
    }

    public function carrinho(): View
    {
        return view('loja.carrinho');
    }

    /** O navegador manda o que guardou; a resposta traz nomes, preços e problemas atuais. */
    public function conferirCarrinho(Request $request, Carrinho $carrinho): JsonResponse
    {
        $dados = $request->validate([
            'itens' => ['present', 'array', 'max:'.Carrinho::MAX_ITENS],
            'itens.*' => ['array'],
            'cupom' => ['nullable', 'string', 'max:40'],
        ]);

        return response()->json($carrinho->conferir($dados['itens'], $dados['cupom'] ?? null));
    }

    public function equipe(): View
    {
        return view('loja.equipe', [
            'diretorias' => Diretoria::query()->ordenados()
                ->with(['integrantes' => fn ($q) => $q->where('ativo', true)])
                ->get()
                ->filter(fn (Diretoria $d) => $d->integrantes->isNotEmpty()),
        ]);
    }

    public function pagina(Pagina $pagina): View
    {
        return view('loja.pagina', ['pagina' => $pagina]);
    }
}
