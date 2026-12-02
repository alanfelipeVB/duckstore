<?php

namespace App\Exceptions;

use LogicException;

/**
 * Lançada quando o código tenta alterar ou apagar um registro que, por regra, é permanente.
 * Correções devem ser feitas com um novo registro (estorno, ajuste, cancelamento).
 */
class RegistroImutavelException extends LogicException
{
    public static function para(string $descricao): self
    {
        return new self("{$descricao} não pode ser alterado nem apagado. Faça a correção com um novo registro.");
    }
}
