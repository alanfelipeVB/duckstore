<?php

it('exibe a página provisória da loja', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('DuckStore')
        ->assertSee('lang="pt-BR"', false);
});

it('usa o fuso horário de Brasília', function () {
    expect(config('app.timezone'))->toBe('America/Sao_Paulo')
        ->and(now()->getTimezone()->getName())->toBe('America/Sao_Paulo');
});

it('usa o idioma português do Brasil', function () {
    expect(app()->getLocale())->toBe('pt_BR')
        ->and(__('validation.required', ['attribute' => 'nome']))->not->toBe('validation.required');
});

it('conecta ao banco MySQL de testes', function () {
    expect(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('duckstore_testing');
});
