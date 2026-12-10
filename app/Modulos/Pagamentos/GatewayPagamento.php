<?php

namespace App\Modulos\Pagamentos;

use App\Models\Cobranca;
use App\Models\Pagamento;

/**
 * Único ponto de contato com o provedor de pagamento (doc 6.3).
 * Implementações: Gateways\MercadoPago (API REST) e Gateways\Simulador (local e testes).
 */
interface GatewayPagamento
{
    /** Valor gravado em pagamentos.origem. */
    public function origem(): string;

    /** @throws FalhaNoGateway */
    public function criarPix(Pagamento $pagamento, Cobranca $cobranca): RespostaGateway;

    /** @throws FalhaNoGateway */
    public function pagarCartao(Pagamento $pagamento, Cobranca $cobranca, DadosCartao $cartao): RespostaGateway;

    /** @throws FalhaNoGateway */
    public function consultar(string $id): RespostaGateway;

    /**
     * Devolve o valor total de um pagamento aprovado (M12b). Devolve o id do reembolso no provedor e o
     * status "estornado" (aprovado) ou "pendente" (em processamento).
     *
     * @param  string  $idempotencia  a mesma chave em novas tentativas não estorna duas vezes
     *
     * @throws FalhaNoGateway
     */
    public function estornar(string $id, string $idempotencia): RespostaGateway;
}
