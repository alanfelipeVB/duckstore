<?php

use App\Modulos\Conteudo\Cores;

it('gera os tons a partir da cor principal, com 700 igual à cor escolhida', function () {
    $escala = (new Cores)->escala('#741f35');

    expect($escala)->toHaveKeys([50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950])
        ->and($escala[700])->toBe('#741f35')
        ->and($escala[50])->not->toBe($escala[950]);
});

it('calcula o contraste WCAG', function () {
    $cores = new Cores;

    expect(round($cores->contraste('#000000', '#ffffff'), 1))->toBe(21.0)
        ->and(round($cores->contraste('#741f35', '#ffffff'), 1))->toBeGreaterThan(4.5);
});

it('escolhe texto escuro sobre o dourado e branco sobre o vinho', function () {
    $cores = new Cores;

    expect($cores->textoSobre('#e0b354'))->toBe('#1c1917')
        ->and($cores->textoSobre('#741f35'))->toBe('#ffffff');
});

it('não alerta com as cores padrão', function () {
    expect((new Cores)->alertas(Cores::PRINCIPAL_PADRAO, Cores::APOIO_PADRAO))->toBe([]);
});

it('alerta quando a cor principal é clara demais ou parecida com a de apoio', function () {
    $alertas = (new Cores)->alertas('#f5e6a8', '#f3e3a0');

    expect($alertas)->toHaveCount(2);
});
