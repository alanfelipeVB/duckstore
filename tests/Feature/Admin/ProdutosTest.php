<?php

use App\Models\Produto;
use App\Models\Usuario;
use App\Models\Variacao;
use App\Modulos\Catalogo\GeradorDeVariacoes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->actingAs(Usuario::factory()->create());
});

function novoProduto(array $dados = []): Produto
{
    $produto = Produto::create(['tipo' => 'estoque', 'nome' => 'Camiseta Patão', 'preco_centavos' => 5990, ...$dados]);
    if (! $produto->eh_kit) {
        $produto->variacoes()->create(['ordem' => 1]);
    }

    return $produto;
}

function cores(string ...$nomes): array
{
    return array_map(fn ($n) => ['nome' => $n, 'hex' => '#7a1f2b'], $nomes);
}

// ---- Cadastro ----

it('cria produto inativo com variação Única e slug a partir do nome', function () {
    $resposta = $this->post(route('admin.produtos.store'), [
        'tipo' => 'estoque', 'eh_kit' => 0, 'nome' => 'Camiseta Oficial', 'preco' => '1.059,90', 'limite_alerta_estoque' => 2,
    ]);

    $produto = Produto::sole();
    $resposta->assertRedirect(route('admin.produtos.edit', $produto));
    expect($produto->slug)->toBe('camiseta-oficial')
        ->and($produto->preco_centavos)->toBe(105990)
        ->and($produto->ativo)->toBeFalse()
        ->and($produto->variacoes->sole()->descricao())->toBe('Único');

    $this->post(route('admin.produtos.store'), ['tipo' => 'estoque', 'nome' => 'Camiseta Oficial', 'preco' => '10', 'limite_alerta_estoque' => 3]);
    expect(Produto::latest('id')->first()->slug)->toBe('camiseta-oficial-2');
});

it('kit nasce sem variações', function () {
    $this->post(route('admin.produtos.store'), ['tipo' => 'estoque', 'eh_kit' => 1, 'nome' => 'Kit', 'preco' => '99,90', 'limite_alerta_estoque' => 3]);

    expect(Produto::sole()->eh_kit)->toBeTrue()->and(Variacao::count())->toBe(0);
});

it('valida preço e tipo', function () {
    $this->post(route('admin.produtos.store'), ['tipo' => 'brinde', 'nome' => 'X', 'preco' => '59.90'])
        ->assertSessionHasErrors(['tipo', 'preco']);
    $this->post(route('admin.produtos.store'), ['tipo' => 'encomenda', 'nome' => 'X', 'preco' => '0,00'])
        ->assertSessionHasErrors('preco');
});

it('não deixa mudar tipo nem kit depois de criado', function () {
    $produto = novoProduto();

    $this->put(route('admin.produtos.update', $produto), ['tipo' => 'encomenda', 'eh_kit' => 1, 'nome' => 'X', 'preco' => '10', 'limite_alerta_estoque' => 3])
        ->assertSessionHasErrors(['tipo', 'eh_kit']);

    $this->put(route('admin.produtos.update', $produto), ['nome' => 'Camiseta Nova', 'preco' => '64,90', 'limite_alerta_estoque' => 5, 'ativo' => 1])
        ->assertSessionHasNoErrors();

    expect($produto->fresh())->tipo->toBe('estoque')->nome->toBe('Camiseta Nova')->preco_centavos->toBe(6490)->ativo->toBeTrue();
});

it('lista com filtros e mostra pendências', function () {
    novoProduto(['nome' => 'Camiseta Patão']);
    novoProduto(['nome' => 'Jaleco', 'tipo' => 'encomenda']);

    $this->get(route('admin.produtos.index'))->assertOk()->assertSee('Camiseta Patão')->assertSee('sem campanha');
    $this->get(route('admin.produtos.index', ['tipo' => 'encomenda']))->assertSee('Jaleco')->assertDontSee('Camiseta Patão');
    $this->get(route('admin.produtos.index', ['busca' => 'Cami']))->assertSee('Camiseta Patão')->assertDontSee('Jaleco');
    $this->get(route('admin.produtos.edit', Produto::first()))->assertOk();
});

it('exclui de forma lógica, mas não se for peça de kit', function () {
    $camiseta = novoProduto();
    $kit = novoProduto(['nome' => 'Kit', 'eh_kit' => true]);
    $kit->itensKit()->create(['componente_produto_id' => $camiseta->id, 'quantidade' => 1]);

    $this->delete(route('admin.produtos.destroy', $camiseta))->assertSessionHasErrors('ativo');
    expect($camiseta->fresh()->trashed())->toBeFalse();

    $this->delete(route('admin.produtos.destroy', $kit))->assertRedirect(route('admin.produtos.index'));
    $this->delete(route('admin.produtos.destroy', $camiseta))->assertRedirect(route('admin.produtos.index'));

    expect(Produto::count())->toBe(0)->and(Produto::withTrashed()->count())->toBe(2);
});

it('reordena produtos dentro do mesmo tipo', function () {
    $a = novoProduto(['nome' => 'A']);
    $b = novoProduto(['nome' => 'B']);
    $encomenda = novoProduto(['nome' => 'E', 'tipo' => 'encomenda']);

    $this->patch(route('admin.produtos.mover', $b), ['direcao' => 'cima']);

    expect(Produto::where('tipo', 'estoque')->ordenados()->pluck('nome')->all())->toBe(['B', 'A'])
        ->and($encomenda->fresh()->ordem)->toBe(1);
});

// ---- Variações ----

it('gera todas as combinações de tamanho, cor e modelo', function () {
    $produto = novoProduto();

    $this->post(route('admin.produtos.variacoes.gerar', $produto), [
        'tamanhos' => 'P, M, m, , G',
        'cores' => [['nome' => 'Vinho', 'hex' => '#7A1F2B'], ['nome' => 'Branca', 'hex' => '#ffffff'], ['nome' => '', 'hex' => '#000000']],
        'modelos' => 'Tradicional, Babylook',
    ])->assertSessionHasNoErrors();

    $variacoes = $produto->variacoes()->orderBy('ordem')->get();
    expect($variacoes)->toHaveCount(12)
        ->and($variacoes->first()->descricao())->toBe('P · Vinho · Tradicional')
        ->and(Variacao::where('produto_id', $produto->id)->where('tamanho', '')->exists())->toBeFalse()
        ->and($produto->fresh()->opcoes_variacao['cores'][0])->toBe(['nome' => 'Vinho', 'hex' => '#7a1f2b']);
});

it('ao gerar de novo, mantém preço e remove ou desativa o que saiu', function () {
    $produto = novoProduto();
    $gerador = app(GeradorDeVariacoes::class);
    $gerador->gerar($produto, ['P', 'M', 'G'], cores('Vinho'), []);

    $m = $produto->variacoes()->where('tamanho', 'M')->sole();
    $m->update(['preco_centavos' => 6490]);
    $g = $produto->variacoes()->where('tamanho', 'G')->sole();
    $g->forceFill(['estoque_fisico' => 2])->save();

    $resultado = $gerador->gerar($produto, ['m', 'GG'], cores('Vinho'), []);

    expect($resultado)->toBe(['criadas' => 1, 'removidas' => 1, 'desativadas' => 1])
        ->and($m->fresh())->tamanho->toBe('m')->preco_centavos->toBe(6490)
        ->and($g->fresh()->ativo)->toBeFalse()
        ->and($produto->variacoes()->where('tamanho', 'P')->exists())->toBeFalse();
});

it('limita a 200 combinações', function () {
    $produto = novoProduto();

    $this->post(route('admin.produtos.variacoes.gerar', $produto), [
        'tamanhos' => implode(',', range(1, 21)),
        'cores' => cores(...array_map(fn ($i) => "Cor {$i}", range(1, 10))),
    ])->assertSessionHasErrorsIn('variacoes', 'tamanhos');

    expect($produto->variacoes()->count())->toBe(1);
});

it('salva preço próprio e ativo de cada variação', function () {
    $produto = novoProduto();
    app(GeradorDeVariacoes::class)->gerar($produto, ['M', 'GG'], [], []);
    [$m, $gg] = $produto->variacoes()->orderBy('ordem')->get();

    $this->put(route('admin.produtos.variacoes.atualizar', $produto), ['variacoes' => [
        $m->id => ['preco' => '59,90', 'ativo' => 1],
        $gg->id => ['preco' => '64,90', 'ativo' => 0],
    ]])->assertSessionHasNoErrors();

    expect($m->fresh()->preco_centavos)->toBeNull()
        ->and($m->fresh()->precoFinal())->toBe(5990)
        ->and($gg->fresh())->preco_centavos->toBe(6490)->ativo->toBeFalse();
});

it('kit não tem variações', function () {
    $kit = novoProduto(['eh_kit' => true]);

    $this->post(route('admin.produtos.variacoes.gerar', $kit), ['tamanhos' => 'P'])->assertNotFound();
});

// ---- Fotos ----

it('envia fotos em WebP (grande e miniatura quadrada) com cor opcional', function () {
    $produto = novoProduto();
    app(GeradorDeVariacoes::class)->gerar($produto, ['P'], cores('Vinho'), []);

    $this->post(route('admin.produtos.fotos.store', $produto), [
        'fotos' => [UploadedFile::fake()->image('a.jpg', 3000, 2000), UploadedFile::fake()->image('b.png', 800, 800)],
        'cor' => 'Vinho',
    ])->assertSessionHasNoErrors();

    $foto = $produto->imagens()->orderBy('ordem')->first();
    $disco = Storage::disk('public');
    [$largura, $altura] = getimagesizefromstring($disco->get($foto->caminho));
    [$lm, $am, $tipo] = getimagesizefromstring($disco->get($foto->caminho_miniatura));

    expect($produto->imagens()->count())->toBe(2)
        ->and($foto->cor)->toBe('Vinho')
        ->and([$largura, $altura])->toBe([1400, 933])
        ->and([$lm, $am])->toBe([500, 500])
        ->and($tipo)->toBe(IMAGETYPE_WEBP);
});

it('recusa cor que o produto não tem e arquivo que não é imagem', function () {
    $produto = novoProduto();

    $this->post(route('admin.produtos.fotos.store', $produto), [
        'fotos' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')],
        'cor' => 'Azul',
    ])->assertSessionHasErrorsIn('fotos', ['fotos.0', 'cor']);
});

it('foto de cor removida passa a valer para todas; exclusão apaga os arquivos', function () {
    $produto = novoProduto();
    $gerador = app(GeradorDeVariacoes::class);
    $gerador->gerar($produto, [], cores('Vinho', 'Branca'), []);
    $this->post(route('admin.produtos.fotos.store', $produto), ['fotos' => [UploadedFile::fake()->image('a.jpg', 600, 600)], 'cor' => 'Branca']);
    $foto = $produto->imagens()->sole();

    $gerador->gerar($produto, [], cores('Vinho'), []);
    expect($foto->fresh()->cor)->toBeNull();

    $this->delete(route('admin.produtos.fotos.destroy', [$produto, $foto]))->assertSessionHasNoErrors();
    Storage::disk('public')->assertMissing([$foto->caminho, $foto->caminho_miniatura]);
    expect($produto->imagens()->count())->toBe(0);
});

it('não mexe em foto de outro produto', function () {
    $a = novoProduto();
    $b = novoProduto(['nome' => 'B']);
    $this->post(route('admin.produtos.fotos.store', $a), ['fotos' => [UploadedFile::fake()->image('a.jpg', 600, 600)]]);

    $this->delete(route('admin.produtos.fotos.destroy', [$b, $a->imagens()->sole()]))->assertNotFound();
});

// ---- Personalização ----

it('salva campos de personalização e acréscimo em produto de encomenda', function () {
    $jaleco = novoProduto(['tipo' => 'encomenda', 'nome' => 'Jaleco']);

    $this->put(route('admin.produtos.personalizacao', $jaleco), [
        'acrescimo' => '15,00',
        'campos' => [
            ['rotulo' => 'Nome bordado', 'tipo' => 'texto', 'max_caracteres' => 20, 'minimo' => 5, 'obrigatorio' => 1],
            ['rotulo' => 'Número', 'tipo' => 'numero', 'minimo' => 0, 'maximo' => 99, 'max_caracteres' => 5],
        ],
    ])->assertSessionHasNoErrors();

    [$nome, $numero] = $jaleco->camposPersonalizacao()->orderBy('ordem')->get();
    expect($jaleco->fresh()->acrescimo_personalizacao_centavos)->toBe(1500)
        ->and($nome)->max_caracteres->toBe(20)->minimo->toBeNull()->obrigatorio->toBeTrue()
        ->and($numero)->maximo->toBe(99)->max_caracteres->toBeNull()->obrigatorio->toBeFalse();

    // Salvar de novo sem o primeiro campo remove-o e mantém o outro.
    $this->put(route('admin.produtos.personalizacao', $jaleco), ['campos' => [
        ['id' => $numero->id, 'rotulo' => 'Número da camisa', 'tipo' => 'numero', 'minimo' => 1, 'maximo' => 99],
    ]]);

    expect($jaleco->camposPersonalizacao()->pluck('rotulo', 'id')->all())->toBe([$numero->id => 'Número da camisa'])
        ->and($jaleco->fresh()->acrescimo_personalizacao_centavos)->toBe(0);
});

it('recusa máximo menor que o mínimo', function () {
    $jaleco = novoProduto(['tipo' => 'encomenda']);

    $this->put(route('admin.produtos.personalizacao', $jaleco), ['campos' => [
        ['rotulo' => 'Número', 'tipo' => 'numero', 'minimo' => 10, 'maximo' => 5],
    ]])->assertSessionHasErrorsIn('personalizacao', 'campos.0.maximo');
});

it('personalização só existe em encomenda que não é kit', function () {
    $this->put(route('admin.produtos.personalizacao', novoProduto()), ['campos' => []])->assertNotFound();
    $this->put(route('admin.produtos.personalizacao', novoProduto(['tipo' => 'encomenda', 'eh_kit' => true])), ['campos' => []])->assertNotFound();
});

// ---- Kit ----

it('monta o kit só com peças do mesmo tipo que não sejam kit', function () {
    $kit = novoProduto(['nome' => 'Kit', 'eh_kit' => true]);
    $camiseta = novoProduto();
    $caneca = novoProduto(['nome' => 'Caneca']);
    $jaleco = novoProduto(['nome' => 'Jaleco', 'tipo' => 'encomenda']);
    $outroKit = novoProduto(['nome' => 'Outro kit', 'eh_kit' => true]);

    $this->put(route('admin.produtos.kit', $kit), ['itens' => [
        ['componente_produto_id' => $jaleco->id, 'quantidade' => 1],
        ['componente_produto_id' => $outroKit->id, 'quantidade' => 1],
    ]])->assertSessionHasErrorsIn('kit', ['itens.0.componente_produto_id', 'itens.1.componente_produto_id']);

    $this->put(route('admin.produtos.kit', $kit), ['itens' => [
        ['componente_produto_id' => $camiseta->id, 'quantidade' => 2],
        ['componente_produto_id' => $camiseta->id, 'quantidade' => 1],
    ]])->assertSessionHasErrorsIn('kit', 'itens.1.componente_produto_id');

    $this->put(route('admin.produtos.kit', $kit), ['itens' => [
        ['componente_produto_id' => $camiseta->id, 'quantidade' => 2],
        ['componente_produto_id' => $caneca->id, 'quantidade' => 1],
    ]])->assertSessionHasNoErrors();
    $this->put(route('admin.produtos.kit', $kit), ['itens' => [
        ['componente_produto_id' => $caneca->id, 'quantidade' => 3],
    ]]);

    expect($kit->itensKit()->pluck('quantidade', 'componente_produto_id')->all())->toBe([$caneca->id => 3])
        ->and($caneca->kitsQueUsam()->pluck('id')->all())->toBe([$kit->id]);
});

it('não aceita peça excluída no kit', function () {
    $kit = novoProduto(['eh_kit' => true]);
    $camiseta = novoProduto();
    $camiseta->delete();

    $this->put(route('admin.produtos.kit', $kit), ['itens' => [['componente_produto_id' => $camiseta->id, 'quantidade' => 1]]])
        ->assertSessionHasErrorsIn('kit', 'itens.0.componente_produto_id');
});

it('registra o cadastro de produto na auditoria', function () {
    $this->post(route('admin.produtos.store'), ['tipo' => 'estoque', 'nome' => 'Boné', 'preco' => '40', 'limite_alerta_estoque' => 3]);

    $this->get(route('admin.atividades'))->assertOk()->assertSee('Boné');
});
