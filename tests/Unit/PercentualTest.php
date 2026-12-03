<?php

use App\Support\Percentual;

it('converte texto em centésimos e volta', function (string $texto, int $centesimos, string $campo) {
    expect(Percentual::valido($texto))->toBeTrue()
        ->and(Percentual::paraCentesimos($texto))->toBe($centesimos)
        ->and(Percentual::paraCampo($centesimos))->toBe($campo);
})->with([
    ['10', 1000, '10'],
    ['10,5', 1050, '10,5'],
    ['4,50', 450, '4,5'],
    ['4,5%', 450, '4,5'],
    ['0,01', 1, '0,01'],
    ['100', 10000, '100'],
]);

it('recusa formatos inválidos e trata vazio como nada', function () {
    expect(Percentual::valido('10.5'))->toBeFalse()
        ->and(Percentual::valido('abc'))->toBeFalse()
        ->and(Percentual::valido('1,234'))->toBeFalse()
        ->and(Percentual::paraCentesimos(''))->toBeNull()
        ->and(Percentual::paraCentesimos(null))->toBeNull()
        ->and(Percentual::formatar(1250))->toBe('12,5%');
});

it('arredonda ao centavo meio para cima, sem ponto flutuante', function (int $centavos, int $centesimos, int $esperado) {
    expect(Percentual::aplicar($centavos, $centesimos))->toBe($esperado);
})->with([
    'exato' => [10000, 1000, 1000],
    'meio sobe' => [50, 1000, 5],          // 5,0
    '0,5 centavo sobe' => [5, 1000, 1],      // 0,5 → 1
    '0,49 desce' => [49, 100, 0],            // 0,49 → 0
    '4,5% de 89,90' => [8990, 450, 405],     // 404,55 → 405
    'zero' => [0, 1500, 0],
]);
