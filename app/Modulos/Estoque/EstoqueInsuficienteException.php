<?php

namespace App\Modulos\Estoque;

use App\Models\Variacao;
use RuntimeException;

/** A saída deixaria o estoque físico negativo (RN-21). */
class EstoqueInsuficienteException extends RuntimeException
{
    public static function para(Variacao $variacao, int $fisico, int $saida): self
    {
        return new self("Estoque insuficiente em {$variacao->descricao()}: há {$fisico} peça(s) e a saída é de {$saida}.");
    }
}
