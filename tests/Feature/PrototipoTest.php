<?php

it('mostra as páginas do protótipo fora de produção', function (string $url, string $texto) {
    $this->get($url)->assertOk()->assertSee($texto)->assertSee('Protótipo para aprovação');
})->with([
    'início' => ['/prototipo', 'Pronta entrega'],
    'produto de estoque' => ['/prototipo/produto/camiseta-oficial', 'Adicionar ao carrinho'],
    'produto esgotado' => ['/prototipo/produto/camiseta-calouro', 'Esgotado'],
    'produto de encomenda' => ['/prototipo/produto/jaleco-bordado', 'Nome bordado no peito'],
    'estados do Patão' => ['/prototipo/estados', 'Carrinho vazio'],
]);

it('responde 404 para produto inexistente', function () {
    $this->get('/prototipo/produto/nao-existe')->assertNotFound();
});

it('não existe em produção', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->get('/prototipo')->assertNotFound();
});
