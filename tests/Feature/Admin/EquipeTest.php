<?php

use App\Models\Diretoria;
use App\Models\Integrante;
use App\Models\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->actingAs(Usuario::factory()->create());
});

it('cria, renomeia e reordena diretorias', function () {
    $this->post(route('admin.equipe.diretorias.store'), ['nome' => 'Presidência']);
    $this->post(route('admin.equipe.diretorias.store'), ['nome' => 'Esportes']);
    $esportes = Diretoria::where('nome', 'Esportes')->first();

    $this->put(route('admin.equipe.diretorias.update', $esportes), ['nome' => 'Diretoria de Esportes']);
    $this->patch(route('admin.equipe.diretorias.mover', $esportes), ['direcao' => 'cima']);

    expect(Diretoria::ordenados()->pluck('nome')->all())->toBe(['Diretoria de Esportes', 'Presidência']);
});

it('cadastra integrante com foto quadrada e Instagram normalizado', function () {
    $diretoria = Diretoria::create(['nome' => 'Presidência']);

    $this->post(route('admin.equipe.integrantes.store'), [
        'diretoria_id' => $diretoria->id,
        'nome' => 'Ana Souza',
        'cargo' => 'Presidente',
        'instagram' => '@Ana.Souza',
        'foto' => UploadedFile::fake()->image('ana.jpg', 1200, 800),
        'ativo' => 1,
    ])->assertRedirect(route('admin.equipe.index'));

    $ana = Integrante::sole();
    [$largura, $altura] = getimagesizefromstring(Storage::disk('public')->get($ana->foto));
    expect($ana->instagram)->toBe('ana.souza')
        ->and([$largura, $altura])->toBe([600, 600]);
});

it('ordena integrantes dentro da diretoria e manda para o fim ao trocar de diretoria', function () {
    $presidencia = Diretoria::create(['nome' => 'Presidência']);
    $eventos = Diretoria::create(['nome' => 'Eventos']);
    $ana = Integrante::create(['diretoria_id' => $presidencia->id, 'nome' => 'Ana', 'cargo' => 'Presidente']);
    $bia = Integrante::create(['diretoria_id' => $presidencia->id, 'nome' => 'Bia', 'cargo' => 'Vice']);
    Integrante::create(['diretoria_id' => $eventos->id, 'nome' => 'Caio', 'cargo' => 'Diretor']);

    $this->patch(route('admin.equipe.integrantes.mover', $bia), ['direcao' => 'cima']);
    expect($presidencia->integrantes()->pluck('nome')->all())->toBe(['Bia', 'Ana']);

    $this->put(route('admin.equipe.integrantes.update', $ana), ['diretoria_id' => $eventos->id, 'nome' => 'Ana', 'cargo' => 'Presidente', 'ativo' => 1]);
    expect($eventos->integrantes()->pluck('nome')->all())->toBe(['Caio', 'Ana']);
});

it('não exclui diretoria com integrantes', function () {
    $diretoria = Diretoria::create(['nome' => 'Presidência']);
    Integrante::create(['diretoria_id' => $diretoria->id, 'nome' => 'Ana', 'cargo' => 'Presidente']);

    $this->delete(route('admin.equipe.diretorias.destroy', $diretoria))->assertSessionHasErrors('ativo');

    expect(Diretoria::count())->toBe(1);
});

it('mostra na loja só integrantes ativos', function () {
    $diretoria = Diretoria::create(['nome' => 'Presidência']);
    Integrante::create(['diretoria_id' => $diretoria->id, 'nome' => 'Ana Visível', 'cargo' => 'Presidente']);
    Integrante::create(['diretoria_id' => $diretoria->id, 'nome' => 'Bia Oculta', 'cargo' => 'Vice', 'ativo' => false]);

    $this->get(route('prototipo.equipe'))->assertOk()->assertSee('Ana Visível')->assertDontSee('Bia Oculta');
});

it('remove integrante e a foto', function () {
    $diretoria = Diretoria::create(['nome' => 'Presidência']);
    $this->post(route('admin.equipe.integrantes.store'), [
        'diretoria_id' => $diretoria->id, 'nome' => 'Ana', 'cargo' => 'Presidente',
        'foto' => UploadedFile::fake()->image('ana.jpg', 600, 600), 'ativo' => 1,
    ]);
    $ana = Integrante::sole();

    $this->delete(route('admin.equipe.integrantes.destroy', $ana));

    Storage::disk('public')->assertMissing($ana->foto);
    expect(Integrante::count())->toBe(0);
});
