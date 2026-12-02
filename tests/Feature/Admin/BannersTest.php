<?php

use App\Models\Banner;
use App\Models\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->actingAs(Usuario::factory()->create());
});

function criarBanner(array $dados = []): Banner
{
    return Banner::create([
        'titulo' => 'Banner',
        'imagem_desktop' => 'banners/x.webp',
        'ativo' => true,
        ...$dados,
    ]);
}

it('cadastra banner com imagens de computador e celular em WebP', function () {
    $this->post(route('admin.banners.store'), [
        'titulo' => 'Coleção Jalecos',
        'imagem_desktop' => UploadedFile::fake()->image('desk.jpg', 2400, 900),
        'imagem_mobile' => UploadedFile::fake()->image('cel.jpg', 900, 1100),
        'link' => '/encomendas',
        'ativo' => 1,
    ])->assertRedirect(route('admin.banners.index'));

    $banner = Banner::sole();
    Storage::disk('public')->assertExists([$banner->imagem_desktop, $banner->imagem_mobile]);
    [$largura] = getimagesizefromstring(Storage::disk('public')->get($banner->imagem_desktop));
    expect($largura)->toBe(1920)->and($banner->ordem)->toBe(1);
});

it('exige imagem de computador e link seguro', function () {
    $this->post(route('admin.banners.store'), ['titulo' => 'X', 'link' => 'javascript:alert(1)'])
        ->assertSessionHasErrors(['imagem_desktop', 'link']);
});

it('recusa arquivo que não é imagem', function () {
    $this->post(route('admin.banners.store'), [
        'titulo' => 'X',
        'imagem_desktop' => UploadedFile::fake()->create('virus.php', 10, 'application/x-php'),
    ])->assertSessionHasErrors('imagem_desktop');
});

it('mostra na loja só banners ativos e dentro do período', function () {
    $noAr = criarBanner(['titulo' => 'No ar']);
    criarBanner(['titulo' => 'Desativado', 'ativo' => false]);
    criarBanner(['titulo' => 'Agendado', 'inicia_em' => now()->addDay()]);
    criarBanner(['titulo' => 'Encerrado', 'termina_em' => now()->subMinute()]);

    expect(Banner::visiveis()->pluck('titulo')->all())->toBe(['No ar'])
        ->and($noAr->situacao())->toBe('No ar');

    $this->get('/prototipo')->assertSee('alt="No ar"', false)->assertDontSee('alt="Agendado"', false);
});

it('reordena banners', function () {
    $a = criarBanner(['titulo' => 'A']);
    $b = criarBanner(['titulo' => 'B']);

    $this->patch(route('admin.banners.mover', $b), ['direcao' => 'cima']);

    expect(Banner::ordenados()->pluck('titulo')->all())->toBe(['B', 'A']);
});

it('troca a imagem e apaga a antiga; exclui banner e suas imagens', function () {
    $this->post(route('admin.banners.store'), ['titulo' => 'X', 'imagem_desktop' => UploadedFile::fake()->image('a.jpg', 800, 400), 'ativo' => 1]);
    $banner = Banner::sole();
    $antiga = $banner->imagem_desktop;

    $this->put(route('admin.banners.update', $banner), ['titulo' => 'X', 'imagem_desktop' => UploadedFile::fake()->image('b.jpg', 800, 400), 'ativo' => 1]);
    Storage::disk('public')->assertMissing($antiga);

    $nova = $banner->fresh()->imagem_desktop;
    $this->delete(route('admin.banners.destroy', $banner))->assertRedirect(route('admin.banners.index'));
    Storage::disk('public')->assertMissing($nova);
    expect(Banner::count())->toBe(0);
});
