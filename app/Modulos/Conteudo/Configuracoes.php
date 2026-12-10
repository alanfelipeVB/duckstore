<?php

namespace App\Modulos\Conteudo;

use App\Models\Configuracao;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Leitura e gravação das configurações editáveis no painel, com cache e valores padrão.
 */
class Configuracoes
{
    private const CACHE = 'configuracoes';

    /** Valores usados enquanto o admin não altera nada. */
    public const PADROES = [
        'logo' => null,
        'cor_principal' => Cores::PRINCIPAL_PADRAO,
        'cor_apoio' => Cores::APOIO_PADRAO,
        'contato_instagram' => null,
        'contato_whatsapp' => null,
        'contato_email' => null,
        'retirada_local' => 'Sala da atlética',
        'retirada_horario' => null,
        'parcelas_maximo' => 6,
        'parcela_minima_centavos' => 2000,
        // Pagamentos (M8): simulador só funciona fora de produção.
        'pagamento_ambiente' => 'simulador',
        'pagamento_pix_ativo' => true,
        'pagamento_cartao_ativo' => true,
        'mp_teste_public_key' => null,
        'mp_producao_public_key' => null,
        'troca_prazo_dias' => 7,
        // E-mail (M10): SMTP do Brevo; a chave fica em SECRETAS.
        'email_remetente' => null,
        'smtp_host' => 'smtp-relay.brevo.com',
        'smtp_porta' => 587,
        'smtp_usuario' => null,
        // Segurança e estatísticas (M14): a chave secreta do Turnstile fica em SECRETAS.
        'turnstile_site_key' => null,
        'analytics_token' => null,
    ];

    /** Configurações guardadas criptografadas (APP_KEY) e ocultas na auditoria. */
    public const SECRETAS = ['mp_teste_access_token', 'mp_producao_access_token', 'mp_webhook_segredo', 'smtp_chave', 'turnstile_secret'];

    public function get(string $chave, mixed $padrao = null): mixed
    {
        if (in_array($chave, self::SECRETAS, true)) {
            throw new \LogicException("Use segredo('{$chave}') para ler configurações secretas.");
        }

        $valores = Cache::rememberForever(self::CACHE, fn () => Configuracao::query()->pluck('valor', 'chave')->all());

        return $valores[$chave] ?? $padrao ?? self::PADROES[$chave] ?? null;
    }

    /**
     * Grava várias configurações de uma vez. Só registra (e audita) o que mudou.
     *
     * @param  array<string, mixed>  $valores
     */
    public function salvar(array $valores): void
    {
        foreach ($valores as $chave => $valor) {
            if (in_array($chave, self::SECRETAS, true)) {
                throw new \LogicException("Use salvarSegredo('{$chave}') para gravar configurações secretas.");
            }

            $configuracao = Configuracao::firstOrNew(['chave' => $chave]);

            if ($configuracao->exists && $configuracao->valor === $valor) {
                continue;
            }

            $configuracao->valor = $valor;
            $configuracao->save();
        }

        Cache::forget(self::CACHE);
    }

    /** Valor secreto descriptografado, ou null se não houver. */
    public function segredo(string $chave): ?string
    {
        $cifrado = Configuracao::query()->where('chave', $chave)->first()?->valor;

        return is_string($cifrado) && $cifrado !== '' ? Crypt::decryptString($cifrado) : null;
    }

    public function temSegredo(string $chave): bool
    {
        return $this->segredo($chave) !== null;
    }

    /** Grava criptografado; vazio apaga o segredo. */
    public function salvarSegredo(string $chave, ?string $valor): void
    {
        if (! in_array($chave, self::SECRETAS, true)) {
            throw new \LogicException("{$chave} não é uma configuração secreta.");
        }

        $valor = $valor !== null ? trim($valor) : null;

        if ($valor === null || $valor === '') {
            Configuracao::query()->where('chave', $chave)->first()?->delete();

            return;
        }

        $configuracao = Configuracao::firstOrNew(['chave' => $chave]);
        $configuracao->criptografado = true;
        $configuracao->valor = Crypt::encryptString($valor);
        $configuracao->save();
    }
}
