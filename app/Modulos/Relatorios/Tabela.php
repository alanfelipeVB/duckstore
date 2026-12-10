<?php

namespace App\Modulos\Relatorios;

/**
 * Uma tabela de relatório: mostrada na tela e exportada (cada tabela vira uma aba do Excel).
 * Valores de dinheiro ficam em centavos; quem mostra ou exporta formata.
 */
final class Tabela
{
    public const TEXTO = 'texto';

    public const INTEIRO = 'inteiro';

    public const DINHEIRO = 'dinheiro';

    /**
     * @param  array<string, string>  $colunas  rótulo => tipo (texto, inteiro, dinheiro)
     * @param  list<list<mixed>>  $linhas
     * @param  ?list<mixed>  $total  linha de total (mesma ordem das colunas)
     */
    public function __construct(
        public readonly string $titulo,
        public readonly array $colunas,
        public readonly array $linhas,
        public readonly ?array $total = null,
        public readonly ?string $nota = null,
    ) {}

    /** Soma das colunas de dinheiro e inteiros (a primeira coluna vira "Total"). */
    public static function comTotal(string $titulo, array $colunas, array $linhas, ?string $nota = null): self
    {
        $tipos = array_values($colunas);
        $total = [];
        foreach ($tipos as $i => $tipo) {
            $total[$i] = match (true) {
                $i === 0 => 'Total',
                in_array($tipo, [self::DINHEIRO, self::INTEIRO], true) => array_sum(array_column($linhas, $i)),
                default => '',
            };
        }

        return new self($titulo, $colunas, $linhas, $total, $nota);
    }

    /** @return list<string> */
    public function tipos(): array
    {
        return array_values($this->colunas);
    }
}
