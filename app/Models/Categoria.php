<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\Ordenavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $nome
 * @property string $slug
 * @property int $ordem
 * @property bool $ativo
 */
class Categoria extends Model
{
    use Auditavel, Ordenavel;

    protected $fillable = ['nome', 'slug', 'ativo'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function auditoriaCamposIgnorados(): array
    {
        return ['created_at', 'updated_at', 'ordem'];
    }

    public function produtos(): HasMany
    {
        return $this->hasMany(Produto::class);
    }
}
