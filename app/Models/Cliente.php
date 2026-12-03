<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Comprador identificado pelo e-mail (RN-02). Guarda os últimos dados informados;
 * cada pedido tem a própria fotografia dos dados.
 *
 * @property string $email
 * @property string $nome
 */
class Cliente extends Model
{
    protected $fillable = ['email', 'nome', 'whatsapp', 'curso', 'periodo', 'whatsapp_autorizado'];

    protected function casts(): array
    {
        return ['whatsapp_autorizado' => 'boolean', 'anonimizado_em' => 'datetime'];
    }

    public static function normalizarEmail(?string $email): string
    {
        return mb_strtolower(trim((string) $email));
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }
}
