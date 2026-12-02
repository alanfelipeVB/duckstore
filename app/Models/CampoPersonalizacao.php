<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Campo que o cliente preenche num produto de encomenda (ex.: "Nome bordado").
 *
 * @property int $produto_id
 * @property string $rotulo
 * @property string $tipo texto|numero
 * @property int|null $max_caracteres
 * @property int|null $minimo
 * @property int|null $maximo
 * @property bool $obrigatorio
 * @property string|null $ajuda
 * @property int $ordem
 */
class CampoPersonalizacao extends Model
{
    use Auditavel;

    protected $table = 'campos_personalizacao';

    public const TIPOS = ['texto' => 'Texto', 'numero' => 'Número'];

    protected $fillable = ['rotulo', 'tipo', 'max_caracteres', 'minimo', 'maximo', 'obrigatorio', 'ajuda', 'ordem'];

    protected function casts(): array
    {
        return ['obrigatorio' => 'boolean', 'max_caracteres' => 'integer', 'minimo' => 'integer', 'maximo' => 'integer'];
    }

    public function auditoriaCamposIgnorados(): array
    {
        return ['created_at', 'updated_at', 'ordem'];
    }

    public function produto(): BelongsTo
    {
        return $this->belongsTo(Produto::class)->withTrashed();
    }
}
