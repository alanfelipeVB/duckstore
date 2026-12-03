<?php

namespace App\Modulos\Cupons;

use App\Models\Cupom;
use App\Models\Pedido;
use Illuminate\Database\Eloquent\Builder;

/**
 * Quantas vagas de um cupom estão ocupadas (RN-47): pedidos pagos (consumidas) e pedidos
 * aguardando pagamento dentro do prazo ou reservas de encomenda (ocupando). Expirou, cancelou ou não pagou: a vaga volta.
 *
 * O checkout trava o cupom (lockForUpdate) na mesma transação que cria o pedido,
 * para dois clientes não pegarem a última vaga.
 */
class UsoDeCupom
{
    public function ocupados(Cupom $cupom): int
    {
        return $this->consulta($cupom)->count();
    }

    public function ocupadosPorEmail(Cupom $cupom, string $email): int
    {
        return $this->consulta($cupom)->where('cliente_email', mb_strtolower(trim($email)))->count();
    }

    /** Pode ser excluído só se nunca entrou em pedido (depois disso, apenas desativar). */
    public function foiUsado(Cupom $cupom): bool
    {
        return Pedido::query()->where('cupom_id', $cupom->id)->exists();
    }

    /** @return Builder<Pedido> */
    private function consulta(Cupom $cupom): Builder
    {
        return Pedido::query()
            ->where('cupom_id', $cupom->id)
            ->where(fn (Builder $q) => $q->whereIn('status', Pedido::PAGOS)
                ->orWhere(fn (Builder $q) => $q->reservando())
                // Encomenda: a reserva garante o desconto (RN-24) e ocupa a vaga até pagar ou ficar "Não pago".
                ->orWhere(fn (Builder $q) => $q->where('tipo', 'encomenda')->whereIn('status', ['reservado', 'aguardando_pagamento'])));
    }
}
