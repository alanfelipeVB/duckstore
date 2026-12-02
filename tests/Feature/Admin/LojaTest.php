<?php

use App\Models\Auditoria;
use App\Models\Usuario;
use App\Modulos\Conteudo\Configuracoes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->actingAs(Usuario::factory()->create());
    $this->dados = [
        'cor_principal' => '#741F35',
        'cor_apoio' => '#e0b354',
        'contato_instagram' => 'https://www.instagram.com/AtleticaOdonto/',
        'contato_whatsapp' => '(38) 99999-0000',
        'contato_email' => 'contato@duckstore.test',
        'retirada_local' => 'Sala da atlética, bloco B',
        'retirada_horario' => 'Terças e quintas, 12h às 13h30',
    ];
});

it('salva cores, contatos e retirada, normalizando Instagram e WhatsApp', function () {
    $this->put(route('admin.loja.update'), $this->dados)
        ->assertRedirect(route('admin.loja.edit'))
        ->assertSessionHas('sucesso', 'Configurações da loja salvas.');

    $config = app(Configuracoes::class);
    expect($config->get('cor_principal'))->toBe('#741f35')
        ->and($config->get('contato_instagram'))->toBe('atleticaodonto')
        ->and($config->get('contato_whatsapp'))->toBe('5538999990000')
        ->and($config->get('retirada_local'))->toBe('Sala da atlética, bloco B')
        ->and(Auditoria::where('entidade_tipo', 'configuracao')->count())->toBe(7);
});

it('só registra na auditoria o que mudou', function () {
    $this->put(route('admin.loja.update'), $this->dados);
    $antes = Auditoria::count();

    $this->put(route('admin.loja.update'), [...$this->dados, 'retirada_horario' => 'Segundas, 12h']);

    expect(Auditoria::count())->toBe($antes + 1);
});

it('avisa sobre contraste ruim, mas salva', function () {
    $this->put(route('admin.loja.update'), [...$this->dados, 'cor_principal' => '#f5e6a8'])
        ->assertSessionHas('sucesso', 'Configurações salvas, mas veja os avisos de contraste abaixo.');

    $this->get(route('admin.loja.edit'))->assertSee('A cor principal está clara demais');
});

it('recusa cor e WhatsApp inválidos', function () {
    $this->put(route('admin.loja.update'), [...$this->dados, 'cor_apoio' => 'amarelo', 'contato_whatsapp' => '123'])
        ->assertSessionHasErrors(['cor_apoio', 'contato_whatsapp']);
});

it('envia o logo convertido em WebP e apaga o anterior ao trocar', function () {
    $this->put(route('admin.loja.update'), [...$this->dados, 'logo' => UploadedFile::fake()->image('logo.png', 1200, 1200)]);
    $primeiro = app(Configuracoes::class)->get('logo');

    expect($primeiro)->toEndWith('.webp');
    Storage::disk('public')->assertExists($primeiro);
    [$largura] = getimagesizefromstring(Storage::disk('public')->get($primeiro));
    expect($largura)->toBe(512);

    $this->put(route('admin.loja.update'), [...$this->dados, 'remover_logo' => 1]);

    expect(app(Configuracoes::class)->get('logo'))->toBeNull();
    Storage::disk('public')->assertMissing($primeiro);
});

it('aplica as cores escolhidas na loja', function () {
    $this->put(route('admin.loja.update'), [...$this->dados, 'cor_principal' => '#1d4ed8']);

    $this->get('/prototipo')->assertSee('--color-vinho-700: #1d4ed8;', false)
        ->assertSee('Sala da atlética, bloco B')
        ->assertSee('https://instagram.com/atleticaodonto', false);
});
