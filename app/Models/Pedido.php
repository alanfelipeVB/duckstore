<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pedido de estoque ou encomenda. Status mudam só por App\Modulos\Pedidos\StatusDoPedido,
 * que grava o histórico.
 *
 * @property int $id
 * @property string $codigo
 * @property string $tipo
 * @property string $status
 * @property int $subtotal_centavos
 * @property int $desconto_cupom_centavos
 * @property int $total_centavos
 * @property bool $teste
 * @property bool $precisa_atencao
 */
class Pedido extends Model
{
    public const STATUS = [
        'reservado' => 'Reservado',
        'aguardando_pagamento' => 'Aguardando pagamento',
        'pago' => 'Pago (pronto para retirada)',
        'em_producao' => 'Em produção',
        'pronto_retirada' => 'Pronto para retirada',
        'retirado' => 'Retirado',
        'expirado' => 'Expirado',
        'nao_pago' => 'Não pago',
        'cancelado' => 'Cancelado',
        'estornado' => 'Estornado',
    ];

    /** Status em que o cupom foi consumido (RN-47). */
    public const PAGOS = ['pago', 'em_producao', 'pronto_retirada', 'retirado'];

    /** Reserva de encomenda que ainda vale e entra no valor da cobrança. */
    public const RESERVAS_VALENDO = ['reservado', 'aguardando_pagamento'];

    /** Reserva de encomenda que o admin pode cancelar (antes do pagamento). */
    public const CANCELAVEIS_ENCOMENDA = ['reservado', 'aguardando_pagamento', 'nao_pago'];

    protected $fillable = [
        'tipo', 'canal', 'cliente_id', 'cobranca_id', 'campanha_id',
        'cliente_nome', 'cliente_email', 'cliente_whatsapp', 'cliente_curso', 'cliente_periodo',
        'status', 'subtotal_centavos', 'cupom_id', 'desconto_cupom_centavos', 'desconto_manual_centavos',
        'justificativa_desconto', 'total_centavos', 'aceite_termos_em', 'aceite_sem_reembolso_em', 'teste',
    ];

    protected function casts(): array
    {
        return [
            'subtotal_centavos' => 'integer',
            'desconto_cupom_centavos' => 'integer',
            'desconto_manual_centavos' => 'integer',
            'total_centavos' => 'integer',
            'aceite_termos_em' => 'datetime',
            'aceite_sem_reembolso_em' => 'datetime',
            'pago_em' => 'datetime',
            'retirado_em' => 'datetime',
            'cancelado_em' => 'datetime',
            'precisa_atencao' => 'boolean',
            'teste' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Código público sequencial: DS-000123.
        static::created(function (Pedido $pedido) {
            $pedido->forceFill(['codigo' => 'DS-'.str_pad((string) $pedido->id, 6, '0', STR_PAD_LEFT)])->saveQuietly();
        });
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /** Admin que entregou as peças. */
    /** Admin que registrou a venda/reserva manual. */
    public function criadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'criado_por');
    }

    public function entreguePor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'retirado_por');
    }

    public function cobranca(): BelongsTo
    {
        return $this->belongsTo(Cobranca::class);
    }

    public function cupom(): BelongsTo
    {
        return $this->belongsTo(Cupom::class);
    }

    public function itens(): HasMany
    {
        return $this->hasMany(ItemPedido::class)->orderBy('id');
    }

    /** Itens de primeiro nível (produtos e kits); as peças dos kits ficam em ItemPedido::pecas. */
    public function itensPrincipais(): HasMany
    {
        return $this->itens()->whereNull('item_kit_pai_id');
    }

    public function historico(): HasMany
    {
        return $this->hasMany(HistoricoStatus::class)->orderBy('id');
    }

    public function campanha(): BelongsTo
    {
        return $this->belongsTo(Campanha::class);
    }

    public function rotuloStatus(): string
    {
        // Encomenda paga ainda vai para produção: não está pronta para retirada.
        if ($this->status === 'pago' && $this->tipo === 'encomenda') {
            return 'Pago';
        }

        return self::STATUS[$this->status] ?? $this->status;
    }

    /** Pedidos de estoque cujas peças ainda estão reservadas (RN-14). */
    public function scopeReservando(Builder $consulta): Builder
    {
        return $consulta->where('pedidos.status', 'aguardando_pagamento')
            ->whereHas('cobranca', fn ($c) => $c->where('expira_em', '>', now()));
    }
}
