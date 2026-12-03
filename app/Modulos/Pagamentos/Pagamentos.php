<?php

namespace App\Modulos\Pagamentos;

use App\Models\Cobranca;
use App\Models\Pagamento;
use App\Modulos\Pedidos\StatusDoPedido;
use App\Modulos\Precificacao\Juros;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Pagamentos online de uma cobrança: gerar PIX, pagar com cartão e registrar o que o provedor responder.
 * Aprovação confirma a cobrança e marca os pedidos como pagos (uma vez só, mesmo com avisos repetidos).
 */
class Pagamentos
{
    public function __construct(
        private readonly ConfiguracaoPagamento $configuracao,
        private readonly Juros $juros,
        private readonly StatusDoPedido $status,
    ) {}

    /** PIX válido pelo prazo da cobrança (RN-56). Reaproveita o PIX pendente que ainda vale. */
    public function gerarPix(Cobranca $cobranca): Pagamento
    {
        $this->exigirAberta($cobranca);
        if (! $this->configuracao->pixAtivo()) {
            throw new InvalidArgumentException('O PIX está desativado no momento.');
        }

        $existente = $cobranca->pagamentos()
            ->where('metodo', 'pix')->where('status', 'pendente')
            ->where('pix_expira_em', '>', now()->addMinute())
            ->whereNotNull('pix_copia_cola')
            ->latest('id')->first();
        if ($existente) {
            return $existente;
        }

        $gateway = $this->configuracao->gateway();
        $pagamento = $cobranca->pagamentos()->create([
            'origem' => $gateway->origem(),
            'metodo' => 'pix',
            'status' => 'pendente',
            'parcelas' => 1,
            'valor_base_centavos' => $cobranca->valor_centavos,
            'juros_centavos' => 0,
            'valor_bruto_centavos' => $cobranca->valor_centavos,
            'pix_expira_em' => $cobranca->expira_em,
        ]);

        try {
            $resposta = $gateway->criarPix($pagamento, $cobranca);
        } catch (FalhaNoGateway $e) {
            $pagamento->update(['status' => 'cancelado', 'motivo_recusa' => $e->getMessage()]);

            throw $e;
        }

        return $this->registrar($pagamento, $resposta);
    }

    /** Cartão com juros da tabela da loja (RF-PAG-03). Recusa não cancela o pedido (RN-16). */
    public function pagarCartao(Cobranca $cobranca, DadosCartao $cartao): Pagamento
    {
        $this->exigirAberta($cobranca);
        if (! $this->configuracao->cartaoAtivo()) {
            throw new InvalidArgumentException('O pagamento com cartão está desativado no momento.');
        }

        $opcao = $this->juros->calcular($cobranca->valor_centavos, $cartao->parcelas); // parcela fora da tabela: erro
        $gateway = $this->configuracao->gateway();

        $pagamento = $cobranca->pagamentos()->create([
            'origem' => $gateway->origem(),
            'metodo' => 'cartao',
            'status' => 'pendente',
            'parcelas' => $opcao['parcelas'],
            'valor_base_centavos' => $cobranca->valor_centavos,
            'juros_centavos' => $opcao['juros'],
            'valor_bruto_centavos' => $opcao['total'],
        ]);

        try {
            $resposta = $gateway->pagarCartao($pagamento, $cobranca, $cartao);
        } catch (FalhaNoGateway $e) {
            $pagamento->update(['status' => 'recusado', 'motivo_recusa' => $e->getMessage()]);

            return $pagamento;
        }

        return $this->registrar($pagamento, $resposta);
    }

    /** Pergunta ao provedor como está um pagamento pendente (página de pagamento e conferência periódica). */
    public function atualizar(Pagamento $pagamento): Pagamento
    {
        if ($pagamento->status !== 'pendente' || $pagamento->mp_pagamento_id === null) {
            return $pagamento;
        }

        $cobranca = $pagamento->cobranca;
        $resposta = $this->configuracao->gatewayDe($pagamento->origem, $cobranca->teste)->consultar($pagamento->mp_pagamento_id);

        return $this->registrar($pagamento, $resposta);
    }

    /** Grava a resposta do provedor; aprovado confirma a cobrança. Idempotente. */
    public function registrar(Pagamento $pagamento, RespostaGateway $resposta): Pagamento
    {
        DB::transaction(function () use (&$pagamento, $resposta) {
            $pagamento = Pagamento::query()->whereKey($pagamento->id)->lockForUpdate()->firstOrFail();

            $pagamento->fill(array_filter([
                'mp_pagamento_id' => $resposta->id,
                'status' => $resposta->status,
                'motivo_recusa' => $resposta->motivo,
                'pix_copia_cola' => $resposta->pixCopiaCola,
                'pix_qr_base64' => $resposta->pixQrBase64,
                'taxa_mp_centavos' => $resposta->taxaCentavos,
                'valor_liquido_centavos' => $resposta->liquidoCentavos,
                'resposta_mp' => $resposta->bruto ?: null,
            ], fn ($v) => $v !== null));

            if ($resposta->status === 'aprovado') {
                $pagamento->pago_em ??= now();
            }
            $pagamento->save();

            if ($resposta->status === 'aprovado') {
                $this->confirmar($pagamento);
            }
        });

        return $pagamento;
    }

    /** Cobrança paga: pedidos viram "Pago" (com baixa no estoque). */
    public function confirmar(Pagamento $pagamento): void
    {
        DB::transaction(function () use ($pagamento) {
            $cobranca = Cobranca::query()->whereKey($pagamento->cobranca_id)->lockForUpdate()->firstOrFail();

            if ($cobranca->status === 'paga') {
                return;
            }

            $cobranca->forceFill(['status' => 'paga', 'paga_em' => now()])->save();

            foreach ($cobranca->pedidos as $pedido) {
                $this->status->pagar($pedido);
            }
        });
    }

    private function exigirAberta(Cobranca $cobranca): void
    {
        if (! $cobranca->aberta()) {
            throw new InvalidArgumentException($cobranca->status === 'paga'
                ? 'Este pedido já está pago.'
                : 'O prazo para pagar este pedido terminou.');
        }
    }
}
