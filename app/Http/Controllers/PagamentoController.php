<?php

namespace App\Http\Controllers;

use App\Models\Cobranca;
use App\Models\Pagamento;
use App\Modulos\Conteudo\Configuracoes;
use App\Modulos\Pagamentos\ConfiguracaoPagamento;
use App\Modulos\Pagamentos\DadosCartao;
use App\Modulos\Pagamentos\FalhaNoGateway;
use App\Modulos\Pagamentos\Gateways\Simulador;
use App\Modulos\Pagamentos\Pagamentos;
use App\Modulos\Precificacao\Juros;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

/**
 * Página de pagamento de uma cobrança, acessada pelo link com token (RF-PAG-01..04, RF-CHK-10).
 * Mostra o pedido, o PIX ou o formulário do cartão e, depois de pago, a confirmação.
 */
class PagamentoController extends Controller
{
    public function __construct(
        private readonly Pagamentos $pagamentos,
        private readonly ConfiguracaoPagamento $configuracao,
    ) {}

    public function show(Cobranca $cobranca, Juros $juros, Configuracoes $configuracoes): View
    {
        $cobranca->load(['pedidos.itensPrincipais.pecas', 'pedidos.cupom']);

        // Encomenda: o link fixo mostra as reservas do cliente na campanha; o pagamento abre na Data X.
        if ($cobranca->tipo === 'encomenda') {
            return view('loja.reservas', [
                'cobranca' => $cobranca,
                'campanha' => $cobranca->campanha,
                'reservas' => $cobranca->pedidos->sortBy('id')->values(),
                'situacao' => $this->situacaoDe($cobranca),
                'opcoes' => $cobranca->aberta() ? $juros->opcoes($cobranca->valor_centavos) : [],
                'configuracao' => $this->configuracao,
            ]);
        }

        return view('loja.pagamento', [
            'cobranca' => $cobranca,
            'pedido' => $cobranca->pedidos->first(),
            'situacao' => $this->situacaoDe($cobranca),
            'opcoes' => $cobranca->aberta() ? $juros->opcoes($cobranca->valor_centavos) : [],
            'configuracao' => $this->configuracao,
            'retirada' => [
                'local' => $configuracoes->get('retirada_local'),
                'horario' => $configuracoes->get('retirada_horario'),
            ],
        ]);
    }

    /** Consultada a cada poucos segundos pela página enquanto há PIX pendente (RF-PAG-02). */
    public function situacao(Cobranca $cobranca): JsonResponse
    {
        $pix = $this->pixPendente($cobranca);

        // Pergunta ao provedor no máximo a cada 10 s por cobrança (o webhook avisa antes, no M8b).
        if ($pix && Cache::add("pagamento.consulta.{$pix->id}", true, 10)) {
            try {
                $this->pagamentos->atualizar($pix);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return response()->json($this->situacaoDe($cobranca->fresh()));
    }

    public function pix(Cobranca $cobranca): JsonResponse
    {
        try {
            $this->pagamentos->gerarPix($cobranca);
        } catch (InvalidArgumentException|FalhaNoGateway $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }

        return response()->json($this->situacaoDe($cobranca->fresh()));
    }

    public function cartao(Request $request, Cobranca $cobranca): JsonResponse
    {
        $simulador = $this->configuracao->usaSimulador();
        $dados = $request->validate([
            'parcelas' => ['required', 'integer', 'min:1', 'max:12'],
            'token' => [$simulador ? 'nullable' : 'required', 'string', 'max:100'],
            'metodo' => [$simulador ? 'nullable' : 'required', 'string', 'max:40'],
            'emissor' => ['nullable', 'string', 'max:20'],
            'documento' => [$simulador ? 'nullable' : 'required', 'string', 'regex:/^\d{11}$/'],
            'resultado' => ['nullable', 'in:aprovado,recusado'],
        ], ['documento.regex' => 'Informe o CPF do titular do cartão (11 números).']);

        try {
            $pagamento = $this->pagamentos->pagarCartao($cobranca, new DadosCartao(
                parcelas: (int) $dados['parcelas'],
                token: $dados['token'] ?? null,
                metodoId: $dados['metodo'] ?? null,
                emissorId: $dados['emissor'] ?? null,
                documento: $dados['documento'] ?? null,
                resultadoSimulado: $simulador ? ($dados['resultado'] ?? 'aprovado') : null,
            ));
        } catch (InvalidArgumentException|FalhaNoGateway $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }

        return response()->json([
            ...$this->situacaoDe($cobranca->fresh()),
            'cartao' => ['status' => $pagamento->status, 'motivo' => $pagamento->motivo_recusa],
        ]);
    }

    /** Só no simulador (local e testes): finge a confirmação do PIX pelo banco. */
    public function simular(Request $request, Cobranca $cobranca, Simulador $simulador): JsonResponse
    {
        abort_unless($this->configuracao->simuladorPermitido(), 404);
        $resultado = $request->validate(['resultado' => ['required', 'in:aprovado,cancelado']])['resultado'];

        $pix = $this->pixPendente($cobranca);
        abort_unless($pix && $pix->origem === 'simulador', 422, 'Não há PIX do simulador pendente.');

        $simulador->definir($pix->mp_pagamento_id, $resultado);
        $this->pagamentos->atualizar($pix);

        return response()->json($this->situacaoDe($cobranca->fresh()));
    }

    private function pixPendente(Cobranca $cobranca): ?Pagamento
    {
        // PIX de encomenda vencido (30 min) deixa de valer: o cliente gera outro até a Data Y.
        return $cobranca->pagamentos()->where('metodo', 'pix')->where('status', 'pendente')
            ->where(fn ($q) => $q->whereNull('pix_expira_em')->orWhere('pix_expira_em', '>', now()))
            ->latest('id')->first();
    }

    /** @return array<string, mixed> */
    private function situacaoDe(Cobranca $cobranca): array
    {
        $pix = $cobranca->aberta() ? $this->pixPendente($cobranca) : null;

        return [
            'status' => match (true) {
                $cobranca->status === 'paga' => 'paga',
                $cobranca->aberta() => 'aberta',
                $cobranca->tipo === 'encomenda' && $cobranca->status === 'pendente' && $cobranca->campanha?->status === 'aberta' => 'reservada',
                default => 'encerrada',
            },
            'expira_em' => $cobranca->prazo()?->toIso8601String(),
            'pix' => $pix && $pix->pix_copia_cola ? [
                'copia_cola' => $pix->pix_copia_cola,
                'qr' => $pix->pix_qr_base64,
                'simulador' => $pix->origem === 'simulador',
                'valido_ate' => $cobranca->tipo === 'encomenda' ? $pix->pix_expira_em?->format('H\hi') : null,
            ] : null,
        ];
    }
}
