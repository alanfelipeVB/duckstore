<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * O que o cliente paga de uma vez, acessado pelo link com token (página de pagamento).
 *
 * @property int $id
 * @property string $token
 * @property string $tipo
 * @property int $valor_centavos
 * @property string $status
 * @property ?Carbon $expira_em
 * @property bool $teste
 */
class Cobranca extends Model
{
    public const STATUS = [
        'pendente' => 'Pendente',
        'paga' => 'Paga',
        'expirada' => 'Expirada',
        'nao_paga' => 'Não paga',
        'cancelada' => 'Cancelada',
        'estornada' => 'Estornada',
    ];

    /** Pedido de estoque: as peças ficam reservadas por este tempo (RN-13). */
    public const MINUTOS_RESERVA = 30;

    protected $fillable = ['tipo', 'cliente_id', 'campanha_id', 'valor_centavos', 'status', 'expira_em', 'teste'];

    protected function casts(): array
    {
        return [
            'valor_centavos' => 'integer',
            'expira_em' => 'datetime',
            'paga_em' => 'datetime',
            'teste' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Cobranca $cobranca) {
            $cobranca->token ??= Str::random(48);
        });
    }

    public function getRouteKeyName(): string
    {
        return 'token';
    }

    public function campanha(): BelongsTo
    {
        return $this->belongsTo(Campanha::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }

    public function pagamentos(): HasMany
    {
        return $this->hasMany(Pagamento::class);
    }

    /**
     * Ainda dá para pagar: pendente e dentro do prazo.
     * Encomenda: só entre a Data X (reservas fechadas) e a Data Y da campanha (RN-26/RN-27), com valor a pagar.
     */
    public function aberta(): bool
    {
        if ($this->status !== 'pendente') {
            return false;
        }

        if ($this->tipo === 'encomenda') {
            $campanha = $this->campanha;

            return $campanha !== null
                && $campanha->status === 'em_cobranca'
                && now()->lt($campanha->data_y)
                && $this->valor_centavos > 0;
        }

        return $this->expira_em === null || $this->expira_em->isFuture();
    }

    /** Até quando dá para pagar: o prazo do pedido (estoque) ou a Data Y da campanha (encomenda). */
    public function prazo(): ?Carbon
    {
        return $this->tipo === 'encomenda' ? $this->campanha?->data_y : $this->expira_em;
    }
}
