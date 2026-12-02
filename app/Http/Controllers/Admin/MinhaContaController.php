<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class MinhaContaController extends Controller
{
    public function edit(Request $request): View
    {
        return view('admin.minha-conta', ['usuario' => $request->user()]);
    }

    public function atualizarDados(Request $request): RedirectResponse
    {
        $usuario = $request->user();
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);

        $usuario->update($request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('usuarios', 'email')->ignore($usuario)],
        ]));

        return back()->with('sucesso', 'Seus dados foram atualizados.');
    }

    public function atualizarSenha(Request $request): RedirectResponse
    {
        $dados = $request->validateWithBag('senha', [
            'senha_atual' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            'senha_atual.current_password' => 'A senha atual não confere.',
        ]);

        $request->user()->update(['password' => $dados['password']]);

        return back()->with('sucesso', 'Senha alterada.');
    }
}
