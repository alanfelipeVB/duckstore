<?php

namespace App\Modulos\Precificacao;

use InvalidArgumentException;

/**
 * Ordem de cálculo do pedido (RN-53):
 * subtotal (itens + personalização) − cupom − desconto manual = total do pedido;
 * total + juros do parcelamento = valor pago. Nada fica negativo.
 */
class Calculadora
{
    public function __construct(private readonly Juros $juros) {}

    /**
     * @return array{subtotal: int, desconto_cupom: int, desconto_manual: int, total: int, parcelas: int, juros: int, valor_pago: int}
     */
    public function calcular(int $subtotal, int $descontoCupom = 0, int $descontoManual = 0, int $parcelas = 1): array
    {
        if ($subtotal < 0 || $descontoCupom < 0 || $descontoManual < 0) {
            throw new InvalidArgumentException('Valores não podem ser negativos.');
        }

        $descontoCupom = min($descontoCupom, $subtotal);
        $descontoManual = min($descontoManual, $subtotal - $descontoCupom);
        $total = $subtotal - $descontoCupom - $descontoManual;

        $parcelamento = $this->juros->calcular($total, $parcelas);

        return [
            'subtotal' => $subtotal,
            'desconto_cupom' => $descontoCupom,
            'desconto_manual' => $descontoManual,
            'total' => $total,
            'parcelas' => $parcelas,
            'juros' => $parcelamento['juros'],
            'valor_pago' => $parcelamento['total'],
        ];
    }
}
