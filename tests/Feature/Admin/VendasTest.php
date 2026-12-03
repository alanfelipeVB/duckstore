<?php

use App\Models\Auditoria;
use App\Models\Cupom;
use App\Models\Produto;
use App\Models\TabelaJuros;
use App\Models\Usuario;
use App\Modulos\Cupons\UsoDeCupom;
use App\Modulos\Precificacao\Juros;

beforeEach(function () {
    $this->actingAs(Usuario::factory()->create());
});

function dadosCupom(array $dados = []): array
{
    return ['codigo' => 'patao 10', 'tipo' => 'percentual', 'valor' => '12,5', 'ativo' => '1', 'emails' => '', ...$dados];
}

// ---- Cupons ----

it('exige login para cupons e parcelamento', function () {
    auth()->logout();

    $this->get(route('admin.cupons.index'))->assertRedirect(route('admin.login'));
    $this->get(route('admin.parcelamento.edit'))->assertRedirect(route('admin.login'));
});

it('cria cupom normalizando código, valor, produtos e e-mails', function () {
    $moletom = Produto::create(['tipo' => 'estoque', 'nome' => 'Moletom', 'preco_centavos' => 12000]);

    $this->post(route('admin.cupons.store'), dadosCupom([
        'valor_minimo' => '100,00',
        'produtos' => [$moletom->id],
        'emails' => "Ana@X.com, bia@x.com\nana@x.com",
        'limite_por_email' => 1,
        'termina_em' => '2027-03-01T23:59',
    ]))->assertRedirect(route('admin.cupons.index'));

    $cupom = Cupom::sole();
    expect($cupom)->codigo->toBe('PATAO10')->valor->toBe(1250)->valor_minimo_centavos->toBe(10000)->limite_por_email->toBe(1)
        ->and($cupom->produtos->pluck('id')->all())->toBe([$moletom->id])
        ->and($cupom->emails()->orderBy('email')->pluck('email')->all())->toBe(['ana@x.com', 'bia@x.com'])
        ->and(Auditoria::where('entidade_tipo', 'cupom')->where('entidade_id', $cupom->id)->count())->toBeGreaterThanOrEqual(2);

    $this->get(route('admin.cupons.index'))->assertOk()->assertSee('PATAO10')->assertSee('12,5%')->assertSee('2 e-mail(s)');
});

it('valida código repetido, formato, percentual acima de 100% e e-mails inválidos', function () {
    Cupom::create(['codigo' => 'PATAO10', 'tipo' => 'fixo', 'valor' => 500, 'ativo' => true]);

    $this->post(route('admin.cupons.store'), dadosCupom())->assertSessionHasErrors(['codigo' => 'Já existe um cupom com esse código.']);
    $this->post(route('admin.cupons.store'), dadosCupom(['codigo' => 'ÇÃO']))->assertSessionHasErrors('codigo');
    $this->post(route('admin.cupons.store'), dadosCupom(['codigo' => 'NOVO', 'valor' => '150']))->assertSessionHasErrors(['valor' => 'O percentual vai de 0,01% a 100%.']);
    $this->post(route('admin.cupons.store'), dadosCupom(['codigo' => 'NOVO', 'tipo' => 'fixo', 'valor' => '0,00']))->assertSessionHasErrors('valor');
    $this->post(route('admin.cupons.store'), dadosCupom(['codigo' => 'NOVO', 'emails' => 'ok@x.com nao-e-email']))->assertSessionHasErrors('emails_lista.1');
    $this->post(route('admin.cupons.store'), dadosCupom(['codigo' => 'NOVO', 'inicia_em' => '2027-02-01T10:00', 'termina_em' => '2027-01-01T10:00']))
        ->assertSessionHasErrors(['termina_em' => 'O fim precisa ser depois do início.']);

    expect(Cupom::count())->toBe(1);
});

it('edita o cupom e registra a troca de produtos e e-mails na auditoria', function () {
    $cupom = Cupom::create(['codigo' => 'PATAO10', 'tipo' => 'percentual', 'valor' => 1000, 'ativo' => true]);
    $cupom->emails()->create(['email' => 'velho@x.com']);

    $this->get(route('admin.cupons.edit', $cupom))->assertOk()->assertSee('velho@x.com');
    $this->put(route('admin.cupons.update', $cupom), dadosCupom(['codigo' => 'PATAO10', 'tipo' => 'fixo', 'valor' => '15,00', 'emails' => 'novo@x.com', 'ativo' => '0']))
        ->assertRedirect(route('admin.cupons.index'));

    expect($cupom->fresh())->tipo->toBe('fixo')->valor->toBe(1500)->ativo->toBeFalse()
        ->and($cupom->emails()->pluck('email')->all())->toBe(['novo@x.com']);

    $troca = Auditoria::where('entidade_tipo', 'cupom')->whereNotNull('antes->emails')->latest('id')->first();
    expect($troca->antes['emails'])->toBe(['velho@x.com'])->and($troca->depois['emails'])->toBe(['novo@x.com']);
});

it('exclui cupom sem uso', function () {
    $livre = Cupom::create(['codigo' => 'LIVRE', 'tipo' => 'fixo', 'valor' => 500, 'ativo' => true]);
    $this->delete(route('admin.cupons.destroy', $livre))->assertRedirect(route('admin.cupons.index'));
    expect(Cupom::find($livre->id))->toBeNull();
});

// Teste separado: o controller fica guardado na rota entre requisições do mesmo teste.
it('bloqueia a exclusão de cupom já usado', function () {
    $usado = Cupom::create(['codigo' => 'USADO', 'tipo' => 'fixo', 'valor' => 500, 'ativo' => true]);
    $this->mock(UsoDeCupom::class, fn ($m) => $m->shouldReceive('foiUsado')->andReturnTrue());
    $this->from(route('admin.cupons.index'))->delete(route('admin.cupons.destroy', $usado))
        ->assertRedirect(route('admin.cupons.index'))->assertSessionHasErrors('ativo');
    expect(Cupom::find($usado->id))->not->toBeNull();
});

// ---- Parcelamento ----

it('salva máximo, mínimo e juros por faixa; vazio deixa de oferecer', function () {
    TabelaJuros::create(['parcelas' => 5, 'percentual_centesimos' => 900]);

    $this->get(route('admin.parcelamento.edit'))->assertOk()->assertSee('Simulador');
    $this->put(route('admin.parcelamento.update'), [
        'parcelas_maximo' => 4,
        'parcela_minima' => '25,00',
        'percentuais' => [2 => '0', 3 => '4,5', 4 => '6%', 5 => ''],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $juros = app(Juros::class);
    expect($juros->maximoDeParcelas())->toBe(4)->and($juros->parcelaMinima())->toBe(2500)
        ->and($juros->tabela())->toBe([2 => 0, 3 => 450, 4 => 600])
        ->and(Auditoria::where('entidade_tipo', 'tabela_juros')->count())->toBeGreaterThanOrEqual(4);
});

it('valida o parcelamento', function () {
    $this->put(route('admin.parcelamento.update'), ['parcelas_maximo' => 13, 'parcela_minima' => 'abc', 'percentuais' => [2 => '1.5']])
        ->assertSessionHasErrors(['parcelas_maximo', 'parcela_minima', 'percentuais.2']);
    $this->put(route('admin.parcelamento.update'), ['parcelas_maximo' => 6, 'parcela_minima' => '20,00', 'percentuais' => [2 => '150']])
        ->assertSessionHasErrors(['percentuais.2' => 'Use no máximo 100%.']);

    expect(TabelaJuros::count())->toBe(0);
});
