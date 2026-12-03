<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Percentuais guardados em centésimos (1050 = 10,5%) e a regra única de arredondamento
 * do sistema: ao centavo, meio para cima (P13), sem ponto flutuante.
 */
class Percentual
{
    /** Aceita "15", "10,5", "4,50" e "4,5%". */
    public const REGEX = '/^\s*\d{1,3}(,\d{1,2})?\s*%?\s*$/';

    public static function valido(?string $valor): bool
    {
        return is_string($valor) && preg_match(self::REGEX, $valor) === 1;
    }

    public static function paraCentesimos(?string $valor): ?int
    {
        if ($valor === null || trim($valor) === '') {
            return null;
        }

        [$inteiro, $fracao] = array_pad(explode(',', str_replace(['%', ' '], '', $valor), 2), 2, '0');

        return (int) $inteiro * 100 + (int) str_pad(substr($fracao, 0, 2), 2, '0');
    }

    /** 1050 → "10,5" (para campos). */
    public static function paraCampo(?int $centesimos): string
    {
        if ($centesimos === null) {
            return '';
        }

        $texto = intdiv($centesimos, 100).','.str_pad((string) ($centesimos % 100), 2, '0', STR_PAD_LEFT);

        return rtrim(rtrim($texto, '0'), ',');
    }

    /** 1050 → "10,5%". */
    public static function formatar(int $centesimos): string
    {
        return self::paraCampo($centesimos).'%';
    }

    /** Aplica o percentual sobre centavos: 8990 × 450 (4,5%) = 405 centavos, meio para cima. */
    public static function aplicar(int $centavos, int $centesimos): int
    {
        return BigDecimal::of($centavos)
            ->multipliedBy($centesimos)
            ->dividedBy(10000, 0, RoundingMode::HalfUp)
            ->toInt();
    }
}
