<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Modulos\Conteudo\Configuracoes;
use App\Modulos\Seguranca\Turnstile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Chaves do Turnstile (anti-robô) e token do Cloudflare Web Analytics. A chave secreta fica
 * criptografada e nunca volta para a tela: o campo vazio mantém o valor atual.
 */
class SegurancaController extends Controller
{
    public function __construct(private readonly Configuracoes $configuracoes) {}

    public function edit(Turnstile $turnstile): View
    {
        return view('admin.seguranca.edit', [
            'configuracoes' => $this->configuracoes,
            'temSegredo' => $this->configuracoes->temSegredo('turnstile_secret'),
            'turnstileAtivo' => $turnstile->ativo(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'turnstile_site_key' => ['nullable', 'string', 'max:100', 'regex:/^[\w-]+$/'],
            'turnstile_secret' => ['nullable', 'string', 'max:200', 'regex:/^[\w-]+$/'],
            'remover_segredo' => ['nullable', 'boolean'],
            'analytics_token' => ['nullable', 'string', 'max:64', 'regex:/^[a-f0-9]{32}$/i'],
        ], [
            'turnstile_site_key.regex' => 'A Site Key tem só letras, números, "-" e "_".',
            'turnstile_secret.regex' => 'A Secret Key tem só letras, números, "-" e "_".',
            'analytics_token.regex' => 'O token do Web Analytics tem 32 letras e números (aparece no trecho data-cf-beacon).',
        ], [
            'turnstile_site_key' => 'Site Key', 'turnstile_secret' => 'Secret Key', 'analytics_token' => 'token do Web Analytics',
        ]);

        DB::transaction(function () use ($dados, $request) {
            $this->configuracoes->salvar([
                'turnstile_site_key' => $dados['turnstile_site_key'] ?? null,
                'analytics_token' => isset($dados['analytics_token']) ? mb_strtolower($dados['analytics_token']) : null,
            ]);

            if ($request->boolean('remover_segredo')) {
                $this->configuracoes->salvarSegredo('turnstile_secret', null);
            } elseif (filled($dados['turnstile_secret'] ?? null)) {
                $this->configuracoes->salvarSegredo('turnstile_secret', $dados['turnstile_secret']);
            }

            Auditoria::registrar('seguranca_alterada', depois: [
                'turnstile_site_key' => $dados['turnstile_site_key'] ?? null,
                'turnstile_secret' => $request->boolean('remover_segredo') ? 'removida' : (filled($dados['turnstile_secret'] ?? null) ? 'trocada' : 'mantida'),
                'analytics' => filled($dados['analytics_token'] ?? null) ? 'ligado' : 'desligado',
            ]);
        });

        return back()->with('sucesso', 'Configurações de segurança e estatísticas salvas.');
    }
}
