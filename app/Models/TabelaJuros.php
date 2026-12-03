<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

/**
 * Percentual total de juros por número de parcelas (RN-52/54). Sem linha = parcela não oferecida.
 *
 * @property int $parcelas
 * @property int $percentual_centesimos
 */
class TabelaJuros extends Model
{
    use Auditavel;

    protected $table = 'tabela_juros';

    protected $fillable = ['parcelas', 'percentual_centesimos'];

    protected function casts(): array
    {
        return ['parcelas' => 'integer', 'percentual_centesimos' => 'integer'];
    }
}
