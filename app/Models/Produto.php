<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\Ordenavel;
use App\Support\Dinheiro;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Produto de pronta entrega (estoque) ou de encomenda. Um kit é um produto composto por outros
 * produtos do mesmo tipo (RN-05 a RN-09).
 *
 * @property string $tipo estoque|encomenda
 * @property int|null $campanha_id
 * @property int|null $categoria_id
 * @property int|null $tabela_medidas_id
 * @property string $nome
 * @property string $slug
 * @property string|null $descricao
 * @property int $preco_centavos
 * @property int $acrescimo_personalizacao_centavos
 * @property bool $eh_kit
 * @property array{tamanhos?: list<string>, cores?: list<array{nome: string, hex: string}>, modelos?: list<string>}|null $opcoes_variacao
 * @property int $limite_alerta_estoque
 * @property int $ordem
 * @property bool $ativo
 */
class Produto extends Model
{
    use Auditavel, Ordenavel, SoftDeletes;

    public const TIPOS = ['estoque' => 'Pronta entrega', 'encomenda' => 'Encomenda'];

    protected $fillable = [
        'tipo', 'campanha_id', 'categoria_id', 'tabela_medidas_id', 'nome', 'slug', 'descricao', 'preco_centavos',
        'acrescimo_personalizacao_centavos', 'eh_kit', 'limite_alerta_estoque', 'ativo',
    ];

    protected function casts(): array
    {
        return [
            'preco_centavos' => 'integer',
            'acrescimo_personalizacao_centavos' => 'integer',
            'eh_kit' => 'boolean',
            'opcoes_variacao' => 'array',
            'ativo' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $produto) {
            $produto->slug = $produto->slug ?: self::slugUnico($produto->nome);
        });
    }

    public function auditoriaCamposIgnorados(): array
    {
        return ['created_at', 'updated_at', 'ordem'];
    }

    /** A ordem manual vale dentro de cada tipo (pronta entrega × encomendas). */
    protected function grupoDaOrdem(Builder $consulta): Builder
    {
        return $consulta->where('tipo', $this->tipo);
    }

    public static function slugUnico(string $nome, ?int $ignorarId = null): string
    {
        $base = Str::slug($nome) ?: 'produto';
        $slug = $base;

        for ($i = 2; static::withTrashed()->where('slug', $slug)->when($ignorarId, fn ($q) => $q->whereKeyNot($ignorarId))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /* ---------- Relações ---------- */

    public function campanha(): BelongsTo
    {
        return $this->belongsTo(Campanha::class);
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    public function tabelaMedidas(): BelongsTo
    {
        return $this->belongsTo(TabelaMedidas::class);
    }

    public function variacoes(): HasMany
    {
        return $this->hasMany(Variacao::class)->orderBy('ordem')->orderBy('id');
    }

    public function imagens(): HasMany
    {
        return $this->hasMany(ImagemProduto::class)->orderBy('ordem')->orderBy('id');
    }

    public function camposPersonalizacao(): HasMany
    {
        return $this->hasMany(CampoPersonalizacao::class)->orderBy('ordem')->orderBy('id');
    }

    /** Peças deste kit. */
    public function itensKit(): HasMany
    {
        return $this->hasMany(ItemKit::class, 'kit_produto_id');
    }

    /** Kits em que este produto entra como peça. */
    public function usadoEmKits(): HasMany
    {
        return $this->hasMany(ItemKit::class, 'componente_produto_id');
    }

    /** Kits (não excluídos) que usam este produto como peça. */
    public function kitsQueUsam(): Collection
    {
        return static::query()->whereHas('itensKit', fn (Builder $q) => $q->where('componente_produto_id', $this->id))->get();
    }

    /* ---------- Regras ---------- */

    public function ehEncomenda(): bool
    {
        return $this->tipo === 'encomenda';
    }

    /** Personalização só em produtos de encomenda que não são kit (RN-08). */
    public function aceitaPersonalizacao(): bool
    {
        return $this->ehEncomenda() && ! $this->eh_kit;
    }

    public function rotuloTipo(): string
    {
        return self::TIPOS[$this->tipo] ?? $this->tipo;
    }

    /** Menor e maior preço entre as variações ativas (ex.: "R$ 59,90" ou "R$ 59,90 a R$ 64,90"). */
    public function faixaDePreco(): string
    {
        $precos = $this->eh_kit ? collect() : $this->variacoes->where('ativo', true)->map(fn (Variacao $v) => $v->preco_centavos ?? $this->preco_centavos);

        if ($precos->isEmpty() || $precos->min() === $precos->max()) {
            return Dinheiro::formatar($precos->min() ?? $this->preco_centavos);
        }

        return Dinheiro::formatar($precos->min()).' a '.Dinheiro::formatar($precos->max());
    }

    /** Pendências que impedem o produto de aparecer bem na loja (mostradas no painel). */
    public function pendencias(): array
    {
        $pendencias = [];

        if ($this->imagens->isEmpty()) {
            $pendencias[] = 'sem fotos';
        }
        if ($this->eh_kit && $this->itensKit->isEmpty()) {
            $pendencias[] = 'kit sem peças';
        }
        if (! $this->eh_kit && $this->variacoes->where('ativo', true)->isEmpty()) {
            $pendencias[] = 'sem variações ativas';
        }
        if ($this->ehEncomenda() && ! $this->campanha_id) {
            $pendencias[] = 'sem campanha';
        }
        if ($this->ehEncomenda() && $this->eh_kit && $this->itensKit->contains(fn (ItemKit $i) => $i->componente?->campanha_id !== $this->campanha_id)) {
            $pendencias[] = 'peças de outra campanha';
        }

        return $pendencias;
    }
}
