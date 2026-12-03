<?php

namespace App\Modulos\Pagamentos;

use RuntimeException;

/** O provedor não respondeu ou recusou a requisição. A mensagem pode ser mostrada ao cliente. */
class FalhaNoGateway extends RuntimeException
{
    public static function semConexao(): self
    {
        return new self('Não conseguimos falar com o Mercado Pago agora. Tente de novo em instantes.');
    }
}
