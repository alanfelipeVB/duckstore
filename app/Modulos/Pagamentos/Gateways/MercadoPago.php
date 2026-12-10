<?php

namespace App\Modulos\Pagamentos\Gateways;

use App\Models\Cobranca;
use App\Models\Pagamento;
use App\Modulos\Pagamentos\DadosCartao;
use App\Modulos\Pagamentos\FalhaNoGateway;
use App\Modulos\Pagamentos\GatewayPagamento;
use App\Modulos\Pagamentos\RespostaGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Checkout Transparente do Mercado Pago pela API REST (/v1/payments), sem SDK.
 * Cada tentativa usa uma chave de idempotência própria: repetir a chamada não cobra duas vezes.
 */
class MercadoPago implements GatewayPagamento
{
    public const API = 'https://api.mercadopago.com';

    /** status do Mercado Pago → status da DuckStore */
    private const STATUS = [
        'approved' => 'aprovado',
        'authorized' => 'pendente',
        'pending' => 'pendente',
        'in_process' => 'pendente',
        'rejected' => 'recusado',
        'cancelled' => 'cancelado',
        'refunded' => 'estornado',
        'charged_back' => 'estornado', // contestação encerrada contra a atlética: o dinheiro voltou ao cliente
        'in_mediation' => 'contestado',
    ];

    /** Explicação para o admin quando o dinheiro volta ou é contestado (RN-38). */
    private const AVISOS = [
        'refunded' => 'Pagamento estornado no Mercado Pago.',
        'charged_back' => 'Contestação do cartão encerrada a favor do cliente (chargeback).',
        'in_mediation' => 'O cliente abriu uma contestação (em mediação no Mercado Pago).',
    ];

    /** Motivos de recusa do cartão em linguagem do cliente. */
    private const RECUSAS = [
        'cc_rejected_insufficient_amount' => 'Saldo ou limite insuficiente.',
        'cc_rejected_bad_filled_security_code' => 'Código de segurança inválido.',
        'cc_rejected_bad_filled_date' => 'Data de validade inválida.',
        'cc_rejected_bad_filled_card_number' => 'Número do cartão inválido.',
        'cc_rejected_bad_filled_other' => 'Confira os dados do cartão.',
        'cc_rejected_call_for_authorize' => 'Autorize o pagamento com o banco do cartão e tente de novo.',
        'cc_rejected_card_disabled' => 'Cartão desativado. Fale com o banco ou use outro cartão.',
        'cc_rejected_duplicated_payment' => 'Pagamento duplicado. Confira se já não foi aprovado.',
        'cc_rejected_high_risk' => 'Pagamento recusado por segurança. Tente outro cartão ou PIX.',
        'cc_rejected_max_attempts' => 'Muitas tentativas com este cartão. Tente outro cartão ou PIX.',
    ];

    public function __construct(private readonly string $accessToken) {}

    public function origem(): string
    {
        return 'mercado_pago';
    }

    public function criarPix(Pagamento $pagamento, Cobranca $cobranca): RespostaGateway
    {
        return $this->criar("duckstore-pix-{$pagamento->id}", [
            ...$this->comum($pagamento, $cobranca),
            'payment_method_id' => 'pix',
            'date_of_expiration' => $pagamento->pix_expira_em->format('Y-m-d\TH:i:s.vP'),
        ]);
    }

    public function pagarCartao(Pagamento $pagamento, Cobranca $cobranca, DadosCartao $cartao): RespostaGateway
    {
        $dados = $this->comum($pagamento, $cobranca);
        $dados['payer']['identification'] = ['type' => 'CPF', 'number' => $cartao->documento];

        return $this->criar("duckstore-cartao-{$pagamento->id}", [
            ...$dados,
            'token' => $cartao->token,
            'installments' => $cartao->parcelas,
            'payment_method_id' => $cartao->metodoId,
            'issuer_id' => $cartao->emissorId,
            'statement_descriptor' => 'DUCKSTORE',
        ]);
    }

    public function consultar(string $id): RespostaGateway
    {
        return $this->traduzir($this->enviar(fn () => $this->http()->get('/v1/payments/'.rawurlencode($id))));
    }

    /** POST /v1/payments/{id}/refunds sem valor = estorno total. */
    public function estornar(string $id, string $idempotencia): RespostaGateway
    {
        $dados = $this->enviar(fn () => $this->http()->withHeaders(['X-Idempotency-Key' => $idempotencia])
            ->post('/v1/payments/'.rawurlencode($id).'/refunds', (object) []));

        return new RespostaGateway(
            id: isset($dados['id']) ? (string) $dados['id'] : null,
            status: ($dados['status'] ?? '') === 'approved' ? 'estornado' : 'pendente',
            bruto: $dados,
        );
    }

    private function comum(Pagamento $pagamento, Cobranca $cobranca): array
    {
        $cobranca->loadMissing(['cliente', 'pedidos']);

        return [
            'transaction_amount' => $pagamento->valor_bruto_centavos / 100,
            'description' => 'DuckStore - '.$cobranca->pedidos->pluck('codigo')->implode(', '),
            'external_reference' => (string) $cobranca->id,
            'payer' => [
                'email' => $cobranca->cliente->email,
                'first_name' => str($cobranca->cliente->nome)->before(' ')->limit(40, '')->toString(),
            ],
        ];
    }

    private function criar(string $idempotencia, array $corpo): RespostaGateway
    {
        $corpo = array_filter($corpo, fn ($v) => $v !== null);

        return $this->traduzir($this->enviar(
            fn () => $this->http()->withHeaders(['X-Idempotency-Key' => $idempotencia])->post('/v1/payments', $corpo),
        ));
    }

    /** @param callable(): Response $requisicao */
    private function enviar(callable $requisicao): array
    {
        try {
            $resposta = $requisicao();
        } catch (ConnectionException) {
            throw FalhaNoGateway::semConexao();
        }

        if ($resposta->failed()) {
            // A resposta de erro não tem dados do cartão; ajuda a entender a recusa.
            Log::warning('Mercado Pago recusou a requisição', ['status' => $resposta->status(), 'corpo' => $resposta->json()]);

            throw new FalhaNoGateway($resposta->status() >= 500
                ? FalhaNoGateway::semConexao()->getMessage()
                : 'O Mercado Pago não aceitou os dados do pagamento. Confira e tente de novo.');
        }

        return $resposta->json() ?? [];
    }

    private function traduzir(array $dados): RespostaGateway
    {
        $status = self::STATUS[$dados['status'] ?? ''] ?? 'pendente';
        $transacao = $dados['point_of_interaction']['transaction_data'] ?? [];
        $taxa = collect($dados['fee_details'] ?? [])->sum('amount');
        $liquido = $dados['transaction_details']['net_received_amount'] ?? null;

        return new RespostaGateway(
            id: isset($dados['id']) ? (string) $dados['id'] : null,
            status: $status,
            motivo: $status === 'recusado'
                ? (self::RECUSAS[$dados['status_detail'] ?? ''] ?? 'O pagamento foi recusado. Tente outro cartão ou PIX.')
                : (self::AVISOS[$dados['status'] ?? ''] ?? null),
            pixCopiaCola: $transacao['qr_code'] ?? null,
            pixQrBase64: $transacao['qr_code_base64'] ?? null,
            taxaCentavos: $status === 'aprovado' ? (int) round($taxa * 100) : null,
            liquidoCentavos: $status === 'aprovado' && $liquido !== null ? (int) round($liquido * 100) : null,
            bruto: $dados,
        );
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(self::API)
            ->withToken($this->accessToken)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(10)
            ->timeout(25);
    }
}
