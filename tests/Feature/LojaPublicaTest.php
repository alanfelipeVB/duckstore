<?php

use App\Models\Categoria;
use App\Models\Produto;
use App\Modulos\Catalogo\GeradorDeVariacoes;
use App\Modulos\Catalogo\Vitrine;
use App\Modulos\Estoque\Estoque;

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

function variacaoDe(Produto $produto, string $tamanho = ''): int
{
    return $produto->variacoes()->where('tamanho', $tamanho)->value('id');
}

// ---- Vitrine ----

it('mostra só produtos ativos e montados', function () {
    lojaProduto('Camiseta Visível');
    lojaProduto('Rascunho', dados: ['ativo' => false]);
    Produto::create(['tipo' => 'estoque', 'nome' => 'Sem variação', 'preco_centavos' => 100, 'ativo' => true]);
    lojaProduto('Excluída')->delete();
    lojaKit([], ['nome' => 'Kit vazio']);

    $this->get(route('loja.pronta-entrega'))->assertOk()
        ->assertSee('Camiseta Visível')
        ->assertDontSee('Rascunho')->assertDontSee('Sem variação')->assertDontSee('Excluída')->assertDontSee('Kit vazio');

    $this->get(route('loja.produto', 'rascunho'))->assertNotFound();
});

it('calcula a situação sem expor a quantidade', function () {
    $vitrine = app(Vitrine::class);

    expect($vitrine->situacao(lojaProduto('A', ['P' => 10, 'M' => 0])))->toBe(Vitrine::DISPONIVEL)
        ->and($vitrine->situacao(lojaProduto('B', ['P' => 2, 'M' => 1])))->toBe(Vitrine::ULTIMAS) // 3 = limite padrão
        ->and($vitrine->situacao(lojaProduto('C', ['P' => 0])))->toBe(Vitrine::ESGOTADO)
        ->and($vitrine->situacao(lojaProduto('D', dados: ['tipo' => 'encomenda'])))->toBe(Vitrine::EM_BREVE);

    $pagina = $this->get(route('loja.produto', 'a'))->assertOk();
    $dados = $pagina->viewData('dados');
    expect($dados['variacoes'][0])->not->toHaveKey('estoque_fisico')
        ->and(collect($dados['variacoes'])->pluck('situacao', 'tamanho')->all())->toBe(['P' => 'disponivel', 'M' => 'esgotado']);
    $pagina->assertDontSee('"estoque_fisico"', false);
});

it('kit fica esgotado quando uma peça não tem nenhuma opção disponível', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 3]);
    $bone = lojaProduto('Boné', ['Único' => 0]);
    $vitrine = app(Vitrine::class);

    $kit = lojaKit([$camiseta, $bone]);
    expect($vitrine->situacao($vitrine->porSlug($kit->slug)))->toBe(Vitrine::ESGOTADO);

    app(Estoque::class)->entrada($bone->variacoes()->first(), 1);
    expect($vitrine->situacao($vitrine->porSlug($kit->slug)))->toBe(Vitrine::DISPONIVEL);
});

it('peça usada só em kit pode ficar inativa sem esconder o kit', function () {
    $camiseta = lojaProduto('Camiseta do kit', dados: ['ativo' => false]);
    $kit = lojaKit([$camiseta]);

    $this->get(route('loja.produto', $kit->slug))->assertOk()->assertSee('Camiseta do kit');
    $this->get(route('loja.produto', $camiseta->slug))->assertNotFound();
});

it('filtra por categoria, tamanho, kits, busca e ordena por preço', function () {
    $camisetas = Categoria::create(['nome' => 'Camisetas', 'slug' => 'camisetas', 'ativo' => true]);
    Categoria::create(['nome' => 'Vazia', 'slug' => 'vazia', 'ativo' => true]);
    $barata = lojaProduto('Camiseta Barata', ['P' => 1, 'GG' => 1], ['categoria_id' => $camisetas->id, 'preco_centavos' => 3000]);
    lojaProduto('Moletom Caro', ['M' => 1], ['preco_centavos' => 15000]);
    lojaKit([$barata]);

    $nomes = fn ($resposta) => $resposta->viewData('produtos')->pluck('nome')->all();

    expect($nomes($this->get(route('loja.pronta-entrega', ['categoria' => 'camisetas']))))->toBe(['Camiseta Barata'])
        ->and($nomes($this->get(route('loja.pronta-entrega', ['tamanho' => 'gg']))))->toBe(['Camiseta Barata', 'Kit Calouro'])
        ->and($nomes($this->get(route('loja.pronta-entrega', ['kits' => 1]))))->toBe(['Kit Calouro'])
        ->and($nomes($this->get(route('loja.pronta-entrega', ['busca' => 'mole']))))->toBe(['Moletom Caro'])
        ->and($nomes($this->get(route('loja.pronta-entrega', ['ordem' => 'maior']))))->toBe(['Moletom Caro', 'Kit Calouro', 'Camiseta Barata'])
        ->and($this->get(route('loja.pronta-entrega'))->viewData('categorias')->pluck('nome')->all())->toBe(['Camisetas']);

    $this->get(route('loja.pronta-entrega', ['ordem' => 'invalida']))->assertSessionHasErrors('ordem');
});

it('encomenda aparece como em breve, sem botão de compra', function () {
    $jaleco = lojaProduto('Jaleco Bordado', dados: ['tipo' => 'encomenda']);
    $jaleco->camposPersonalizacao()->create(['rotulo' => 'Nome bordado', 'tipo' => 'texto', 'max_caracteres' => 20, 'ordem' => 1]);

    $this->get(route('loja.encomendas'))->assertOk()->assertSee('Jaleco Bordado')->assertSee('em breve');
    $this->get(route('loja.produto', $jaleco->slug))->assertOk()
        ->assertSee('Reservas em breve')->assertSee('Nome bordado')->assertSee('até 20 caracteres')
        ->assertDontSee('Adicionar ao carrinho');
    $this->get(route('loja.pronta-entrega'))->assertDontSee('Jaleco Bordado');
});

it('página inicial mostra as vitrines e a prévia de link com foto do produto', function () {
    $camiseta = lojaProduto('Camiseta Patão');
    $camiseta->imagens()->create(['caminho' => 'produtos/x/grande.webp', 'caminho_miniatura' => 'produtos/x/mini.webp']);
    lojaProduto('Jaleco', dados: ['tipo' => 'encomenda']);

    $this->get('/')->assertOk()->assertSee('Pronta entrega')->assertSee('Camiseta Patão')->assertSee('Encomendas');

    $this->get(route('loja.produto', $camiseta->slug))
        ->assertSee('<meta property="og:title" content="Camiseta Patão">', false)
        ->assertSee('produtos/x/grande.webp', false)
        ->assertSee('R$ 59,90', false);
});

it('loja vazia mostra o Patão abastecendo', function () {
    $this->get('/')->assertOk()->assertSee('Prateleiras sendo abastecidas');
    $this->get(route('loja.pronta-entrega'))->assertOk()->assertSee('Prateleira vazia');
});

it('404 usa o layout da loja com o Patão', function () {
    $this->get('/nao-existe')->assertNotFound()->assertSee('Página não encontrada')->assertSee('Ir para o início');
});

it('carrinho abre mesmo vazio (o conteúdo vem do aparelho)', function () {
    $this->get(route('loja.carrinho'))->assertOk()->assertSee('Carrinho vazio');
});

// ---- Conferência do carrinho ----

function conferir(array $itens): array
{
    return test()->postJson(route('loja.carrinho.conferir'), ['itens' => $itens])->assertOk()->json();
}

it('confere preço e nome pelo servidor, ignorando o que o aparelho mandar', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 5, 'GG' => 5]);
    $camiseta->variacoes()->where('tamanho', 'GG')->update(['preco_centavos' => 6490]);

    $resposta = conferir([
        ['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta, 'P'), 'quantidade' => 2, 'preco' => 1],
        ['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta, 'GG'), 'quantidade' => 1],
    ]);

    expect($resposta['total'])->toBe(5990 * 2 + 6490)
        ->and($resposta['pode_finalizar'])->toBeTrue()
        ->and($resposta['tipo'])->toBe('estoque')
        ->and($resposta['itens'][1])->detalhe->toBe('GG')->preco_unitario->toBe(6490)->nome->toBe('Camiseta')
        ->and($resposta['itens'][0])->not->toHaveKey('_variacoes');
});

it('soma a mesma variação em várias linhas e dentro de kits antes de conferir o estoque', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 2]);
    $kit = lojaKit([$camiseta]);
    $p = variacaoDe($camiseta, 'P');

    $ok = conferir([
        ['produto_id' => $camiseta->id, 'variacao_id' => $p, 'quantidade' => 1],
        ['produto_id' => $kit->id, 'pecas' => [$p], 'quantidade' => 1],
    ]);
    expect($ok['pode_finalizar'])->toBeTrue()->and($ok['total'])->toBe(5990 + 9900);

    $demais = conferir([
        ['produto_id' => $camiseta->id, 'variacao_id' => $p, 'quantidade' => 2],
        ['produto_id' => $kit->id, 'pecas' => [$p], 'quantidade' => 1],
    ]);
    expect($demais['pode_finalizar'])->toBeFalse()
        ->and(collect($demais['itens'])->pluck('erro')->all())->each->toBe('Não temos essa quantidade. Diminua a quantidade.')
        ->and($demais['total'])->toBe(0);
});

it('aponta item esgotado, removido, encomenda, kit alterado e quantidade inválida', function () {
    $esgotada = lojaProduto('Esgotada', ['P' => 0]);
    $removida = lojaProduto('Removida');
    $removida->update(['ativo' => false]);
    $jaleco = lojaProduto('Jaleco', dados: ['tipo' => 'encomenda']);
    $camiseta = lojaProduto('Camiseta', ['P' => 5, 'M' => 5]);
    $kit = lojaKit([$camiseta]);

    $erros = collect(conferir([
        ['produto_id' => $esgotada->id, 'variacao_id' => variacaoDe($esgotada, 'P'), 'quantidade' => 1],
        ['produto_id' => $removida->id, 'variacao_id' => variacaoDe($removida), 'quantidade' => 1],
        ['produto_id' => $jaleco->id, 'variacao_id' => variacaoDe($jaleco), 'quantidade' => 1],
        ['produto_id' => $kit->id, 'pecas' => [variacaoDe($camiseta, 'P'), variacaoDe($camiseta, 'M')], 'quantidade' => 1],
        ['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta, 'P'), 'quantidade' => 11],
        ['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($esgotada, 'P'), 'quantidade' => 1],
        ['produto_id' => 'abc'],
    ])['itens'])->pluck('erro');

    expect($erros->all())->toBe([
        'Esgotou. Remova do carrinho ou escolha outra opção.',
        'Este produto não está mais à venda.',
        'As reservas deste produto ainda não abriram.',
        'As peças deste kit mudaram. Escolha as opções de novo na página do kit.',
        'Quantidade inválida (de 1 a 10).',
        'Esta opção não está mais disponível. Escolha outra na página do produto.',
        'Este produto não está mais à venda.',
    ]);
});

it('kit não aceita variação de outra peça', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 5]);
    $bone = lojaProduto('Boné');
    $kit = lojaKit([$camiseta]);

    $resposta = conferir([['produto_id' => $kit->id, 'pecas' => [variacaoDe($bone)], 'quantidade' => 1]]);

    expect($resposta['itens'][0]['erro'])->toBe('A opção escolhida para Camiseta não está mais disponível.');
});

it('valida o formato e limita o tamanho do carrinho', function () {
    $this->postJson(route('loja.carrinho.conferir'), [])->assertUnprocessable();
    $this->postJson(route('loja.carrinho.conferir'), ['itens' => array_fill(0, 31, ['produto_id' => 1])])->assertUnprocessable();
    expect(conferir([]))->toMatchArray(['itens' => [], 'total' => 0, 'pode_finalizar' => false]);
});
