<?php

namespace App\Modulos\Catalogo;

use App\Models\Categoria;
use App\Models\ImagemProduto;
use App\Models\ItemKit;
use App\Models\Produto;
use App\Models\Variacao;
use App\Modulos\Estoque\Estoque;
use App\Support\Imagens;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * O que a loja pública mostra e em que situação.
 *
 * Visível = produto ativo, não excluído e "montado": com variação ativa (ou, no kit, com peças que tenham).
 * A situação nunca expõe a quantidade em estoque (RF-LOJ-06): só disponível, últimas unidades ou esgotado.
 * Encomendas só aparecem com campanha publicada (até a Data Y): "reservar", "em breve" (antes da abertura)
 * ou "reservas encerradas" (depois da Data X).
 */
class Vitrine
{
    public const DISPONIVEL = 'disponivel';

    public const ULTIMAS = 'ultimas';

    public const ESGOTADO = 'esgotado';

    public const EM_BREVE = 'em_breve';

    public const RESERVAR = 'reservar';

    public const ENCERRADA = 'encerrada';

    public const ORDENS = ['padrao' => 'Destaques', 'menor' => 'Menor preço', 'maior' => 'Maior preço'];

    public function __construct(private readonly Estoque $estoque) {}

    /** @return Builder<Produto> */
    public function consulta(): Builder
    {
        return Produto::query()
            ->where('ativo', true)
            ->with([
                'campanha',
                'categoria',
                'tabelaMedidas',
                'imagens',
                'camposPersonalizacao',
                'variacoes' => fn ($q) => $q->where('ativo', true)->orderBy('ordem'),
                'itensKit.componente.variacoes' => fn ($q) => $q->where('ativo', true)->orderBy('ordem'),
                'itensKit.componente.imagens',
            ])
            ->orderBy('tipo')
            ->ordenados();
    }

    /** @return Collection<int, Produto> */
    public function produtos(?string $tipo = null): Collection
    {
        return $this->consulta()
            ->when($tipo, fn (Builder $q) => $q->where('tipo', $tipo))
            ->get()
            ->filter(fn (Produto $p) => $this->visivel($p))
            ->values();
    }

    public function porSlug(string $slug): ?Produto
    {
        $produto = $this->consulta()->where('slug', $slug)->first();

        return $produto && $this->visivel($produto) ? $produto : null;
    }

    public function visivel(Produto $produto): bool
    {
        if (! $produto->ativo || $produto->trashed()) {
            return false;
        }

        if ($produto->ehEncomenda() && ! $produto->campanha?->naLoja()) {
            return false;
        }

        if (! $produto->eh_kit) {
            return $produto->variacoes->isNotEmpty();
        }

        // Kit de encomenda: todas as peças na mesma campanha do kit.
        return $produto->itensKit->isNotEmpty() && $produto->itensKit->every(
            fn (ItemKit $item) => $item->componente && ! $item->componente->trashed() && $item->componente->variacoes->isNotEmpty()
                && (! $produto->ehEncomenda() || $item->componente->campanha_id === $produto->campanha_id)
        );
    }

    public function situacao(Produto $produto): string
    {
        if ($produto->ehEncomenda()) {
            return $this->situacaoDaEncomenda($produto);
        }

        if ($produto->eh_kit) {
            // Cada peça precisa de pelo menos uma variação com a quantidade que o kit leva.
            $completo = $produto->itensKit->every(fn (ItemKit $item) => $item->componente->variacoes
                ->contains(fn (Variacao $v) => $this->estoque->disponivel($v) >= $item->quantidade));

            return $completo ? self::DISPONIVEL : self::ESGOTADO;
        }

        $total = $produto->variacoes->sum(fn (Variacao $v) => $this->estoque->disponivel($v));

        return match (true) {
            $total === 0 => self::ESGOTADO,
            $total <= $produto->limite_alerta_estoque => self::ULTIMAS,
            default => self::DISPONIVEL,
        };
    }

    public function situacaoDaVariacao(Variacao $variacao, Produto $produto): string
    {
        if ($produto->ehEncomenda()) {
            return $this->situacaoDaEncomenda($produto);
        }

        $disponivel = $this->estoque->disponivel($variacao);

        return match (true) {
            $disponivel === 0 => self::ESGOTADO,
            $disponivel <= $produto->limite_alerta_estoque => self::ULTIMAS,
            default => self::DISPONIVEL,
        };
    }

    /** Encomenda não tem estoque: a situação vem das datas da campanha. */
    private function situacaoDaEncomenda(Produto $produto): string
    {
        $campanha = $produto->campanha;

        return match (true) {
            $campanha === null => self::EM_BREVE,
            $campanha->reservasAbertas() => self::RESERVAR,
            $campanha->reservasAindaNaoAbriram() => self::EM_BREVE,
            default => self::ENCERRADA,
        };
    }

    /** @return array{0: int, 1: int} menor e maior preço */
    public function faixaDePreco(Produto $produto): array
    {
        if ($produto->eh_kit) {
            return [$produto->preco_centavos, $produto->preco_centavos];
        }

        $precos = $produto->variacoes->map(fn (Variacao $v) => $v->preco_centavos ?? $produto->preco_centavos);

        return [$precos->min(), $precos->max()];
    }

    /** Foto de capa: a primeira do produto; no kit sem foto, a da primeira peça. */
    public function capa(Produto $produto): ?ImagemProduto
    {
        return $produto->imagens->first()
            ?? ($produto->eh_kit ? $produto->itensKit->map(fn (ItemKit $i) => $i->componente->imagens->first())->filter()->first() : null);
    }

    /**
     * Filtros do catálogo (feitos em memória: o catálogo de uma atlética é pequeno).
     *
     * @param  Collection<int, Produto>  $produtos
     * @param  array{categoria?: ?string, tamanho?: ?string, busca?: ?string, kits?: bool, ordem?: ?string}  $filtros
     * @return Collection<int, Produto>
     */
    public function filtrar(Collection $produtos, array $filtros): Collection
    {
        $tamanho = $filtros['tamanho'] ?? null;
        $busca = trim((string) ($filtros['busca'] ?? ''));

        $resultado = $produtos
            ->when($filtros['categoria'] ?? null, fn ($c, $slug) => $c->filter(fn (Produto $p) => $p->categoria?->slug === $slug))
            ->when($filtros['kits'] ?? false, fn ($c) => $c->where('eh_kit', true))
            ->when($busca !== '', fn ($c) => $c->filter(fn (Produto $p) => mb_stripos($p->nome, $busca) !== false))
            ->when($tamanho, fn ($c) => $c->filter(fn (Produto $p) => in_array(mb_strtolower($tamanho), $this->tamanhos($p), true)));

        return match ($filtros['ordem'] ?? 'padrao') {
            'menor' => $resultado->sortBy(fn (Produto $p) => $this->faixaDePreco($p)[0])->values(),
            'maior' => $resultado->sortByDesc(fn (Produto $p) => $this->faixaDePreco($p)[0])->values(),
            default => $resultado->values(),
        };
    }

    /**
     * Categorias visíveis que têm produtos na lista.
     *
     * @param  Collection<int, Produto>  $produtos
     * @return \Illuminate\Support\Collection<int, Categoria>
     */
    public function categoriasDe(Collection $produtos): \Illuminate\Support\Collection
    {
        return $produtos->pluck('categoria')->filter(fn (?Categoria $c) => $c && $c->ativo)
            ->unique('id')->sortBy('ordem')->values();
    }

    /**
     * Tamanhos presentes na lista (para o filtro), na ordem em que aparecem.
     *
     * @param  Collection<int, Produto>  $produtos
     * @return list<string>
     */
    public function tamanhosDe(Collection $produtos): array
    {
        $tamanhos = [];
        foreach ($produtos as $produto) {
            $variacoes = $produto->eh_kit ? $produto->itensKit->flatMap(fn (ItemKit $i) => $i->componente->variacoes) : $produto->variacoes;
            foreach ($variacoes as $variacao) {
                if ($variacao->tamanho !== '') {
                    $tamanhos[mb_strtolower($variacao->tamanho)] ??= $variacao->tamanho;
                }
            }
        }

        return array_values($tamanhos);
    }

    /** Dados da página do produto para a escolha de variações no navegador (sem quantidades). */
    public function dadosDaPagina(Produto $produto): array
    {
        return [
            'id' => $produto->id,
            'tipo' => $produto->tipo,
            'campanha_id' => $produto->campanha_id,
            'kit' => $produto->eh_kit,
            'nome' => $produto->nome,
            'preco' => $produto->preco_centavos,
            'situacao' => $this->situacao($produto),
            'acrescimo' => $produto->aceitaPersonalizacao() ? $produto->acrescimo_personalizacao_centavos : 0,
            'campos' => $produto->aceitaPersonalizacao() ? $produto->camposPersonalizacao->map(fn ($c) => [
                'id' => $c->id,
                'rotulo' => $c->rotulo,
                'tipo' => $c->tipo,
                'max_caracteres' => $c->max_caracteres,
                'minimo' => $c->minimo,
                'maximo' => $c->maximo,
                'obrigatorio' => $c->obrigatorio,
                'ajuda' => $c->ajuda,
            ])->values()->all() : [],
            'opcoes' => $this->opcoes($produto),
            'variacoes' => $this->variacoesParaPagina($produto),
            'imagens' => $produto->imagens->map(fn (ImagemProduto $i) => [
                'grande' => Imagens::url($i->caminho),
                'mini' => Imagens::url($i->caminho_miniatura),
                'cor' => $i->cor,
            ])->values()->all(),
            'pecas' => $produto->eh_kit ? $produto->itensKit->flatMap(fn (ItemKit $item) => array_fill(0, $item->quantidade, [
                'produto_id' => $item->componente->id,
                'nome' => $item->componente->nome,
                'variacoes' => $this->variacoesParaPagina($item->componente),
            ]))->values()->all() : [],
        ];
    }

    /** @return list<string> tamanhos em minúsculas, para comparar */
    private function tamanhos(Produto $produto): array
    {
        $variacoes = $produto->eh_kit ? $produto->itensKit->flatMap(fn (ItemKit $i) => $i->componente->variacoes) : $produto->variacoes;

        return $variacoes->pluck('tamanho')->filter()->map(fn ($t) => mb_strtolower($t))->unique()->values()->all();
    }

    /** Opções na ordem cadastrada, só com valores que têm variação ativa. */
    private function opcoes(Produto $produto): array
    {
        $cadastradas = $produto->opcoes_variacao ?? [];
        $usados = fn (string $campo) => $produto->variacoes->pluck($campo)->filter()->unique()->values();

        $ordenar = function (string $campo, array $ordem) use ($usados) {
            $valores = $usados($campo);

            return $valores->sortBy(fn ($v) => ($i = array_search($v, $ordem, true)) === false ? PHP_INT_MAX : $i)->values()->all();
        };

        $hex = collect($cadastradas['cores'] ?? [])->pluck('hex', 'nome');

        return [
            'tamanhos' => $ordenar('tamanho', $cadastradas['tamanhos'] ?? []),
            'cores' => collect($ordenar('cor', array_column($cadastradas['cores'] ?? [], 'nome')))
                ->map(fn ($nome) => ['nome' => $nome, 'hex' => $hex[$nome] ?? '#d4d4d8'])->all(),
            'modelos' => $ordenar('modelo', $cadastradas['modelos'] ?? []),
        ];
    }

    private function variacoesParaPagina(Produto $produto): array
    {
        return $produto->variacoes->map(fn (Variacao $v) => [
            'id' => $v->id,
            'tamanho' => $v->tamanho,
            'cor' => $v->cor,
            'modelo' => $v->modelo,
            'descricao' => $v->descricao(),
            'preco' => $v->preco_centavos ?? $produto->preco_centavos,
            'situacao' => $this->situacaoDaVariacao($v, $produto),
        ])->values()->all();
    }
}
