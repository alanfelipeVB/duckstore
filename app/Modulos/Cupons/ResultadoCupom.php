<?php

namespace App\Modulos\Cupons;

use App\Models\Cupom;

/** Resposta da avaliação de um cupom: válido ou não, com motivo e desconto em centavos. */
final readonly class ResultadoCupom
{
    public function __construct(
        public ?Cupom $cupom,
        public bool $valido,
        public int $desconto = 0,
        public ?string $motivo = null,
        /** Cupom com regra de e-mail ainda não conferida (no carrinho, sem e-mail). */
        public bool $dependeDoEmail = false,
    ) {}

    public static function recusado(?Cupom $cupom, string $motivo): self
    {
        return new self($cupom, false, 0, $motivo);
    }
}
