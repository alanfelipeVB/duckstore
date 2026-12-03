<?php

use App\Models\Cliente;
use App\Models\Cobranca;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Modulos\Conteudo\Configuracoes;
use App\Modulos\Pagamentos\DadosCartao;
use App\Modulos\Pagamentos\FalhaNoGateway;
use App\Modulos\Pagamentos\Gateways\MercadoPago;
use App\Modulos\Pagamentos\Pagamentos;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function cobrancaMp(): array
{
    $cliente = Cliente::create(['email' => 'ana@x.com', 'nome' => 'Ana Souza']);
    $cobranca = Cobranca::create(['tipo' => 'estoque', 'cliente_id' => $cliente->id, 'valor_centavos' => 5990, 'status' => 'pendente', 'expira_em' => now()->addMinutes(30)]);
    Pedido::create([
        'tipo' => 'estoque', 'cliente_id' => $cliente->id, 'cobranca_id' => $cobranca->id, 'cliente_nome' => 'Ana Souza', 'cliente_email' => 'ana@x.com',
        'status' => 'aguardando_pagamento', 'subtotal_centavos' => 5990, 'total_centavos' => 5990,
    ]);
    $pagamento = $cobranca->pagamentos()->create([
        'origem' => 'mercado_pago', 'metodo' => 'pix', 'valor_base_centavos' => 5990, 'valor_bruto_centavos' => 5990, 'pix_expira_em' => $cobranca->expira_em,
    ]);

    return [$cobranca, $pagamento];
}

it('cria o PIX com valor, prazo, idempotência e lê o QR Code', function () {
    Http::fake(['api.mercadopago.com/v1/payments' => Http::response([
        'id' => 123456, 'status' => 'pending',
        'point_of_interaction' => ['transaction_data' => ['qr_code' => '000201PIXREAL', 'qr_code_base64' => 'iVBORw0K']],
    ], 201)]);
    [$cobranca, $pagamento] = cobrancaMp();

    $resposta = (new MercadoPago('TEST-token'))->criarPix($pagamento, $cobranca);

    expect($resposta)->id->toBe('123456')->status->toBe('pendente')->pixCopiaCola->toBe('000201PIXREAL')->pixQrBase64->toBe('iVBORw0K');
    Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer TEST-token')
        && $r->hasHeader('X-Idempotency-Key', "duckstore-pix-{$pagamento->id}")
        && $r['transaction_amount'] === 59.9
        && $r['payment_method_id'] === 'pix'
        && $r['payer']['email'] === 'ana@x.com'
        && $r['external_reference'] === (string) $cobranca->id
        && str_contains($r['description'], 'DS-'));
});

it('traduz a recusa do cartão para o cliente e envia parcelas e CPF', function () {
    Http::fake(['api.mercadopago.com/v1/payments' => Http::response(['id' => 99, 'status' => 'rejected', 'status_detail' => 'cc_rejected_insufficient_amount'], 201)]);
    [$cobranca, $pagamento] = cobrancaMp();

    $resposta = (new MercadoPago('TEST-token'))->pagarCartao($pagamento, $cobranca, new DadosCartao(3, 'tok_1', 'visa', '25', '12345678909'));

    expect($resposta)->status->toBe('recusado')->motivo->toBe('Saldo ou limite insuficiente.');
    Http::assertSent(fn (Request $r) => $r['installments'] === 3 && $r['token'] === 'tok_1'
        && $r['payer']['identification'] === ['type' => 'CPF', 'number' => '12345678909']);
});

it('consulta pagamento aprovado com taxa e líquido em centavos', function () {
    Http::fake(['api.mercadopago.com/v1/payments/77' => Http::response([
        'id' => 77, 'status' => 'approved', 'fee_details' => [['amount' => 0.59]], 'transaction_details' => ['net_received_amount' => 59.31],
    ])]);

    $resposta = (new MercadoPago('TEST-token'))->consultar('77');

    expect($resposta)->status->toBe('aprovado')->taxaCentavos->toBe(59)->liquidoCentavos->toBe(5931);
});

it('erro do Mercado Pago vira mensagem amigável e o PIX fica cancelado', function () {
    Http::fake(['api.mercadopago.com/*' => Http::response(['message' => 'internal'], 500)]);
    [$cobranca] = cobrancaMp();
    Pagamento::query()->delete();
    app(Configuracoes::class)->salvar(['pagamento_ambiente' => 'teste', 'pagamento_cartao_ativo' => false]);
    app(Configuracoes::class)->salvarSegredo('mp_teste_access_token', 'TEST-123');

    expect(fn () => app(Pagamentos::class)->gerarPix($cobranca))
        ->toThrow(FalhaNoGateway::class, 'Não conseguimos falar com o Mercado Pago agora.');
    expect(Pagamento::sole())->status->toBe('cancelado')->origem->toBe('mercado_pago');
});
