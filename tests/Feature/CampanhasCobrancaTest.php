<?php

use App\Models\Auditoria;
use App\Models\Campanha;
use App\Models\Cobranca;
use App\Models\Cupom;
use App\Models\HistoricoStatus;
use App\Models\MovimentacaoEstoque;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Models\Produto;
use App\Models\TabelaJuros;
use App\Models\Usuario;
use App\Modulos\Pagamentos\Gateways\Simulador;
use App\Modulos\Pagamentos\Pagamentos;

// M9b: fechamento na Data X, pagamento da encomenda, "Não pago" na Data Y, prorrogação e cancelamento de reserva.

/** Vai para logo depois da Data X e roda a tarefa agendada. */
function fecharReservas(): void
{
    test()->travelTo(Campanha::query()->firstOrFail()->data_x->copy()->addMinute());
    test()->artisan('campanhas:prazos')->assertSuccessful();
}

function passarDataY(): void
{
    test()->travelTo(Campanha::query()->firstOrFail()->fresh()->data_y->copy()->addMinute());
    test()->artisan('campanhas:prazos')->assertSuccessful();
}

function pagarComPix(Cobranca $cobranca)
{
    test()->postJson(route('loja.pagamento.pix', $cobranca))->assertOk();

    return test()->postJson(route('loja.pagamento.simular', $cobranca), ['resultado' => 'aprovado']);
}

/** Bia reserva 1 moletom e depois mais 2 (mesmo link); devolve a cobrança. */
function duasReservas(): Cobranca
{
    $moletom = lojaEncomenda('Moletom');
    reservar(dadosReserva([linhaEncomenda($moletom)]))->assertOk();
    reservar(dadosReserva([linhaEncomenda($moletom, quantidade: 2)]))->assertOk();

    return Cobranca::sole();
}

it('fecha as reservas na Data X e libera o pagamento no link fixo', function () {
    $cobranca = duasReservas();

    $this->artisan('campanhas:prazos')->expectsOutputToContain('fechadas: 0')->assertSuccessful();
    $this->postJson(route('loja.pagamento.pix', $cobranca))->assertStatus(422)
        ->assertJsonPath('mensagem', 'O pagamento abre quando as reservas fecharem (Data X).');

    fecharReservas();

    expect(Campanha::sole())->status->toBe('em_cobranca')->fechada_em->not->toBeNull()
        ->and(Pedido::pluck('status')->unique()->values()->all())->toBe(['aguardando_pagamento'])
        ->and(HistoricoStatus::where('para', 'aguardando_pagamento')->whereNull('usuario_id')->count())->toBe(2)
        ->and($cobranca->fresh())->valor_centavos->toBe(3 * 8990)->status->toBe('pendente');

    $this->get(route('loja.pagamento', $cobranca))->assertOk()->assertSee('Pague suas reservas')->assertSee('Total a pagar');
    $this->getJson(route('loja.pagamento.situacao', $cobranca))->assertJsonPath('status', 'aberta');

    // rodar de novo não muda nada; reserva nova é recusada
    $this->artisan('campanhas:prazos')->expectsOutputToContain('fechadas: 0')->assertSuccessful();
    reservar(dadosReserva([linhaEncomenda(Produto::sole())]))->assertStatus(409);
});

it('PIX da encomenda vale 30 minutos, pode ser gerado de novo e paga todas as reservas sem mexer no estoque', function () {
    $cobranca = duasReservas();
    fecharReservas();

    $pix = $this->postJson(route('loja.pagamento.pix', $cobranca))->assertOk()->json('pix');
    expect($pix['valido_ate'])->not->toBeNull()
        ->and(Pagamento::sole()->pix_expira_em->timestamp)->toBe(now()->addMinutes(30)->timestamp)
        ->and(Pagamento::sole()->valor_base_centavos)->toBe(3 * 8990);

    $this->travel(31)->minutes();
    $this->getJson(route('loja.pagamento.situacao', $cobranca))->assertJsonPath('status', 'aberta')->assertJsonPath('pix', null);

    pagarComPix($cobranca)->assertOk()->assertJsonPath('status', 'paga');

    expect(Pagamento::count())->toBe(2)
        ->and($cobranca->fresh()->status)->toBe('paga')
        ->and(Pedido::pluck('status')->unique()->values()->all())->toBe(['pago'])
        ->and(Pedido::where('precisa_atencao', true)->count())->toBe(0)
        ->and(MovimentacaoEstoque::count())->toBe(0);

    $this->get(route('loja.pagamento', $cobranca))->assertOk()->assertSee('Pagamento confirmado!')->assertSee('entram na produção');
});

it('PIX gerado perto da Data Y vence junto com ela', function () {
    $cobranca = duasReservas();
    fecharReservas();
    $this->travelTo(Campanha::sole()->data_y->copy()->subMinutes(10));

    $this->postJson(route('loja.pagamento.pix', $cobranca))->assertOk();

    expect(Pagamento::sole()->pix_expira_em->timestamp)->toBe(Campanha::sole()->data_y->timestamp);
});

it('cartão cobra os juros da tabela sobre o total das reservas', function () {
    TabelaJuros::create(['parcelas' => 2, 'percentual_centesimos' => 500]);
    $cobranca = duasReservas();
    fecharReservas();

    $this->postJson(route('loja.pagamento.cartao', $cobranca), ['parcelas' => 2])->assertOk()->assertJsonPath('status', 'paga');

    expect(Pagamento::sole())->parcelas->toBe(2)->valor_base_centavos->toBe(26970)->juros_centavos->toBe(1349)->valor_bruto_centavos->toBe(28319)
        ->and(Pedido::pluck('status')->unique()->values()->all())->toBe(['pago']);
});

it('na Data Y quem não pagou fica "Não pago" e o link para de aceitar pagamento', function () {
    $moletom = lojaEncomenda('Moletom');
    reservar(dadosReserva([linhaEncomenda($moletom)]))->assertOk();
    reservar(dadosReserva([linhaEncomenda($moletom)], ['nome' => 'Caio Reis', 'email' => 'caio@x.com']))->assertOk();
    fecharReservas();
    $bia = Cobranca::whereRelation('cliente', 'email', 'bia@x.com')->sole();
    $caio = Cobranca::whereRelation('cliente', 'email', 'caio@x.com')->sole();
    pagarComPix($caio)->assertJsonPath('status', 'paga');

    passarDataY();

    expect(Campanha::sole()->status)->toBe('encerrada')
        ->and($bia->fresh()->status)->toBe('nao_paga')
        ->and($bia->pedidos()->sole()->status)->toBe('nao_pago')
        ->and($caio->fresh()->status)->toBe('paga')
        ->and($caio->pedidos()->sole()->status)->toBe('pago');

    $this->get(route('loja.pagamento', $bia))->assertOk()->assertSee('O prazo para pagar terminou');
    $this->postJson(route('loja.pagamento.pix', $bia))->assertStatus(422);
});

it('pagamento aprovado depois do "Não pago" é aceito com alerta', function () {
    $cobranca = duasReservas();
    fecharReservas();
    $this->postJson(route('loja.pagamento.pix', $cobranca))->assertOk();
    passarDataY();

    $pix = Pagamento::sole();
    app(Simulador::class)->definir($pix->mp_pagamento_id, 'aprovado');
    app(Pagamentos::class)->sincronizar($pix);

    expect($cobranca->fresh()->status)->toBe('paga')
        ->and(Pedido::pluck('status')->unique()->values()->all())->toBe(['pago'])
        ->and(Pedido::where('precisa_atencao', true)->count())->toBe(2)
        ->and(HistoricoStatus::where('de', 'nao_pago')->where('para', 'pago')->first()->observacao)->toContain('Conferir se ainda entra na produção');
});

it('prorrogar a Data Y reabre os não pagos, mas não as reservas canceladas', function () {
    $cobranca = duasReservas();
    [$primeira, $segunda] = Pedido::orderBy('id')->get();
    fecharReservas();
    $admin = Usuario::factory()->create();
    $this->actingAs($admin)->patch(route('admin.pedidos.cancelar', $primeira), ['motivo' => 'Desistiu pelo WhatsApp'])->assertRedirect();
    passarDataY();
    $campanha = Campanha::sole();

    $this->patch(route('admin.campanhas.prorrogar', $campanha), ['data_y' => now()->subHour()->format('Y-m-d\TH:i')])
        ->assertSessionHasErrors(['data_y' => 'A nova Data Y precisa ser depois da atual e no futuro.']);

    $nova = now()->addDays(3)->setTime(23, 59);
    $this->patch(route('admin.campanhas.prorrogar', $campanha), ['data_y' => $nova->format('Y-m-d\TH:i')])
        ->assertRedirect()->assertSessionHas('sucesso', fn ($m) => str_contains($m, '1 reserva(s) não paga(s)'));

    expect($campanha->fresh())->status->toBe('em_cobranca')->data_y->timestamp->toBe($nova->timestamp)
        ->and($campanha->fresh()->data_y_original->lt($nova))->toBeTrue()
        ->and($primeira->fresh()->status)->toBe('cancelado')
        ->and($segunda->fresh()->status)->toBe('aguardando_pagamento')
        ->and(HistoricoStatus::where('pedido_id', $segunda->id)->where('para', 'aguardando_pagamento')->latest('id')->first()->usuario_id)->toBe($admin->id)
        ->and($cobranca->fresh())->status->toBe('pendente')->valor_centavos->toBe(2 * 8990)
        ->and(Auditoria::where('acao', 'campanha_prorrogada')->exists())->toBeTrue();

    pagarComPix($cobranca)->assertJsonPath('status', 'paga');
    expect($segunda->fresh()->status)->toBe('pago')->and($primeira->fresh()->status)->toBe('cancelado');
});

it('cancelar reserva recalcula a cobrança e invalida o PIX com o valor antigo', function () {
    $cobranca = duasReservas();
    [$primeira, $segunda] = Pedido::orderBy('id')->get();
    fecharReservas();
    $this->postJson(route('loja.pagamento.pix', $cobranca))->assertOk();
    $this->actingAs(Usuario::factory()->create());

    $this->patch(route('admin.pedidos.cancelar', $primeira), ['motivo' => ''])->assertSessionHasErrors('motivo');
    $this->patch(route('admin.pedidos.cancelar', $primeira), ['motivo' => 'Pediu para tirar'])
        ->assertSessionHas('sucesso', "Reserva {$primeira->codigo} cancelada. O valor a pagar do cliente foi recalculado.");

    expect($cobranca->fresh())->valor_centavos->toBe(2 * 8990)->status->toBe('pendente')
        ->and(Pagamento::sole()->status)->toBe('cancelado')
        ->and(Auditoria::where('acao', 'pedido_cancelado')->count())->toBe(1);
    $this->getJson(route('loja.pagamento.situacao', $cobranca))->assertJsonPath('pix', null);

    $this->patch(route('admin.pedidos.cancelar', $segunda), ['motivo' => 'Desistiu de tudo'])->assertRedirect();
    expect($cobranca->fresh())->valor_centavos->toBe(0)->status->toBe('cancelada');
    $this->get(route('loja.pagamento', $cobranca))->assertOk()->assertSee('Sem reservas ativas');
});

it('reserva paga não pode ser cancelada', function () {
    $cobranca = duasReservas();
    fecharReservas();
    pagarComPix($cobranca);

    $this->actingAs(Usuario::factory()->create())
        ->patch(route('admin.pedidos.cancelar', Pedido::first()), ['motivo' => 'Teste'])
        ->assertSessionHasErrors('motivo');
    expect(Pedido::first()->status)->toBe('pago');
});

it('se o PIX antigo for pago depois do cancelamento, o pedido fica com alerta de valor diferente', function () {
    $cobranca = duasReservas();
    [$primeira, $segunda] = Pedido::orderBy('id')->get();
    fecharReservas();
    $this->postJson(route('loja.pagamento.pix', $cobranca))->assertOk();
    $this->actingAs(Usuario::factory()->create())->patch(route('admin.pedidos.cancelar', $primeira), ['motivo' => 'Pediu para tirar']);

    $antigo = Pagamento::sole();
    app(Simulador::class)->definir($antigo->mp_pagamento_id, 'aprovado');
    app(Pagamentos::class)->sincronizar($antigo->fresh());

    expect($cobranca->fresh()->status)->toBe('paga')
        ->and($segunda->fresh())->status->toBe('pago')->precisa_atencao->toBeTrue()
        ->and($primeira->fresh()->status)->toBe('cancelado')
        ->and(HistoricoStatus::where('pedido_id', $segunda->id)->where('observacao', 'like', 'Valor pago%')->exists())->toBeTrue();
});

it('reserva com cupom de 100% já fica paga na Data X', function () {
    $moletom = lojaEncomenda('Moletom');
    Cupom::create(['codigo' => 'CORTESIA', 'tipo' => 'percentual', 'valor' => 10000, 'ativo' => true]);
    reservar(dadosReserva([linhaEncomenda($moletom)], ['cupom' => 'CORTESIA']))->assertOk();

    fecharReservas();

    expect(Cobranca::sole())->status->toBe('paga')->valor_centavos->toBe(0)
        ->and(Pedido::sole()->status)->toBe('pago');
});

it('a campanha lista as reservas com contadores, filtro por situação e busca', function () {
    $moletom = lojaEncomenda('Moletom');
    reservar(dadosReserva([linhaEncomenda($moletom)]))->assertOk();
    reservar(dadosReserva([linhaEncomenda($moletom)], ['nome' => 'Caio Reis', 'email' => 'caio@x.com']))->assertOk();
    fecharReservas();
    pagarComPix(Cobranca::whereRelation('cliente', 'email', 'caio@x.com')->sole());
    [$bia, $caio] = [Pedido::where('cliente_email', 'bia@x.com')->sole(), Pedido::where('cliente_email', 'caio@x.com')->sole()];
    $campanha = Campanha::sole();
    $this->actingAs(Usuario::factory()->create());

    $this->get(route('admin.campanhas.edit', $campanha))->assertOk()
        ->assertSee('Aguardando pagamento · 1')->assertSee('Pagas · 1')->assertSee($bia->codigo)->assertSee($caio->codigo)
        ->assertSee('Prorrogar Data Y');
    $this->get(route('admin.campanhas.edit', [$campanha, 'situacao' => 'pagas']))->assertOk()
        ->assertSee($caio->codigo)->assertDontSee($bia->codigo);
    $this->get(route('admin.campanhas.edit', [$campanha, 'busca' => 'bia@']))->assertOk()
        ->assertSee($bia->codigo)->assertDontSee($caio->codigo);
    $this->get(route('admin.campanhas.edit', [$campanha, 'situacao' => 'inventada']))->assertSessionHasErrors('situacao');
});
