<?php

use App\Models\Auditoria;
use App\Models\Campanha;
use App\Models\Cliente;
use App\Models\Cobranca;
use App\Models\Email;
use App\Models\HistoricoStatus;
use App\Models\ItemPedido;
use App\Models\MovimentacaoEstoque;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Models\Reembolso;
use App\Models\Troca;
use App\Models\Usuario;
use App\Models\Variacao;
use App\Modulos\Estoque\Estoque;
use App\Modulos\Pagamentos\Pagamentos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

// M12b: estorno pelo painel, reembolsos, cancelamento de campanha, trocas e anonimização (LGPD).

beforeEach(function () {
    Mail::fake();
    Storage::fake('local');
    $this->admin = Usuario::factory()->create(['nome' => 'Ana Admin']);
});

/** Compra online de pronta entrega paga pelo simulador; devolve o pedido. */
function compraPagaOnline(array $itens, string $email = 'bia@x.com'): Pedido
{
    reservar(dadosReserva($itens, ['email' => $email]))->assertOk();
    $pedido = Pedido::where('cliente_email', $email)->latest('id')->first();
    pagarComPix($pedido->cobranca)->assertOk();

    return $pedido->fresh();
}

/** Pedido de pronta entrega retirado hoje (Camiseta P/M/G, 3 de cada), pelo admin. */
function pedidoRetirado(int $quantidade = 1): Pedido
{
    $camiseta = lojaProduto('Camiseta', ['P' => 3, 'M' => 3, 'G' => 3]);
    $pedido = compraPagaOnline([['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta, 'P'), 'quantidade' => $quantidade]]);
    test()->actingAs(test()->admin)->patch(route('admin.pedidos.retirar', $pedido))->assertRedirect();

    return $pedido->fresh();
}

function trocar(Pedido $pedido, string $tamanho, array $extra = [])
{
    $item = $pedido->itens()->firstOrFail();

    return test()->actingAs(test()->admin)->post(route('admin.pedidos.trocas.store', $pedido), [
        'item_id' => $item->id,
        'variacao_id' => Variacao::where('produto_id', $item->produto_id)->where('tamanho', $tamanho)->value('id'),
        'quantidade' => 1,
        'sem_uso' => '1',
        ...$extra,
    ]);
}

it('estorna pelo painel: pedido Estornado na hora, peças de volta, e-mail ao cliente e sem alerta aos admins', function () {
    $camiseta = lojaProduto('Camiseta', ['Único' => 3]);
    $pedido = compraPagaOnline([['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta), 'quantidade' => 2]]);
    expect(Variacao::find(variacaoDe($camiseta))->estoque_fisico)->toBe(1);

    $this->actingAs($this->admin)->post(route('admin.pedidos.estornar', $pedido), ['motivo' => 'Cliente desistiu no mesmo dia'])
        ->assertRedirect()->assertSessionHas('sucesso');

    $pagamento = Pagamento::sole();
    expect($pedido->fresh())->status->toBe('estornado')->precisa_atencao->toBeFalse()
        ->and($pagamento->status)->toBe('estornado')
        ->and(Reembolso::sole())->tipo->toBe('automatico')->contexto->toBe('estorno')->status->toBe('concluido')->valor_centavos->toBe(11980)
        ->and(Variacao::find(variacaoDe($camiseta))->estoque_fisico)->toBe(3)
        ->and(Email::where('tipo', 'estorno')->count())->toBe(1)
        ->and(Email::where('tipo', 'alerta_admin')->count())->toBe(0)
        ->and(Auditoria::where('acao', 'pedido_estornado')->exists())->toBeTrue()
        ->and(HistoricoStatus::where('pedido_id', $pedido->id)->where('para', 'estornado')->sole()->usuario_id)->toBe($this->admin->id);

    // o aviso do provedor chega depois: nada muda
    app(Pagamentos::class)->sincronizar($pagamento);
    expect(Email::where('tipo', 'estorno')->count())->toBe(1)->and($pedido->fresh()->precisa_atencao)->toBeFalse();

    // não estorna duas vezes
    $this->post(route('admin.pedidos.estornar', $pedido), ['motivo' => 'de novo'])->assertSessionHasErrors('estorno');
});

it('estorno que falha no provedor fica em Reembolsos e pode ser tentado de novo', function () {
    $camiseta = lojaProduto('Camiseta');
    $pedido = compraPagaOnline([['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta), 'quantidade' => 1]]);
    $pagamento = Pagamento::sole();
    $original = $pagamento->mp_pagamento_id;
    $pagamento->forceFill(['mp_pagamento_id' => 'SIM-FALHA-1'])->save();

    $this->actingAs($this->admin)->post(route('admin.pedidos.estornar', $pedido), ['motivo' => 'Peça com defeito'])
        ->assertRedirect()->assertSessionHas('erro');

    $reembolso = Reembolso::sole();
    expect($reembolso)->status->toBe('falhou')->erro->toContain('simulação')
        ->and($pedido->fresh()->status)->toBe('pago');
    $this->get(route('admin.reembolsos.index'))->assertOk()->assertSee('Tentar de novo')->assertSee($pedido->codigo);

    $pagamento->forceFill(['mp_pagamento_id' => $original])->save();
    $this->patch(route('admin.reembolsos.tentar', $reembolso))->assertRedirect()->assertSessionHas('sucesso');

    expect($reembolso->fresh())->status->toBe('concluido')->tentativas->toBe(2)
        ->and($pedido->fresh()->status)->toBe('estornado');
});

it('cancelar campanha cancela tudo, estorna o online, deixa o manual pendente e avisa cada cliente', function () {
    $campanha = lojaCampanha();
    $moletom = lojaEncomenda('Moletom', $campanha);
    reservar(dadosReserva([linhaEncomenda($moletom)]))->assertOk();
    reservar(dadosReserva([linhaEncomenda($moletom)], ['nome' => 'Caio Reis', 'email' => 'caio@x.com']))->assertOk();
    reservar(dadosReserva([linhaEncomenda($moletom)], ['nome' => 'Davi Melo', 'email' => 'davi@x.com']))->assertOk();
    fecharReservas();
    pagarComPix(Cobranca::whereRelation('cliente', 'email', 'bia@x.com')->sole())->assertOk();
    $caio = Pedido::where('cliente_email', 'caio@x.com')->sole();
    $this->actingAs($this->admin)->post(route('admin.pedidos.pagamento-manual', $caio), ['metodo' => 'dinheiro', 'pago_em' => now()->toDateString()])->assertRedirect();

    $this->patch(route('admin.campanhas.cancelar', $campanha), ['motivo' => 'Fornecedor fechou'])
        ->assertRedirect()->assertSessionHas('sucesso');

    expect($campanha->fresh())->status->toBe('cancelada')->motivo_cancelamento->toBe('Fornecedor fechou')
        ->and(Pedido::pluck('status')->unique()->all())->toBe(['cancelado'])
        ->and(Reembolso::where('tipo', 'automatico')->sole()->status)->toBe('concluido')
        ->and(Reembolso::where('tipo', 'manual')->sole()->status)->toBe('pendente')
        ->and(Cobranca::whereRelation('cliente', 'email', 'bia@x.com')->sole()->status)->toBe('estornada')
        ->and(Cobranca::whereRelation('cliente', 'email', 'caio@x.com')->sole()->status)->toBe('paga')
        ->and(Cobranca::whereRelation('cliente', 'email', 'davi@x.com')->sole()->status)->toBe('cancelada')
        ->and(Pedido::where('precisa_atencao', true)->count())->toBe(0)
        ->and(Email::where('tipo', 'alerta_admin')->count())->toBe(0)
        ->and(Email::where('tipo', 'campanha_cancelada')->pluck('dados', 'destinatario')->map(fn ($d) => $d['situacao'])->all())
        ->toBe(['bia@x.com' => 'pagou_site', 'caio@x.com' => 'pagou_manual', 'davi@x.com' => 'nao_pagou'])
        ->and(Auditoria::where('acao', 'campanha_cancelada')->exists())->toBeTrue();

    // o webhook do estorno chega depois: nada muda
    app(Pagamentos::class)->sincronizar(Pagamento::where('origem', 'simulador')->sole());
    expect(Pedido::where('precisa_atencao', true)->count())->toBe(0);

    // devolução manual registrada
    $manual = Reembolso::where('tipo', 'manual')->sole();
    $this->get(route('admin.reembolsos.index'))->assertOk()->assertSee('Registrar devolução')->assertSee('Caio Reis');
    $this->patch(route('admin.reembolsos.concluir', $manual), [
        'metodo' => 'pix', 'devolvido_em' => now()->toDateString(), 'comprovante' => UploadedFile::fake()->image('pix.png'),
    ])->assertRedirect()->assertSessionHas('sucesso');

    expect($manual->fresh())->status->toBe('concluido')->registrado_por->toBe($this->admin->id)->metodo->toBe('pix')
        ->and($caio->cobranca->fresh()->status)->toBe('estornada')
        ->and(Reembolso::emAberto()->count())->toBe(0);
    $this->get(route('admin.reembolsos.comprovante', $manual))->assertOk();

    // campanha cancelada não aceita cancelar de novo
    $this->patch(route('admin.campanhas.cancelar', $campanha), ['motivo' => 'x'])->assertSessionHasErrors(['cancelar' => 'Esta campanha já está cancelada.']);
});

it('não cancela campanha que já entrou em produção', function () {
    $campanha = lojaCampanha([], 'em_producao');

    $this->actingAs($this->admin)->patch(route('admin.campanhas.cancelar', $campanha), ['motivo' => 'Atraso'])
        ->assertSessionHasErrors('cancelar');
    expect($campanha->fresh()->status)->toBe('em_producao');
});

it('troca de tamanho: ajusta o estoque, atualiza o item, registra e manda comprovante', function () {
    $pedido = pedidoRetirado();

    trocar($pedido, 'M')->assertRedirect()->assertSessionHas('sucesso');

    $item = $pedido->itens()->sole();
    expect($item)->descricao_variacao->toBe('M')
        ->and(Variacao::where('tamanho', 'P')->sole()->estoque_fisico)->toBe(3) // 3 − 1 vendida + 1 devolvida
        ->and(Variacao::where('tamanho', 'M')->sole()->estoque_fisico)->toBe(2)
        ->and(MovimentacaoEstoque::where('pedido_id', $pedido->id)->whereIn('tipo', ['troca_entrada', 'troca_saida'])->pluck('quantidade', 'tipo')->all())
        ->toBe(['troca_entrada' => 1, 'troca_saida' => -1])
        ->and(Troca::sole())->excecao_prazo->toBeFalse()->usuario_id->toBe($this->admin->id)
        ->and(Email::where('tipo', 'troca_registrada')->sole()->dados)->toBe(['devolvido' => '1× Camiseta (P)', 'recebido' => '1× Camiseta (M)'])
        ->and(HistoricoStatus::where('pedido_id', $pedido->id)->latest('id')->first()->observacao)->toBe('Troca: 1× Camiseta (P) → Camiseta (M).')
        ->and(Auditoria::where('acao', 'troca_registrada')->exists())->toBeTrue();
});

it('troca parcial separa as peças trocadas numa linha nova', function () {
    $pedido = pedidoRetirado(2);

    trocar($pedido, 'G')->assertRedirect();

    $itens = $pedido->itens()->orderBy('id')->get();
    expect($itens->map(fn (ItemPedido $i) => [$i->descricao_variacao, $i->quantidade, $i->total_centavos])->all())
        ->toBe([['P', 1, 5990], ['G', 1, 5990]]);
});

it('troca recusa: outro produto ou cor, mais caro, sem estoque, sem "sem uso" e pedido não retirado', function () {
    $pedido = pedidoRetirado();
    $camiseta = $pedido->itens()->sole()->produto_id;
    Variacao::where('produto_id', $camiseta)->where('tamanho', 'G')->update(['preco_centavos' => 6990]);

    trocar($pedido, 'G')->assertSessionHasErrors(['troca' => 'Só dá para trocar o tamanho (mesma peça, cor e modelo), por um tamanho que não custe mais.']);
    trocar($pedido, 'M', ['sem_uso' => ''])->assertSessionHasErrors('sem_uso');

    $outra = lojaProduto('Boné', ['M' => 5]);
    trocar($pedido, 'M', ['variacao_id' => variacaoDe($outra, 'M')])->assertSessionHasErrors('troca');

    $m = Variacao::where('produto_id', $camiseta)->where('tamanho', 'M')->sole();
    app(Estoque::class)->perda($m, 3);
    trocar($pedido, 'M')->assertSessionHasErrors(['troca' => 'O tamanho M não tem estoque suficiente.']);

    $naoRetirado = compraPagaOnline([['produto_id' => $outra->id, 'variacao_id' => variacaoDe($outra, 'M'), 'quantidade' => 1]], 'caio@x.com');
    $this->post(route('admin.pedidos.trocas.store', $naoRetirado), [
        'item_id' => $naoRetirado->itens()->value('id'), 'variacao_id' => variacaoDe($outra, 'M'), 'quantidade' => 1, 'sem_uso' => '1',
    ])->assertSessionHasErrors(['troca' => 'Só pedidos de pronta entrega já retirados podem ter troca.']);

    expect(Troca::count())->toBe(0);
});

it('fora do prazo de troca só com exceção e motivo', function () {
    $pedido = pedidoRetirado();
    $this->travel(8)->days();

    trocar($pedido, 'M')->assertSessionHasErrors('troca');
    trocar($pedido, 'M', ['excecao' => '1'])->assertSessionHasErrors('motivo_excecao');
    trocar($pedido, 'M', ['excecao' => '1', 'motivo_excecao' => 'Cliente estava viajando'])->assertRedirect();

    expect(Troca::sole())->excecao_prazo->toBeTrue()->observacao->toBe('Cliente estava viajando')
        ->and(HistoricoStatus::where('pedido_id', $pedido->id)->latest('id')->first()->observacao)
        ->toContain('Fora do prazo (exceção): Cliente estava viajando');
});

it('anonimiza o cliente só com os pedidos encerrados e apaga tudo que identifica', function () {
    $moletom = lojaEncomenda('Moletom');
    $nome = $moletom->camposPersonalizacao()->create(['rotulo' => 'Nome', 'tipo' => 'texto', 'ordem' => 1]);
    reservar(dadosReserva([linhaEncomenda($moletom, personalizacao: [$nome->id => 'Bia'])]))->assertOk();
    $cliente = Cliente::where('email', 'bia@x.com')->sole();
    $pedido = Pedido::sole();

    $this->actingAs($this->admin)->get(route('admin.clientes.show', $cliente))->assertOk()
        ->assertSee('Ainda não dá para anonimizar')->assertSee($pedido->codigo);
    $this->patch(route('admin.clientes.anonimizar', $cliente), ['confirmacao' => '1'])->assertSessionHasErrors('anonimizar');

    fecharReservas();
    pagarComPix($pedido->cobranca)->assertOk();
    Pagamento::sole()->forceFill(['resposta_mp' => ['id' => 1, 'payer' => ['email' => 'bia@x.com'], 'status' => 'approved']])->save();
    $pedido->refresh()->forceFill(['status' => 'pronto_retirada'])->save();
    $this->patch(route('admin.pedidos.retirar', $pedido), ['retirado_por_nome' => 'Mãe da Bia'])->assertRedirect();
    expect($pedido->fresh()->status)->toBe('retirado');

    $this->patch(route('admin.clientes.anonimizar', $cliente), ['confirmacao' => '1'])->assertRedirect()->assertSessionHas('sucesso');

    expect($cliente->fresh())->nome->toBe('Cliente anonimizado')->email->toBeNull()->whatsapp->toBeNull()->curso->toBeNull()
        ->anonimizado_em->not->toBeNull()
        ->and($pedido->fresh())->cliente_nome->toBe('Cliente anonimizado')->cliente_email->toBeNull()->cliente_whatsapp->toBeNull()
        ->retirado_por_nome->toBeNull()->total_centavos->toBe(8990)
        ->and($pedido->itens()->sole()->personalizacao)->toBe(['Nome' => '[removido]'])
        ->and(Email::where('destinatario', 'bia@x.com')->count())->toBe(0)
        ->and(Email::where('destinatario', 'anonimizado')->count())->toBeGreaterThan(0)
        ->and(Pagamento::sole()->resposta_mp)->toBe(['id' => 1, 'status' => 'approved'])
        ->and(Auditoria::where('acao', 'cliente_anonimizado')->sole())->antes->toBeNull()->depois->toBeNull();

    // o mesmo e-mail pode voltar a comprar como cliente novo
    expect(Cliente::where('email', 'bia@x.com')->exists())->toBeFalse();
});
