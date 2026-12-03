<?php

namespace App\Modulos\Pedidos;

use App\Models\HistoricoStatus;
use App\Models\ItemPedido;
use App\Models\Pedido;
use App\Models\Variacao;
use App\Modulos\Estoque\Estoque;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Máquina de status do pedido (doc 4.1). Toda mudança passa por aqui e fica no histórico.
 */
class StatusDoPedido
{
    public function __construct(private readonly Estoque $estoque) {}

    public function iniciar(Pedido $pedido): void
    {
        // Feito pelo cliente: sem autor, mesmo que o navegador tenha uma sessão do painel aberta.
        HistoricoStatus::create(['pedido_id' => $pedido->id, 'de' => null, 'para' => $pedido->status, 'usuario_id' => null]);
    }

    /**
     * Pagamento aprovado: dá baixa das peças ("venda online") e marca como pago (RN-17).
     * Pago depois do prazo ou de um cancelamento (RN-18): aceita se houver estoque para tudo;
     * senão não mexe no estoque e marca o pedido para o admin resolver.
     */
    public function pagar(Pedido $pedido): void
    {
        DB::transaction(function () use ($pedido) {
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();

            if (! in_array($pedido->status, ['aguardando_pagamento', 'expirado', 'cancelado'], true)) {
                return; // já pago (webhook repetido, por exemplo)
            }

            $foraDoPrazo = $pedido->status !== 'aguardando_pagamento';
            $observacao = $foraDoPrazo ? 'Pagamento aprovado depois do pedido estar '.mb_strtolower($pedido->rotuloStatus()).'.' : null;

            if ($pedido->tipo === 'estoque' && ! $this->darBaixa($pedido)) {
                $pedido->precisa_atencao = true;
                $observacao = trim($observacao.' Sem estoque para todas as peças: resolver com o cliente (estorno ou entrega posterior).');
            } elseif ($foraDoPrazo && $pedido->status === 'cancelado') {
                $pedido->precisa_atencao = true; // o admin tinha cancelado: decidir o que fazer
            }

            $pedido->pago_em = now();
            $this->mudar($pedido, 'pago', $observacao);
        });
    }

    /** Pedido de estoque sem pagamento no prazo: libera as peças (RN-15). */
    public function expirar(Pedido $pedido): void
    {
        $this->transicao($pedido, ['aguardando_pagamento'], 'expirado', 'Prazo de pagamento encerrado.');
    }

    /** Cancelamento pelo admin de pedido não pago (RF-PED-05). */
    public function cancelar(Pedido $pedido, string $motivo): void
    {
        DB::transaction(function () use ($pedido, $motivo) {
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();

            if (! in_array($pedido->status, ['aguardando_pagamento', 'expirado'], true)) {
                throw new InvalidArgumentException('Só pedidos não pagos podem ser cancelados.');
            }

            $pedido->forceFill(['cancelado_em' => now(), 'motivo_cancelamento' => $motivo]);
            $this->mudar($pedido, 'cancelado', $motivo, auth()->id());
        });
    }

    private function transicao(Pedido $pedido, array $de, string $para, ?string $observacao): void
    {
        DB::transaction(function () use ($pedido, $de, $para, $observacao) {
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();

            if (in_array($pedido->status, $de, true)) {
                $this->mudar($pedido, $para, $observacao);
            }
        });
    }

    /** @param ?int $usuarioId admin que fez a mudança; null = cliente ou sistema */
    private function mudar(Pedido $pedido, string $para, ?string $observacao = null, ?int $usuarioId = null): void
    {
        $de = $pedido->status;
        $pedido->status = $para;
        $pedido->save();

        HistoricoStatus::create([
            'pedido_id' => $pedido->id,
            'de' => $de,
            'para' => $para,
            'usuario_id' => $usuarioId,
            'observacao' => $observacao !== null ? mb_substr($observacao, 0, 200) : null,
        ]);
    }

    /** Tudo ou nada: confere o físico de todas as peças antes de baixar. */
    private function darBaixa(Pedido $pedido): bool
    {
        $demanda = $pedido->itens()->whereNotNull('variacao_id')->get()
            ->groupBy('variacao_id')
            ->map(fn ($itens) => $itens->sum(fn (ItemPedido $i) => $i->quantidade));

        $variacoes = Variacao::query()->whereKey($demanda->keys())->orderBy('id')->lockForUpdate()->get();

        if ($variacoes->contains(fn (Variacao $v) => $v->estoque_fisico < $demanda[$v->id])) {
            return false;
        }

        foreach ($variacoes as $variacao) {
            $this->estoque->movimentar($variacao, 'venda_online', -$demanda[$variacao->id], "Pedido {$pedido->codigo}", $pedido->id);
        }

        return true;
    }
}
