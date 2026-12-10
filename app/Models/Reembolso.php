<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Dinheiro a devolver ao cliente (RN-36/RN-38): estorno automático pelo provedor ou devolução manual
 * registrada pelo admin ("Reembolso pendente").
 *
 * @property int $id
 * @property string $tipo
 * @property string $contexto
 * @property string $status
 * @property int $valor_centavos
 * @property ?Carbon $concluido_em
 */
class Reembolso extends Model
{
    public const STATUS = ['pendente' => 'Pendente', 'concluido' => 'Concluído', 'falhou' => 'Falhou'];

    public const TIPOS = ['automatico' => 'Estorno pelo Mercado Pago', 'manual' => 'Devolução pela atlética'];

    public const CONTEXTOS = ['estorno' => 'Estorno pelo painel', 'campanha_cancelada' => 'Campanha cancelada'];

    protected $fillable = ['pagamento_id', 'cobranca_id', 'tipo', 'contexto', 'valor_centavos', 'status', 'motivo'];

    protected function casts(): array
    {
        return ['valor_centavos' => 'integer', 'tentativas' => 'integer', 'concluido_em' => 'datetime'];
    }

    public function pagamento(): BelongsTo
    {
        return $this->belongsTo(Pagamento::class);
    }

    public function cobranca(): BelongsTo
    {
        return $this->belongsTo(Cobranca::class);
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'registrado_por');
    }

    /** Pendentes e com falha: o que o admin ainda precisa resolver (contador do menu). */
    public function scopeEmAberto(Builder $consulta): Builder
    {
        return $consulta->whereIn('status', ['pendente', 'falhou']);
    }

    public function rotuloStatus(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }
}
