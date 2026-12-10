<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Modulos\Seguranca\Turnstile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AutenticacaoController extends Controller
{
    /** Tentativas de login permitidas por minuto para o mesmo e-mail e IP. */
    private const TENTATIVAS_POR_MINUTO = 5;

    public function formulario(): View
    {
        return view('admin.auth.login');
    }

    public function entrar(Request $request): RedirectResponse
    {
        $credenciais = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $email = mb_strtolower(trim($credenciais['email']));
        $chave = 'login:'.Str::transliterate($email).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($chave, self::TENTATIVAS_POR_MINUTO)) {
            throw ValidationException::withMessages([
                'email' => 'Muitas tentativas. Tente de novo em '.RateLimiter::availableIn($chave).' segundos.',
            ]);
        }

        app(Turnstile::class)->exigir($request, 'email');

        $autenticado = Auth::attempt(
            ['email' => $email, 'password' => $credenciais['password'], 'ativo' => true],
            $request->boolean('lembrar'),
        );

        if (! $autenticado) {
            RateLimiter::hit($chave, 60);
            Auditoria::registrar('login_falhou', depois: ['email' => $email]);

            throw ValidationException::withMessages(['email' => 'E-mail ou senha incorretos.']);
        }

        RateLimiter::clear($chave);
        $request->session()->regenerate();

        $usuario = $request->user();
        $usuario->forceFill(['ultimo_acesso_em' => now()])->save();
        Auditoria::registrar('login', $usuario);

        return redirect()->intended(route('admin.painel'));
    }

    public function sair(Request $request): RedirectResponse
    {
        Auditoria::registrar('logout', $request->user());

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login')->with('sucesso', 'Você saiu do painel.');
    }
}
