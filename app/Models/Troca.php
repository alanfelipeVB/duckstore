<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Troca de tamanho de peça de pronta entrega já retirada (RN-39/RN-40). */
class Troca extends Model
{
    protected $fillable = ['pedido_id', 'item_pedido_id', 'variacao_origem_id', 'variacao_destino_id', 'quantidade', 'usuario_id', 'excecao_prazo', 'observacao'];

    protected function casts(): array
    {
        return ['quantidade' => 'integer', 'excecao_prazo' => 'boolean'];
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    public function origem(): BelongsTo
    {
        return $this->belongsTo(Variacao::class, 'variacao_origem_id');
    }

    public function destino(): BelongsTo
    {
        return $this->belongsTo(Variacao::class, 'variacao_destino_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }
}
