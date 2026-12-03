<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Item com fotografia de nome e preço. Kit: uma linha do kit e, abaixo dela,
 * uma linha por peça (item_kit_pai_id) com a variação escolhida e preço zero.
 *
 * @property int $quantidade
 * @property int $preco_unitario_centavos
 * @property int $total_centavos
 * @property ?int $variacao_id
 */
class ItemPedido extends Model
{
    protected $table = 'itens_pedido';

    protected $fillable = [
        'produto_id', 'variacao_id', 'item_kit_pai_id', 'nome_produto', 'descricao_variacao',
        'quantidade', 'preco_unitario_centavos', 'acrescimo_personalizacao_centavos', 'personalizacao', 'total_centavos',
    ];

    protected function casts(): array
    {
        return [
            'quantidade' => 'integer',
            'preco_unitario_centavos' => 'integer',
            'acrescimo_personalizacao_centavos' => 'integer',
            'total_centavos' => 'integer',
            'personalizacao' => 'array',
        ];
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    public function variacao(): BelongsTo
    {
        return $this->belongsTo(Variacao::class);
    }

    public function pecas(): HasMany
    {
        return $this->hasMany(self::class, 'item_kit_pai_id')->orderBy('id');
    }
}
