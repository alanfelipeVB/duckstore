<?php

namespace App\Modulos\Pagamentos;

/**
 * O que chega do navegador para pagar com cartão. O número do cartão nunca chega aqui:
 * o script do Mercado Pago o transforma em um token de uso único.
 */
final readonly class DadosCartao
{
    public function __construct(
        public int $parcelas,
        public ?string $token = null,
        public ?string $metodoId = null,
        public ?string $emissorId = null,
        public ?string $documento = null,
        /** Só no simulador: resultado escolhido na tela (aprovado ou recusado). */
        public ?string $resultadoSimulado = null,
    ) {}
}
