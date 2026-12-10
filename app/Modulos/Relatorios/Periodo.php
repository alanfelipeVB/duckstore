<?php

namespace App\Modulos\Relatorios;

use Illuminate\Support\Carbon;

/**
 * Intervalo dos relatórios (padrão: mês atual) e se os pedidos de teste entram (RN-64: fora por padrão).
 */
final class Periodo
{
    public function __construct(
        public readonly Carbon $inicio,
        public readonly Carbon $fim,
        public readonly bool $incluirTeste = false,
    ) {}

    public static function mesAtual(bool $incluirTeste = false): self
    {
        return new self(now()->startOfMonth(), now()->endOfDay(), $incluirTeste);
    }

    /** Datas "Y-m-d" do formulário; vazias = mês atual. */
    public static function de(?string $de, ?string $ate, bool $incluirTeste = false): self
    {
        $inicio = $de ? Carbon::parse($de)->startOfDay() : now()->startOfMonth();
        $fim = $ate ? Carbon::parse($ate)->endOfDay() : now()->endOfDay();

        return $fim->lt($inicio) ? new self($fim->copy()->startOfDay(), $inicio->copy()->endOfDay(), $incluirTeste) : new self($inicio, $fim, $incluirTeste);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    public function intervalo(): array
    {
        return [$this->inicio, $this->fim];
    }

    public function descricao(): string
    {
        return $this->inicio->format('d/m/Y').' a '.$this->fim->format('d/m/Y').($this->incluirTeste ? ' (com pedidos de teste)' : '');
    }

    /** Parâmetros para links e exportação. */
    public function query(): array
    {
        return array_filter([
            'de' => $this->inicio->toDateString(),
            'ate' => $this->fim->toDateString(),
            'teste' => $this->incluirTeste ? 1 : null,
        ]);
    }
}
