<?php

use App\Models\Categoria;
use App\Models\Produto;
use App\Models\TabelaMedidas;
use App\Models\Usuario;

beforeEach(function () {
    $this->actingAs(Usuario::factory()->create());
});

it('cria categoria com slug único e recusa nome repetido', function () {
    $this->post(route('admin.categorias.store'), ['nome' => 'Camisetas'])->assertSessionHasNoErrors();
    $this->post(route('admin.categorias.store'), ['nome' => 'Camisetas'])->assertSessionHasErrorsIn('categoria', 'nome');

    $categoria = Categoria::sole();
    expect($categoria->slug)->toBe('camisetas')->and($categoria->ativo)->toBeTrue();

    $this->put(route('admin.categorias.update', $categoria), ['nome' => 'Camisas & Cia'])->assertSessionHasNoErrors();
    expect($categoria->fresh()->slug)->toBe('camisas-cia');
});

it('oculta, reordena e exclui categoria vazia', function () {
    $a = Categoria::create(['nome' => 'A', 'slug' => 'a', 'ativo' => true]);
    $b = Categoria::create(['nome' => 'B', 'slug' => 'b', 'ativo' => true]);

    $this->patch(route('admin.categorias.ativo', $a));
    $this->patch(route('admin.categorias.mover', $b), ['direcao' => 'cima']);

    expect($a->fresh()->ativo)->toBeFalse()
        ->and(Categoria::ordenados()->pluck('nome')->all())->toBe(['B', 'A']);

    $this->delete(route('admin.categorias.destroy', $a))->assertSessionHasNoErrors();
    expect(Categoria::find($a->id))->toBeNull();
});

it('não exclui categoria com produtos, nem excluídos', function () {
    $categoria = Categoria::create(['nome' => 'Jalecos', 'slug' => 'jalecos', 'ativo' => true]);
    Produto::create(['tipo' => 'estoque', 'nome' => 'Jaleco', 'preco_centavos' => 100, 'categoria_id' => $categoria->id])->delete();

    $this->delete(route('admin.categorias.destroy', $categoria))->assertSessionHasErrors('ativo');
    expect($categoria->fresh())->not->toBeNull();
});

it('salva tabela de medidas alinhando os valores às colunas', function () {
    $this->post(route('admin.medidas.store'), [
        'nome' => 'Camiseta tradicional',
        'colunas' => ['Largura', ' Altura '],
        'linhas' => [
            ['tamanho' => 'P', 'valores' => ['50', '70', 'sobra']],
            ['tamanho' => 'M', 'valores' => ['53']],
        ],
    ])->assertRedirect(route('admin.medidas.index'));

    $tabela = TabelaMedidas::sole();
    expect($tabela->colunas)->toBe(['Largura', 'Altura'])
        ->and($tabela->linhas)->toBe([
            ['tamanho' => 'P', 'valores' => ['50', '70']],
            ['tamanho' => 'M', 'valores' => ['53', '']],
        ]);
});

it('recusa tamanhos repetidos na tabela de medidas', function () {
    $this->post(route('admin.medidas.store'), [
        'nome' => 'X',
        'colunas' => ['Largura'],
        'linhas' => [['tamanho' => 'P', 'valores' => ['1']], ['tamanho' => 'p', 'valores' => ['2']]],
    ])->assertSessionHasErrors('linhas.1.tamanho');
});

it('não exclui tabela de medidas em uso', function () {
    $tabela = TabelaMedidas::create(['nome' => 'T', 'colunas' => ['L'], 'linhas' => [['tamanho' => 'P', 'valores' => ['1']]]]);
    Produto::create(['tipo' => 'estoque', 'nome' => 'Camiseta', 'preco_centavos' => 100, 'tabela_medidas_id' => $tabela->id]);

    $this->delete(route('admin.medidas.destroy', $tabela))->assertSessionHasErrors('ativo');
    expect($tabela->fresh())->not->toBeNull();
});
