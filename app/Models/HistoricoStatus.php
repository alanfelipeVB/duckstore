<?php

namespace App\Models;

use App\Exceptions\RegistroImutavelException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Linha permanente do histórico de status de um pedido (usuário nulo = sistema). */
class HistoricoStatus extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'historico_status';

    protected $fillable = ['pedido_id', 'de', 'para', 'usuario_id', 'observacao'];

    protected static function booted(): void
    {
        static::updating(fn () => throw RegistroImutavelException::para('O histórico do pedido'));
        static::deleting(fn () => throw RegistroImutavelException::para('O histórico do pedido'));
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }
}
