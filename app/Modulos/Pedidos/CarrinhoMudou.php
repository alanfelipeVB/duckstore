<?php

namespace App\Modulos\Pedidos;

use RuntimeException;

/** O carrinho não pode ser fechado como está; leva o resumo atualizado para a tela mostrar o motivo. */
class CarrinhoMudou extends RuntimeException
{
    /** @param array<string, mixed> $resumo */
    public function __construct(public readonly array $resumo, string $mensagem)
    {
        parent::__construct($mensagem);
    }
}
