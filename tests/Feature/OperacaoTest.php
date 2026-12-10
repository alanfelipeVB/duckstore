<?php

use App\Mail\EmailDuckStore;
use App\Models\Auditoria;
use App\Models\Campanha;
use App\Models\Cobranca;
use App\Models\Email;
use App\Models\HistoricoStatus;
use App\Models\Pedido;
use App\Models\Produto;
use App\Models\Usuario;
use App\Modulos\Campanhas\ListaDeProducao;
use Illuminate\Support\Facades\Mail;
use OpenSpout\Reader\XLSX\Reader;

// M11: lista de produção, status em lote e individual, retirada e "Cobrar no WhatsApp".

beforeEach(fn () => Mail::fake());

/**
 * Campanha com Bia (2 moletons M com nome + kit) paga, Caio (1 moletom P) pago e Davi sem pagar.
 *
 * @return array{campanha: Campanha, bia: Pedido, caio: Pedido, davi: Pedido}
 */
function campanhaComPagos(): array
{
    $campanha = lojaCampanha();
    $moletom = lojaEncomenda('Moletom', $campanha, ['P', 'M']);
    $calca = lojaEncomenda('Calça', $campanha);
    $kit = lojaKit([$moletom, $calca], ['tipo' => 'encomenda', 'campanha_id' => $campanha->id, 'nome' => 'Kit Inverno']);
    $nome = $moletom->camposPersonalizacao()->create(['rotulo' => 'Nome', 'tipo' => 'texto', 'ordem' => 1]);

    reservar(dadosReserva([
        linhaEncomenda($moletom, 'M', 2, [$nome->id => 'Bia']),
        ['produto_id' => $kit->id, 'pecas' => [variacaoDe($moletom, 'M'), variacaoDe($calca)], 'quantidade' => 1],
    ]))->assertOk();
    reservar(dadosReserva([linhaEncomenda($moletom, 'P')], ['nome' => 'Caio Reis', 'email' => 'caio@x.com']))->assertOk();
    reservar(dadosReserva([linhaEncomenda($moletom, 'P')], ['nome' => 'Davi Melo', 'email' => 'davi@x.com', 'whatsapp_autorizado' => true]))->assertOk();
    fecharReservas();
    pagarComPix(Cobranca::whereRelation('cliente', 'email', 'bia@x.com')->sole());
    pagarComPix(Cobranca::whereRelation('cliente', 'email', 'caio@x.com')->sole());

    return [
        'campanha' => $campanha->fresh(),
        'bia' => Pedido::where('cliente_email', 'bia@x.com')->sole(),
        'caio' => Pedido::where('cliente_email', 'caio@x.com')->sole(),
        'davi' => Pedido::where('cliente_email', 'davi@x.com')->sole(),
    ];
}

it('lista de produção soma só o que foi pago, conta kits pelas peças e lista as personalizações', function () {
    ['campanha' => $campanha] = campanhaComPagos();

    $lista = app(ListaDeProducao::class)->montar($campanha);

    expect($lista['pedidos'])->toBe(2)->and($lista['pecas'])->toBe(5)
        ->and($lista['totais'])->toBe([
            ['produto' => 'Calça', 'variacao' => 'Único', 'quantidade' => 1],
            ['produto' => 'Moletom', 'variacao' => 'M', 'quantidade' => 3],
            ['produto' => 'Moletom', 'variacao' => 'P', 'quantidade' => 1],
        ])
        ->and($lista['personalizacoes'])->toHaveCount(1)
        ->and($lista['personalizacoes'][0])->cliente->toBe('Bia Lima')->quantidade->toBe(2)->campos->toBe(['Nome' => 'Bia']);

    $this->actingAs(Usuario::factory()->create());
    $this->get(route('admin.campanhas.producao', $campanha))->assertOk()
        ->assertSee('5 peça(s) de 2 pedido(s) pago(s)')->assertSee('Prévia')->assertDontSee('Davi Melo');

    // planilha com as duas abas
    $resposta = $this->get(route('admin.campanhas.producao.exportar', $campanha))->assertOk()
        ->assertDownload('producao-moletons-2027.xlsx');
    $leitor = new Reader;
    $leitor->open($resposta->baseResponse->getFile()->getPathname());
    $abas = [];
    foreach ($leitor->getSheetIterator() as $aba) {
        $abas[$aba->getName()] = collect(iterator_to_array($aba->getRowIterator(), false))->map(fn ($r) => $r->toArray())->all();
    }
    $leitor->close();
    expect(array_keys($abas))->toBe(['Totais', 'Personalizações'])
        ->and($abas['Totais'][2])->toBe(['Moletom', 'M', 3])
        ->and(end($abas['Totais']))->toBe(['Total de peças', '', 5])
        ->and($abas['Personalizações'][1])->toBe([Pedido::where('cliente_email', 'bia@x.com')->value('codigo'), 'Bia Lima', 'Moletom', 'M', 2, 'Bia']);
});

it('produção em lote só depois da Data Y, com e-mail e status da campanha', function () {
    ['campanha' => $campanha, 'bia' => $bia, 'caio' => $caio, 'davi' => $davi] = campanhaComPagos();
    $this->actingAs(Usuario::factory()->create());

    $this->patch(route('admin.campanhas.producao.status', $campanha), ['acao' => 'em_producao', 'pedidos' => [$bia->id]])
        ->assertSessionHasErrors(['pedidos' => 'A produção só começa depois da Data Y, com a campanha encerrada.']);

    passarDataY();
    $this->patch(route('admin.campanhas.producao.status', $campanha), ['acao' => 'em_producao', 'pedidos' => [$bia->id, $caio->id, $davi->id]])
        ->assertSessionHas('sucesso', fn ($m) => str_starts_with($m, '2 pedido(s)'));

    expect($bia->fresh()->status)->toBe('em_producao')->and($davi->fresh()->status)->toBe('nao_pago')
        ->and($campanha->fresh()->status)->toBe('em_producao')
        ->and(Email::where('tipo', 'em_producao')->count())->toBe(2)
        ->and(HistoricoStatus::where('pedido_id', $bia->id)->where('para', 'em_producao')->value('usuario_id'))->toBe(auth()->id())
        ->and(Auditoria::where('acao', 'campanha_producao')->exists())->toBeTrue();

    $this->patch(route('admin.campanhas.producao.status', $campanha), ['acao' => 'pronto_retirada', 'pedidos' => [$bia->id]])->assertSessionHas('sucesso');
    expect($bia->fresh()->status)->toBe('pronto_retirada')->and($campanha->fresh()->status)->toBe('pronta_retirada')
        ->and(Mail::sent(EmailDuckStore::class, fn ($m) => $m->pacote['view'] === 'emails.pronto_retirada')->sole()->render())->toContain('Sala da atlética');

    // ajuste individual pelo detalhe do pedido
    $this->patch(route('admin.pedidos.avancar', $davi), ['acao' => 'em_producao'])
        ->assertSessionHasErrors(['acao' => 'Este pedido não está no status certo para essa mudança.']);
    $this->get(route('admin.pedidos.show', $caio))->assertSee('Marcar “Pronto para retirada”');
    $this->patch(route('admin.pedidos.avancar', $caio), ['acao' => 'pronto_retirada'])->assertSessionHas('sucesso');
    expect($caio->fresh()->status)->toBe('pronto_retirada');
});

it('tela de retirada entrega, registra quem levou e finaliza a campanha', function () {
    ['campanha' => $campanha, 'bia' => $bia, 'caio' => $caio] = campanhaComPagos();
    passarDataY();
    $admin = Usuario::factory()->create(['nome' => 'Duda Admin']);
    $this->actingAs($admin);

    $this->get(route('admin.retirada.index', ['busca' => 'caio']))->assertOk()->assertSee($caio->codigo)->assertSee('Ainda não está pronto para retirada');
    $this->patch(route('admin.pedidos.retirar', $caio))->assertSessionHasErrors("retirada_{$caio->id}");

    $this->patch(route('admin.campanhas.producao.status', $campanha), ['acao' => 'em_producao', 'pedidos' => [$bia->id, $caio->id]]);
    $this->patch(route('admin.campanhas.producao.status', $campanha), ['acao' => 'pronto_retirada', 'pedidos' => [$bia->id, $caio->id]]);
    $this->get(route('admin.retirada.index'))->assertOk()->assertSee($bia->codigo)->assertSee($caio->codigo)->assertSee('Confirmar retirada');

    $this->patch(route('admin.pedidos.retirar', $bia), ['retirado_por_nome' => 'Maria Lima'])
        ->assertSessionHas('sucesso', "Pedido {$bia->codigo} entregue a Maria Lima. O comprovante vai por e-mail.");
    expect($bia->fresh())->status->toBe('retirado')->retirado_por->toBe($admin->id)->retirado_por_nome->toBe('Maria Lima')->retirado_em->not->toBeNull()
        ->and(HistoricoStatus::where('pedido_id', $bia->id)->where('para', 'retirado')->value('observacao'))->toBe('Retirado por outra pessoa (nome no pedido).')
        ->and($campanha->fresh()->status)->toBe('pronta_retirada');
    $comprovante = Mail::sent(EmailDuckStore::class, fn ($m) => $m->pacote['view'] === 'emails.retirada_registrada')->sole();
    expect($comprovante->hasTo('bia@x.com'))->toBeTrue()->and($comprovante->render())->toContain('por Maria Lima')->toContain('não têm troca');

    $this->patch(route('admin.pedidos.retirar', $caio))->assertSessionHas('sucesso');
    expect($campanha->fresh()->status)->toBe('finalizada');
    $this->get(route('admin.retirada.index', ['busca' => $bia->codigo]))->assertSee('entregue por Duda Admin')->assertSee('levou: Maria Lima');
});

it('pronta entrega paga aparece na retirada e o comprovante fala da troca', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 3]);
    $resposta = $this->postJson(route('loja.checkout.finalizar'), [
        'itens' => [['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta, 'P'), 'quantidade' => 1]],
        'nome' => 'Ana Souza', 'email' => 'ana@x.com', 'whatsapp' => '38999991234', 'curso' => 'Odontologia', 'periodo' => '3º', 'aceite_termos' => true,
    ])->assertOk();
    $cobranca = Cobranca::where('token', basename(parse_url($resposta->json('url'), PHP_URL_PATH)))->sole();
    pagarComPix($cobranca);
    $pedido = $cobranca->pedidos()->sole();
    $this->actingAs(Usuario::factory()->create());

    $this->get(route('admin.retirada.index'))->assertSee($pedido->codigo)->assertSee('Pronto para retirada');
    $this->patch(route('admin.pedidos.retirar', $pedido))->assertSessionHas('sucesso');

    expect($pedido->fresh()->status)->toBe('retirado')
        ->and(Mail::sent(EmailDuckStore::class, fn ($m) => $m->pacote['view'] === 'emails.retirada_registrada')->sole()->render())
        ->toContain('em até 7 dias');
});

it('"Cobrar no WhatsApp" só aparece para quem autorizou e ainda pode pagar', function () {
    ['campanha' => $campanha, 'davi' => $davi] = campanhaComPagos();
    reservar(dadosReserva([linhaEncomenda(Produto::where('nome', 'Moletom')->sole(), 'P')], ['nome' => 'Eva Dias', 'email' => 'eva@x.com']))->assertStatus(409); // já fechou
    $this->actingAs(Usuario::factory()->create());

    $pagina = $this->get(route('admin.campanhas.edit', $campanha))->assertOk();
    $pagina->assertSee('Cobrar no WhatsApp')->assertSee('https://wa.me/5538988887777?text=', false)
        ->assertSee(rawurlencode(route('loja.pagamento', $davi->cobranca)), false);
    expect(substr_count($pagina->getContent(), 'Cobrar no WhatsApp'))->toBe(1); // Bia e Caio já pagaram

    $davi->cliente->forceFill(['whatsapp_autorizado' => false])->save();
    $this->get(route('admin.campanhas.edit', $campanha))->assertDontSee('Cobrar no WhatsApp')->assertSee('Não autorizou WhatsApp');
});

it('campanha em cobrança ainda aceita mudar previsão e local de retirada', function () {
    ['campanha' => $campanha] = campanhaComPagos();
    $this->actingAs(Usuario::factory()->create());

    $this->put(route('admin.campanhas.update', $campanha), [
        'nome' => $campanha->nome, 'previsao_entrega' => 'meados de abril', 'local_retirada' => 'Bloco C', 'horario_retirada' => '12h às 14h',
    ])->assertSessionHas('sucesso');

    expect($campanha->fresh())->previsao_entrega->toBe('meados de abril')->local_retirada->toBe('Bloco C')
        ->and($campanha->fresh()->data_x->equalTo($campanha->data_x))->toBeTrue();
    $this->put(route('admin.campanhas.update', $campanha), ['nome' => 'X', 'data_y' => now()->addMonth()->format('Y-m-d\TH:i')])
        ->assertSessionHasErrors('data_y');
});
