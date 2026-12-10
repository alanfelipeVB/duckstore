<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Tentativa de pagamento de uma cobrança (cada PIX gerado ou cartão enviado é uma linha).
 *
 * @property int $id
 * @property string $origem
 * @property string $metodo
 * @property string $status
 * @property int $parcelas
 * @property int $valor_base_centavos
 * @property int $juros_centavos
 * @property int $valor_bruto_centavos
 * @property ?string $mp_pagamento_id
 * @property ?Carbon $pix_expira_em
 */
class Pagamento extends Model
{
    public const STATUS = [
        'pendente' => 'Pendente',
        'aprovado' => 'Aprovado',
        'recusado' => 'Recusado',
        'cancelado' => 'Cancelado',
        'estornado' => 'Estornado',
        'contestado' => 'Contestado',
    ];

    public const METODOS = [
        'pix' => 'PIX',
        'cartao' => 'Cartão de crédito',
        'dinheiro' => 'Dinheiro',
        'maquininha' => 'Maquininha',
        'outro' => 'Outro',
    ];

    /** Formas aceitas em venda e pagamento manuais (RN-58). */
    public const METODOS_MANUAIS = ['pix', 'dinheiro', 'maquininha', 'outro'];

    /** Comprovantes ficam no disco privado (storage/app/private): só admins abrem, pelo painel. */
    public const DISCO_COMPROVANTES = 'local';

    protected $fillable = [
        'cobranca_id', 'origem', 'metodo', 'mp_pagamento_id', 'status', 'motivo_recusa', 'parcelas',
        'valor_base_centavos', 'juros_centavos', 'valor_bruto_centavos', 'taxa_mp_centavos', 'valor_liquido_centavos',
        'pix_qr_base64', 'pix_copia_cola', 'pix_expira_em', 'pago_em', 'resposta_mp',
    ];

    protected $hidden = ['resposta_mp'];

    protected function casts(): array
    {
        return [
            'parcelas' => 'integer',
            'valor_base_centavos' => 'integer',
            'juros_centavos' => 'integer',
            'valor_bruto_centavos' => 'integer',
            'taxa_mp_centavos' => 'integer',
            'valor_liquido_centavos' => 'integer',
            'pix_expira_em' => 'datetime',
            'pago_em' => 'datetime',
            'resposta_mp' => 'array',
        ];
    }

    public function cobranca(): BelongsTo
    {
        return $this->belongsTo(Cobranca::class);
    }

    public function reembolsos(): HasMany
    {
        return $this->hasMany(Reembolso::class);
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'registrado_por');
    }

    public function ehManual(): bool
    {
        return $this->origem === 'manual';
    }

    public function rotuloMetodo(): string
    {
        return self::METODOS[$this->metodo] ?? $this->metodo;
    }
}
