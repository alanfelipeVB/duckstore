<?php

namespace App\Support;

/**
 * Conversão entre o valor digitado ("1.234,56") e centavos (123456). Nunca usa ponto flutuante.
 */
class Dinheiro
{
    /** Aceita "59", "59,9", "59,90", "1.234,56" e "R$ 59,90". */
    public const REGEX = '/^\s*(R\$\s*)?\d{1,3}(\.?\d{3})*(,\d{1,2})?\s*$/';

    public static function valido(?string $valor): bool
    {
        return is_string($valor) && preg_match(self::REGEX, $valor) === 1;
    }

    public static function paraCentavos(?string $valor): ?int
    {
        if ($valor === null || trim($valor) === '') {
            return null;
        }

        $limpo = str_replace(['R$', ' ', '.'], '', $valor);
        [$reais, $centavos] = array_pad(explode(',', $limpo, 2), 2, '0');

        return (int) $reais * 100 + (int) str_pad(substr($centavos, 0, 2), 2, '0');
    }

    /** 123456 → "1.234,56" (sem "R$", para preencher campos). */
    public static function paraCampo(?int $centavos): string
    {
        if ($centavos === null) {
            return '';
        }

        $sinal = $centavos < 0 ? '-' : '';
        $centavos = abs($centavos);

        return $sinal.number_format(intdiv($centavos, 100), 0, ',', '.').','.str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
    }

    /** 123456 → "R$ 1.234,56". */
    public static function formatar(int $centavos): string
    {
        return 'R$ '.self::paraCampo($centavos);
    }
}
