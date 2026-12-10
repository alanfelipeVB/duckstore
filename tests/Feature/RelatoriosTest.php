<?php

use App\Models\Cobranca;
use App\Models\Pedido;
use App\Models\Usuario;
use App\Modulos\Relatorios\Periodo;
use App\Modulos\Relatorios\Relatorios;
use App\Modulos\Relatorios\Tabela;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

// M13: painel inicial, relatórios e exportação.

beforeEach(function () {
    Mail::fake();
    Storage::fake('local');
    $this->admin = Usuario::factory()->create(['nome' => 'Ana Admin']);
});

/** Compra de pronta entrega pela loja, paga com Pix no simulador. */
function compraPagaNaLoja(array $itens, string $email = 'bia@x.com', array $extra = []): Pedido
{
    reservar(dadosReserva($itens, ['email' => $email, ...$extra]))->assertOk();
    $pedido = Pedido::where('cliente_email', $email)->latest('id')->first();
    pagarComPix($pedido->cobranca)->assertOk();

    return $pedido->fresh();
}

function linhaDoRelatorio(Tabela $tabela, string $primeira): ?array
{
    return collect($tabela->linhas)->first(fn ($l) => $l[0] === $primeira);
}

/** Com o simulador tudo nasce como teste (RN-64): aqui os pedidos passam a contar como reais. */
function pedidosComoProducao(): void
{
    Pedido::query()->update(['teste' => false]);
    Cobranca::query()->update(['teste' => false]);
}

function marcarComoTeste(Pedido $pedido): void
{
    Pedido::whereKey($pedido->id)->update(['teste' => true]);
    Cobranca::whereKey($pedido->cobranca_id)->update(['teste' => true]);
}

it('painel inicial: vendas de hoje e do mês, a receber agora, reservado e campanhas', function () {
    $camiseta = lojaProduto('Camiseta', ['Único' => 10]);
    $moletom = lojaEncomenda('Moletom');
    compraPagaNaLoja([['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta), 'quantidade' => 2]]);
    reservar(dadosReserva([['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta), 'quantidade' => 1]], ['email' => 'caio@x.com']))->assertOk();
    reservar(dadosReserva([linhaEncomenda($moletom)], ['email' => 'dani@x.com']))->assertOk();
    pedidosComoProducao();

    $resposta = $this->actingAs($this->admin)->get(route('admin.painel'))->assertOk()
        ->assertSee('Vendas hoje')->assertSee('R$ 119,80')->assertSee('Moletons 2027');
    $dados = $resposta->viewData('dados');

    expect($dados['hoje'])->toBe(['quantidade' => 1, 'valor' => 11980])
        ->and($dados['mes'])->toBe(['quantidade' => 1, 'valor' => 11980])
        ->and($dados['recebido_mes'])->toBe(11980)
        ->and($dados['a_receber'])->toBe(['quantidade' => 1, 'valor' => 5990])
        ->and($dados['reservado'])->toBe(['quantidade' => 1, 'valor' => 8990])
        ->and($dados['campanhas']->sole()->reservas)->toBe(1);
});

it('venda conta na data do pagamento, não na data do pedido', function () {
    $this->travelTo(now()->setDate(2026, 12, 10)->setTime(10, 0));
    $moletom = lojaEncomenda('Moletom', lojaCampanha(['data_x' => now()->addDays(25), 'data_y' => now()->addDays(35)]));
    reservar(dadosReserva([linhaEncomenda($moletom)]))->assertOk();

    $relatorios = app(Relatorios::class);
    $dezembro = Periodo::mesAtual();
    expect($relatorios->pedidosPagos($dezembro)->count())->toBe(0);

    fecharReservas();
    pagarComPix(Cobranca::sole())->assertOk();
    pedidosComoProducao();

    expect(now()->month)->toBe(1)
        ->and($relatorios->pedidosPagos($dezembro)->count())->toBe(0)
        ->and($relatorios->pedidosPagos(Periodo::mesAtual())->count())->toBe(1);
});

it('pedidos de teste ficam fora, salvo com "Incluir pedidos de teste"', function () {
    $camiseta = lojaProduto('Camiseta', ['Único' => 10]);
    $item = [['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta), 'quantidade' => 1]];
    compraPagaNaLoja($item);
    $deTeste = compraPagaNaLoja($item, 'teste@x.com');
    pedidosComoProducao();
    marcarComoTeste($deTeste);

    $relatorios = app(Relatorios::class);
    expect($relatorios->pedidosPagos(Periodo::mesAtual())->count())->toBe(1)
        ->and($relatorios->pedidosPagos(Periodo::mesAtual(true))->count())->toBe(2)
        ->and(linhaDoRelatorio($relatorios->resumo(Periodo::mesAtual())[0], 'Recebido (bruto, com juros)')[2])->toBe(5990);

    $this->actingAs($this->admin)->get(route('admin.painel', ['teste' => 1]))->assertOk()->assertSee('R$ 119,80');
});

it('estorno entra numa linha própria, na data em que aconteceu', function () {
    $camiseta = lojaProduto('Camiseta', ['Único' => 10]);
    $pedido = compraPagaNaLoja([['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta), 'quantidade' => 1]]);
    pedidosComoProducao();
    $this->travel(1)->month();
    $this->actingAs($this->admin)->post(route('admin.pedidos.estornar', $pedido), ['motivo' => 'Desistiu'])->assertSessionHas('sucesso');

    $relatorios = app(Relatorios::class);
    $resumoDoMes = $relatorios->resumo(Periodo::mesAtual())[0];
    $resumoDoMesDaVenda = $relatorios->resumo(Periodo::de(now()->subMonth()->startOfMonth()->toDateString(), now()->subMonth()->endOfMonth()->toDateString()))[0];

    expect(linhaDoRelatorio($resumoDoMesDaVenda, 'Vendas (pedidos pagos)'))->toBe(['Vendas (pedidos pagos)', 1, 5990])
        ->and(linhaDoRelatorio($resumoDoMesDaVenda, 'Estornos e devoluções'))->toBe(['Estornos e devoluções', 0, 0])
        ->and(linhaDoRelatorio($resumoDoMes, 'Vendas (pedidos pagos)'))->toBe(['Vendas (pedidos pagos)', 0, 0])
        ->and(linhaDoRelatorio($resumoDoMes, 'Estornos e devoluções'))->toBe(['Estornos e devoluções', 1, -5990]);
});

it('relatórios por produto, forma de pagamento, curso e descontos manuais com justificativa', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 5, 'M' => 5]);
    compraPagaNaLoja([['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta, 'M'), 'quantidade' => 2]]);
    $this->actingAs($this->admin)->post(route('admin.vendas.store'), [
        'tipo' => 'estoque', 'nome' => 'Rui Costa', 'curso' => 'Medicina', 'periodo' => '5º',
        'itens' => json_encode([['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta, 'P'), 'quantidade' => 1]]),
        'metodo' => 'dinheiro', 'pago_em' => now()->toDateString(), 'entregue' => '1',
        'desconto_manual' => '10,00', 'justificativa_desconto' => 'Diretoria',
    ])->assertRedirect();
    pedidosComoProducao();

    $relatorios = app(Relatorios::class);
    $mes = Periodo::mesAtual();

    expect($relatorios->porProduto($mes)->linhas)->toBe([['Camiseta', 'M', 2, 11980], ['Camiseta', 'P', 1, 5990]])
        ->and($relatorios->porCurso($mes)->linhas)->toBe([['Medicina', '5º', 1, 4990], ['Odontologia', '2º', 1, 11980]])
        ->and(collect($relatorios->porFormaDePagamento($mes)->linhas)->pluck(0)->all())->toBe(['Dinheiro (direto à atlética)', 'PIX (simulador)'])
        ->and($relatorios->cuponsEDescontos($mes)[1]->linhas[0])->toMatchArray([2 => 'Rui Costa', 3 => 'Diretoria', 4 => 'Ana Admin', 5 => 1000]);

    foreach (array_keys(Relatorios::ABAS) as $aba) {
        $this->get(route('admin.relatorios.index', ['aba' => $aba]))->assertOk();
    }
    $this->get(route('admin.relatorios.index', ['aba' => 'descontos']))->assertSee('Diretoria')->assertSee('R$ 10,00');
});

it('exporta em CSV (Excel em português) e em .xlsx', function () {
    $camiseta = lojaProduto('Camiseta', ['Único' => 10]);
    compraPagaNaLoja([['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta), 'quantidade' => 1]]);
    pedidosComoProducao();
    $this->actingAs($this->admin);

    $csv = $this->get(route('admin.relatorios.exportar', ['formato' => 'csv', 'aba' => 'produtos']))
        ->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->getContent();
    expect($csv)->toStartWith("\xEF\xBB\xBF")->toContain('Produto;Variação;Quantidade;"Valor dos itens"')->toContain('Camiseta;Único;1;59,90');

    $xlsx = $this->get(route('admin.relatorios.exportar', ['formato' => 'xlsx', 'aba' => 'financeiro']))->assertOk()->assertDownload();
    expect(file_get_contents($xlsx->baseResponse->getFile()->getPathname()))->toStartWith('PK');

    $this->get(route('admin.relatorios.exportar', ['formato' => 'pdf']))->assertNotFound();
});

it('alerta de prontos não retirados só depois de 7 dias, o mais antigo primeiro', function () {
    $camiseta = lojaProduto('Camiseta', ['Único' => 10]);
    $item = [['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta), 'quantidade' => 1]];
    $this->travelTo(now()->subDays(10));
    $antigo = compraPagaNaLoja($item, 'a@x.com');
    $this->travelBack();
    $this->travelTo(now()->subDays(8));
    $medio = compraPagaNaLoja($item, 'b@x.com');
    $this->travelBack();
    compraPagaNaLoja($item, 'c@x.com');
    pedidosComoProducao();

    $parados = $this->actingAs($this->admin)->get(route('admin.painel'))->assertOk()->viewData('dados')['alertas']['parados'];

    expect($parados->pluck('pedido.id')->all())->toBe([$antigo->id, $medio->id])
        ->and($parados->first()['dias'])->toBe(10);
});
