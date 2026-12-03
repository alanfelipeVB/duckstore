<?php

namespace App\Modulos\Precificacao;

use App\Models\TabelaJuros;
use App\Modulos\Conteudo\Configuracoes;
use App\Support\Percentual;
use InvalidArgumentException;

/**
 * Opções de parcelamento no cartão (RN-51 a RN-54).
 *
 * 1x é sempre sem juros. De 2x em diante: só as parcelas com percentual na tabela, até o máximo
 * configurado e desde que cada parcela fique igual ou acima do valor mínimo.
 * Juros = total × percentual da faixa, ao centavo, meio para cima.
 */
class Juros
{
    public const MAXIMO_ABSOLUTO = 12;

    public function __construct(private readonly Configuracoes $configuracoes) {}

    public function maximoDeParcelas(): int
    {
        return (int) $this->configuracoes->get('parcelas_maximo');
    }

    public function parcelaMinima(): int
    {
        return (int) $this->configuracoes->get('parcela_minima_centavos');
    }

    /** @return array<int, int> parcelas => percentual em centésimos */
    public function tabela(): array
    {
        return TabelaJuros::query()->orderBy('parcelas')->pluck('percentual_centesimos', 'parcelas')->all();
    }

    /**
     * @return list<array{parcelas: int, percentual: int, juros: int, total: int, valor_parcela: int}>
     */
    public function opcoes(int $totalCentavos): array
    {
        $opcoes = [$this->opcao($totalCentavos, 1, 0)];

        if ($totalCentavos <= 0) {
            return $opcoes;
        }

        foreach ($this->tabela() as $parcelas => $percentual) {
            if ($parcelas < 2 || $parcelas > $this->maximoDeParcelas()) {
                continue;
            }

            $opcao = $this->opcao($totalCentavos, $parcelas, $percentual);
            if ($opcao['valor_parcela'] >= $this->parcelaMinima()) {
                $opcoes[] = $opcao;
            }
        }

        return $opcoes;
    }

    /** @return array{parcelas: int, percentual: int, juros: int, total: int, valor_parcela: int} */
    public function calcular(int $totalCentavos, int $parcelas): array
    {
        foreach ($this->opcoes($totalCentavos) as $opcao) {
            if ($opcao['parcelas'] === $parcelas) {
                return $opcao;
            }
        }

        throw new InvalidArgumentException("Parcelamento em {$parcelas}x não está disponível para este valor.");
    }

    /** Maior parcelamento disponível (para mostrar "ou até 6x de R$ …"). */
    public function maiorOpcao(int $totalCentavos): ?array
    {
        $opcoes = $this->opcoes($totalCentavos);

        return count($opcoes) > 1 ? end($opcoes) : null;
    }

    /** @return array{parcelas: int, percentual: int, juros: int, total: int, valor_parcela: int} */
    private function opcao(int $base, int $parcelas, int $percentual): array
    {
        $juros = Percentual::aplicar($base, $percentual);
        $total = $base + $juros;

        return [
            'parcelas' => $parcelas,
            'percentual' => $percentual,
            'juros' => $juros,
            'total' => $total,
            // Valor exibido de cada parcela; o Mercado Pago divide o total cobrado.
            'valor_parcela' => intdiv($total + $parcelas - 1, $parcelas),
        ];
    }
}
