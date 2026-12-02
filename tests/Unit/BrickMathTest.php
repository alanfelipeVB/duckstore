<?php

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

it('calcula valores em centavos sem erro de ponto flutuante', function () {
    // 0,1 + 0,2 em float dá 0,30000000000000004; em BigDecimal dá exatamente 0,3.
    expect((string) BigDecimal::of('0.1')->plus('0.2'))->toBe('0.3');

    // 4,5% de juros sobre R$ 89,90 (8990 centavos), arredondado ao centavo, meio para cima.
    $juros = BigDecimal::of(8990)->multipliedBy('0.045')->toScale(0, RoundingMode::HalfUp);
    expect($juros->toInt())->toBe(405);
});
