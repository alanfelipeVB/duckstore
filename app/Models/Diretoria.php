<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\Ordenavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Diretoria da atlética (agrupa os integrantes na página Equipe).
 *
 * @property string $nome
 * @property int $ordem
 */
class Diretoria extends Model
{
    use Auditavel, Ordenavel;

    protected $fillable = ['nome'];

    public function auditoriaCamposIgnorados(): array
    {
        return ['created_at', 'updated_at', 'ordem'];
    }

    public function integrantes(): HasMany
    {
        return $this->hasMany(Integrante::class)->ordenados();
    }
}
