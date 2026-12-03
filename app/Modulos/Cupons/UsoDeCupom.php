<?php

namespace App\Modulos\Cupons;

use App\Models\Cupom;

/**
 * Quantas vagas de um cupom estão ocupadas (RN-47): pedidos pagos (consumidas) e pedidos
 * aguardando pagamento ou reservados dentro do prazo (ocupando).
 *
 * Os pedidos entram no M8; até lá não há uso. O checkout (M8) também trava o cupom
 * (lockForUpdate) na mesma transação que cria o pedido, para dois clientes não pegarem a última vaga.
 */
class UsoDeCupom
{
    public function ocupados(Cupom $cupom): int
    {
        return 0;
    }

    public function ocupadosPorEmail(Cupom $cupom, string $email): int
    {
        return 0;
    }

    /** Pode ser excluído só se nunca foi usado (depois disso, apenas desativar). */
    public function foiUsado(Cupom $cupom): bool
    {
        return false;
    }
}
