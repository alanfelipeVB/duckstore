<?php

use App\Support\Dinheiro;

it('converte o valor digitado em centavos sem ponto flutuante', function (string $digitado, int $centavos) {
    expect(Dinheiro::valido($digitado))->toBeTrue()
        ->and(Dinheiro::paraCentavos($digitado))->toBe($centavos);
})->with([
    ['59', 5900],
    ['59,9', 5990],
    ['59,90', 5990],
    ['1.234,56', 123456],
    ['1234,56', 123456],
    ['R$ 0,10', 10],
    ['0,29', 29],
]);

it('recusa formatos inválidos', function (string $digitado) {
    expect(Dinheiro::valido($digitado))->toBeFalse();
})->with(['59.90', '59,999', 'abc', '-10,00', '1,234.56', '']);

it('trata vazio como nulo', function () {
    expect(Dinheiro::paraCentavos(null))->toBeNull()
        ->and(Dinheiro::paraCentavos('  '))->toBeNull()
        ->and(Dinheiro::paraCampo(null))->toBe('');
});

it('formata centavos para o campo e para exibição', function () {
    expect(Dinheiro::paraCampo(123456))->toBe('1.234,56')
        ->and(Dinheiro::paraCampo(5))->toBe('0,05')
        ->and(Dinheiro::formatar(5990))->toBe('R$ 59,90')
        ->and(Dinheiro::formatar(100000000))->toBe('R$ 1.000.000,00');
});
