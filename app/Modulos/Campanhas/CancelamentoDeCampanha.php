<?php

namespace App\Modulos\Campanhas;

use App\Models\Campanha;
use App\Models\Cobranca;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Modulos\Notificacoes\Emails;
use App\Modulos\Pagamentos\Estornos;
use App\Modulos\Pedidos\StatusDoPedido;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Cancelar campanha (RF-CMP-08, RN-36, fluxo 4.8): todas as reservas e encomendas pagas viram "Cancelado";
 * pagamentos pelo Mercado Pago são estornados automaticamente (pela fila); pagamentos manuais viram
 * "Reembolso pendente"; cada cliente recebe o e-mail "Campanha cancelada" com a sua situação.
 * Só até antes da produção.
 */
class CancelamentoDeCampanha
{
    public const CANCELAVEIS = ['rascunho', 'aberta', 'em_cobranca', 'encerrada'];

    public function __construct(
        private readonly StatusDoPedido $status,
        private readonly Estornos $estornos,
        private readonly Emails $emails,
    ) {}

    /**
     * @return array{pedidos: int, automaticos: int, manuais: int}
     *
     * @throws InvalidArgumentException
     */
    public function cancelar(Campanha $campanha, string $motivo): array
    {
        return DB::transaction(function () use ($campanha, $motivo) {
            $campanha = Campanha::query()->whereKey($campanha->id)->lockForUpdate()->firstOrFail();
            if (! in_array($campanha->status, self::CANCELAVEIS, true)) {
                throw new InvalidArgumentException($campanha->status === 'cancelada'
                    ? 'Esta campanha já está cancelada.'
                    : 'A produção já começou: a campanha não pode mais ser cancelada. Trate cada pedido com estorno individual.');
            }

            $campanha->forceFill(['status' => 'cancelada', 'cancelada_em' => now(), 'motivo_cancelamento' => $motivo])->save();
            $resultado = ['pedidos' => 0, 'automaticos' => 0, 'manuais' => 0];
            $observacao = "Campanha cancelada: {$motivo}";

            $cobrancas = Cobranca::query()->where('campanha_id', $campanha->id)->orderBy('id')->lockForUpdate()->get();
            foreach ($cobrancas as $cobranca) {
                $cancelados = $cobranca->pedidos()->orderBy('id')->get()
                    ->filter(fn (Pedido $p) => $this->status->cancelarPorCampanha($p, $observacao))
                    ->count();
                if ($cancelados === 0) {
                    continue;
                }
                $resultado['pedidos'] += $cancelados;

                $cobranca->pagamentos()->where('status', 'pendente')->get()
                    ->each(fn (Pagamento $p) => $p->update(['status' => 'cancelado', 'motivo_recusa' => 'Campanha cancelada.']));

                $aprovados = $cobranca->pagamentos()->where('status', 'aprovado')->orderBy('id')->get();
                foreach ($aprovados as $pagamento) {
                    $reembolso = $this->estornos->solicitar($pagamento, 'campanha_cancelada', $observacao);
                    $resultado[$reembolso->tipo === 'automatico' ? 'automaticos' : 'manuais']++;
                }

                if ($aprovados->isEmpty()) {
                    $cobranca->forceFill(['status' => 'cancelada'])->save();
                }

                // RF-NOT-12: cada cliente com a sua situação (não pagou, pagou pelo site, pagou à atlética).
                $this->emails->paraCobranca('campanha_cancelada', $cobranca, [
                    'motivo' => $motivo,
                    'situacao' => match (true) {
                        $aprovados->isEmpty() => 'nao_pagou',
                        $aprovados->contains(fn (Pagamento $p) => ! $p->ehManual()) => 'pagou_site',
                        default => 'pagou_manual',
                    },
                    'total_centavos' => (int) $aprovados->sum('valor_bruto_centavos'),
                ]);
            }

            return $resultado;
        });
    }
}
