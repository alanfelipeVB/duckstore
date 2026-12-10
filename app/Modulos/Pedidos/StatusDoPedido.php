<?php

namespace App\Modulos\Pedidos;

use App\Models\HistoricoStatus;
use App\Models\ItemPedido;
use App\Models\MovimentacaoEstoque;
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

    /** @param ?int $usuarioId admin, em venda/reserva manual; online fica sem autor, mesmo com sessão do painel aberta. */
    public function iniciar(Pedido $pedido, ?int $usuarioId = null, ?string $observacao = null): void
    {
        HistoricoStatus::create(['pedido_id' => $pedido->id, 'de' => null, 'para' => $pedido->status, 'usuario_id' => $usuarioId, 'observacao' => $observacao]);
    }

    /**
     * Pagamento aprovado: dá baixa das peças ("venda online") e marca como pago (RN-17).
     * Pago depois do prazo ou de um cancelamento (RN-18): aceita se houver estoque para tudo;
     * senão não mexe no estoque e marca o pedido para o admin resolver.
     * Encomenda: reserva paga depois de "Não pago" é aceita com alerta (conferir se ainda entra na produção);
     * reserva cancelada pelo admin não volta a valer.
     */
    public function pagar(Pedido $pedido, ?PagamentoManual $manual = null): void
    {
        DB::transaction(function () use ($pedido, $manual) {
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();

            $aceitos = $pedido->tipo === 'encomenda'
                ? ['reservado', 'aguardando_pagamento', 'nao_pago']
                : ['aguardando_pagamento', 'expirado', 'cancelado'];
            if (! in_array($pedido->status, $aceitos, true)) {
                return; // já pago (webhook repetido, por exemplo) ou reserva cancelada
            }

            $foraDoPrazo = ! in_array($pedido->status, ['reservado', 'aguardando_pagamento'], true);
            $observacao = $foraDoPrazo ? 'Pagamento aprovado depois do pedido estar '.mb_strtolower($pedido->rotuloStatus()).'.' : null;

            if ($pedido->tipo === 'estoque' && ! $this->darBaixa($pedido)) {
                $pedido->precisa_atencao = true;
                $observacao = trim($observacao.' Sem estoque para todas as peças: resolver com o cliente (estorno ou entrega posterior).');
            } elseif ($foraDoPrazo && $pedido->status === 'cancelado') {
                $pedido->precisa_atencao = true; // o admin tinha cancelado: decidir o que fazer
            } elseif ($pedido->status === 'nao_pago') {
                $pedido->precisa_atencao = true;
                $observacao .= $manual
                    ? ' Conferir se ainda entra na produção; se não, devolver o valor ao cliente.'
                    : ' Conferir se ainda entra na produção; se não, estornar pelo Mercado Pago.';
            }

            if ($manual !== null) {
                $observacao = trim($manual->descricao().'. '.$observacao);
            }

            $pedido->pago_em = $manual?->pagoEm ?? now();
            $this->mudar($pedido, 'pago', $observacao, $manual !== null ? auth()->id() : null);
        });
    }

    /** Pedido de estoque sem pagamento no prazo: libera as peças (RN-15). */
    public function expirar(Pedido $pedido): void
    {
        $this->transicao($pedido, ['aguardando_pagamento'], 'expirado', 'Prazo de pagamento encerrado.');
    }

    /** Data X: as reservas fecham e o pagamento abre (RN-26). */
    public function liberarPagamento(Pedido $pedido): void
    {
        $this->transicao($pedido, ['reservado'], 'aguardando_pagamento', 'Reservas encerradas (Data X): pagamento liberado.');
    }

    /** Data Y sem pagamento (RN-27). */
    public function naoPagar(Pedido $pedido): void
    {
        $this->transicao($pedido, ['aguardando_pagamento'], 'nao_pago', 'Prazo de pagamento (Data Y) encerrado.');
    }

    /** Data Y prorrogada pelo admin: a reserva não paga volta a aceitar pagamento. */
    public function reabrir(Pedido $pedido, string $observacao): void
    {
        $this->transicao($pedido, ['nao_pago'], 'aguardando_pagamento', $observacao, auth()->id());
    }

    /** Encomenda paga vai para a produção (RN-33), em lote ou individual. */
    public function produzir(Pedido $pedido): bool
    {
        return $this->avancar($pedido, 'pago', 'em_producao');
    }

    /** As peças chegaram: pronto para retirada (RN-33). */
    public function aprontar(Pedido $pedido): bool
    {
        return $this->avancar($pedido, 'em_producao', 'pronto_retirada');
    }

    /**
     * Entrega em mãos (RN-42): pronta entrega paga ou encomenda pronta. Registra data, admin e,
     * se outra pessoa buscou, o nome dela.
     */
    public function retirar(Pedido $pedido, ?string $retiradoPorNome = null): void
    {
        DB::transaction(function () use ($pedido, $retiradoPorNome) {
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();

            if ($pedido->status !== ($pedido->tipo === 'encomenda' ? 'pronto_retirada' : 'pago')) {
                throw new InvalidArgumentException('Este pedido não está pronto para retirada.');
            }

            $nome = filled($retiradoPorNome) ? trim($retiradoPorNome) : null;
            $pedido->forceFill(['retirado_em' => now(), 'retirado_por' => auth()->id(), 'retirado_por_nome' => $nome]);
            $this->mudar($pedido, 'retirado', $nome ? 'Retirado por outra pessoa (nome no pedido).' : null, auth()->id());
        });
    }

    /** Cancelamento pelo admin de pedido não pago (RF-PED-05) ou de reserva de encomenda antes do pagamento. */
    public function cancelar(Pedido $pedido, string $motivo): void
    {
        DB::transaction(function () use ($pedido, $motivo) {
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();

            if (! in_array($pedido->status, $pedido->tipo === 'encomenda' ? Pedido::CANCELAVEIS_ENCOMENDA : ['aguardando_pagamento', 'expirado'], true)) {
                throw new InvalidArgumentException('Só pedidos não pagos podem ser cancelados.');
            }

            $pedido->forceFill(['cancelado_em' => now(), 'motivo_cancelamento' => $motivo]);
            $this->mudar($pedido, 'cancelado', $motivo, auth()->id());
        });
    }

    /**
     * Campanha cancelada (RN-36): reservas e encomendas pagas viram "Cancelado". O dinheiro volta por
     * reembolso (automático ou manual), registrado à parte.
     */
    public function cancelarPorCampanha(Pedido $pedido, string $motivo): bool
    {
        return DB::transaction(function () use ($pedido, $motivo) {
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            if (! in_array($pedido->status, [...Pedido::CANCELAVEIS_ENCOMENDA, 'pago'], true)) {
                return false;
            }

            $pedido->forceFill(['cancelado_em' => now(), 'motivo_cancelamento' => mb_substr($motivo, 0, 200)]);
            $this->mudar($pedido, 'cancelado', $motivo, auth()->id());

            return true;
        });
    }

    /**
     * Dinheiro devolvido ao cliente (estorno ou contestação perdida, RN-38): pedido "Estornado" e alerta.
     * Peças ainda não retiradas voltam ao estoque; as retiradas, não.
     */
    public function estornar(Pedido $pedido, string $motivo, bool $atencao = true): void
    {
        DB::transaction(function () use ($pedido, $motivo, $atencao) {
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();

            if ($pedido->status === 'estornado') {
                return; // aviso repetido
            }

            if (! in_array($pedido->status, Pedido::PAGOS, true)) {
                $this->registrarOcorrencia($pedido, $motivo, $atencao); // nunca chegou a ser pago: só avisa

                return;
            }

            if ($pedido->status === 'pago') {
                $motivo .= $this->devolverAoEstoque($pedido) ? ' Peças devolvidas ao estoque.' : '';
            } else {
                $motivo .= ' Peças já retiradas: não voltam ao estoque.';
            }

            $pedido->precisa_atencao = $pedido->precisa_atencao || $atencao;
            $this->mudar($pedido, 'estornado', $motivo, $atencao ? null : auth()->id());
        });
    }

    /** Fato sem mudança de status (contestação aberta, pagamento em duplicidade...); com alerta, se pedido. */
    public function anotar(Pedido $pedido, string $observacao, bool $atencao = true): void
    {
        DB::transaction(function () use ($pedido, $observacao, $atencao) {
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $this->registrarOcorrencia($pedido, $observacao, $atencao);
        });
    }

    /** O admin tratou o alerta (RN-18/RN-38) e diz o que foi feito. */
    public function resolverAtencao(Pedido $pedido, string $nota): void
    {
        DB::transaction(function () use ($pedido, $nota) {
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();

            if (! $pedido->precisa_atencao) {
                throw new InvalidArgumentException('Este pedido não está marcado para atenção.');
            }

            $pedido->precisa_atencao = false;
            $pedido->save();
            $this->historico($pedido, $pedido->status, 'Resolvido: '.$nota, auth()->id());
        });
    }

    private function registrarOcorrencia(Pedido $pedido, string $observacao, bool $atencao): void
    {
        if ($atencao && ! $pedido->precisa_atencao) {
            $pedido->precisa_atencao = true;
            $pedido->save();
        }

        $this->historico($pedido, $pedido->status, $observacao);
    }

    /** Devolve exatamente o que este pedido baixou e ainda não voltou (pago sem estoque, RN-18, não baixou nada). */
    private function devolverAoEstoque(Pedido $pedido): bool
    {
        $saldo = MovimentacaoEstoque::query()
            ->where('pedido_id', $pedido->id)
            ->whereIn('tipo', ['venda_online', 'venda_manual', 'devolucao_estorno'])
            ->groupBy('variacao_id')
            ->selectRaw('variacao_id, SUM(quantidade) AS saldo')
            ->pluck('saldo', 'variacao_id')
            ->map(fn ($q) => -(int) $q)
            ->filter(fn (int $q) => $q > 0);

        if ($saldo->isEmpty()) {
            return false;
        }

        $variacoes = Variacao::query()->whereKey($saldo->keys())->orderBy('id')->lockForUpdate()->get();
        foreach ($variacoes as $variacao) {
            $this->estoque->movimentar($variacao, 'devolucao_estorno', $saldo[$variacao->id], "Estorno do pedido {$pedido->codigo}", $pedido->id);
        }

        return true;
    }

    /** Passo da produção feito pelo admin; devolve false se o pedido não estava no status esperado. */
    private function avancar(Pedido $pedido, string $de, string $para): bool
    {
        return DB::transaction(function () use ($pedido, $de, $para) {
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            if ($pedido->tipo !== 'encomenda' || $pedido->status !== $de) {
                return false;
            }
            $this->mudar($pedido, $para, null, auth()->id());

            return true;
        });
    }

    private function transicao(Pedido $pedido, array $de, string $para, ?string $observacao, ?int $usuarioId = null): void
    {
        DB::transaction(function () use ($pedido, $de, $para, $observacao, $usuarioId) {
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();

            if (in_array($pedido->status, $de, true)) {
                $this->mudar($pedido, $para, $observacao, $usuarioId);
            }
        });
    }

    /** @param ?int $usuarioId admin que fez a mudança; null = cliente ou sistema */
    private function mudar(Pedido $pedido, string $para, ?string $observacao = null, ?int $usuarioId = null): void
    {
        $de = $pedido->status;
        $pedido->status = $para;
        $pedido->save();

        $this->historico($pedido, $de, $observacao, $usuarioId);
    }

    /** Linha do histórico; "de" igual ao status atual = ocorrência sem mudança de status. */
    private function historico(Pedido $pedido, ?string $de, ?string $observacao, ?int $usuarioId = null): void
    {
        HistoricoStatus::create([
            'pedido_id' => $pedido->id,
            'de' => $de,
            'para' => $pedido->status,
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
            $tipo = $pedido->canal === 'manual' ? 'venda_manual' : 'venda_online';
            $this->estoque->movimentar($variacao, $tipo, -$demanda[$variacao->id], "Pedido {$pedido->codigo}", $pedido->id);
        }

        return true;
    }
}
