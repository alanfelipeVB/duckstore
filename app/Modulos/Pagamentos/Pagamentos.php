<?php

namespace App\Modulos\Pagamentos;

use App\Models\Cobranca;
use App\Models\Pagamento;
use App\Models\Reembolso;
use App\Modulos\Notificacoes\Emails;
use App\Modulos\Pedidos\StatusDoPedido;
use App\Modulos\Precificacao\Juros;
use App\Support\Dinheiro;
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
        private readonly Emails $emails,
    ) {}

    /** Validade de um PIX de encomenda: gerado sob demanda, vale 30 min, sem passar da Data Y (RN-56). */
    public const MINUTOS_PIX_ENCOMENDA = 30;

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
            'pix_expira_em' => $cobranca->tipo === 'encomenda'
                ? now()->addMinutes(self::MINUTOS_PIX_ENCOMENDA)->min($cobranca->prazo())
                : $cobranca->expira_em,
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

    /** Pergunta ao provedor como está um pagamento pendente (página de pagamento). */
    public function atualizar(Pagamento $pagamento): Pagamento
    {
        return $pagamento->status === 'pendente' ? $this->sincronizar($pagamento) : $pagamento;
    }

    /** Consulta a situação atual no provedor, em qualquer status (webhook e conferência periódica). */
    public function sincronizar(Pagamento $pagamento): Pagamento
    {
        if ($pagamento->mp_pagamento_id === null) {
            return $pagamento;
        }

        $resposta = $this->configuracao->gatewayDe($pagamento->origem, $pagamento->cobranca->teste)->consultar($pagamento->mp_pagamento_id);

        return $this->registrar($pagamento, $resposta);
    }

    /**
     * Grava a resposta do provedor e reage à mudança. Idempotente: a mesma situação repetida não faz nada.
     * aprovado → confirma a cobrança; estornado → pedido "Estornado" (RN-38); contestado → alerta.
     */
    public function registrar(Pagamento $pagamento, RespostaGateway $resposta): Pagamento
    {
        DB::transaction(function () use (&$pagamento, $resposta) {
            $pagamento = Pagamento::query()->whereKey($pagamento->id)->lockForUpdate()->firstOrFail();
            $anterior = $pagamento->status;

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

            if ($anterior === $resposta->status) {
                return;
            }

            match ($resposta->status) {
                'aprovado' => $anterior === 'contestado'
                    ? $this->anotarPedidos($pagamento, 'Contestação encerrada a favor da atlética: pagamento mantido.', atencao: false)
                    : $this->confirmar($pagamento),
                'estornado' => in_array($anterior, ['aprovado', 'contestado'], true)
                    ? $this->estornar($pagamento, $resposta->motivo ?? 'Pagamento estornado.')
                    : null,
                'contestado' => $this->contestar($pagamento, $resposta->motivo ?? 'Pagamento contestado.'),
                default => null,
            };
        });

        return $pagamento;
    }

    /** Cobrança paga: pedidos viram "Pago" (com baixa no estoque). */
    public function confirmar(Pagamento $pagamento): void
    {
        DB::transaction(function () use ($pagamento) {
            $cobranca = Cobranca::query()->whereKey($pagamento->cobranca_id)->lockForUpdate()->firstOrFail();

            if ($cobranca->status === 'paga') {
                if ($this->outroPagamentoValendo($pagamento)) {
                    $this->anotarPedidos($pagamento, "Pagamento em duplicidade ({$pagamento->rotuloMetodo()}, MP {$pagamento->mp_pagamento_id}): devolver ao cliente pelo Mercado Pago.");
                }

                return;
            }

            $cobranca->forceFill(['status' => 'paga', 'paga_em' => now()])->save();

            // Encomenda: o admin cancelou uma reserva depois de o cliente gerar o PIX com o valor antigo.
            if ($pagamento->valor_base_centavos !== $cobranca->valor_centavos) {
                $this->anotarPedidos($pagamento, 'Valor pago ('.Dinheiro::formatar($pagamento->valor_base_centavos).') diferente do valor atual da cobrança ('.Dinheiro::formatar($cobranca->valor_centavos).'): conferir com o cliente.');
            }

            foreach ($cobranca->pedidos as $pedido) {
                $this->status->pagar($pedido);
            }
            $this->emails->pagamentoConfirmado($cobranca); // RF-NOT-01 / RF-NOT-08
        });
    }

    /**
     * O provedor confirmou um estorno pedido pela DuckStore (M12b): mesmo efeito do aviso do webhook.
     * Idempotente: se o webhook chegou antes, não faz nada.
     */
    public function marcarEstornado(Pagamento $pagamento, string $motivo): void
    {
        DB::transaction(function () use ($pagamento, $motivo) {
            $pagamento = Pagamento::query()->whereKey($pagamento->id)->lockForUpdate()->firstOrFail();
            $anterior = $pagamento->status;
            if ($anterior === 'estornado') {
                return;
            }

            $pagamento->forceFill(['status' => 'estornado'])->save();
            if (in_array($anterior, ['aprovado', 'contestado'], true)) {
                $this->estornar($pagamento, $motivo);
            }
        });
    }

    /**
     * O dinheiro voltou ao cliente. Se outro pagamento da mesma cobrança continua valendo, era duplicidade.
     * Estorno pedido pela DuckStore (reembolso automático): pelo painel, sem alerta aos admins;
     * por campanha cancelada, os pedidos já estão cancelados e só a cobrança muda.
     */
    private function estornar(Pagamento $pagamento, string $motivo): void
    {
        $cobranca = Cobranca::query()->whereKey($pagamento->cobranca_id)->lockForUpdate()->firstOrFail();

        $reembolso = Reembolso::query()->where('pagamento_id', $pagamento->id)->where('tipo', 'automatico')
            ->where('status', '!=', 'falhou')->latest('id')->first();
        if ($reembolso !== null && $reembolso->status === 'pendente') {
            $reembolso->forceFill(['status' => 'concluido', 'concluido_em' => now(), 'erro' => null])->save();
        }
        if ($reembolso?->contexto === 'campanha_cancelada') {
            $cobranca->forceFill(['status' => 'estornada'])->save();

            return;
        }
        $peloPainel = $reembolso?->contexto === 'estorno';

        if ($this->outroPagamentoValendo($pagamento)) {
            $this->anotarPedidos($pagamento, "{$motivo} Era um pagamento em duplicidade: o pedido continua pago.", atencao: false);

            return;
        }

        if ($cobranca->status === 'paga') {
            $cobranca->forceFill(['status' => 'estornada'])->save();
        }

        foreach ($cobranca->pedidos as $pedido) {
            $this->status->estornar($pedido, $motivo, atencao: ! $peloPainel);
        }

        // RF-NOT-13 ao cliente e RF-NOT-17 aos admins, só se algum pedido virou "Estornado".
        $estornados = $cobranca->pedidos()->where('status', 'estornado')->orderBy('id')->get();
        if ($estornados->isEmpty()) {
            return;
        }
        $dados = ['pagamento_id' => $pagamento->id];
        $cobranca->tipo === 'encomenda'
            ? $this->emails->paraCobranca('estorno', $cobranca, $dados)
            : $this->emails->paraPedido('estorno', $estornados->first(), $dados);
        if ($peloPainel) {
            return; // o próprio admin estornou: sem alerta
        }
        $this->emails->alertarAdmins($estornados->first(), $dados + [
            'evento' => 'estorno',
            'feito' => $cobranca->tipo === 'encomenda'
                ? 'reservas marcadas como Estornado'
                : 'pedido marcado como Estornado; peças não retiradas voltaram ao estoque',
        ]);
    }

    /** Contestação aberta: alerta no pedido e e-mail aos admins (RN-38), sem mexer no estoque. */
    private function contestar(Pagamento $pagamento, string $motivo): void
    {
        $this->anotarPedidos($pagamento, $motivo);

        $pedido = $pagamento->cobranca->pedidos()->orderBy('id')->first();
        if ($pedido !== null) {
            $this->emails->alertarAdmins($pedido, [
                'evento' => 'contestacao',
                'pagamento_id' => $pagamento->id,
                'feito' => 'pedido marcado para atenção; nada mudou no estoque',
            ]);
        }
    }

    private function outroPagamentoValendo(Pagamento $pagamento): bool
    {
        return Pagamento::query()
            ->where('cobranca_id', $pagamento->cobranca_id)
            ->whereKeyNot($pagamento->id)
            ->whereIn('status', ['aprovado', 'contestado'])
            ->exists();
    }

    private function anotarPedidos(Pagamento $pagamento, string $observacao, bool $atencao = true): void
    {
        foreach ($pagamento->cobranca->pedidos as $pedido) {
            $this->status->anotar($pedido, $observacao, $atencao);
        }
    }

    private function exigirAberta(Cobranca $cobranca): void
    {
        if (! $cobranca->aberta()) {
            throw new InvalidArgumentException(match (true) {
                $cobranca->status === 'paga' => 'Este pedido já está pago.',
                $cobranca->tipo === 'encomenda' && $cobranca->campanha?->status === 'aberta' => 'O pagamento abre quando as reservas fecharem (Data X).',
                default => 'O prazo para pagar este pedido terminou.',
            });
        }
    }
}
