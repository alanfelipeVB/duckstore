<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Aviso recebido de um provedor de pagamento (RNF-08).
 *
 * @property int $id
 * @property string $origem
 * @property string $evento_id
 * @property ?string $tipo
 * @property ?string $recurso_id
 * @property array $payload
 * @property ?Carbon $processado_em
 * @property ?string $resultado
 * @property ?string $erro
 */
class EventoWebhook extends Model
{
    protected $table = 'eventos_webhook';

    protected $fillable = ['origem', 'evento_id', 'tipo', 'recurso_id', 'payload', 'processado_em', 'resultado', 'erro'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'processado_em' => 'datetime',
        ];
    }
}
