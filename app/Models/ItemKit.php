<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Peça que compõe um kit. O cliente escolhe a variação de cada peça na compra.
 *
 * @property int $kit_produto_id
 * @property int $componente_produto_id
 * @property int $quantidade
 */
class ItemKit extends Model
{
    use Auditavel;

    protected $table = 'itens_kit';

    protected $fillable = ['componente_produto_id', 'quantidade'];

    public function kit(): BelongsTo
    {
        return $this->belongsTo(Produto::class, 'kit_produto_id')->withTrashed();
    }

    public function componente(): BelongsTo
    {
        return $this->belongsTo(Produto::class, 'componente_produto_id')->withTrashed();
    }
}
