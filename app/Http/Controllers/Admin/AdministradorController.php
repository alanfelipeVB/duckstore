<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Usuario;
use App\Notifications\LinkDeSenha;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Gestão dos administradores. Todos têm o mesmo acesso (RN-62).
 */
class AdministradorController extends Controller
{
    public function index(): View
    {
        return view('admin.administradores.index', [
            'administradores' => Usuario::query()->orderByDesc('ativo')->orderBy('nome')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.administradores.form', ['administrador' => new Usuario]);
    }

    /**
     * Cadastra o administrador sem senha conhecida e envia um convite
     * para que ele mesmo crie a senha (ninguém precisa repassar senha).
     */
    public function store(Request $request): RedirectResponse
    {
        $dados = $this->validar($request);

        $administrador = Usuario::create([
            'nome' => $dados['nome'],
            'email' => $dados['email'],
            'password' => Str::password(40),
        ]);

        Auditoria::registrar('administrador_criado', $administrador, depois: ['nome' => $administrador->nome, 'email' => $administrador->email]);
        $this->enviarConvite($administrador);

        return redirect()->route('admin.administradores.index')
            ->with('sucesso', "Administrador cadastrado. Enviamos um convite para {$administrador->email} criar a senha.");
    }

    public function edit(Usuario $administrador): View
    {
        return view('admin.administradores.form', ['administrador' => $administrador]);
    }

    public function update(Request $request, Usuario $administrador): RedirectResponse
    {
        $administrador->update($this->validar($request, $administrador));

        return redirect()->route('admin.administradores.index')->with('sucesso', 'Dados do administrador atualizados.');
    }

    public function alternarAtivo(Request $request, Usuario $administrador): RedirectResponse
    {
        if (! $administrador->ativo) {
            $administrador->update(['ativo' => true]);
            Auditoria::registrar('administrador_ativado', $administrador);

            return back()->with('sucesso', "{$administrador->nome} voltou a ter acesso ao painel.");
        }

        if ($administrador->is($request->user())) {
            throw ValidationException::withMessages(['ativo' => 'Você não pode desativar o seu próprio acesso.']);
        }

        DB::transaction(function () use ($administrador) {
            // Bloqueia os administradores ativos para que duas desativações simultâneas
            // não deixem o painel sem ninguém.
            $ativos = Usuario::ativos()->lockForUpdate()->count();

            if ($ativos <= 1) {
                throw ValidationException::withMessages(['ativo' => 'O painel precisa de pelo menos um administrador ativo.']);
            }

            $administrador->update(['ativo' => false]);
            Auditoria::registrar('administrador_desativado', $administrador);
        });

        return back()->with('sucesso', "{$administrador->nome} não tem mais acesso ao painel.");
    }

    /** Reenvia o link para o administrador criar uma nova senha (ex.: convite expirado). */
    public function enviarLinkSenha(Usuario $administrador): RedirectResponse
    {
        if (! $administrador->ativo) {
            throw ValidationException::withMessages(['ativo' => 'Reative o administrador antes de enviar o link.']);
        }

        $this->enviarConvite($administrador);
        Auditoria::registrar('link_senha_enviado', $administrador);

        return back()->with('sucesso', "Link de senha enviado para {$administrador->email}.");
    }

    /** @return array{nome: string, email: string} */
    private function validar(Request $request, ?Usuario $administrador = null): array
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);

        return $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('usuarios', 'email')->ignore($administrador)],
        ]);
    }

    private function enviarConvite(Usuario $administrador): void
    {
        $token = Password::broker('convites')->createToken($administrador);
        $administrador->notify(new LinkDeSenha($token, convite: true));
    }
}
