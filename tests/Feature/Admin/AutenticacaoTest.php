<?php

use App\Models\Auditoria;
use App\Models\Usuario;
use App\Notifications\LinkDeSenha;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

it('redireciona visitante do painel para o login', function () {
    $this->get('/admin')->assertRedirect(route('admin.login'));
});

it('entra com e-mail e senha corretos e registra o acesso', function () {
    $usuario = Usuario::factory()->create(['email' => 'ana@duckstore.test']);

    $this->post(route('admin.login.entrar'), ['email' => ' ANA@duckstore.test ', 'password' => 'SenhaForte123'])
        ->assertRedirect(route('admin.painel'));

    $this->assertAuthenticatedAs($usuario);
    expect($usuario->fresh()->ultimo_acesso_em)->not->toBeNull()
        ->and(Auditoria::where('acao', 'login')->where('usuario_id', $usuario->id)->exists())->toBeTrue();
});

it('recusa senha errada e registra a tentativa', function () {
    Usuario::factory()->create(['email' => 'ana@duckstore.test']);

    $this->from(route('admin.login'))
        ->post(route('admin.login.entrar'), ['email' => 'ana@duckstore.test', 'password' => 'errada'])
        ->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.']);

    $this->assertGuest();
    expect(Auditoria::where('acao', 'login_falhou')->first()->depois)->toBe(['email' => 'ana@duckstore.test']);
});

it('não deixa administrador desativado entrar', function () {
    Usuario::factory()->inativo()->create(['email' => 'ana@duckstore.test']);

    $this->post(route('admin.login.entrar'), ['email' => 'ana@duckstore.test', 'password' => 'SenhaForte123'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('bloqueia após 5 tentativas erradas por minuto', function () {
    Usuario::factory()->create(['email' => 'ana@duckstore.test']);

    foreach (range(1, 5) as $tentativa) {
        $this->post(route('admin.login.entrar'), ['email' => 'ana@duckstore.test', 'password' => 'errada']);
    }

    $this->post(route('admin.login.entrar'), ['email' => 'ana@duckstore.test', 'password' => 'SenhaForte123'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('encerra a sessão de quem foi desativado enquanto estava logado', function () {
    $usuario = Usuario::factory()->create();
    $this->actingAs($usuario);
    $usuario->forceFill(['ativo' => false])->saveQuietly();

    $this->get('/admin')->assertRedirect(route('admin.login'));
    $this->assertGuest();
});

it('sai do painel e registra a saída', function () {
    $usuario = Usuario::factory()->create();

    $this->actingAs($usuario)->post(route('admin.sair'))->assertRedirect(route('admin.login'));

    $this->assertGuest();
    expect(Auditoria::where('acao', 'logout')->exists())->toBeTrue();
});

it('envia link de redefinição só para administrador ativo, com a mesma resposta para todos', function () {
    Notification::fake();
    $ativo = Usuario::factory()->create(['email' => 'ativo@duckstore.test']);
    $inativo = Usuario::factory()->inativo()->create(['email' => 'inativo@duckstore.test']);
    $mensagem = 'Se o e-mail estiver cadastrado, você receberá um link para redefinir a senha.';

    foreach (['ativo@duckstore.test', 'inativo@duckstore.test', 'ninguem@duckstore.test'] as $email) {
        $this->post(route('admin.senha.enviar-link'), ['email' => $email])->assertSessionHas('sucesso', $mensagem);
    }

    Notification::assertSentTo($ativo, LinkDeSenha::class, fn ($n) => $n->convite === false);
    Notification::assertNotSentTo($inativo, LinkDeSenha::class);
});

it('redefine a senha pelo link do e-mail', function () {
    $usuario = Usuario::factory()->create(['email' => 'ana@duckstore.test']);
    $token = Password::broker('usuarios')->createToken($usuario);

    $this->post(route('admin.senha.salvar'), [
        'token' => $token,
        'email' => 'ana@duckstore.test',
        'password' => 'NovaSenha2026',
        'password_confirmation' => 'NovaSenha2026',
    ])->assertRedirect(route('admin.login'));

    $this->post(route('admin.login.entrar'), ['email' => 'ana@duckstore.test', 'password' => 'NovaSenha2026'])
        ->assertRedirect(route('admin.painel'));
    expect(Auditoria::where('acao', 'senha_redefinida')->where('usuario_id', $usuario->id)->exists())->toBeTrue();
});

it('recusa senha fraca e link inválido', function () {
    $usuario = Usuario::factory()->create(['email' => 'ana@duckstore.test']);
    $token = Password::broker('usuarios')->createToken($usuario);

    $this->post(route('admin.senha.salvar'), [
        'token' => $token, 'email' => 'ana@duckstore.test',
        'password' => 'fraca', 'password_confirmation' => 'fraca',
    ])->assertSessionHasErrors('password');

    $this->post(route('admin.senha.salvar'), [
        'token' => 'token-falso', 'email' => 'ana@duckstore.test',
        'password' => 'NovaSenha2026', 'password_confirmation' => 'NovaSenha2026',
    ])->assertSessionHasErrors('email');
});
