<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\Ordenavel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Integrante de uma diretoria. A ordem vale dentro da diretoria.
 *
 * @property int $diretoria_id
 * @property string $nome
 * @property string $cargo
 * @property string|null $descricao
 * @property string|null $foto
 * @property string|null $instagram
 * @property int $ordem
 * @property bool $ativo
 */
class Integrante extends Model
{
    use Auditavel, Ordenavel;

    protected $fillable = ['diretoria_id', 'nome', 'cargo', 'descricao', 'foto', 'instagram', 'ativo'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function auditoriaCamposIgnorados(): array
    {
        return ['created_at', 'updated_at', 'ordem'];
    }

    protected function grupoDaOrdem(Builder $consulta): Builder
    {
        return $consulta->where('diretoria_id', $this->diretoria_id);
    }

    public function diretoria(): BelongsTo
    {
        return $this->belongsTo(Diretoria::class);
    }

    public function linkInstagram(): ?string
    {
        return $this->instagram ? 'https://instagram.com/'.$this->instagram : null;
    }
}
