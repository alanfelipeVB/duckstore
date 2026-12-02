<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabela de medidas reutilizável (ex.: "Camiseta tradicional"), em centímetros.
 *
 * @property string $nome
 * @property list<string> $colunas
 * @property list<array{tamanho: string, valores: list<string>}> $linhas
 * @property string|null $observacao
 */
class TabelaMedidas extends Model
{
    use Auditavel;

    protected $table = 'tabelas_medidas';

    protected $fillable = ['nome', 'colunas', 'linhas', 'observacao'];

    protected function casts(): array
    {
        return ['colunas' => 'array', 'linhas' => 'array'];
    }

    public function produtos(): HasMany
    {
        return $this->hasMany(Produto::class, 'tabela_medidas_id');
    }
}
