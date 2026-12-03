<?php

namespace App\Modulos\Conteudo;

use App\Models\Configuracao;
use Illuminate\Support\Facades\Cache;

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
    ];

    public function get(string $chave, mixed $padrao = null): mixed
    {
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
            $configuracao = Configuracao::firstOrNew(['chave' => $chave]);

            if ($configuracao->exists && $configuracao->valor === $valor) {
                continue;
            }

            $configuracao->valor = $valor;
            $configuracao->save();
        }

        Cache::forget(self::CACHE);
    }
}
