<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modulos\Conteudo\Configuracoes;
use App\Modulos\Conteudo\Cores;
use App\Support\Imagens;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Identidade e contatos da loja: logo, cores, redes, e-mail e local/horário de retirada padrão.
 */
class LojaController extends Controller
{
    public function __construct(
        private readonly Configuracoes $configuracoes,
        private readonly Cores $cores,
        private readonly Imagens $imagens,
    ) {}

    public function edit(): View
    {
        $principal = $this->configuracoes->get('cor_principal');
        $apoio = $this->configuracoes->get('cor_apoio');

        return view('admin.loja.edit', [
            'config' => $this->configuracoes,
            'alertas' => $this->cores->alertas($principal, $apoio),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge([
            'cor_principal' => Str::lower((string) $request->input('cor_principal')),
            'cor_apoio' => Str::lower((string) $request->input('cor_apoio')),
            'contato_instagram' => $this->usuarioInstagram($request->input('contato_instagram')),
            'contato_whatsapp' => $this->numeroWhatsapp($request->input('contato_whatsapp')),
        ]);

        $dados = $request->validate([
            'logo' => ['nullable', ...Imagens::REGRAS],
            'remover_logo' => ['boolean'],
            'cor_principal' => ['required', 'regex:/^#[0-9a-f]{6}$/'],
            'cor_apoio' => ['required', 'regex:/^#[0-9a-f]{6}$/'],
            'contato_instagram' => ['nullable', 'regex:/^[a-z0-9._]{1,30}$/'],
            'contato_whatsapp' => ['nullable', 'regex:/^55\d{10,11}$/'],
            'contato_email' => ['nullable', 'email', 'max:120'],
            'retirada_local' => ['required', 'string', 'max:160'],
            'retirada_horario' => ['nullable', 'string', 'max:160'],
        ], [
            'cor_principal.regex' => 'Escolha uma cor válida.',
            'cor_apoio.regex' => 'Escolha uma cor válida.',
            'contato_instagram.regex' => 'Informe só o usuário do Instagram (ex.: atleticaodonto) ou o link do perfil.',
            'contato_whatsapp.regex' => 'Informe o número com DDD (ex.: 38 99999-0000).',
        ]);

        $valores = collect($dados)->except(['logo', 'remover_logo'])->all();
        $logoAtual = $this->configuracoes->get('logo');

        if ($request->hasFile('logo')) {
            $valores['logo'] = $this->imagens->salvar($request->file('logo'), 'loja', 512, 512);
        } elseif ($request->boolean('remover_logo')) {
            $valores['logo'] = null;
        }

        $this->configuracoes->salvar($valores);

        if (array_key_exists('logo', $valores) && $logoAtual !== $valores['logo']) {
            $this->imagens->apagar($logoAtual);
        }

        $alertas = $this->cores->alertas($dados['cor_principal'], $dados['cor_apoio']);

        return redirect()->route('admin.loja.edit')->with('sucesso', $alertas
            ? 'Configurações salvas, mas veja os avisos de contraste abaixo.'
            : 'Configurações da loja salvas.');
    }

    /** Aceita "@usuario", "usuario" ou o link do perfil e guarda só o usuário. */
    private function usuarioInstagram(?string $valor): ?string
    {
        $valor = trim((string) $valor);

        if ($valor === '') {
            return null;
        }

        $valor = preg_replace('#^(https?://)?(www\.)?instagram\.com/#i', '', $valor);

        return Str::lower(trim((string) $valor, "@/ \t"));
    }

    /** Guarda só os dígitos, com o código do Brasil (55) na frente. */
    private function numeroWhatsapp(?string $valor): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $valor);

        if ($digitos === '') {
            return null;
        }

        return strlen($digitos) <= 11 ? '55'.$digitos : $digitos;
    }
}
