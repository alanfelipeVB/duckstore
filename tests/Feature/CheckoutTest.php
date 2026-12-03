<?php

use App\Models\Cliente;
use App\Models\Cobranca;
use App\Models\Cupom;
use App\Models\MovimentacaoEstoque;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Models\TabelaJuros;
use App\Models\Usuario;
use App\Models\Variacao;
use App\Modulos\Conteudo\Configuracoes;
use App\Modulos\Estoque\Estoque;
use App\Modulos\Pagamentos\ConfiguracaoPagamento;
use App\Modulos\Pagamentos\Gateways\Simulador;
use App\Modulos\Pagamentos\Pagamentos;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

/** Dados válidos do checkout para um carrinho. */
function dadosCheckout(array $itens, array $extra = []): array
{
    return [
        'itens' => $itens,
        'nome' => 'Ana Souza',
        'email' => 'Ana@Exemplo.com',
        'whatsapp' => '(38) 99999-1234',
        'curso' => 'Odontologia',
        'periodo' => '3º',
        'aceite_termos' => true,
        ...$extra,
    ];
}

function linhaDe($produto, string $tamanho = '', int $quantidade = 1): array
{
    return ['produto_id' => $produto->id, 'variacao_id' => variacaoDe($produto, $tamanho), 'quantidade' => $quantidade];
}

function finalizar(array $dados)
{
    return test()->postJson(route('loja.checkout.finalizar'), $dados);
}

function disponivel(int $variacaoId): int
{
    return app(Estoque::class)->disponivel(Variacao::find($variacaoId));
}

function pedidoDe($resposta): Pedido
{
    $token = basename(parse_url($resposta->json('url'), PHP_URL_PATH));

    return Cobranca::where('token', $token)->sole()->pedidos()->sole();
}

// ---- Checkout ----

it('cria o pedido aguardando pagamento, reserva as peças e guarda a fotografia dos dados', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 3]);
    $p = variacaoDe($camiseta, 'P');

    $resposta = finalizar(dadosCheckout([linhaDe($camiseta, 'P', 2)], ['whatsapp_autorizado' => true]))->assertOk();

    $pedido = pedidoDe($resposta);
    expect($pedido)->status->toBe('aguardando_pagamento')->tipo->toBe('estoque')->codigo->toBe('DS-'.str_pad($pedido->id, 6, '0', STR_PAD_LEFT))
        ->cliente_email->toBe('ana@exemplo.com')->cliente_whatsapp->toBe('38999991234')->total_centavos->toBe(11980)->teste->toBeTrue()
        ->and($pedido->aceite_termos_em)->not->toBeNull()
        ->and($pedido->itens)->toHaveCount(1)
        ->and($pedido->itens[0])->nome_produto->toBe('Camiseta')->descricao_variacao->toBe('P')->preco_unitario_centavos->toBe(5990)
        ->and($pedido->cobranca)->valor_centavos->toBe(11980)->status->toBe('pendente')
        ->and($pedido->cobranca->expira_em->diffInMinutes(now(), true))->toBeGreaterThan(29)
        ->and(Cliente::sole())->email->toBe('ana@exemplo.com')->whatsapp_autorizado->toBeTrue()
        ->and($pedido->historico()->pluck('para')->all())->toBe(['aguardando_pagamento'])
        ->and(disponivel($p))->toBe(1)
        ->and(Variacao::find($p)->estoque_fisico)->toBe(3); // reserva não mexe no físico

    $this->get($resposta->json('url'))->assertOk()->assertSee($pedido->codigo)->assertSee('Gerar PIX');
});

it('não deixa duas pessoas levarem a última peça', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 1]);

    finalizar(dadosCheckout([linhaDe($camiseta, 'P')]))->assertOk();
    finalizar(dadosCheckout([linhaDe($camiseta, 'P')], ['email' => 'bia@x.com']))
        ->assertStatus(409)->assertJsonPath('carrinho.itens.0.erro', 'Esgotou. Remova do carrinho ou escolha outra opção.');

    expect(Pedido::count())->toBe(1);
});

it('reserva as peças escolhidas dentro de um kit', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 2]);
    $kit = lojaKit([$camiseta]);
    $p = variacaoDe($camiseta, 'P');

    $pedido = pedidoDe(finalizar(dadosCheckout([['produto_id' => $kit->id, 'pecas' => [$p], 'quantidade' => 2]]))->assertOk());

    expect($pedido->itensPrincipais)->toHaveCount(1)
        ->and($pedido->itensPrincipais[0]->pecas[0])->variacao_id->toBe($p)->quantidade->toBe(2)->preco_unitario_centavos->toBe(0)
        ->and($pedido->total_centavos)->toBe(19800)
        ->and(disponivel($p))->toBe(0);
});

it('valida os dados do cliente e o aceite dos termos', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 1]);

    finalizar(dadosCheckout([linhaDe($camiseta, 'P')], ['email' => 'nao-e-email', 'whatsapp' => '123', 'aceite_termos' => false, 'nome' => '']))
        ->assertStatus(422)->assertJsonValidationErrors(['email', 'whatsapp', 'aceite_termos', 'nome']);

    expect(Pedido::count())->toBe(0);
});

it('carrinho de encomenda exige o aceite de que não há reembolso', function () {
    $encomenda = lojaEncomenda('Moletom');

    finalizar(dadosCheckout([linhaDe($encomenda)]))->assertStatus(422)->assertJsonValidationErrors('aceite_sem_reembolso');
});

it('não vende quando o pagamento está indisponível', function () {
    app(Configuracoes::class)->salvar(['pagamento_pix_ativo' => false, 'pagamento_cartao_ativo' => false]);
    $camiseta = lojaProduto('Camiseta', ['P' => 1]);

    finalizar(dadosCheckout([linhaDe($camiseta, 'P')]))->assertStatus(503);
    $this->get(route('loja.checkout'))->assertOk()->assertSee('O pagamento online está indisponível');
});

// ---- Expiração (RN-15) ----

it('libera as peças quando o prazo acaba e a tarefa marca como expirado', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 1]);
    $p = variacaoDe($camiseta, 'P');
    $pedido = pedidoDe(finalizar(dadosCheckout([linhaDe($camiseta, 'P')]))->assertOk());

    $this->travel(31)->minutes();
    expect(disponivel($p))->toBe(1); // vale na hora, mesmo antes da tarefa rodar

    $this->artisan('pedidos:expirar')->assertSuccessful();
    $this->artisan('pedidos:expirar')->assertSuccessful(); // idempotente

    expect($pedido->fresh()->status)->toBe('expirado')
        ->and($pedido->cobranca->fresh()->status)->toBe('expirada')
        ->and($pedido->historico()->pluck('para')->all())->toBe(['aguardando_pagamento', 'expirado']);

    $this->get(route('loja.pagamento', $pedido->cobranca))->assertOk()->assertSee('O prazo para pagar terminou');
});

// ---- Cupom (RN-47) ----

it('aplica o cupom no pedido e a vaga fica ocupada até expirar', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 5]);
    Cupom::create(['codigo' => 'UNICO', 'tipo' => 'percentual', 'valor' => 1000, 'limite_total' => 1, 'ativo' => true]);

    $pedido = pedidoDe(finalizar(dadosCheckout([linhaDe($camiseta, 'P')], ['cupom' => 'unico']))->assertOk());
    expect($pedido)->desconto_cupom_centavos->toBe(599)->total_centavos->toBe(5391)->cupom_id->not->toBeNull();

    finalizar(dadosCheckout([linhaDe($camiseta, 'P')], ['cupom' => 'UNICO', 'email' => 'bia@x.com']))
        ->assertStatus(409)->assertJsonPath('mensagem', 'Este cupom esgotou.');

    $this->travel(31)->minutes();
    finalizar(dadosCheckout([linhaDe($camiseta, 'P')], ['cupom' => 'UNICO', 'email' => 'bia@x.com']))->assertOk();
});

it('confere as regras de e-mail do cupom no checkout', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 5]);
    Cupom::create(['codigo' => 'SOCIO', 'tipo' => 'fixo', 'valor' => 1000, 'ativo' => true])->emails()->create(['email' => 'socio@x.com']);

    finalizar(dadosCheckout([linhaDe($camiseta, 'P')], ['cupom' => 'SOCIO']))
        ->assertStatus(409)->assertJsonPath('mensagem', 'Este cupom não vale para o e-mail informado.');
    finalizar(dadosCheckout([linhaDe($camiseta, 'P')], ['cupom' => 'SOCIO', 'email' => 'Socio@X.com']))->assertOk();
});

it('cupom de 100% fecha o pedido como pago sem cobrança', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 1]);
    Cupom::create(['codigo' => 'BRINDE', 'tipo' => 'percentual', 'valor' => 10000, 'ativo' => true]);

    $pedido = pedidoDe(finalizar(dadosCheckout([linhaDe($camiseta, 'P')], ['cupom' => 'BRINDE']))->assertOk());

    expect($pedido)->status->toBe('pago')->total_centavos->toBe(0)
        ->and($pedido->cobranca->status)->toBe('paga')
        ->and(Variacao::find(variacaoDe($camiseta, 'P'))->estoque_fisico)->toBe(0);
});

// ---- PIX no simulador ----

it('gera o PIX, confirma pelo simulador e dá baixa no estoque uma vez só', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 3]);
    $p = variacaoDe($camiseta, 'P');
    $pedido = pedidoDe(finalizar(dadosCheckout([linhaDe($camiseta, 'P', 2)]))->assertOk());
    $cobranca = $pedido->cobranca;

    $pix = $this->postJson(route('loja.pagamento.pix', $cobranca))->assertOk()->json('pix');
    expect($pix['simulador'])->toBeTrue()->and($pix['copia_cola'])->toContain('SIMULADOR');

    // gerar de novo reaproveita o mesmo PIX
    $this->postJson(route('loja.pagamento.pix', $cobranca))->assertOk();
    expect(Pagamento::count())->toBe(1);

    $this->getJson(route('loja.pagamento.situacao', $cobranca))->assertJsonPath('status', 'aberta');
    $this->postJson(route('loja.pagamento.simular', $cobranca), ['resultado' => 'aprovado'])->assertOk()->assertJsonPath('status', 'paga');

    $pedido->refresh();
    expect($pedido)->status->toBe('pago')->pago_em->not->toBeNull()
        ->and(Pagamento::sole())->status->toBe('aprovado')->metodo->toBe('pix')->valor_bruto_centavos->toBe(11980)
        ->and(Variacao::find($p)->estoque_fisico)->toBe(1)
        ->and(disponivel($p))->toBe(1)
        ->and(MovimentacaoEstoque::where('pedido_id', $pedido->id)->sole())->tipo->toBe('venda_online')->quantidade->toBe(-2);

    // aviso repetido não baixa de novo
    app(Pagamentos::class)->confirmar(Pagamento::sole());
    expect(MovimentacaoEstoque::where('pedido_id', $pedido->id)->count())->toBe(1);

    $this->get(route('loja.pagamento', $cobranca))->assertOk()->assertSee('Pagamento confirmado!')->assertSee($pedido->codigo);
    $this->postJson(route('loja.pagamento.pix', $cobranca))->assertStatus(422)->assertJsonPath('mensagem', 'Este pedido já está pago.');
});

it('pagamento aprovado depois do prazo vale se houver estoque; senão marca para o admin (RN-18)', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 1]);
    $p = variacaoDe($camiseta, 'P');

    $primeiro = pedidoDe(finalizar(dadosCheckout([linhaDe($camiseta, 'P')]))->assertOk());
    $this->postJson(route('loja.pagamento.pix', $primeiro->cobranca))->assertOk();
    $pixPrimeiro = Pagamento::sole();

    $this->travel(31)->minutes();
    $this->artisan('pedidos:expirar');

    // outra pessoa compra e paga a mesma peça
    $segundo = pedidoDe(finalizar(dadosCheckout([linhaDe($camiseta, 'P')], ['email' => 'bia@x.com']))->assertOk());
    $this->postJson(route('loja.pagamento.pix', $segundo->cobranca))->assertOk();
    $this->postJson(route('loja.pagamento.simular', $segundo->cobranca), ['resultado' => 'aprovado'])->assertOk();

    // o PIX antigo é confirmado pelo banco depois
    app(Simulador::class)->definir($pixPrimeiro->mp_pagamento_id, 'aprovado');
    app(Pagamentos::class)->atualizar($pixPrimeiro->fresh());

    expect($primeiro->fresh())->status->toBe('pago')->precisa_atencao->toBeTrue()
        ->and($primeiro->historico()->reorder('id', 'desc')->value('observacao'))->toContain('Sem estoque para todas as peças')
        ->and(Variacao::find($p)->estoque_fisico)->toBe(0);

    $this->actingAs(Usuario::factory()->create())
        ->get(route('admin.pedidos.index', ['atencao' => 1]))->assertOk()->assertSee($primeiro->codigo)->assertDontSee($segundo->codigo);
});

// ---- Cartão no simulador ----

it('cartão parcelado cobra os juros da tabela; recusa deixa tentar de novo', function () {
    app(Configuracoes::class)->salvar(['parcelas_maximo' => 6, 'parcela_minima_centavos' => 2000]);
    TabelaJuros::create(['parcelas' => 3, 'percentual_centesimos' => 450]);
    $camiseta = lojaProduto('Camiseta', ['P' => 2]);
    $cobranca = pedidoDe(finalizar(dadosCheckout([linhaDe($camiseta, 'P', 2)]))->assertOk())->cobranca;

    $this->get(route('loja.pagamento', $cobranca))->assertOk()->assertSee('Cartão de crédito');

    $this->postJson(route('loja.pagamento.cartao', $cobranca), ['parcelas' => 3, 'resultado' => 'recusado'])
        ->assertOk()->assertJsonPath('cartao.status', 'recusado')->assertJsonPath('status', 'aberta');
    $this->postJson(route('loja.pagamento.cartao', $cobranca), ['parcelas' => 2])
        ->assertStatus(422); // 2x não está na tabela
    $this->postJson(route('loja.pagamento.cartao', $cobranca), ['parcelas' => 3])
        ->assertOk()->assertJsonPath('status', 'paga');

    $aprovado = Pagamento::where('status', 'aprovado')->sole();
    // 4,5% de R$ 119,80 = 5,391 → R$ 5,39
    expect($aprovado)->parcelas->toBe(3)->juros_centavos->toBe(539)->valor_bruto_centavos->toBe(12519)->valor_base_centavos->toBe(11980)
        ->and(Pagamento::count())->toBe(2)
        ->and($cobranca->pedidos()->sole()->status)->toBe('pago');
});

it('o simulador não existe fora do ambiente local', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 1]);
    $cobranca = pedidoDe(finalizar(dadosCheckout([linhaDe($camiseta, 'P')]))->assertOk())->cobranca;
    $this->postJson(route('loja.pagamento.pix', $cobranca))->assertOk();

    app()['env'] = 'production';
    try {
        expect(app(ConfiguracaoPagamento::class)->disponivel())->toBeFalse();
        // fora de "testing" o Laravel volta a exigir o token CSRF; aqui só interessa a rota
        $this->withoutMiddleware(PreventRequestForgery::class)
            ->postJson(route('loja.pagamento.simular', $cobranca), ['resultado' => 'aprovado'])->assertNotFound();
    } finally {
        app()['env'] = 'testing';
    }

    expect($cobranca->fresh()->status)->toBe('pendente');
});

it('mostra a faixa de modo teste na loja só fora de produção', function () {
    $this->get(route('loja.inicio'))->assertSee('Modo teste');

    app(Configuracoes::class)->salvar(['pagamento_ambiente' => 'producao']);
    $this->get(route('loja.inicio'))->assertDontSee('Modo teste');
});

it('link de pagamento inexistente dá 404', function () {
    $this->get('/pagamento/'.str_repeat('x', 48))->assertNotFound();
});

it('ações do cliente não herdam a sessão do painel aberta no mesmo navegador', function () {
    $this->actingAs(Usuario::factory()->create());
    $camiseta = lojaProduto('Camiseta', ['P' => 1]);
    $pedido = pedidoDe(finalizar(dadosCheckout([linhaDe($camiseta, 'P')]))->assertOk());
    $this->postJson(route('loja.pagamento.pix', $pedido->cobranca))->assertOk();
    $this->postJson(route('loja.pagamento.simular', $pedido->cobranca), ['resultado' => 'aprovado'])->assertOk();

    expect($pedido->historico()->pluck('usuario_id')->filter()->all())->toBe([])
        ->and(MovimentacaoEstoque::where('pedido_id', $pedido->id)->sole()->usuario_id)->toBeNull();
});
