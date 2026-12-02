<?php

use App\Models\Auditoria;
use App\Models\Usuario;
use App\Notifications\LinkDeSenha;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

beforeEach(function () {
    $this->admin = Usuario::factory()->create(['nome' => 'Ana']);
    $this->actingAs($this->admin);
});

it('lista os administradores', function () {
    Usuario::factory()->create(['nome' => 'Bruno']);

    $this->get(route('admin.administradores.index'))->assertOk()->assertSee('Ana')->assertSee('Bruno');
});

it('cadastra administrador e envia convite que vale 48 horas', function () {
    Notification::fake();

    $this->post(route('admin.administradores.store'), ['nome' => 'Carla', 'email' => 'CARLA@duckstore.test'])
        ->assertRedirect(route('admin.administradores.index'));

    $carla = Usuario::where('email', 'carla@duckstore.test')->firstOrFail();
    expect($carla->ativo)->toBeTrue()
        ->and(Auditoria::where('acao', 'administrador_criado')->where('entidade_id', $carla->id)->exists())->toBeTrue();

    $tokenEnviado = null;
    Notification::assertSentTo($carla, LinkDeSenha::class, function ($notificacao) use (&$tokenEnviado) {
        $tokenEnviado = $notificacao->token;

        return $notificacao->convite === true;
    });

    // O convite ainda vale depois de 47 horas.
    $this->travel(47)->hours();
    $this->post(route('admin.sair'));
    $this->post(route('admin.senha.salvar'), [
        'token' => $tokenEnviado, 'email' => 'carla@duckstore.test', 'convite' => 1,
        'password' => 'SenhaDaCarla1', 'password_confirmation' => 'SenhaDaCarla1',
    ])->assertRedirect(route('admin.login'));
});

it('não aceita e-mail repetido', function () {
    Usuario::factory()->create(['email' => 'bruno@duckstore.test']);

    $this->post(route('admin.administradores.store'), ['nome' => 'Outro', 'email' => 'Bruno@duckstore.test'])
        ->assertSessionHasErrors('email');
});

it('edita nome e e-mail de um administrador e registra a alteração', function () {
    $bruno = Usuario::factory()->create(['nome' => 'Bruno']);

    $this->put(route('admin.administradores.update', $bruno), ['nome' => 'Bruno Souza', 'email' => 'bruno.souza@duckstore.test'])
        ->assertRedirect(route('admin.administradores.index'));

    $registro = Auditoria::where('acao', 'alterado')->where('entidade_id', $bruno->id)->latest('id')->first();
    expect($bruno->fresh()->nome)->toBe('Bruno Souza')
        ->and($registro->antes['nome'])->toBe('Bruno')
        ->and($registro->depois['nome'])->toBe('Bruno Souza');
});

it('desativa e reativa outro administrador', function () {
    $bruno = Usuario::factory()->create();

    $this->patch(route('admin.administradores.ativo', $bruno))->assertSessionHasNoErrors();
    expect($bruno->fresh()->ativo)->toBeFalse()
        ->and(Auditoria::where('acao', 'administrador_desativado')->exists())->toBeTrue();

    $this->patch(route('admin.administradores.ativo', $bruno))->assertSessionHasNoErrors();
    expect($bruno->fresh()->ativo)->toBeTrue();
});

it('não deixa o administrador desativar a si mesmo', function () {
    Usuario::factory()->create();

    $this->patch(route('admin.administradores.ativo', $this->admin))->assertSessionHasErrors('ativo');

    expect($this->admin->fresh()->ativo)->toBeTrue();
});

it('não deixa o painel sem nenhum administrador ativo', function () {
    // Situação limite: o único ativo é o outro; quem está logado foi desativado direto no banco.
    $bruno = Usuario::factory()->create();
    $this->admin->forceFill(['ativo' => false])->saveQuietly();
    $this->actingAs($this->admin->fresh()->forceFill(['ativo' => true]));

    $this->withoutMiddleware(\App\Http\Middleware\GarantirAdministradorAtivo::class)
        ->patch(route('admin.administradores.ativo', $bruno))
        ->assertSessionHasErrors(['ativo' => 'O painel precisa de pelo menos um administrador ativo.']);

    expect($bruno->fresh()->ativo)->toBeTrue();
});

it('reenvia link de senha para administrador ativo', function () {
    Notification::fake();
    $bruno = Usuario::factory()->create();

    $this->post(route('admin.administradores.link-senha', $bruno))->assertSessionHas('sucesso');

    Notification::assertSentTo($bruno, LinkDeSenha::class, fn ($n) => $n->convite === true);
    expect(Auditoria::where('acao', 'link_senha_enviado')->where('entidade_id', $bruno->id)->exists())->toBeTrue();
});

it('altera os próprios dados e a própria senha', function () {
    $this->put(route('admin.minha-conta.dados'), ['nome' => 'Ana Lima', 'email' => 'ana.lima@duckstore.test'])
        ->assertSessionHas('sucesso');
    expect($this->admin->fresh()->nome)->toBe('Ana Lima');

    $this->put(route('admin.minha-conta.senha'), [
        'senha_atual' => 'errada', 'password' => 'NovaSenha2026', 'password_confirmation' => 'NovaSenha2026',
    ])->assertSessionHasErrorsIn('senha', ['senha_atual']);

    $this->put(route('admin.minha-conta.senha'), [
        'senha_atual' => 'SenhaForte123', 'password' => 'NovaSenha2026', 'password_confirmation' => 'NovaSenha2026',
    ])->assertSessionHas('sucesso');

    $registro = Auditoria::where('acao', 'alterado')->where('entidade_id', $this->admin->id)->latest('id')->first();
    expect($registro->depois['password'])->toBe('[oculto]');
});
