<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\Ordenavel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Foto de produto (WebP), opcionalmente ligada a uma cor.
 *
 * @property int $produto_id
 * @property string|null $cor
 * @property string $caminho
 * @property string $caminho_miniatura
 * @property int $ordem
 */
class ImagemProduto extends Model
{
    use Auditavel, Ordenavel;

    protected $table = 'imagens_produto';

    protected $fillable = ['produto_id', 'cor', 'caminho', 'caminho_miniatura'];

    public function auditoriaCamposIgnorados(): array
    {
        return ['created_at', 'updated_at', 'ordem'];
    }

    protected function grupoDaOrdem(Builder $consulta): Builder
    {
        return $consulta->where('produto_id', $this->produto_id);
    }

    public function produto(): BelongsTo
    {
        return $this->belongsTo(Produto::class)->withTrashed();
    }
}
