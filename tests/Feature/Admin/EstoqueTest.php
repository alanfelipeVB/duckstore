<?php

use App\Exceptions\RegistroImutavelException;
use App\Models\Auditoria;
use App\Models\MovimentacaoEstoque;
use App\Models\Produto;
use App\Models\Usuario;
use App\Models\Variacao;
use App\Modulos\Catalogo\GeradorDeVariacoes;
use App\Modulos\Estoque\Estoque;
use App\Modulos\Estoque\EstoqueInsuficienteException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->admin = Usuario::factory()->create();
    $this->actingAs($this->admin);
    $this->estoque = app(Estoque::class);
});

/** Produto de pronta entrega ativo com as variações P, M e G (estoque zero). */
function produtoComTamanhos(array $dados = []): Produto
{
    $produto = Produto::create(['tipo' => 'estoque', 'nome' => 'Camiseta', 'preco_centavos' => 5990, 'ativo' => true, ...$dados]);
    app(GeradorDeVariacoes::class)->gerar($produto, ['P', 'M', 'G'], [], []);

    return $produto;
}

function variacao(Produto $produto, string $tamanho): Variacao
{
    return $produto->variacoes()->where('tamanho', $tamanho)->sole();
}

// ---- Serviço ----

it('entrada e perda mudam o físico e ficam no histórico com autor', function () {
    $p = variacao(produtoComTamanhos(), 'P');

    $this->estoque->entrada($p, 10, 'Remessa');
    $mov = $this->estoque->perda($p, 2, 'Manchada');

    expect($p->fresh()->estoque_fisico)->toBe(8)
        ->and($p->estoque_fisico)->toBe(8)
        ->and($mov)->tipo->toBe('perda')->quantidade->toBe(-2)->estoque_apos->toBe(8)->usuario_id->toBe($this->admin->id)
        ->and($p->movimentacoes()->count())->toBe(2);
});

it('nunca deixa o físico negativo', function () {
    $p = variacao(produtoComTamanhos(), 'P');
    $this->estoque->entrada($p, 1);

    expect(fn () => $this->estoque->perda($p, 2))->toThrow(EstoqueInsuficienteException::class)
        ->and(fn () => $this->estoque->movimentar($p, 'venda_online', -2, pedidoId: 7))->toThrow(EstoqueInsuficienteException::class)
        ->and($p->fresh()->estoque_fisico)->toBe(1)
        ->and(MovimentacaoEstoque::count())->toBe(1);
});

it('ajuste por contagem registra só a diferença', function () {
    $p = variacao(produtoComTamanhos(), 'P');
    $this->estoque->entrada($p, 10);

    $mov = $this->estoque->ajustarParaContagem($p, 7, 'Inventário');
    expect($mov)->tipo->toBe('ajuste')->quantidade->toBe(-3)->estoque_apos->toBe(7);

    expect($this->estoque->ajustarParaContagem($p, 7))->toBeNull()
        ->and($this->estoque->ajustarParaContagem($p, 9)->quantidade)->toBe(2)
        ->and($this->estoque->ajustarParaContagem($p, 0)->estoque_apos)->toBe(0);
});

it('recusa quantidade zero ou negativa e produtos sem estoque', function () {
    $p = variacao(produtoComTamanhos(), 'P');
    $jaleco = produtoComTamanhos(['nome' => 'Jaleco', 'tipo' => 'encomenda']);

    expect(fn () => $this->estoque->entrada($p, 0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->estoque->perda($p, -1))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->estoque->movimentar($p, 'inventado', 1))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->estoque->entrada(variacao($jaleco, 'P'), 5))->toThrow(InvalidArgumentException::class);
});

it('entrada em lote é tudo ou nada', function () {
    $produto = produtoComTamanhos();
    $outro = produtoComTamanhos(['nome' => 'Outro']);

    expect(fn () => $this->estoque->entradaEmLote($produto, [variacao($produto, 'P')->id => 5, variacao($outro, 'P')->id => 5]))
        ->toThrow(InvalidArgumentException::class)
        ->and(MovimentacaoEstoque::count())->toBe(0);

    $total = $this->estoque->entradaEmLote($produto, [variacao($produto, 'P')->id => 5, variacao($produto, 'M')->id => 0, variacao($produto, 'G')->id => 2]);

    expect($total)->toBe(7)
        ->and($produto->variacoes()->orderBy('ordem')->pluck('estoque_fisico')->all())->toBe([5, 0, 2])
        ->and(MovimentacaoEstoque::count())->toBe(2);
});

it('movimentações são permanentes, também direto no banco', function () {
    $p = variacao(produtoComTamanhos(), 'P');
    $mov = $this->estoque->entrada($p, 3);

    expect(fn () => $mov->update(['quantidade' => 30]))->toThrow(RegistroImutavelException::class)
        ->and(fn () => $mov->delete())->toThrow(RegistroImutavelException::class)
        ->and(fn () => DB::table('movimentacoes_estoque')->where('id', $mov->id)->update(['quantidade' => 30]))->toThrow(Exception::class)
        ->and(fn () => DB::table('movimentacoes_estoque')->where('id', $mov->id)->delete())->toThrow(Exception::class);
});

it('a mudança de estoque também aparece no registro de atividades', function () {
    $p = variacao(produtoComTamanhos(), 'P');
    $this->estoque->entrada($p, 4);

    $registro = Auditoria::query()->where('entidade_tipo', 'variacao')->where('entidade_id', $p->id)->latest('id')->first();
    expect($registro->depois)->toBe(['estoque_fisico' => 4])->and($registro->antes)->toBe(['estoque_fisico' => 0]);
});

it('alerta: variações ativas de produtos ativos com físico igual ou abaixo do limite', function () {
    $produto = produtoComTamanhos(['limite_alerta_estoque' => 3]);
    $this->estoque->entrada(variacao($produto, 'P'), 3); // no limite → alerta
    $this->estoque->entrada(variacao($produto, 'M'), 4); // acima → ok
    // G com 0 → esgotado, conta como alerta

    $inativo = produtoComTamanhos(['nome' => 'Rascunho', 'ativo' => false]);
    $kit = Produto::create(['tipo' => 'estoque', 'nome' => 'Kit', 'preco_centavos' => 100, 'eh_kit' => true, 'ativo' => true]);
    $jaleco = produtoComTamanhos(['nome' => 'Jaleco', 'tipo' => 'encomenda']);
    variacao($produto, 'G')->update(['ativo' => true]);

    $ids = $this->estoque->consultaEmAlerta()->pluck('variacoes.id')->all();
    expect($ids)->toEqualCanonicalizing([variacao($produto, 'P')->id, variacao($produto, 'G')->id]);

    variacao($produto, 'G')->update(['ativo' => false]);
    expect($this->estoque->consultaEmAlerta()->count())->toBe(1);
});

it('gerador desativa (não apaga) variação que tem histórico, mesmo com estoque zero', function () {
    $produto = produtoComTamanhos();
    $g = variacao($produto, 'G');
    $this->estoque->entrada($g, 2);
    $this->estoque->perda($g, 2);

    $resultado = app(GeradorDeVariacoes::class)->gerar($produto, ['P', 'M'], [], []);

    expect($resultado)->toBe(['criadas' => 0, 'removidas' => 0, 'desativadas' => 1])
        ->and($g->fresh()->ativo)->toBeFalse();
});

// ---- Telas ----

it('mostra a tela de estoque só com produtos de pronta entrega e o contador no menu', function () {
    $produto = produtoComTamanhos(['nome' => 'Camiseta Patão']);
    produtoComTamanhos(['nome' => 'Jaleco Bordado', 'tipo' => 'encomenda']);
    $this->estoque->entrada(variacao($produto, 'P'), 10);

    $this->get(route('admin.estoque.index'))->assertOk()
        ->assertSee('Camiseta Patão')->assertDontSee('Jaleco Bordado')
        ->assertSee('Esgotado')
        ->assertSee('2 variação(ões) com estoque baixo ou esgotado');

    $this->get(route('admin.estoque.index', ['alerta' => 1, 'busca' => 'Nada']))->assertOk()->assertSee('Nenhum produto com estoque baixo');
});

it('registra entrada em lote pela tela', function () {
    $produto = produtoComTamanhos();

    $this->from(route('admin.estoque.index'))->post(route('admin.estoque.lote', $produto), [
        'quantidades' => [variacao($produto, 'P')->id => '6', variacao($produto, 'M')->id => '', variacao($produto, 'G')->id => '1'],
        'observacao' => 'Remessa',
    ])->assertRedirect(route('admin.estoque.index').'#produto-'.$produto->id)->assertSessionHas('sucesso');

    expect(variacao($produto, 'P')->estoque_fisico)->toBe(6)
        ->and(MovimentacaoEstoque::pluck('observacao')->unique()->all())->toBe(['Remessa']);
});

it('lote vazio ou com variação de outro produto é recusado', function () {
    $produto = produtoComTamanhos();
    $outro = produtoComTamanhos(['nome' => 'Outro']);
    $bolsa = "lote{$produto->id}";

    $this->post(route('admin.estoque.lote', $produto), ['quantidades' => [variacao($produto, 'P')->id => '0']])
        ->assertSessionHasErrorsIn($bolsa, 'quantidades');
    $this->post(route('admin.estoque.lote', $produto), ['quantidades' => [variacao($outro, 'P')->id => '3']])
        ->assertSessionHasErrorsIn($bolsa, 'quantidades');
    $this->post(route('admin.estoque.lote', $produto), ['quantidades' => [variacao($produto, 'P')->id => '-3']])
        ->assertSessionHasErrorsIn($bolsa, 'quantidades.'.variacao($produto, 'P')->id);

    expect(MovimentacaoEstoque::count())->toBe(0);
});

it('movimenta uma variação pela tela: entrada, ajuste e perda maior que o estoque', function () {
    $p = variacao(produtoComTamanhos(), 'P');
    $bolsa = "variacao{$p->id}";

    $this->post(route('admin.estoque.movimentar', $p), ['tipo' => 'entrada', 'quantidade' => '5'])->assertSessionHasNoErrors();
    $this->post(route('admin.estoque.movimentar', $p), ['tipo' => 'ajuste', 'quantidade' => '5'])
        ->assertSessionHas('sucesso', fn ($m) => str_contains($m, 'já batia'));
    $this->post(route('admin.estoque.movimentar', $p), ['tipo' => 'ajuste', 'quantidade' => '0'])->assertSessionHasNoErrors();
    $this->post(route('admin.estoque.movimentar', $p), ['tipo' => 'perda', 'quantidade' => '1'])->assertSessionHasErrorsIn($bolsa, 'quantidade');
    $this->post(route('admin.estoque.movimentar', $p), ['tipo' => 'entrada', 'quantidade' => '0'])->assertSessionHasErrorsIn($bolsa, 'quantidade');
    $this->post(route('admin.estoque.movimentar', $p), ['tipo' => 'venda_online', 'quantidade' => '1'])->assertSessionHasErrorsIn($bolsa, 'tipo');

    expect($p->fresh()->estoque_fisico)->toBe(0)->and($p->movimentacoes()->count())->toBe(2);
});

it('não abre estoque de encomenda, kit ou produto excluído', function () {
    $jaleco = produtoComTamanhos(['tipo' => 'encomenda']);
    $kit = Produto::create(['tipo' => 'estoque', 'nome' => 'Kit', 'preco_centavos' => 100, 'eh_kit' => true]);
    $excluido = produtoComTamanhos(['nome' => 'Velho']);
    $excluido->delete();

    $this->post(route('admin.estoque.movimentar', variacao($jaleco, 'P')), ['tipo' => 'entrada', 'quantidade' => 1])->assertNotFound();
    $this->get(route('admin.estoque.historico', $kit))->assertNotFound();
    $this->post(route('admin.estoque.movimentar', variacao($excluido, 'P')), ['tipo' => 'entrada', 'quantidade' => 1])->assertNotFound();
});

it('mostra o histórico com filtro por variação', function () {
    $produto = produtoComTamanhos();
    $this->estoque->entrada(variacao($produto, 'P'), 3, 'Primeira remessa');
    $this->estoque->entrada(variacao($produto, 'M'), 2, 'Segunda remessa');

    $this->get(route('admin.estoque.historico', $produto))->assertOk()
        ->assertSee('Primeira remessa')->assertSee('Segunda remessa')->assertSee($this->admin->nome);

    $this->get(route('admin.estoque.historico', [$produto, 'variacao' => variacao($produto, 'M')->id]))
        ->assertSee('Segunda remessa')->assertDontSee('Primeira remessa');
});
