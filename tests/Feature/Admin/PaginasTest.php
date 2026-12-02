<?php

use App\Models\Auditoria;
use App\Models\Pagina;
use App\Models\Usuario;

beforeEach(function () {
    $this->admin = Usuario::factory()->create(['nome' => 'Ana']);
    $this->actingAs($this->admin);
});

it('cria as três páginas com o rascunho inicial', function () {
    $this->get(route('admin.paginas.index'))->assertOk()
        ->assertSee('Como funciona')->assertSee('Termos e trocas')->assertSee('Política de privacidade')
        ->assertSee('Rascunho inicial');

    expect(Pagina::count())->toBe(3)
        ->and(Pagina::where('slug', 'termos')->value('conteudo'))->toContain('não há reembolso');
});

it('salva o texto, registra quem alterou e mostra na loja', function () {
    Pagina::garantirFixas();
    $pagina = Pagina::where('slug', 'termos')->first();

    $this->put(route('admin.paginas.update', $pagina), ['titulo' => 'Termos', 'conteudo' => "## Trocas\n\nSó de **tamanho**."])
        ->assertRedirect(route('admin.paginas.index'));

    expect($pagina->fresh()->atualizado_por)->toBe($this->admin->id)
        ->and(Auditoria::where('entidade_tipo', 'pagina')->where('acao', 'alterado')->exists())->toBeTrue();

    $this->get(route('prototipo.pagina', 'termos'))->assertSee('<h2>Trocas</h2>', false)->assertSee('<strong>tamanho</strong>', false);
});

it('descarta HTML e links perigosos do texto', function () {
    $html = $this->post(route('admin.paginas.previa'), ['conteudo' => "<script>alert(1)</script>\n\n[clique](javascript:alert(1))"])
        ->assertOk()->getContent();

    expect($html)->not->toContain('<script>')->not->toContain('javascript:');
});

it('abre a edição pelo link mesmo antes de visitar a lista', function () {
    $this->get(route('admin.paginas.edit', 'privacidade'))->assertOk()->assertSee('LGPD');
});

it('não aceita página que não seja uma das três fixas', function () {
    $this->get('/admin/paginas/qualquer')->assertNotFound();
    $this->get(route('prototipo.pagina', 'qualquer'))->assertNotFound();
});
