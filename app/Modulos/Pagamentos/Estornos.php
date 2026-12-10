<?php

namespace App\Modulos\Pagamentos;

use App\Jobs\ProcessarReembolso;
use App\Models\Cobranca;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Models\Reembolso;
use App\Modulos\Pedidos\PagamentoManual;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

/**
 * Devoluções ao cliente (M12b, RN-36/RN-38):
 *  - automática: estorno total pela API do provedor (botão "Estornar" no pedido e campanha cancelada);
 *    falha fica "Falhou" para o admin tentar de novo na tela Reembolsos;
 *  - manual: pagamento feito direto à atlética vira "Reembolso pendente" até o admin registrar a devolução.
 */
class Estornos
{
    public function __construct(
        private readonly ConfiguracaoPagamento $configuracao,
        private readonly Pagamentos $pagamentos,
    ) {}

    /**
     * Cria o reembolso de um pagamento aprovado. Automático (provedor) é processado pela fila depois do commit.
     * Chamar dentro de uma transação.
     */
    public function solicitar(Pagamento $pagamento, string $contexto, string $motivo, bool $processarNaFila = true): Reembolso
    {
        $reembolso = Reembolso::create([
            'pagamento_id' => $pagamento->id,
            'cobranca_id' => $pagamento->cobranca_id,
            'tipo' => $pagamento->ehManual() ? 'manual' : 'automatico',
            'contexto' => $contexto,
            'valor_centavos' => $pagamento->valor_bruto_centavos,
            'status' => 'pendente',
            'motivo' => mb_substr($motivo, 0, 200),
        ]);

        if ($reembolso->tipo === 'automatico' && $processarNaFila) {
            ProcessarReembolso::dispatch($reembolso->id)->afterCommit();
        }

        return $reembolso;
    }

    /**
     * Botão "Estornar" do pedido (pagamento online): estorno total, na hora. Encomenda: a cobrança junta as
     * reservas do cliente na campanha, todas são estornadas.
     *
     * @throws InvalidArgumentException
     */
    public function estornarPedido(Pedido $pedido, string $motivo): Reembolso
    {
        $reembolso = DB::transaction(function () use ($pedido, $motivo) {
            $pagamento = $this->pagamentoEstornavel($pedido);
            if ($pagamento === null) {
                throw new InvalidArgumentException('Este pedido não tem pagamento pelo Mercado Pago que possa ser estornado.');
            }
            if (Reembolso::query()->where('pagamento_id', $pagamento->id)->emAberto()->exists()) {
                throw new InvalidArgumentException('Já existe um estorno em andamento para este pagamento: veja em Reembolsos.');
            }

            return $this->solicitar($pagamento, 'estorno', $motivo, processarNaFila: false);
        });

        return $this->processar($reembolso);
    }

    /** Pagamento online aprovado de pedido pago, que o botão "Estornar" pode devolver. */
    public function pagamentoEstornavel(Pedido $pedido): ?Pagamento
    {
        if (! in_array($pedido->status, Pedido::PAGOS, true) || $pedido->cobranca_id === null) {
            return null;
        }

        return Pagamento::query()->where('cobranca_id', $pedido->cobranca_id)
            ->where('status', 'aprovado')->where('origem', '!=', 'manual')->whereNotNull('mp_pagamento_id')
            ->latest('id')->first();
    }

    /** Pede o estorno ao provedor (reembolso automático pendente ou que falhou). */
    public function processar(Reembolso $reembolso): Reembolso
    {
        $reembolso = $reembolso->fresh();
        if ($reembolso->tipo !== 'automatico' || $reembolso->status === 'concluido') {
            return $reembolso;
        }

        $pagamento = $reembolso->pagamento;
        $reembolso->forceFill(['status' => 'pendente', 'tentativas' => $reembolso->tentativas + 1])->save();

        try {
            $resposta = $this->configuracao->gatewayDe($pagamento->origem, $pagamento->cobranca->teste)
                ->estornar($pagamento->mp_pagamento_id, 'duckstore-reembolso-'.$reembolso->id);
        } catch (FalhaNoGateway $e) {
            $reembolso->forceFill(['status' => 'falhou', 'erro' => mb_substr($e->getMessage(), 0, 255)])->save();

            return $reembolso;
        }

        $reembolso->forceFill(['mp_reembolso_id' => $resposta->id, 'erro' => null])->save();

        // Aprovado na hora: aplica o estorno (pedido "Estornado" ou cobrança de campanha cancelada).
        // Em processamento: o aviso do webhook conclui depois.
        if ($resposta->status === 'estornado') {
            $this->pagamentos->marcarEstornado($pagamento, $reembolso->motivo);
        }

        return $reembolso->fresh();
    }

    /**
     * Admin devolveu o dinheiro de um pagamento manual (RF-MAN-05): forma, data e comprovante.
     *
     * @throws InvalidArgumentException
     */
    public function concluirManual(Reembolso $reembolso, PagamentoManual $devolucao): Reembolso
    {
        $caminho = $devolucao->comprovante?->store('comprovantes/'.now()->format('Y/m'), Pagamento::DISCO_COMPROVANTES) ?: null;

        try {
            return DB::transaction(function () use ($reembolso, $devolucao, $caminho) {
                $reembolso = Reembolso::query()->whereKey($reembolso->id)->lockForUpdate()->firstOrFail();
                if ($reembolso->tipo !== 'manual' || $reembolso->status !== 'pendente') {
                    throw new InvalidArgumentException('Este reembolso não está esperando devolução manual.');
                }

                $reembolso->forceFill([
                    'status' => 'concluido',
                    'metodo' => $devolucao->metodo,
                    'comprovante' => $caminho,
                    'registrado_por' => auth()->id(),
                    'concluido_em' => $devolucao->pagoEm,
                ])->save();
                $reembolso->pagamento->forceFill(['status' => 'estornado'])->save();

                $cobranca = Cobranca::query()->whereKey($reembolso->cobranca_id)->lockForUpdate()->firstOrFail();
                if ($cobranca->status === 'paga' && ! $cobranca->pagamentos()->where('status', 'aprovado')->exists()) {
                    $cobranca->forceFill(['status' => 'estornada'])->save();
                }

                return $reembolso;
            });
        } catch (Throwable $e) {
            if ($caminho !== null) {
                Storage::disk(Pagamento::DISCO_COMPROVANTES)->delete($caminho);
            }
            throw $e;
        }
    }
}
