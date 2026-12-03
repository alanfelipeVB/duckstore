<?php

use App\Models\Auditoria;
use App\Models\Configuracao;
use App\Models\Pedido;
use App\Models\Usuario;
use App\Modulos\Conteudo\Configuracoes;
use App\Modulos\Estoque\Estoque;
use App\Modulos\Pagamentos\ConfiguracaoPagamento;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

beforeEach(function () {
    $this->actingAs(Usuario::factory()->create());
});

function pedidoParaAdmin(): Pedido
{
    $camiseta = lojaProduto('Camiseta', ['P' => 1]);
    auth()->logout();
    $url = test()->postJson(route('loja.checkout.finalizar'), [
        'itens' => [['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta, 'P'), 'quantidade' => 1]],
        'nome' => 'Ana Souza', 'email' => 'ana@x.com', 'whatsapp' => '38999991234', 'curso' => 'Odonto', 'periodo' => '1º', 'aceite_termos' => true,
    ])->assertOk()->json('url');
    test()->actingAs(Usuario::factory()->create());

    return Pedido::latest('id')->first();
}

it('lista, busca e mostra o pedido', function () {
    $pedido = pedidoParaAdmin();

    $this->get(route('admin.pedidos.index'))->assertOk()->assertSee($pedido->codigo)->assertSee('Ana Souza')->assertSee('Aguardando pagamento');
    $this->get(route('admin.pedidos.index', ['busca' => 'ninguem']))->assertOk()->assertDontSee($pedido->codigo);
    $this->get(route('admin.pedidos.index', ['status' => 'pago']))->assertOk()->assertDontSee($pedido->codigo);
    $this->get(route('admin.pedidos.show', $pedido))->assertOk()->assertSee('ana@x.com')->assertSee('Cancelar pedido não pago');
});

it('cancela pedido não pago, libera as peças e registra na auditoria', function () {
    $pedido = pedidoParaAdmin();
    $variacao = $pedido->itens()->first()->variacao;
    expect(app(Estoque::class)->disponivel($variacao))->toBe(0);

    $this->patch(route('admin.pedidos.cancelar', $pedido), ['motivo' => 'Cliente desistiu'])->assertRedirect(route('admin.pedidos.show', $pedido));

    expect($pedido->fresh())->status->toBe('cancelado')->motivo_cancelamento->toBe('Cliente desistiu')
        ->and($pedido->cobranca->fresh()->status)->toBe('cancelada')
        ->and(app(Estoque::class)->disponivel($variacao->fresh()))->toBe(1)
        ->and(Auditoria::where('acao', 'pedido_cancelado')->where('entidade_id', $pedido->id)->exists())->toBeTrue();

    $this->patch(route('admin.pedidos.cancelar', $pedido), ['motivo' => 'de novo'])->assertSessionHasErrors('motivo');
});

it('guarda os tokens do Mercado Pago criptografados e nunca os mostra', function () {
    $this->get(route('admin.pagamentos.edit'))->assertOk()->assertSee('Simulador')->assertSee(url('/webhooks/mercado-pago'));

    $this->put(route('admin.pagamentos.update'), [
        'pagamento_ambiente' => 'teste',
        'mp_teste_public_key' => 'TEST-chave-publica',
        'mp_teste_access_token' => 'TEST-1234-segredo',
        'pagamento_pix_ativo' => '1',
        'pagamento_cartao_ativo' => '1',
        'troca_prazo_dias' => 7,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $bruto = Configuracao::where('chave', 'mp_teste_access_token')->sole();
    expect($bruto->criptografado)->toBeTrue()
        ->and(json_encode($bruto->getAttributes()))->not->toContain('TEST-1234-segredo')
        ->and(app(Configuracoes::class)->segredo('mp_teste_access_token'))->toBe('TEST-1234-segredo')
        ->and(Auditoria::where('entidade_tipo', 'configuracao')->get()->toJson())->not->toContain('TEST-1234-segredo')
        ->and(app(ConfiguracaoPagamento::class))->disponivel()->toBeTrue()->modoTeste()->toBeTrue()->publicKey()->toBe('TEST-chave-publica');

    $this->get(route('admin.pagamentos.edit'))->assertOk()->assertDontSee('TEST-1234-segredo')->assertSee('(cadastrado)');

    // vazio mantém; marcar "apagar" remove
    $this->put(route('admin.pagamentos.update'), ['pagamento_ambiente' => 'teste', 'pagamento_pix_ativo' => '1', 'troca_prazo_dias' => 7]);
    expect(app(Configuracoes::class)->segredo('mp_teste_access_token'))->toBe('TEST-1234-segredo');
    $this->put(route('admin.pagamentos.update'), ['pagamento_ambiente' => 'teste', 'pagamento_pix_ativo' => '1', 'troca_prazo_dias' => 7, 'remover' => ['mp_teste_access_token']]);
    expect(app(Configuracoes::class)->segredo('mp_teste_access_token'))->toBeNull()
        ->and(app(ConfiguracaoPagamento::class)->disponivel())->toBeFalse();
});

it('valida o formato das credenciais e exige uma forma de pagamento', function () {
    $this->put(route('admin.pagamentos.update'), [
        'pagamento_ambiente' => 'producao', 'mp_producao_access_token' => 'TEST-errado', 'troca_prazo_dias' => 7,
        'pagamento_pix_ativo' => '1',
    ])->assertSessionHasErrors(['mp_producao_access_token' => 'O Access Token de produção começa com APP_USR-.']);

    $this->put(route('admin.pagamentos.update'), ['pagamento_ambiente' => 'teste', 'pagamento_pix_ativo' => '0', 'pagamento_cartao_ativo' => '0', 'troca_prazo_dias' => 7])
        ->assertSessionHasErrors('pagamento_pix_ativo');
});

it('o simulador não aparece como opção em produção', function () {
    app()['env'] = 'production';
    try {
        $this->get(route('admin.pagamentos.edit'))->assertOk()->assertDontSee('Simulador (só');
        $this->withoutMiddleware(PreventRequestForgery::class)
            ->put(route('admin.pagamentos.update'), ['pagamento_ambiente' => 'simulador', 'pagamento_pix_ativo' => '1', 'troca_prazo_dias' => 7])
            ->assertSessionHasErrors('pagamento_ambiente');
    } finally {
        app()['env'] = 'testing';
    }
});
