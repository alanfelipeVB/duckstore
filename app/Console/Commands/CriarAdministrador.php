<?php

namespace App\Console\Commands;

use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Cria um administrador pelo terminal. Usado para o primeiro acesso ao painel;
 * os demais são cadastrados pelo próprio painel.
 */
class CriarAdministrador extends Command
{
    protected $signature = 'duckstore:criar-admin';

    protected $description = 'Cria um administrador do painel';

    public function handle(): int
    {
        $dados = [
            'nome' => $this->ask('Nome'),
            'email' => mb_strtolower(trim((string) $this->ask('E-mail'))),
            'password' => $this->secret('Senha (mínimo 10 caracteres, com maiúsculas, minúsculas e números)'),
        ];
        $dados['password_confirmation'] = $this->secret('Repita a senha');

        $validacao = Validator::make($dados, [
            'nome' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('usuarios', 'email')],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        if ($validacao->fails()) {
            foreach ($validacao->errors()->all() as $erro) {
                $this->error($erro);
            }

            return self::FAILURE;
        }

        $usuario = Usuario::create([
            'nome' => $dados['nome'],
            'email' => $dados['email'],
            'password' => $dados['password'],
        ]);

        Auditoria::registrar('administrador_criado', $usuario, depois: ['nome' => $usuario->nome, 'email' => $usuario->email]);

        $this->info("Administrador {$usuario->email} criado.");

        return self::SUCCESS;
    }
}
