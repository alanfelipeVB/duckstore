<?php

use App\Models\Auditoria;
use App\Models\Cliente;
use App\Models\Cobranca;
use App\Models\Cupom;
use App\Models\Email;
use App\Models\HistoricoStatus;
use App\Models\MovimentacaoEstoque;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Models\Produto;
use App\Models\Usuario;
use App\Models\Variacao;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

// M12a: venda manual de estoque, reserva manual de encomenda, pagamento manual e desconto manual.

beforeEach(function () {
    Mail::fake();
    Storage::fake('local');
    $this->admin = Usuario::factory()->create(['nome' => 'Ana Admin']);
});

/** Formulário da venda manual com os campos padrão (o admin está logado). */
function vendaManual(array $itens, array $extra = [])
{
    return test()->actingAs(test()->admin)->post(route('admin.vendas.store'), [
        'tipo' => 'estoque',
        'itens' => json_encode($itens),
        'nome' => 'Rui Costa',
        'email' => 'rui@x.com',
        'metodo' => 'dinheiro',
        'pago_em' => now()->toDateString(),
        'entregue' => '1',
        ...$extra,
    ]);
}

function linhaEstoque(Produto $produto, string $tamanho = '', int $quantidade = 1): array
{
    return ['produto_id' => $produto->id, 'variacao_id' => variacaoDe($produto, $tamanho), 'quantidade' => $quantidade];
}

it('venda manual entregue no balcão: baixa o estoque, registra o pagamento e manda o comprovante', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 3, 'M' => 2]);
    $this->travelTo(now()->setTime(18, 0));

    vendaManual([linhaEstoque($camiseta, 'M', 2)], [
        'pago_em' => now()->subDays(2)->toDateString(),
        'comprovante' => UploadedFile::fake()->image('pix.jpg'),
    ])->assertRedirect();

    $pedido = Pedido::sole();
    expect($pedido)->canal->toBe('manual')->status->toBe('retirado')->criado_por->toBe($this->admin->id)
        ->total_centavos->toBe(11980)->retirado_por->toBe($this->admin->id)
        ->and($pedido->pago_em->toDateTimeString())->toBe(now()->subDays(2)->setTime(12, 0)->toDateTimeString())
        ->and(Variacao::find(variacaoDe($camiseta, 'M'))->estoque_fisico)->toBe(0);

    $movimento = MovimentacaoEstoque::where('pedido_id', $pedido->id)->sole();
    expect($movimento)->tipo->toBe('venda_manual')->quantidade->toBe(-2)->usuario_id->toBe($this->admin->id);

    $pagamento = Pagamento::sole();
    expect($pagamento)->origem->toBe('manual')->metodo->toBe('dinheiro')->status->toBe('aprovado')
        ->valor_bruto_centavos->toBe(11980)->registrado_por->toBe($this->admin->id)
        ->and($pedido->cobranca->status)->toBe('paga');
    Storage::disk('local')->assertExists($pagamento->comprovante);

    expect(Email::where('tipo', 'venda_manual')->sole())->destinatario->toBe('rui@x.com')
        ->and(Email::where('tipo', 'retirada_registrada')->exists())->toBeFalse()
        ->and(Auditoria::where('acao', 'venda_manual')->exists())->toBeTrue()
        ->and(HistoricoStatus::where('pedido_id', $pedido->id)->where('para', 'pago')->sole()->observacao)
        ->toContain('Pagamento manual: Dinheiro em');

    // comprovante: só admin logado abre
    $this->get(route('admin.pagamentos.comprovante', $pagamento))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    auth()->logout();
    $this->get(route('admin.pagamentos.comprovante', $pagamento))->assertRedirect(route('admin.login'));

    $this->actingAs($this->admin)->get(route('admin.pedidos.show', $pedido))->assertOk()
        ->assertSee('Registrado no painel por Ana Admin')->assertSee('Ver comprovante');
});

it('venda sem e-mail cria cliente avulso, não manda e-mail e, não entregue, vai para a Retirada', function () {
    $camiseta = lojaProduto('Camiseta');
    Cliente::create(['email' => null, 'nome' => 'Outro avulso']);

    vendaManual([linhaEstoque($camiseta)], ['email' => '', 'entregue' => '0', 'metodo' => 'maquininha'])->assertRedirect();

    $pedido = Pedido::sole();
    expect($pedido)->status->toBe('pago')->cliente_email->toBeNull()
        ->and($pedido->cliente)->email->toBeNull()->nome->toBe('Rui Costa')
        ->and(Cliente::whereNull('email')->count())->toBe(2)
        ->and(Email::count())->toBe(0);

    $this->get(route('admin.retirada.index'))->assertOk()->assertSee($pedido->codigo);
    $this->get(route('admin.pedidos.show', $pedido))->assertOk()->assertSee('Sem e-mail');
});

it('desconto manual exige justificativa, vem depois do cupom e não deixa o total negativo', function () {
    $camiseta = lojaProduto('Camiseta'); // R$ 59,90
    Cupom::create(['codigo' => 'PATAO10', 'tipo' => 'percentual', 'valor' => 1000, 'ativo' => true]);

    vendaManual([linhaEstoque($camiseta)], ['desconto_manual' => '10,00'])
        ->assertSessionHasErrors('justificativa_desconto');
    expect(Pedido::count())->toBe(0);

    vendaManual([linhaEstoque($camiseta)], ['cupom' => 'patao10', 'desconto_manual' => '9,91', 'justificativa_desconto' => 'Integrante da diretoria'])
        ->assertRedirect();
    expect(Pedido::sole())->desconto_cupom_centavos->toBe(599)->desconto_manual_centavos->toBe(991)
        ->total_centavos->toBe(4400)->justificativa_desconto->toBe('Integrante da diretoria');

    vendaManual([linhaEstoque($camiseta)], ['desconto_manual' => '100,00', 'justificativa_desconto' => 'Brinde do sorteio'])->assertRedirect();
    expect(Pedido::latest('id')->first())->total_centavos->toBe(0)->desconto_manual_centavos->toBe(5990)->status->toBe('retirado');
});

it('cupom segue as regras da loja e o cupom por e-mail exige o e-mail do cliente', function () {
    $camiseta = lojaProduto('Camiseta');
    $vip = Cupom::create(['codigo' => 'VIP', 'tipo' => 'percentual', 'valor' => 1000, 'ativo' => true]);
    $vip->emails()->create(['email' => 'vip@x.com']);
    Cupom::create(['codigo' => 'VELHO', 'tipo' => 'percentual', 'valor' => 1000, 'ativo' => true, 'termina_em' => now()->subDay()]);

    vendaManual([linhaEstoque($camiseta)], ['cupom' => 'VIP', 'email' => ''])
        ->assertSessionHasErrors(['itens' => 'Este cupom tem regra por e-mail: informe o e-mail do cliente.']);
    vendaManual([linhaEstoque($camiseta)], ['cupom' => 'VELHO'])->assertSessionHasErrors(['itens' => 'Este cupom expirou.']);
    vendaManual([linhaEstoque($camiseta)], ['cupom' => 'VIP', 'email' => 'vip@x.com'])->assertRedirect();

    expect(Pedido::sole()->cupom_id)->toBe($vip->id);
});

it('recusa sem estoque, data futura ou item de encomenda, sem deixar pedido nem comprovante', function () {
    $camiseta = lojaProduto('Camiseta', ['Único' => 1]);
    $moletom = lojaEncomenda('Moletom');

    vendaManual([linhaEstoque($camiseta, '', 2)], ['comprovante' => UploadedFile::fake()->create('c.pdf', 10, 'application/pdf')])
        ->assertSessionHasErrors(['itens' => 'Camiseta: Não temos essa quantidade. Diminua a quantidade.']);
    vendaManual([linhaEstoque($camiseta)], ['pago_em' => now()->addDay()->toDateString()])
        ->assertSessionHasErrors(['pago_em' => 'A data do pagamento não pode ser no futuro.']);
    vendaManual([linhaEncomenda($moletom)])->assertSessionHasErrors('itens');
    vendaManual([linhaEstoque($camiseta)], ['metodo' => 'cartao'])->assertSessionHasErrors('metodo');

    expect(Pedido::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('reserva manual antes da Data X entra na cobrança pendente do mesmo e-mail e não aceita "Já pago"', function () {
    $moletom = lojaEncomenda('Moletom');
    reservar(dadosReserva([linhaEncomenda($moletom)]))->assertOk();

    vendaManual([linhaEncomenda($moletom, '', 2)], ['tipo' => 'encomenda', 'email' => 'BIA@x.com', 'nome' => 'Bia Lima', 'metodo' => '', 'pago_em' => ''])
        ->assertRedirect();

    $manual = Pedido::where('canal', 'manual')->sole();
    expect($manual)->status->toBe('reservado')->cobranca_id->toBe(Pedido::where('canal', 'online')->sole()->cobranca_id)
        ->and($manual->cobranca->valor_centavos)->toBe(3 * 8990)
        ->and(Email::where('tipo', 'reserva_confirmada')->where('pedido_id', $manual->id)->exists())->toBeTrue();

    vendaManual([linhaEncomenda($moletom)], ['tipo' => 'encomenda', 'ja_pago' => '1'])
        ->assertSessionHasErrors(['itens' => 'O pagamento só abre depois da Data X: registre só a reserva.']);
    expect(Pedido::count())->toBe(2);
});

it('reserva manual depois da Data X já abre a cobrança; com a do cliente paga, nasce outra', function () {
    $moletom = lojaEncomenda('Moletom');
    reservar(dadosReserva([linhaEncomenda($moletom)]))->assertOk();
    fecharReservas();
    pagarComPix(Cobranca::sole());

    vendaManual([linhaEncomenda($moletom)], ['tipo' => 'encomenda', 'email' => 'bia@x.com', 'metodo' => '', 'pago_em' => ''])->assertRedirect();

    $manual = Pedido::where('canal', 'manual')->sole();
    $nova = $manual->cobranca;
    expect($manual->status)->toBe('aguardando_pagamento')
        ->and(Cobranca::count())->toBe(2)
        ->and($nova)->status->toBe('pendente')->valor_centavos->toBe(8990)->cliente_id->toBe(Pedido::where('canal', 'online')->sole()->cliente_id)
        ->and($nova->aberta())->toBeTrue()
        ->and(Email::where('tipo', 'link_pagamento')->where('cobranca_id', $nova->id)->exists())->toBeTrue();

    // outra reserva manual do mesmo e-mail soma na cobrança nova (pendente)
    vendaManual([linhaEncomenda($moletom)], ['tipo' => 'encomenda', 'email' => 'bia@x.com', 'metodo' => '', 'pago_em' => ''])->assertRedirect();
    expect(Cobranca::count())->toBe(2)->and($nova->fresh()->valor_centavos)->toBe(2 * 8990);
});

it('reserva manual "Já pago" tem cobrança própria e fica paga na hora', function () {
    $moletom = lojaEncomenda('Moletom');
    reservar(dadosReserva([linhaEncomenda($moletom)]))->assertOk();
    fecharReservas();

    vendaManual([linhaEncomenda($moletom)], ['tipo' => 'encomenda', 'email' => 'bia@x.com', 'ja_pago' => '1', 'metodo' => 'pix'])->assertRedirect();

    $manual = Pedido::where('canal', 'manual')->sole();
    expect($manual->status)->toBe('pago')
        ->and($manual->cobranca)->status->toBe('paga')->valor_centavos->toBe(8990)
        ->and(Pedido::where('canal', 'online')->sole()->status)->toBe('aguardando_pagamento')
        ->and(Email::where('tipo', 'venda_manual')->where('pedido_id', $manual->id)->exists())->toBeTrue();
});

it('não aceita reserva manual depois da Data Y', function () {
    $moletom = lojaEncomenda('Moletom');
    reservar(dadosReserva([linhaEncomenda($moletom)]))->assertOk();
    fecharReservas();
    passarDataY();

    vendaManual([linhaEncomenda($moletom)], ['tipo' => 'encomenda'])
        ->assertSessionHasErrors(['itens' => 'Este produto não está mais à venda.']);
});

it('pagamento manual quita a cobrança inteira, cancela o PIX pendente e avisa o cliente', function () {
    $cobranca = duasReservas();
    fecharReservas();
    $this->postJson(route('loja.pagamento.pix', $cobranca))->assertOk();
    $pedido = $cobranca->pedidos()->first();

    $this->actingAs($this->admin)->post(route('admin.pedidos.pagamento-manual', $pedido), [
        'metodo' => 'dinheiro', 'pago_em' => now()->toDateString(),
        'comprovante' => UploadedFile::fake()->create('recibo.pdf', 20, 'application/pdf'),
    ])->assertRedirect()->assertSessionHas('sucesso');

    $cobranca->refresh();
    expect($cobranca->status)->toBe('paga')
        ->and($cobranca->pedidos()->pluck('status')->unique()->all())->toBe(['pago'])
        ->and($cobranca->pagamentos()->where('metodo', 'pix')->sole()->status)->toBe('cancelado')
        ->and($manual = $cobranca->pagamentos()->where('origem', 'manual')->sole())->valor_bruto_centavos->toBe($cobranca->valor_centavos)
        ->and(Email::where('tipo', 'pagamento_manual')->where('cobranca_id', $cobranca->id)->exists())->toBeTrue()
        ->and(Auditoria::where('acao', 'pagamento_manual')->exists())->toBeTrue()
        ->and(HistoricoStatus::where('pedido_id', $pedido->id)->where('para', 'pago')->sole()->usuario_id)->toBe($this->admin->id);

    // já paga: não registra de novo
    $this->post(route('admin.pedidos.pagamento-manual', $pedido), ['metodo' => 'dinheiro', 'pago_em' => now()->toDateString()])
        ->assertSessionHasErrors(['pagamento_manual' => 'Esta cobrança não está aguardando pagamento.']);
    expect(Pagamento::where('origem', 'manual')->count())->toBe(1);
});

it('pagamento manual depois da Data Y é aceito com alerta; antes da Data X é recusado', function () {
    $cobranca = duasReservas();
    $pedido = $cobranca->pedidos()->first();

    $this->actingAs($this->admin)->post(route('admin.pedidos.pagamento-manual', $pedido), ['metodo' => 'pix', 'pago_em' => now()->toDateString()])
        ->assertSessionHasErrors(['pagamento_manual' => 'O pagamento só abre depois da Data X.']);

    fecharReservas();
    passarDataY();
    expect($cobranca->fresh()->status)->toBe('nao_paga');

    $this->post(route('admin.pedidos.pagamento-manual', $pedido), ['metodo' => 'pix', 'pago_em' => now()->toDateString()])->assertRedirect();

    expect($cobranca->fresh()->status)->toBe('paga')
        ->and($pedido->fresh())->status->toBe('pago')->precisa_atencao->toBeTrue()
        ->and(HistoricoStatus::where('pedido_id', $pedido->id)->where('para', 'pago')->sole()->observacao)
        ->toContain('se não, devolver o valor ao cliente');
});

it('tela de venda manual lista os produtos à venda e as campanhas que aceitam reserva', function () {
    lojaProduto('Camiseta');
    lojaEncomenda('Moletom');

    $this->actingAs($this->admin)->get(route('admin.vendas.create'))->assertOk()
        ->assertSee('Camiseta')->assertSee('Moletom')->assertSee('Moletons 2027')->assertSee('Registrar');
});
