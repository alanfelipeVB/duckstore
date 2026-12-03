<?php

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

function variacaoDe(Produto $produto, string $tamanho = ''): int
{
    return $produto->variacoes()->where('tamanho', $tamanho)->value('id');
}
