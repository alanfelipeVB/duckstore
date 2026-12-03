<?php

use App\Models\Auditoria;
use App\Models\EventoWebhook;
use App\Models\MovimentacaoEstoque;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Models\Usuario;
use App\Models\Variacao;
use App\Modulos\Conteudo\Configuracoes;
use App\Modulos\Estoque\Estoque;
use App\Modulos\Pagamentos\AssinaturaMercadoPago;
use App\Modulos\Pagamentos\Gateways\Simulador;
use App\Modulos\Pagamentos\Pagamentos;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const SEGREDO_WEBHOOK = 'segredo-de-teste';

/** Pedido de 1 camiseta P (estoque 2) criado pelo checkout. */
function pedidoParaPagar(string $email = 'ana@x.com'): Pedido
{
    $camiseta = Variacao::query()->whereHas('produto', fn ($q) => $q->where('nome', 'Camiseta'))->first()?->produto
        ?? lojaProduto('Camiseta', ['P' => 2]);
    auth()->logout();
    $url = test()->postJson(route('loja.checkout.finalizar'), [
        'itens' => [['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta, 'P'), 'quantidade' => 1]],
        'nome' => 'Ana Souza', 'email' => $email, 'whatsapp' => '38999991234', 'curso' => 'Odonto', 'periodo' => '1º', 'aceite_termos' => true,
    ])->assertOk()->json('url');

    return Pedido::latest('id')->first();
}

/** Pedido pago pelo simulador (PIX aprovado). */
function pedidoPagoNoSimulador(): array
{
    $pedido = pedidoParaPagar();
    test()->postJson(route('loja.pagamento.pix', $pedido->cobranca))->assertOk();
    test()->postJson(route('loja.pagamento.simular', $pedido->cobranca), ['resultado' => 'aprovado'])->assertOk();

    return [$pedido->fresh(), Pagamento::latest('id')->first()];
}

function avisoDoSimulador(Pagamento $pagamento, string $status): Pagamento
{
    app(Simulador::class)->definir($pagamento->mp_pagamento_id, $status);

    return app(Pagamentos::class)->sincronizar($pagamento->fresh());
}

function estoqueP(): int
{
    return Variacao::query()->where('tamanho', 'P')->sole()->estoque_fisico;
}

/** Passa a loja para o Mercado Pago de teste, com a assinatura secreta do webhook cadastrada. */
function usarMercadoPago(bool $comSegredo = true): void
{
    app(Configuracoes::class)->salvar(['pagamento_ambiente' => 'teste', 'pagamento_cartao_ativo' => false]);
    app(Configuracoes::class)->salvarSegredo('mp_teste_access_token', 'TEST-123');
    if ($comSegredo) {
        app(Configuracoes::class)->salvarSegredo('mp_webhook_segredo', SEGREDO_WEBHOOK);
    }
}

function enviarWebhook(string $pagamentoId, string $eventoId = '9001', ?string $segredo = SEGREDO_WEBHOOK, array $extra = [])
{
    $ts = (string) now()->timestamp;
    $cabecalhos = ['x-request-id' => 'req-'.$eventoId];
    if ($segredo !== null) {
        $cabecalhos['x-signature'] = "ts={$ts},v1=".AssinaturaMercadoPago::assinar($segredo, $ts, 'req-'.$eventoId, $pagamentoId);
    }

    return test()->postJson(
        route('webhooks.mercado-pago', ['data.id' => $pagamentoId, 'type' => 'payment']),
        ['id' => $eventoId, 'type' => 'payment', 'action' => 'payment.updated', 'data' => ['id' => $pagamentoId], ...$extra],
        $cabecalhos,
    );
}

/** Pedido com PIX gerado no Mercado Pago (id 555, pendente). */
function pedidoComPixNoMercadoPago(): Pedido
{
    $pedido = pedidoParaPagar();
    usarMercadoPago();
    Http::fake(['api.mercadopago.com/v1/payments' => Http::response(['id' => 555, 'status' => 'pending',
        'point_of_interaction' => ['transaction_data' => ['qr_code' => '000201PIX', 'qr_code_base64' => 'iVBOR']]], 201)]);
    test()->postJson(route('loja.pagamento.pix', $pedido->cobranca))->assertOk();

    return $pedido;
}

// ---- Webhook ----

it('confere a assinatura do Mercado Pago', function () {
    $assinatura = AssinaturaMercadoPago::assinar('s3gr3d0', '1704908010', 'req-1', 'ABC123');

    expect(AssinaturaMercadoPago::valida('s3gr3d0', "ts=1704908010,v1={$assinatura}", 'req-1', 'ABC123'))->toBeTrue()
        ->and($assinatura)->toBe(hash_hmac('sha256', 'id:abc123;request-id:req-1;ts:1704908010;', 's3gr3d0'))
        ->and(AssinaturaMercadoPago::valida('outro', "ts=1704908010,v1={$assinatura}", 'req-1', 'ABC123'))->toBeFalse()
        ->and(AssinaturaMercadoPago::valida('s3gr3d0', "ts=1704908010,v1={$assinatura}", 'req-1', 'XYZ'))->toBeFalse()
        ->and(AssinaturaMercadoPago::valida('s3gr3d0', 'lixo', 'req-1', 'ABC123'))->toBeFalse()
        ->and(AssinaturaMercadoPago::valida('s3gr3d0', null, null, null))->toBeFalse();
});

it('webhook assinado confirma o pagamento uma vez só, mesmo repetido', function () {
    $pedido = pedidoComPixNoMercadoPago();
    Http::fake(['api.mercadopago.com/v1/payments/555' => Http::response(['id' => 555, 'status' => 'approved', 'fee_details' => [['amount' => 0.5]]])]);

    enviarWebhook('555')->assertOk();
    enviarWebhook('555')->assertOk(); // mesmo evento reenviado

    expect($pedido->fresh()->status)->toBe('pago')
        ->and(Pagamento::sole())->status->toBe('aprovado')->taxa_mp_centavos->toBe(50)
        ->and(EventoWebhook::sole())->processado_em->not->toBeNull()->resultado->toBe('Pagamento pendente → aprovado.')
        ->and(MovimentacaoEstoque::where('tipo', 'venda_online')->count())->toBe(1);
    Http::assertSentCount(1); // uma consulta só (o segundo fake zera o registro do POST)
    Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === 'https://api.mercadopago.com/v1/payments/555');
});

it('recusa o webhook sem assinatura secreta cadastrada ou com assinatura errada', function () {
    $pedido = pedidoComPixNoMercadoPago();
    app(Configuracoes::class)->salvarSegredo('mp_webhook_segredo', null);

    enviarWebhook('555')->assertStatus(401);
    expect(EventoWebhook::count())->toBe(0);

    $this->actingAs(Usuario::factory()->create())->get(route('admin.pagamentos.edit'))
        ->assertSee('Nenhum aviso recebido')->assertSee('não está cadastrada no painel');
    auth()->logout();

    app(Configuracoes::class)->salvarSegredo('mp_webhook_segredo', SEGREDO_WEBHOOK);
    enviarWebhook('555', segredo: 'segredo-errado')->assertStatus(401);
    enviarWebhook('555', segredo: null)->assertStatus(401);

    expect(EventoWebhook::count())->toBe(0)->and($pedido->fresh()->status)->toBe('aguardando_pagamento');
});

it('webhook não precisa de token CSRF em produção', function () {
    pedidoComPixNoMercadoPago();
    Http::fake(['api.mercadopago.com/v1/payments/555' => Http::response(['id' => 555, 'status' => 'pending'])]);
    app()['env'] = 'production';
    try {
        enviarWebhook('555')->assertOk();
    } finally {
        app()['env'] = 'testing';
    }
});

it('ignora pagamento de fora da loja e avisos de outros tipos', function () {
    usarMercadoPago();
    Http::fake();

    enviarWebhook('999')->assertOk();
    enviarWebhook('999', '9002', extra: ['type' => 'merchant_order'])->assertOk();

    expect(EventoWebhook::pluck('resultado')->all())->toBe([
        'Ignorado: pagamento não é de um pedido da DuckStore.',
        'Ignorado: tipo de aviso não usado pela loja.',
    ]);
    Http::assertNothingSent();
});

it('erro ao consultar o Mercado Pago fica registrado e o reenvio do aviso processa', function () {
    $pedido = pedidoComPixNoMercadoPago();
    Http::fake(['api.mercadopago.com/v1/payments/555' => Http::sequence()
        ->push(['message' => 'erro'], 500)
        ->push(['id' => 555, 'status' => 'approved'])]);

    enviarWebhook('555')->assertStatus(500);
    expect(EventoWebhook::sole())->processado_em->toBeNull()->erro->toContain('Mercado Pago');

    enviarWebhook('555')->assertOk();
    expect(EventoWebhook::sole())->processado_em->not->toBeNull()->erro->toBeNull()
        ->and($pedido->fresh()->status)->toBe('pago');

    $this->actingAs(Usuario::factory()->create())->get(route('admin.pagamentos.edit'))->assertSee('Pagamento pendente → aprovado.');
});

it('traduz estorno, contestação e chargeback do Mercado Pago', function () {
    $pedido = pedidoComPixNoMercadoPago();
    Http::fake(['api.mercadopago.com/v1/payments/555' => Http::sequence()
        ->push(['id' => 555, 'status' => 'approved'])
        ->push(['id' => 555, 'status' => 'in_mediation'])
        ->push(['id' => 555, 'status' => 'charged_back'])]);

    enviarWebhook('555', '1')->assertOk();
    enviarWebhook('555', '2')->assertOk();
    expect(Pagamento::sole()->status)->toBe('contestado')
        ->and($pedido->fresh())->status->toBe('pago')->precisa_atencao->toBeTrue()
        ->and($pedido->historico()->reorder('id', 'desc')->value('observacao'))->toContain('abriu uma contestação');

    enviarWebhook('555', '3')->assertOk();
    expect(Pagamento::sole()->status)->toBe('estornado')
        ->and($pedido->fresh()->status)->toBe('estornado')
        ->and($pedido->historico()->reorder('id', 'desc')->value('observacao'))->toContain('chargeback');
});

// ---- Estorno e contestação (RN-38) ----

it('estorno de pedido pago não retirado devolve as peças, avisa o admin e não repete', function () {
    [$pedido, $pix] = pedidoPagoNoSimulador();
    expect(estoqueP())->toBe(1);

    avisoDoSimulador($pix, 'estornado');
    avisoDoSimulador($pix, 'estornado');

    expect($pedido->fresh())->status->toBe('estornado')->precisa_atencao->toBeTrue()
        ->and($pedido->cobranca->fresh()->status)->toBe('estornada')
        ->and(estoqueP())->toBe(2)
        ->and(MovimentacaoEstoque::where('tipo', 'devolucao_estorno')->sole())->quantidade->toBe(1)->usuario_id->toBeNull()
        ->and($pedido->historico()->reorder('id', 'desc')->value('observacao'))->toBe('Pagamento estornado. Peças devolvidas ao estoque.');

    $this->actingAs(Usuario::factory()->create())->get(route('admin.pedidos.index'))->assertSee('pedido(s) precisando de atenção');
    auth()->logout();
    $this->get(route('loja.pagamento', $pedido->cobranca))->assertOk()->assertSee('Pagamento estornado');
});

it('estorno de pedido já retirado não devolve peças ao estoque', function () {
    [$pedido, $pix] = pedidoPagoNoSimulador();
    $pedido->forceFill(['status' => 'retirado'])->save();

    avisoDoSimulador($pix, 'estornado');

    expect($pedido->fresh()->status)->toBe('estornado')
        ->and(estoqueP())->toBe(1)
        ->and($pedido->historico()->reorder('id', 'desc')->value('observacao'))->toContain('já retiradas');
});

it('contestação aberta só alerta; ganha mantém o pedido; perdida estorna', function () {
    [$pedido, $pix] = pedidoPagoNoSimulador();

    avisoDoSimulador($pix, 'contestado');
    expect($pedido->fresh())->status->toBe('pago')->precisa_atencao->toBeTrue()
        ->and(estoqueP())->toBe(1);

    avisoDoSimulador($pix, 'aprovado');
    expect($pedido->fresh()->status)->toBe('pago')
        ->and($pedido->cobranca->fresh()->status)->toBe('paga')
        ->and($pedido->historico()->reorder('id', 'desc')->value('observacao'))->toContain('a favor da atlética')
        ->and(MovimentacaoEstoque::where('tipo', 'venda_online')->count())->toBe(1);

    avisoDoSimulador($pix, 'contestado');
    avisoDoSimulador($pix, 'estornado');
    expect($pedido->fresh()->status)->toBe('estornado')->and(estoqueP())->toBe(2);
});

it('estorno de pedido pago sem estoque (RN-18) não devolve o que não saiu', function () {
    $pedido = pedidoParaPagar();
    $this->postJson(route('loja.pagamento.pix', $pedido->cobranca))->assertOk();
    $pix = Pagamento::sole();
    // a peça acabou por outro caminho antes da confirmação
    app(Estoque::class)->perda(Variacao::where('tamanho', 'P')->sole(), 2, 'avaria');

    avisoDoSimulador($pix, 'aprovado');
    expect($pedido->fresh())->status->toBe('pago')->precisa_atencao->toBeTrue();

    avisoDoSimulador($pix, 'estornado');
    expect($pedido->fresh()->status)->toBe('estornado')
        ->and(estoqueP())->toBe(0)
        ->and(MovimentacaoEstoque::where('tipo', 'devolucao_estorno')->count())->toBe(0);
});

it('segundo pagamento da mesma cobrança é marcado como duplicidade e o estorno dele mantém o pedido', function () {
    [$pedido, $pix] = pedidoPagoNoSimulador();
    $duplicado = $pedido->cobranca->pagamentos()->create([
        'origem' => 'simulador', 'metodo' => 'pix', 'status' => 'pendente', 'mp_pagamento_id' => 'SIM-DUPLICADO',
        'valor_base_centavos' => $pix->valor_base_centavos, 'valor_bruto_centavos' => $pix->valor_bruto_centavos,
    ]);

    avisoDoSimulador($duplicado, 'aprovado');
    expect($pedido->fresh()->precisa_atencao)->toBeTrue()
        ->and($pedido->historico()->reorder('id', 'desc')->value('observacao'))->toContain('duplicidade');

    avisoDoSimulador($duplicado, 'estornado');
    expect($pedido->fresh()->status)->toBe('pago')
        ->and($pedido->cobranca->fresh()->status)->toBe('paga')
        ->and(estoqueP())->toBe(1);
});

// ---- Conferência periódica ----

it('pagamentos:conferir confirma pendentes recentes e acompanha contestações', function () {
    $pedido = pedidoParaPagar();
    $this->postJson(route('loja.pagamento.pix', $pedido->cobranca))->assertOk();
    $pix = Pagamento::sole();
    app(Simulador::class)->definir($pix->mp_pagamento_id, 'aprovado');

    $this->artisan('pagamentos:conferir')->expectsOutputToContain('conferidos: 1; mudaram: 1; falhas: 0')->assertSuccessful();
    expect($pedido->fresh()->status)->toBe('pago');

    // aprovado não é mais conferido; contestado é
    $this->artisan('pagamentos:conferir')->expectsOutputToContain('conferidos: 0');
    avisoDoSimulador($pix, 'contestado');
    app(Simulador::class)->definir($pix->mp_pagamento_id, 'estornado');
    $this->artisan('pagamentos:conferir')->expectsOutputToContain('conferidos: 1; mudaram: 1');
    expect($pedido->fresh()->status)->toBe('estornado');
});

it('pagamentos:conferir ignora pendentes antigos e segue quando um falha', function () {
    $antigo = pedidoParaPagar();
    $this->postJson(route('loja.pagamento.pix', $antigo->cobranca))->assertOk();
    Pagamento::query()->update(['created_at' => now()->subDays(4)]);

    $comFalha = pedidoComPixNoMercadoPago(); // MP fora do ar
    Http::fake(['api.mercadopago.com/*' => Http::response([], 500)]);

    $this->artisan('pagamentos:conferir')->expectsOutputToContain('conferidos: 1; mudaram: 0; falhas: 1')->assertSuccessful();
    expect($comFalha->fresh()->status)->toBe('aguardando_pagamento');
});

// ---- Painel ----

it('admin resolve o alerta com uma nota que fica no histórico e na auditoria', function () {
    [$pedido, $pix] = pedidoPagoNoSimulador();
    avisoDoSimulador($pix, 'contestado');
    $admin = Usuario::factory()->create();
    $this->actingAs($admin);

    $this->get(route('admin.pedidos.show', $pedido))->assertOk()->assertSee('Resolver alerta')->assertSee('Ocorrência')->assertSee('Simular estorno');
    $this->patch(route('admin.pedidos.resolver', $pedido), ['nota' => ''])->assertSessionHasErrors('nota');
    $this->patch(route('admin.pedidos.resolver', $pedido), ['nota' => 'Enviei os comprovantes ao MP'])->assertRedirect(route('admin.pedidos.show', $pedido));

    expect($pedido->fresh()->precisa_atencao)->toBeFalse()
        ->and($pedido->historico()->reorder('id', 'desc')->first())->usuario_id->toBe($admin->id)->observacao->toBe('Resolvido: Enviei os comprovantes ao MP')
        ->and(Auditoria::where('acao', 'pedido_atencao_resolvida')->where('entidade_id', $pedido->id)->exists())->toBeTrue();

    $this->patch(route('admin.pedidos.resolver', $pedido), ['nota' => 'de novo'])->assertSessionHasErrors('nota');
});

it('simulação de estorno pelo painel funciona no simulador e não existe em produção', function () {
    [$pedido] = pedidoPagoNoSimulador();
    $this->actingAs(Usuario::factory()->create());

    $this->post(route('admin.pedidos.simular', $pedido), ['resultado' => 'estornado'])->assertRedirect();
    expect($pedido->fresh()->status)->toBe('estornado');

    app()['env'] = 'production';
    try {
        $this->withoutMiddleware(PreventRequestForgery::class)
            ->post(route('admin.pedidos.simular', $pedido), ['resultado' => 'estornado'])->assertNotFound();
    } finally {
        app()['env'] = 'testing';
    }
});
