<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Campanha de encomenda (RN-22): reservas de "reservas_abrem_em" até a Data X; pagamento até a Data Y.
 *
 * @property int $id
 * @property string $nome
 * @property string $slug
 * @property ?string $descricao
 * @property Carbon $reservas_abrem_em
 * @property Carbon $data_x
 * @property Carbon $data_y
 * @property Carbon $data_y_original
 * @property ?string $previsao_entrega
 * @property ?string $local_retirada
 * @property ?string $horario_retirada
 * @property string $status
 */
class Campanha extends Model
{
    use Auditavel;

    public const STATUS = [
        'rascunho' => 'Rascunho',
        'aberta' => 'Publicada',
        'em_cobranca' => 'Em cobrança',
        'encerrada' => 'Encerrada',
        'em_producao' => 'Em produção',
        'pronta_retirada' => 'Pronta para retirada',
        'finalizada' => 'Finalizada',
        'cancelada' => 'Cancelada',
    ];

    /** Status em que a campanha aparece na loja. */
    public const NA_LOJA = ['aberta', 'em_cobranca'];

    protected $fillable = [
        'nome', 'descricao', 'reservas_abrem_em', 'data_x', 'data_y', 'data_y_original',
        'previsao_entrega', 'local_retirada', 'horario_retirada',
    ];

    protected function casts(): array
    {
        return [
            'reservas_abrem_em' => 'datetime',
            'data_x' => 'datetime',
            'data_y' => 'datetime',
            'data_y_original' => 'datetime',
            'fechada_em' => 'datetime',
            'prorrogada_em' => 'datetime',
            'cancelada_em' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $campanha) {
            $campanha->slug = $campanha->slug ?: self::slugUnico($campanha->nome);
        });
    }

    public static function slugUnico(string $nome): string
    {
        $base = Str::slug($nome) ?: 'campanha';
        $slug = $base;
        for ($i = 2; static::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    public function auditoriaCamposIgnorados(): array
    {
        return ['created_at', 'updated_at'];
    }

    public function produtos(): HasMany
    {
        return $this->hasMany(Produto::class);
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }

    public function cobrancas(): HasMany
    {
        return $this->hasMany(Cobranca::class);
    }

    public function rotuloStatus(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }

    /** Publicada e ainda dentro do prazo de pagamento: aparece na loja. */
    public function naLoja(): bool
    {
        return in_array($this->status, self::NA_LOJA, true) && now()->lt($this->data_y);
    }

    /** Dá para reservar agora (RN-22/RN-26): publicada, já abriu e antes da Data X. */
    public function reservasAbertas(): bool
    {
        return $this->status === 'aberta' && now()->gte($this->reservas_abrem_em) && now()->lt($this->data_x);
    }

    /** Reserva feita pelo admin (RN-31): campanha publicada, até a Data Y. */
    public function aceitaReservaManual(): bool
    {
        return in_array($this->status, self::NA_LOJA, true) && now()->lt($this->data_y);
    }

    public function reservasAindaNaoAbriram(): bool
    {
        return now()->lt($this->reservas_abrem_em);
    }

    /** Depois da Data X os preços dos produtos da campanha ficam travados (RF-CMP-02). */
    public function precosTravados(): bool
    {
        return now()->gte($this->data_x);
    }

    /** Datas de abertura e Data X só mudam antes da Data X; depois, a Data Y só por prorrogação (M9b). */
    public function datasEditaveis(): bool
    {
        return ! $this->precosTravados() && in_array($this->status, ['rascunho', 'aberta'], true);
    }

    /** Depois da Data X, a Data Y só muda por prorrogação, enquanto a campanha está em cobrança ou encerrada. */
    public function prorrogavel(): bool
    {
        return $this->precosTravados() && in_array($this->status, ['em_cobranca', 'encerrada'], true);
    }

    public function temReservas(): bool
    {
        return $this->pedidos()->exists();
    }

    /** @param Builder<Campanha> $consulta */
    public function scopeNaLoja(Builder $consulta): Builder
    {
        return $consulta->whereIn('status', self::NA_LOJA)->where('data_y', '>', now());
    }
}
