<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Usuario;
use App\Modulos\Seguranca\Turnstile;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as RegraSenha;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * "Esqueci minha senha" e definição de senha pelo link do e-mail (redefinição ou convite).
 */
class SenhaController extends Controller
{
    public function formularioEsqueci(): View
    {
        return view('admin.auth.esqueci-senha');
    }

    public function enviarLink(Request $request): RedirectResponse
    {
        $dados = $request->validate(['email' => ['required', 'email']]);
        app(Turnstile::class)->exigir($request, 'email');

        // Só administradores ativos recebem o link. A resposta é sempre a mesma,
        // para não revelar quais e-mails estão cadastrados.
        Password::broker('usuarios')->sendResetLink([
            'email' => mb_strtolower(trim($dados['email'])),
            'ativo' => true,
        ]);

        return back()->with('sucesso', 'Se o e-mail estiver cadastrado, você receberá um link para redefinir a senha.');
    }

    public function formularioRedefinir(Request $request, string $token): View
    {
        return view('admin.auth.redefinir-senha', [
            'token' => $token,
            'email' => (string) $request->query('email'),
            'convite' => $request->boolean('convite'),
        ]);
    }

    public function redefinir(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', RegraSenha::defaults()],
        ]);

        $broker = $request->boolean('convite') ? 'convites' : 'usuarios';

        $status = Password::broker($broker)->reset(
            [
                'email' => mb_strtolower(trim($dados['email'])),
                'password' => $dados['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $dados['token'],
                'ativo' => true,
            ],
            function (Usuario $usuario, string $senha) {
                $usuario->forceFill(['password' => $senha, 'remember_token' => Str::random(60)])->save();
                Auditoria::registrar('senha_redefinida', $usuario, usuarioId: $usuario->id);
                event(new PasswordReset($usuario));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'Este link é inválido ou expirou. Peça um novo link de senha.',
            ]);
        }

        return redirect()->route('admin.login')->with('sucesso', 'Senha definida. Agora é só entrar.');
    }
}
