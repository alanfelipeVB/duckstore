<?php

namespace App\Modulos\Seguranca;

use App\Modulos\Conteudo\Configuracoes;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Anti-robô invisível da Cloudflare (RF-CHK-09, RNF-09) no checkout, na reserva, no login e no
 * "esqueci minha senha" do painel. Sem as duas chaves cadastradas no painel, fica desligado.
 */
class Turnstile
{
    public const CAMPO = 'cf-turnstile-response';

    private const VERIFICACAO = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function __construct(private readonly Configuracoes $configuracoes) {}

    public function ativo(): bool
    {
        return filled($this->siteKey()) && $this->configuracoes->temSegredo('turnstile_secret');
    }

    public function siteKey(): ?string
    {
        return $this->configuracoes->get('turnstile_site_key');
    }

    /**
     * Confere o token na Cloudflare. Se a Cloudflare não responder, deixa passar (e registra no log):
     * o limite de tentativas continua valendo, e a loja e o login não param por falha de terceiros.
     */
    public function verificar(?string $token, ?string $ip): bool
    {
        if (! $this->ativo()) {
            return true;
        }
        if (blank($token) || mb_strlen($token) > 2048) {
            return false;
        }

        try {
            $resposta = Http::asForm()->timeout(5)->post(self::VERIFICACAO, [
                'secret' => $this->configuracoes->segredo('turnstile_secret'),
                'response' => $token,
                'remoteip' => $ip,
            ]);
        } catch (ConnectionException $e) {
            Log::warning('Turnstile indisponível, verificação ignorada: '.$e->getMessage());

            return true;
        }

        if ($resposta->serverError()) {
            Log::warning('Turnstile respondeu com erro '.$resposta->status().', verificação ignorada.');

            return true;
        }

        return $resposta->json('success') === true;
    }

    /** Lança erro de validação no campo indicado se o token não passar. */
    public function exigir(Request $request, string $campoDoErro): void
    {
        if (! $this->verificar($request->input(self::CAMPO), $request->ip())) {
            throw ValidationException::withMessages([
                $campoDoErro => 'Não conseguimos confirmar que você não é um robô. Espere alguns segundos e tente de novo.',
            ]);
        }
    }
}
