<?php

use App\Exceptions\RegistroImutavelException;
use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('não permite alterar nem apagar registros pelo sistema', function () {
    $registro = Auditoria::registrar('login', Usuario::factory()->create());

    expect(fn () => $registro->update(['acao' => 'logout']))->toThrow(RegistroImutavelException::class)
        ->and(fn () => $registro->delete())->toThrow(RegistroImutavelException::class);
});

it('não permite alterar nem apagar registros direto no banco', function () {
    $registro = Auditoria::registrar('login', Usuario::factory()->create());

    expect(fn () => DB::table('auditoria')->where('id', $registro->id)->update(['acao' => 'logout']))
        ->toThrow(QueryException::class)
        ->and(fn () => DB::table('auditoria')->where('id', $registro->id)->delete())
        ->toThrow(QueryException::class);
});

it('mostra e filtra o registro de atividades', function () {
    $ana = Usuario::factory()->create(['nome' => 'Ana']);
    $bruno = Usuario::factory()->create(['nome' => 'Bruno']);
    Auditoria::registrar('login', $ana, usuarioId: $ana->id);
    Auditoria::registrar('logout', $bruno, usuarioId: $bruno->id);

    $this->actingAs($ana)
        ->get(route('admin.atividades', ['usuario' => $bruno->id]))
        ->assertOk()
        ->assertSee('Saída')
        ->assertDontSee('<span class="selo bg-zinc-200 text-zinc-700">Login</span>', false);
});

it('cria o primeiro administrador pelo terminal', function () {
    $this->artisan('duckstore:criar-admin')
        ->expectsQuestion('Nome', 'Ana')
        ->expectsQuestion('E-mail', 'Ana@DuckStore.test')
        ->expectsQuestion('Senha (mínimo 10 caracteres, com maiúsculas, minúsculas e números)', 'SenhaForte123')
        ->expectsQuestion('Repita a senha', 'SenhaForte123')
        ->assertSuccessful();

    $ana = Usuario::where('email', 'ana@duckstore.test')->firstOrFail();
    expect(Auditoria::where('acao', 'administrador_criado')->where('entidade_id', $ana->id)->value('origem'))->toBe('console');
});
