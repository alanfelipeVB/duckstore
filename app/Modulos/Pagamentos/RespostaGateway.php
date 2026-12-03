<?php

namespace App\Modulos\Pagamentos;

/** Situação de um pagamento no provedor, já traduzida para os status da DuckStore. */
final readonly class RespostaGateway
{
    /**
     * @param  string  $status  pendente, aprovado, recusado, cancelado, estornado ou contestado
     * @param  array<string, mixed>  $bruto  resposta original (guardada para conferência)
     */
    public function __construct(
        public ?string $id,
        public string $status,
        public ?string $motivo = null,
        public ?string $pixCopiaCola = null,
        public ?string $pixQrBase64 = null,
        public ?int $taxaCentavos = null,
        public ?int $liquidoCentavos = null,
        public array $bruto = [],
    ) {}
}
