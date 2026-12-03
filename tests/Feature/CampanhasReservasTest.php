<?php

use App\Models\Auditoria;
use App\Models\Campanha;
use App\Models\Cobranca;
use App\Models\Cupom;
use App\Models\ItemPedido;
use App\Models\Pedido;
use App\Models\Produto;
use App\Models\Usuario;
use App\Models\Variacao;
use App\Modulos\Catalogo\GeradorDeVariacoes;
use App\Modulos\Conteudo\Configuracoes;

function dadosReserva(array $itens, array $extra = []): array
{
    return [
        'itens' => $itens,
        'nome' => 'Bia Lima', 'email' => 'bia@x.com', 'whatsapp' => '38988887777', 'curso' => 'Odontologia', 'periodo' => '2º',
        'aceite_termos' => true, 'aceite_sem_reembolso' => true,
        ...$extra,
    ];
}

function reservar(array $dados)
{
    return test()->postJson(route('loja.checkout.finalizar'), $dados);
}

function linhaEncomenda(Produto $produto, string $tamanho = '', int $quantidade = 1, array $personalizacao = []): array
{
    return ['produto_id' => $produto->id, 'variacao_id' => variacaoDe($produto, $tamanho), 'quantidade' => $quantidade, 'personalizacao' => $personalizacao];
}

function dadosCampanha(array $extra = []): array
{
    return [
        'nome' => 'Moletons 2027.1',
        'reservas_abrem_em' => now()->addHour()->format('Y-m-d\TH:i'),
        'data_x' => now()->addDays(10)->setTime(23, 59)->format('Y-m-d\TH:i'),
        'data_y' => now()->addDays(17)->setTime(23, 59)->format('Y-m-d\TH:i'),
        'previsao_entrega' => 'fim de março',
        ...$extra,
    ];
}

// ---- Painel: campanhas ----

describe('painel', function () {
    beforeEach(fn () => $this->actingAs(Usuario::factory()->create()));

    it('cria campanha em rascunho, valida as datas e registra na auditoria', function () {
        $this->post(route('admin.campanhas.store'), dadosCampanha(['data_x' => now()->addMinutes(30)->format('Y-m-d\TH:i')]))
            ->assertSessionHasErrors(['data_x' => 'A Data X precisa ser depois da abertura das reservas e no futuro.']);
        $this->post(route('admin.campanhas.store'), dadosCampanha(['data_y' => now()->addDays(5)->format('Y-m-d\TH:i')]))
            ->assertSessionHasErrors('data_y');

        $this->post(route('admin.campanhas.store'), dadosCampanha())->assertRedirect();

        $campanha = Campanha::sole();
        expect($campanha)->status->toBe('rascunho')->slug->toBe('moletons-20271')
            ->and($campanha->data_x->format('H:i'))->toBe('23:59')
            ->and($campanha->data_y_original->eq($campanha->data_y))->toBeTrue()
            ->and(Auditoria::where('entidade_tipo', 'campanha')->exists())->toBeTrue();
        $this->get(route('admin.campanhas.index'))->assertOk()->assertSee('Moletons 2027.1')->assertSee('Rascunho');
    });

    it('publica só com produto ativo, volta para rascunho sem reservas e exclui rascunho vazio', function () {
        $campanha = lojaCampanha([], 'rascunho');

        $this->patch(route('admin.campanhas.publicar', $campanha))->assertSessionHasErrors('nome');
        lojaEncomenda('Moletom', $campanha);
        $this->patch(route('admin.campanhas.publicar', $campanha))->assertSessionHasNoErrors();
        expect($campanha->fresh()->status)->toBe('aberta');

        $this->patch(route('admin.campanhas.despublicar', $campanha))->assertSessionHasNoErrors();
        expect($campanha->fresh()->status)->toBe('rascunho');

        $this->delete(route('admin.campanhas.destroy', $campanha))->assertSessionHasErrors('nome'); // tem produto
        $vazia = lojaCampanha(['nome' => 'Vazia'], 'rascunho');
        $this->delete(route('admin.campanhas.destroy', $vazia))->assertRedirect(route('admin.campanhas.index'));
        expect(Campanha::whereKey($vazia->id)->exists())->toBeFalse();
    });

    it('depois da Data X as datas não mudam e os preços ficam travados', function () {
        $campanha = lojaCampanha(['data_x' => now()->addMinute()]);
        $moletom = lojaEncomenda('Moletom', $campanha, ['P', 'M']);
        $this->travel(2)->minutes();

        $this->put(route('admin.campanhas.update', $campanha), dadosCampanha())->assertSessionHasErrors('data_x');
        $this->put(route('admin.campanhas.update', $campanha), ['nome' => 'Novo nome', 'local_retirada' => 'Sala 2'])->assertSessionHasNoErrors();
        expect($campanha->fresh()->nome)->toBe('Novo nome');

        $this->put(route('admin.produtos.update', $moletom), ['nome' => 'Moletom', 'preco' => '99,90', 'campanha_id' => $campanha->id, 'ativo' => '1'])
            ->assertSessionHasErrors(['preco' => 'A Data X da campanha passou: o preço está travado.']);
        $this->put(route('admin.produtos.variacoes.atualizar', $moletom), ['variacoes' => [variacaoDe($moletom, 'P') => ['preco' => '120,00', 'ativo' => '1']]])
            ->assertSessionHasErrors('variacoes', null, 'variacoes');
        $this->post(route('admin.produtos.variacoes.gerar', $moletom), ['tamanhos' => 'P, M, G'])
            ->assertSessionHasErrors('tamanhos', null, 'variacoes');
        expect($moletom->fresh()->preco_centavos)->toBe(8990)->and($moletom->variacoes()->count())->toBe(2);

        $this->get(route('admin.produtos.edit', $moletom))->assertOk()->assertSee('o preço está travado');
    });

    it('produto de encomenda escolhe a campanha e não muda depois da primeira reserva', function () {
        $aberta = lojaCampanha();
        $outra = lojaCampanha(['nome' => 'Jalecos']);
        $fechada = lojaCampanha(['nome' => 'Antiga', 'data_x' => now()->addMinute()]);
        $this->travel(2)->minutes();

        $this->post(route('admin.produtos.store'), ['tipo' => 'encomenda', 'nome' => 'Moletom', 'preco' => '89,90', 'campanha_id' => $fechada->id])
            ->assertSessionHasErrors(['campanha_id' => 'Essa campanha já fechou as reservas: não recebe produtos novos.']);
        $this->post(route('admin.produtos.store'), ['tipo' => 'estoque', 'nome' => 'Camiseta', 'preco' => '59,90', 'campanha_id' => $aberta->id])
            ->assertSessionHasErrors('campanha_id');
        $this->post(route('admin.produtos.store'), ['tipo' => 'encomenda', 'nome' => 'Moletom', 'preco' => '89,90', 'campanha_id' => $aberta->id])
            ->assertSessionHasNoErrors();
        $moletom = Produto::where('nome', 'Moletom')->sole();
        expect($moletom->campanha_id)->toBe($aberta->id);
        $this->get(route('admin.produtos.edit', $moletom))->assertSee('Jalecos')->assertDontSee('Antiga');

        $moletom->update(['ativo' => true]);
        auth()->logout();
        reservar(dadosReserva([linhaEncomenda($moletom)]))->assertOk();
        $this->actingAs(Usuario::factory()->create());

        $this->put(route('admin.produtos.update', $moletom), ['nome' => 'Moletom', 'preco' => '89,90', 'campanha_id' => $outra->id])
            ->assertSessionHasErrors(['campanha_id' => 'Este produto já tem reservas: não pode mudar de campanha.']);
        $this->get(route('admin.produtos.edit', $moletom))->assertSee('Já tem reservas');
    });
});

// ---- Loja ----

it('mostra só campanhas publicadas e dentro do prazo, agrupadas na área Encomendas', function () {
    lojaEncomenda('Moletom Rascunho', lojaCampanha(['nome' => 'Rascunho'], 'rascunho'));
    lojaEncomenda('Moletom Aberto', lojaCampanha(['nome' => 'Calourada', 'descricao' => 'Peças da calourada']));
    lojaEncomenda('Moletom Velho', lojaCampanha(['nome' => 'Passada', 'reservas_abrem_em' => now()->subDays(20), 'data_x' => now()->subDays(10), 'data_y' => now()->subDay()]));

    $this->get(route('loja.encomendas'))->assertOk()
        ->assertSee('Calourada')->assertSee('Peças da calourada')->assertSee('Moletom Aberto')->assertSee('Reservas abertas até')
        ->assertDontSee('Moletom Rascunho')->assertDontSee('Moletom Velho');
});

it('página do produto mostra a campanha, a personalização e o botão de reservar', function () {
    $moletom = lojaEncomenda('Moletom', lojaCampanha(['previsao_entrega' => 'abril']), dados: ['acrescimo_personalizacao_centavos' => 1500]);
    $moletom->camposPersonalizacao()->create(['rotulo' => 'Nome nas costas', 'tipo' => 'texto', 'max_caracteres' => 12, 'obrigatorio' => true, 'ordem' => 1]);

    $this->get(route('loja.produto', $moletom->slug))->assertOk()
        ->assertSee('Encomenda · Moletons 2027')->assertSee('Previsão de entrega')->assertSee('abril')
        ->assertSee('Reservar não garante a compra')->assertSee('Adicionar à reserva')
        ->assertSee('acrescenta R$ 15,00 se preenchida', false)->assertSee('Nome nas costas');
});

// ---- Carrinho de encomenda ----

it('confere a personalização e soma o acréscimo só quando preenchida', function () {
    $moletom = lojaEncomenda('Moletom', dados: ['acrescimo_personalizacao_centavos' => 1500]);
    $nome = $moletom->camposPersonalizacao()->create(['rotulo' => 'Nome', 'tipo' => 'texto', 'max_caracteres' => 5, 'ordem' => 1]);
    $numero = $moletom->camposPersonalizacao()->create(['rotulo' => 'Número', 'tipo' => 'numero', 'minimo' => 0, 'maximo' => 99, 'obrigatorio' => true, 'ordem' => 2]);

    $resumo = conferir([
        linhaEncomenda($moletom, personalizacao: [$numero->id => '10']),
        linhaEncomenda($moletom, quantidade: 2, personalizacao: [$nome->id => ' Bia ', $numero->id => '7']),
        linhaEncomenda($moletom, personalizacao: [$nome->id => 'Beatriz', $numero->id => '7']),
        linhaEncomenda($moletom, personalizacao: [$numero->id => '100']),
        linhaEncomenda($moletom),
    ]);

    expect(collect($resumo['itens'])->map(fn ($l) => [$l['ok'], $l['erro'], $l['subtotal']])->all())->toBe([
        [true, null, 8990 + 1500],
        [true, null, (8990 + 1500) * 2],
        [false, '“Nome” passou do limite de caracteres.', 0],
        [false, '“Número” precisa ser um número de 0 a 99.', 0],
        [false, 'Preencha “Número” na página do produto.', 0],
    ])->and($resumo['itens'][1]['personalizacao'])->toBe([['rotulo' => 'Nome', 'valor' => 'Bia'], ['rotulo' => 'Número', 'valor' => '7']])
        ->and($resumo['campanha']['nome'])->toBe('Moletons 2027');
});

it('não mistura campanhas no mesmo carrinho', function () {
    $a = lojaEncomenda('Moletom');
    $b = lojaEncomenda('Jaleco', lojaCampanha(['nome' => 'Jalecos']));

    $resumo = conferir([linhaEncomenda($a), linhaEncomenda($b)]);

    expect($resumo)->pode_finalizar->toBeFalse()->aviso->toContain('Cada campanha é reservada separadamente');
});

// ---- Reserva ----

it('confirma a reserva sem pagamento, com preço e personalização guardados', function () {
    app(Configuracoes::class)->salvar(['pagamento_pix_ativo' => false, 'pagamento_cartao_ativo' => false]); // reservar não depende do pagamento
    $moletom = lojaEncomenda('Moletom', tamanhos: ['P', 'M'], dados: ['acrescimo_personalizacao_centavos' => 1000]);
    $campo = $moletom->camposPersonalizacao()->create(['rotulo' => 'Nome', 'tipo' => 'texto', 'ordem' => 1]);

    $url = reservar(dadosReserva([linhaEncomenda($moletom, 'M', 2, [$campo->id => 'Bia'])]))->assertOk()->json('url');

    $pedido = Pedido::sole();
    expect($pedido)->tipo->toBe('encomenda')->status->toBe('reservado')->campanha_id->toBe($moletom->campanha_id)
        ->total_centavos->toBe(19980)->aceite_sem_reembolso_em->not->toBeNull()
        ->and($pedido->historico()->sole())->para->toBe('reservado')->usuario_id->toBeNull()
        ->and($pedido->itens()->sole())->preco_unitario_centavos->toBe(8990)->acrescimo_personalizacao_centavos->toBe(1000)
        ->personalizacao->toBe(['Nome' => 'Bia'])->total_centavos->toBe(19980)
        ->and($pedido->cobranca)->tipo->toBe('encomenda')->campanha_id->toBe($moletom->campanha_id)
        ->valor_centavos->toBe(19980)->expira_em->toBeNull()->status->toBe('pendente')
        ->and(Variacao::sum('estoque_fisico'))->toBe(0); // encomenda não mexe em estoque

    $this->get($url)->assertOk()->assertSee('Reserva confirmada!')->assertSee($pedido->codigo)->assertSee('Nome: <strong>Bia</strong>', false)
        ->assertSee('Guarde este link')->assertSee('O pagamento (PIX ou cartão) abre em')->assertDontSee('Gerar PIX');
    $this->postJson(route('loja.pagamento.pix', $pedido->cobranca))->assertStatus(422); // pagamento só na Data X (M9b)
});

it('reservas do mesmo e-mail na campanha ficam na mesma cobrança', function () {
    $moletom = lojaEncomenda('Moletom');

    reservar(dadosReserva([linhaEncomenda($moletom)]))->assertOk();
    $url = reservar(dadosReserva([linhaEncomenda($moletom, quantidade: 2)], ['email' => 'BIA@X.com ']))->assertOk()->json('url');
    reservar(dadosReserva([linhaEncomenda($moletom)], ['email' => 'caio@x.com']))->assertOk();

    $cobranca = Cobranca::where('cliente_id', Pedido::first()->cliente_id)->sole();
    expect(Pedido::count())->toBe(3)->and(Cobranca::count())->toBe(2)
        ->and($cobranca->pedidos()->count())->toBe(2)->and($cobranca->valor_centavos)->toBe(8990 * 3);
    $this->get($url)->assertSee('Total a pagar')->assertSee('R$ 269,70', false);
});

it('recusa reserva fora do período da campanha', function () {
    $futura = lojaEncomenda('Moletom', lojaCampanha(['reservas_abrem_em' => now()->addDay()]));
    reservar(dadosReserva([linhaEncomenda($futura)]))->assertStatus(409)->assertJsonPath('carrinho.itens.0.erro', 'As reservas desta campanha ainda não abriram.');

    $fecha = lojaEncomenda('Jaleco', lojaCampanha(['nome' => 'Jalecos', 'data_x' => now()->addMinute()]));
    $this->travel(2)->minutes();
    reservar(dadosReserva([linhaEncomenda($fecha)]))->assertStatus(409)->assertJsonPath('carrinho.itens.0.erro', 'As reservas desta campanha já fecharam.');

    expect(Pedido::count())->toBe(0);
});

it('a reserva garante o desconto e ocupa a vaga do cupom', function () {
    $moletom = lojaEncomenda('Moletom');
    Cupom::create(['codigo' => 'PATAO10', 'tipo' => 'percentual', 'valor' => 1000, 'limite_total' => 1, 'ativo' => true]);

    reservar(dadosReserva([linhaEncomenda($moletom)], ['cupom' => 'patao10']))->assertOk();
    expect(Pedido::sole())->desconto_cupom_centavos->toBe(899)->total_centavos->toBe(8091);

    reservar(dadosReserva([linhaEncomenda($moletom)], ['cupom' => 'PATAO10', 'email' => 'caio@x.com']))->assertStatus(409);
});

it('kit de encomenda só aparece com as peças na mesma campanha e reserva as peças', function () {
    $campanha = lojaCampanha();
    $moletom = lojaEncomenda('Moletom', $campanha, ['P', 'M']);
    $calca = lojaEncomenda('Calça', $campanha);
    $kit = lojaKit([$moletom, $calca], ['tipo' => 'encomenda', 'campanha_id' => $campanha->id, 'nome' => 'Kit Inverno']);
    $outra = lojaEncomenda('Boné', lojaCampanha(['nome' => 'Bonés']));
    $kitMisturado = lojaKit([$moletom, $outra], ['tipo' => 'encomenda', 'campanha_id' => $campanha->id, 'nome' => 'Kit Misturado']);

    $this->get(route('loja.encomendas'))->assertSee('Kit Inverno')->assertDontSee('Kit Misturado');

    reservar(dadosReserva([['produto_id' => $kit->id, 'pecas' => [variacaoDe($moletom, 'M'), variacaoDe($calca)], 'quantidade' => 1]]))->assertOk();
    expect(Pedido::sole()->itens()->count())->toBe(3)
        ->and(Pedido::sole()->itensPrincipais()->sole()->pecas()->count())->toBe(2)
        ->and($kitMisturado->fresh()->load('itensKit.componente')->pendencias())->toContain('peças de outra campanha');
});

it('o painel mostra a reserva com a personalização e o link do cliente', function () {
    $moletom = lojaEncomenda('Moletom');
    $campo = $moletom->camposPersonalizacao()->create(['rotulo' => 'Apelido', 'tipo' => 'texto', 'ordem' => 1]);
    reservar(dadosReserva([linhaEncomenda($moletom, personalizacao: [$campo->id => 'Bibi'])]))->assertOk();
    $pedido = Pedido::sole();
    $this->actingAs(Usuario::factory()->create());

    $this->get(route('admin.pedidos.show', $pedido))->assertOk()->assertSee('Reservado')->assertSee('Apelido')->assertSee('Bibi')
        ->assertSee('Encomenda · Moletons 2027')->assertSee(route('loja.pagamento', $pedido->cobranca));
    $this->get(route('admin.campanhas.edit', $pedido->campanha))->assertOk()->assertSee('Bia Lima')->assertSee('1 reserva(s) de 1 cliente(s)')
        ->assertSee('Copiar link do cliente');
});

it('variação com pedido não é apagada ao gerar as variações de novo', function () {
    $moletom = lojaEncomenda('Moletom', tamanhos: ['P', 'M']);
    reservar(dadosReserva([linhaEncomenda($moletom, 'P')]))->assertOk();

    app(GeradorDeVariacoes::class)->gerar($moletom->fresh(), ['M', 'G'], [], []);

    $p = Variacao::query()->whereKey(ItemPedido::sole()->variacao_id)->sole();
    expect($p->ativo)->toBeFalse();
});
