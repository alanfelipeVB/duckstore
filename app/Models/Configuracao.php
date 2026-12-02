<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;

/**
 * Configuração chave/valor. Use App\Modulos\Conteudo\Configuracoes para ler e gravar
 * (com cache e valores padrão).
 *
 * @property string $chave
 * @property mixed $valor
 * @property bool $criptografado
 */
class Configuracao extends Model
{
    use Auditavel;

    protected $table = 'configuracoes';

    protected $fillable = ['chave', 'valor', 'criptografado'];

    protected function casts(): array
    {
        return [
            'valor' => 'json',
            'criptografado' => 'boolean',
        ];
    }

    public function auditoriaCamposOcultos(): array
    {
        return $this->criptografado ? ['valor'] : [];
    }
}
