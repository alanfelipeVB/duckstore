<?php

namespace App\Models\Concerns;

use App\Models\Auditoria;
use Illuminate\Database\Eloquent\Model;

/**
 * Registra automaticamente na auditoria todo cadastro, alteração e exclusão do modelo,
 * com os valores de antes e depois.
 *
 * O modelo pode sobrescrever auditoriaCamposOcultos() para não gravar valores sensíveis
 * (o campo aparece como alterado, mas o conteúdo fica "[oculto]").
 */
trait Auditavel
{
    public static function bootAuditavel(): void
    {
        static::created(function (Model $modelo) {
            Auditoria::registrar('criado', $modelo, depois: $modelo->dadosParaAuditoria($modelo->getAttributes()));
        });

        static::updated(function (Model $modelo) {
            $alterados = array_diff_key($modelo->getChanges(), array_flip($modelo->auditoriaCamposIgnorados()));

            if ($alterados === []) {
                return;
            }

            $antes = array_intersect_key($modelo->getRawOriginal(), $alterados);

            Auditoria::registrar(
                'alterado',
                $modelo,
                antes: $modelo->dadosParaAuditoria($antes),
                depois: $modelo->dadosParaAuditoria($alterados),
            );
        });

        static::deleted(function (Model $modelo) {
            Auditoria::registrar('excluido', $modelo, antes: $modelo->dadosParaAuditoria($modelo->getRawOriginal()));
        });
    }

    /** Campos que não interessam à auditoria. */
    public function auditoriaCamposIgnorados(): array
    {
        return ['created_at', 'updated_at'];
    }

    /** Campos cujo valor não deve ser gravado (ex.: CPF). */
    public function auditoriaCamposOcultos(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    protected function dadosParaAuditoria(array $dados): array
    {
        $dados = array_diff_key($dados, array_flip($this->auditoriaCamposIgnorados()));

        foreach ($this->auditoriaCamposOcultos() as $campo) {
            if (array_key_exists($campo, $dados)) {
                $dados[$campo] = $dados[$campo] === null ? null : '[oculto]';
            }
        }

        return $dados;
    }
}
