<?php

use App\Models\Campanha;
use App\Models\Cobranca;
use App\Models\Produto;
use App\Modulos\Catalogo\GeradorDeVariacoes;
use App\Modulos\Estoque\Estoque;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Unit');

// ---- Ajudantes compartilhados (loja, carrinho e cupons) ----

/** Produto de pronta entrega ativo com estoque por tamanho (ex.: ['P' => 5, 'M' => 0]). */
function lojaProduto(string $nome, array $estoques = ['Único' => 5], array $dados = []): Produto
{
    $produto = Produto::create(['tipo' => 'estoque', 'nome' => $nome, 'preco_centavos' => 5990, 'ativo' => true, ...$dados]);

    if (array_keys($estoques) === ['Único']) {
        $produto->variacoes()->create(['ordem' => 1]);
    } else {
        app(GeradorDeVariacoes::class)->gerar($produto, array_keys($estoques), [], []);
    }

    foreach ($produto->variacoes()->get() as $variacao) {
        $quantidade = $estoques[$variacao->tamanho ?: 'Único'] ?? 0;
        if ($quantidade > 0 && $produto->tipo === 'estoque') {
            app(Estoque::class)->entrada($variacao, $quantidade);
        }
    }

    return $produto->fresh();
}

function lojaKit(array $componentes, array $dados = []): Produto
{
    $kit = Produto::create(['tipo' => 'estoque', 'nome' => 'Kit Calouro', 'preco_centavos' => 9900, 'ativo' => true, 'eh_kit' => true, ...$dados]);
    foreach ($componentes as $componente) {
        $kit->itensKit()->create(['componente_produto_id' => $componente->id, 'quantidade' => 1]);
    }

    return $kit;
}

/** Campanha publicada com reservas abertas (passe datas para outros momentos). */
function lojaCampanha(array $dados = [], string $status = 'aberta'): Campanha
{
    $campanha = Campanha::create([
        'nome' => 'Moletons 2027',
        'reservas_abrem_em' => now()->subDay(),
        'data_x' => now()->addDays(7),
        'data_y' => now()->addDays(14),
        'data_y_original' => $dados['data_y'] ?? now()->addDays(14),
        ...$dados,
    ]);
    $campanha->forceFill(['status' => $status])->save();

    return $campanha->fresh();
}

/** Produto de encomenda numa campanha (a campanha é criada se não vier). */
function lojaEncomenda(string $nome, ?Campanha $campanha = null, array $tamanhos = [], array $dados = []): Produto
{
    $campanha ??= lojaCampanha();
    $produto = Produto::create(['tipo' => 'encomenda', 'campanha_id' => $campanha->id, 'nome' => $nome, 'preco_centavos' => 8990, 'ativo' => true, ...$dados]);
    if ($tamanhos === []) {
        $produto->variacoes()->create(['ordem' => 1]);
    } else {
        app(GeradorDeVariacoes::class)->gerar($produto, $tamanhos, [], []);
    }

    return $produto->fresh();
}

/** Conferência do carrinho pela rota pública. */
function conferir(array $itens): array
{
    return test()->postJson(route('loja.carrinho.conferir'), ['itens' => $itens])->assertOk()->json();
}

function variacaoDe(Produto $produto, string $tamanho = ''): int
{
    return $produto->variacoes()->where('tamanho', $tamanho)->value('id');
}

/** Reserva de encomenda pela loja (M9). */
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

// Ciclo da campanha (M9b)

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
