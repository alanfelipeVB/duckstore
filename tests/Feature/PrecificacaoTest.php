<?php

use App\Models\Cupom;
use App\Models\Produto;
use App\Models\TabelaJuros;
use App\Modulos\Conteudo\Configuracoes;
use App\Modulos\Cupons\Cupons;
use App\Modulos\Precificacao\Calculadora;
use App\Modulos\Precificacao\Juros;
use Illuminate\Support\Carbon;

function juros(array $tabela, int $maximo = 6, int $minima = 2000): Juros
{
    app(Configuracoes::class)->salvar(['parcelas_maximo' => $maximo, 'parcela_minima_centavos' => $minima]);
    foreach ($tabela as $parcelas => $centesimos) {
        TabelaJuros::create(['parcelas' => $parcelas, 'percentual_centesimos' => $centesimos]);
    }

    return app(Juros::class);
}

function cupom(array $dados = []): Cupom
{
    return Cupom::create(['codigo' => 'PATAO10', 'tipo' => 'percentual', 'valor' => 1000, 'ativo' => true, ...$dados]);
}

function avaliar(string $codigo, array $itens, ?string $email = null, ?Carbon $agora = null)
{
    return app(Cupons::class)->avaliar($codigo, $itens, $email, $agora);
}

// ---- Juros ----

it('com a tabela vazia só oferece à vista', function () {
    $juros = juros([]);

    expect($juros->opcoes(50000))->toHaveCount(1)
        ->and($juros->opcoes(50000)[0])->toMatchArray(['parcelas' => 1, 'juros' => 0, 'total' => 50000, 'valor_parcela' => 50000])
        ->and($juros->maiorOpcao(50000))->toBeNull();
});

it('calcula juros sobre o total, meio para cima, e a parcela arredondada para cima', function () {
    $juros = juros([2 => 0, 3 => 450]);

    // 4,5% de R$ 89,90 = 4,0455 → R$ 4,05; total 93,95 em 3x = 31,316… → 31,32
    expect($juros->calcular(8990, 3))->toMatchArray(['parcelas' => 3, 'percentual' => 450, 'juros' => 405, 'total' => 9395, 'valor_parcela' => 3132])
        ->and($juros->calcular(8990, 2))->toMatchArray(['juros' => 0, 'total' => 8990, 'valor_parcela' => 4495]);
});

it('respeita o máximo de parcelas e a parcela mínima', function () {
    $juros = juros([2 => 0, 3 => 300, 4 => 400, 8 => 800], maximo: 6, minima: 2000);

    // R$ 70: 3x de 24,03 passa; 4x de 18,20 fica abaixo do mínimo; 8x passa do máximo.
    expect(collect($juros->opcoes(7000))->pluck('parcelas')->all())->toBe([1, 2, 3])
        ->and($juros->maiorOpcao(7000))->parcelas->toBe(3)
        ->and(fn () => $juros->calcular(7000, 4))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $juros->calcular(7000, 8))->toThrow(InvalidArgumentException::class);
});

// ---- Calculadora (RN-53) ----

it('segue a ordem subtotal − cupom − desconto manual + juros', function () {
    juros([2 => 500]);

    expect(app(Calculadora::class)->calcular(20000, 2000, 1000, 2))->toBe([
        'subtotal' => 20000, 'desconto_cupom' => 2000, 'desconto_manual' => 1000, 'total' => 17000,
        'parcelas' => 2, 'juros' => 850, 'valor_pago' => 17850,
    ]);
});

it('nunca deixa o total negativo', function () {
    juros([]);

    $conta = app(Calculadora::class)->calcular(5000, 4000, 3000);

    expect($conta)->toMatchArray(['desconto_cupom' => 4000, 'desconto_manual' => 1000, 'total' => 0, 'valor_pago' => 0])
        ->and(fn () => app(Calculadora::class)->calcular(5000, -1))->toThrow(InvalidArgumentException::class);
});

// ---- Cupons ----

it('aplica percentual meio para cima e fixo limitado ao valor dos itens', function () {
    cupom(['codigo' => 'DEZ', 'valor' => 1000]);
    cupom(['codigo' => 'FIXO50', 'tipo' => 'fixo', 'valor' => 5000]);

    expect(avaliar('dez', [['produto_id' => 1, 'subtotal' => 8995]]))->valido->toBeTrue()->desconto->toBe(900) // 899,5 → 900
        ->and(avaliar(' fixo50 ', [['produto_id' => 1, 'subtotal' => 3000]]))->desconto->toBe(3000);
});

it('recusa cupom inexistente, inativo, fora do período ou esgotado com a mensagem certa', function () {
    cupom(['codigo' => 'OFF', 'ativo' => false]);
    cupom(['codigo' => 'FUTURO', 'inicia_em' => now()->addDay()]);
    cupom(['codigo' => 'VELHO', 'termina_em' => now()->subMinute()]);
    $itens = [['produto_id' => 1, 'subtotal' => 10000]];

    expect(avaliar('NADA', $itens)->motivo)->toBe('Cupom não encontrado.')
        ->and(avaliar('OFF', $itens)->motivo)->toBe('Cupom não encontrado.')
        ->and(avaliar('FUTURO', $itens)->motivo)->toBe('Este cupom ainda não começou a valer.')
        ->and(avaliar('FUTURO', $itens, agora: now()->addDays(2))->valido)->toBeTrue()
        ->and(avaliar('VELHO', $itens)->motivo)->toBe('Este cupom expirou.');
});

it('exige o valor mínimo', function () {
    cupom(['valor_minimo_centavos' => 10000]);

    expect(avaliar('PATAO10', [['produto_id' => 1, 'subtotal' => 9999]])->motivo)->toBe('Este cupom vale para compras a partir de R$ 100,00.')
        ->and(avaliar('PATAO10', [['produto_id' => 1, 'subtotal' => 10000]])->valido)->toBeTrue();
});

it('em cupom de produtos específicos, mínimo e desconto contam só esses itens', function () {
    $moletom = Produto::create(['tipo' => 'estoque', 'nome' => 'Moletom', 'preco_centavos' => 12000]);
    $caneca = Produto::create(['tipo' => 'estoque', 'nome' => 'Caneca', 'preco_centavos' => 3000]);
    $c = cupom(['valor_minimo_centavos' => 10000]);
    $c->produtos()->attach($moletom);

    expect(avaliar('PATAO10', [['produto_id' => $caneca->id, 'subtotal' => 30000]])->motivo)->toBe('Este cupom não vale para os itens do carrinho.')
        ->and(avaliar('PATAO10', [['produto_id' => $moletom->id, 'subtotal' => 9000], ['produto_id' => $caneca->id, 'subtotal' => 30000]])->motivo)
        ->toBe('Este cupom vale para compras a partir de R$ 100,00 nos produtos da promoção.')
        ->and(avaliar('PATAO10', [['produto_id' => $moletom->id, 'subtotal' => 12000], ['produto_id' => $caneca->id, 'subtotal' => 30000]])->desconto)->toBe(1200);
});

it('regras por e-mail ficam pendentes sem e-mail e valem quando ele é informado', function () {
    $c = cupom(['limite_por_email' => 1]);
    $c->emails()->create(['email' => 'socio@atletica.com']);
    $itens = [['produto_id' => 1, 'subtotal' => 10000]];

    expect(avaliar('PATAO10', $itens))->valido->toBeTrue()->dependeDoEmail->toBeTrue()
        ->and(avaliar('PATAO10', $itens, 'outro@x.com')->motivo)->toBe('Este cupom não vale para o e-mail informado.')
        ->and(avaliar('PATAO10', $itens, ' Socio@Atletica.com '))->valido->toBeTrue()->dependeDoEmail->toBeFalse();
});

// ---- Carrinho com cupom ----

it('o carrinho mostra o desconto do cupom e o maior parcelamento', function () {
    juros([2 => 0, 3 => 300]);
    $camiseta = lojaProduto('Camiseta', ['P' => 5]);
    cupom();
    $linha = ['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta, 'P'), 'quantidade' => 2];

    $resposta = $this->postJson(route('loja.carrinho.conferir'), ['itens' => [$linha], 'cupom' => 'patao10'])->assertOk()->json();

    expect($resposta)->subtotal->toBe(11980)->desconto->toBe(1198)->total->toBe(10782)
        ->and($resposta['cupom'])->toMatchArray(['codigo' => 'PATAO10', 'valido' => true, 'desconto' => 1198])
        ->and($resposta['parcelamento'])->toBe(['parcelas' => 3, 'valor_parcela' => 3702]); // 107,82 + 3% (3,23) = 111,05 / 3

    $invalido = $this->postJson(route('loja.carrinho.conferir'), ['itens' => [$linha], 'cupom' => 'XYZ'])->json();
    expect($invalido)->desconto->toBe(0)->total->toBe(11980)
        ->and($invalido['cupom'])->toMatchArray(['valido' => false, 'mensagem' => 'Cupom não encontrado.']);
});

it('no carrinho, cupom com regra de e-mail avisa que será confirmado no checkout', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 5]);
    cupom()->emails()->create(['email' => 'a@b.com']);

    $resposta = $this->postJson(route('loja.carrinho.conferir'), [
        'itens' => [['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta, 'P'), 'quantidade' => 1]],
        'cupom' => 'PATAO10',
    ])->json();

    expect($resposta['cupom'])->toMatchArray(['valido' => true, 'depende_do_email' => true, 'mensagem' => 'Cupom com regra por e-mail: será confirmado no checkout.']);
});
