<?php

namespace App\Modulos\Pedidos;

use App\Models\Campanha;
use App\Models\Cliente;
use App\Models\Cobranca;
use App\Models\Cupom;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Modulos\Notificacoes\Emails;
use App\Modulos\Pagamentos\ConfiguracaoPagamento;
use App\Modulos\Precificacao\Calculadora;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Reserva de encomenda (RF-CHK-08, fluxo 4.2): cria o pedido "Reservado" com preço e desconto garantidos
 * (RN-24), sem pagamento agora.
 *
 * Todas as reservas do mesmo e-mail na campanha ficam numa única cobrança (RN-26), criada já na primeira
 * reserva: o link dela é fixo e mostra as reservas; o pagamento abre na Data X e vai até a Data Y.
 *
 * Também cuida do ciclo da campanha: fechar na Data X, "Não pago" na Data Y, prorrogação e cancelamento de reserva.
 */
class Reservas
{
    public function __construct(
        private readonly Carrinho $carrinho,
        private readonly Calculadora $calculadora,
        private readonly ConfiguracaoPagamento $configuracao,
        private readonly StatusDoPedido $status,
        private readonly Emails $emails,
    ) {}

    /**
     * @param  array{nome: string, email: string, whatsapp: string, curso: string, periodo: string, whatsapp_autorizado: bool}  $cliente
     *
     * @throws CarrinhoMudou quando a campanha fechou, um item mudou ou o cupom não vale
     */
    public function confirmar(array $itens, ?string $cupom, array $cliente): Pedido
    {
        $email = Cliente::normalizarEmail($cliente['email']);

        return DB::transaction(function () use ($itens, $cupom, $cliente, $email) {
            // Trava a campanha (o fechamento da Data X espera esta reserva terminar) e o cupom.
            $campanhaId = $this->carrinho->paraPedido($itens, null, null)['resumo']['campanha']['id'] ?? null;
            if ($campanhaId !== null) {
                Campanha::query()->whereKey($campanhaId)->lockForUpdate()->first();
            }
            if ($cupom !== null && trim($cupom) !== '') {
                Cupom::query()->where('codigo', Cupom::normalizarCodigo($cupom))->lockForUpdate()->first();
            }

            $conferido = $this->carrinho->paraPedido($itens, $cupom, $email);
            $resumo = $conferido['resumo'];

            if (! $resumo['pode_finalizar'] || $resumo['tipo'] !== 'encomenda' || $resumo['campanha'] === null) {
                throw new CarrinhoMudou($resumo, $resumo['aviso'] ?? 'Alguns itens mudaram. Confira o carrinho.');
            }
            if ($resumo['cupom'] !== null && ! $resumo['cupom']['valido']) {
                throw new CarrinhoMudou($resumo, $resumo['cupom']['mensagem'] ?? 'O cupom não pôde ser aplicado.');
            }

            $campanha = Campanha::query()->findOrFail($resumo['campanha']['id']);
            if (! $campanha->reservasAbertas()) {
                throw new CarrinhoMudou($resumo, 'As reservas desta campanha já fecharam.');
            }

            $conta = $this->calculadora->calcular($resumo['subtotal'], $resumo['desconto']);

            $registro = Cliente::query()->updateOrCreate(['email' => $email], [
                'nome' => $cliente['nome'],
                'whatsapp' => $cliente['whatsapp'],
                'curso' => $cliente['curso'],
                'periodo' => $cliente['periodo'],
                'whatsapp_autorizado' => $cliente['whatsapp_autorizado'],
            ]);

            // Uma cobrança por cliente na campanha (índice único): a segunda reserva entra na mesma.
            $cobranca = Cobranca::query()->where('campanha_id', $campanha->id)->where('cliente_id', $registro->id)->lockForUpdate()->first()
                ?? Cobranca::create([
                    'tipo' => 'encomenda',
                    'cliente_id' => $registro->id,
                    'campanha_id' => $campanha->id,
                    'valor_centavos' => 0,
                    'status' => 'pendente',
                    'expira_em' => null, // vale até a Data Y da campanha
                    'teste' => $this->configuracao->modoTeste(),
                ]);

            $pedido = Pedido::create([
                'tipo' => 'encomenda',
                'canal' => 'online',
                'cliente_id' => $registro->id,
                'cobranca_id' => $cobranca->id,
                'campanha_id' => $campanha->id,
                'cliente_nome' => $cliente['nome'],
                'cliente_email' => $email,
                'cliente_whatsapp' => $cliente['whatsapp'],
                'cliente_curso' => $cliente['curso'],
                'cliente_periodo' => $cliente['periodo'],
                'status' => 'reservado',
                'subtotal_centavos' => $conta['subtotal'],
                'cupom_id' => $resumo['cupom'] !== null ? Cupom::porCodigo($resumo['cupom']['codigo'])?->id : null,
                'desconto_cupom_centavos' => $conta['desconto_cupom'],
                'total_centavos' => $conta['total'],
                'aceite_termos_em' => now(),
                'aceite_sem_reembolso_em' => now(),
                'teste' => $cobranca->teste,
            ]);

            foreach ($conferido['linhas'] as $linha) {
                $this->criarItem($pedido, $linha);
            }
            $this->status->iniciar($pedido);
            $this->recalcular($cobranca);
            $this->emails->paraPedido('reserva_confirmada', $pedido); // RF-NOT-03

            return $pedido->fresh();
        });
    }

    /**
     * Valor da cobrança = soma das reservas que ainda valem ou podem voltar por prorrogação ("Não pago");
     * canceladas saem da conta. Chamar dentro de uma transação.
     *  - valor mudou: PIX pendente com o valor antigo é cancelado (o cliente gera outro);
     *  - nenhuma reserva sobrou: a cobrança é cancelada;
     *  - em cobrança com valor zero (cupom de 100%): já fica paga.
     */
    public function recalcular(Cobranca $cobranca): void
    {
        $cobranca = Cobranca::query()->whereKey($cobranca->id)->lockForUpdate()->firstOrFail();
        $pedidos = $cobranca->pedidos()->whereIn('status', [...Pedido::RESERVAS_VALENDO, 'nao_pago'])->get();
        $total = (int) $pedidos->sum('total_centavos');

        if ($total !== $cobranca->valor_centavos) {
            $cobranca->pagamentos()->where('metodo', 'pix')->where('status', 'pendente')
                ->get()->each(fn (Pagamento $p) => $p->update(['status' => 'cancelado', 'motivo_recusa' => 'O valor das reservas mudou.']));
        }
        $cobranca->forceFill(['valor_centavos' => $total]);

        if ($pedidos->isEmpty() && in_array($cobranca->status, ['pendente', 'nao_paga'], true)) {
            $cobranca->status = 'cancelada';
        } elseif ($total === 0 && $cobranca->status === 'pendente' && $cobranca->campanha?->status === 'em_cobranca') {
            $cobranca->forceFill(['status' => 'paga', 'paga_em' => now()]);
            $pedidos->each(fn (Pedido $p) => $this->status->pagar($p));
            $cobranca->save();
            $this->emails->pagamentoConfirmado($cobranca);

            return;
        }

        $cobranca->save();
    }

    /** Data X (RN-26): fecha as reservas e libera o pagamento. Devolve false se não era hora. */
    public function fechar(Campanha $campanha): bool
    {
        return DB::transaction(function () use ($campanha) {
            $campanha = Campanha::query()->whereKey($campanha->id)->lockForUpdate()->firstOrFail();
            if ($campanha->status !== 'aberta' || now()->lt($campanha->data_x)) {
                return false;
            }

            $campanha->forceFill(['status' => 'em_cobranca', 'fechada_em' => now()])->save();

            $campanha->pedidos()->where('status', 'reservado')->get()
                ->each(fn (Pedido $p) => $this->status->liberarPagamento($p));
            $campanha->cobrancas()->where('status', 'pendente')->get()->each(function (Cobranca $c) {
                $this->recalcular($c);
                if ($c->fresh()->aberta()) {
                    $this->emails->paraCobranca('link_pagamento', $c); // RF-NOT-04
                }
            });

            return true;
        });
    }

    /** Data Y (RN-27): quem não pagou fica "Não pago" e o link para de aceitar pagamento. */
    public function encerrarPagamento(Campanha $campanha): bool
    {
        return DB::transaction(function () use ($campanha) {
            $campanha = Campanha::query()->whereKey($campanha->id)->lockForUpdate()->firstOrFail();
            if ($campanha->status !== 'em_cobranca' || now()->lt($campanha->data_y)) {
                return false;
            }

            $campanha->forceFill(['status' => 'encerrada'])->save();

            $campanha->cobrancas()->where('status', 'pendente')->lockForUpdate()->get()->each(function (Cobranca $c) {
                $c->forceFill(['status' => 'nao_paga'])->save();
                $this->emails->paraCobranca('reserva_nao_paga', $c); // RF-NOT-09
            });
            $campanha->pedidos()->where('status', 'aguardando_pagamento')->get()
                ->each(fn (Pedido $p) => $this->status->naoPagar($p));

            return true;
        });
    }

    /**
     * Admin adia a Data Y (RN-27). Se ela já tinha passado, as reservas "Não pago" voltam a aceitar
     * pagamento até a nova data; as canceladas pelo admin não voltam. Devolve quantas reservas reabriram.
     *
     * @throws InvalidArgumentException
     */
    public function prorrogar(Campanha $campanha, Carbon $novaDataY): int
    {
        return DB::transaction(function () use ($campanha, $novaDataY) {
            $campanha = Campanha::query()->whereKey($campanha->id)->lockForUpdate()->firstOrFail();
            if (! $campanha->prorrogavel()) {
                throw new InvalidArgumentException('Esta campanha não está em fase de pagamento: a Data Y não pode ser prorrogada.');
            }
            if ($novaDataY->lte(now()) || $novaDataY->lte($campanha->data_y)) {
                throw new InvalidArgumentException('A nova Data Y precisa ser depois da atual e no futuro.');
            }

            $campanha->forceFill(['data_y' => $novaDataY, 'status' => 'em_cobranca', 'prorrogada_em' => now()])->save();

            $observacao = 'Data Y prorrogada para '.$novaDataY->format('d/m/Y H:i').'.';
            $reabertas = $campanha->pedidos()->where('status', 'nao_pago')->get()
                ->each(fn (Pedido $p) => $this->status->reabrir($p, $observacao))
                ->count();

            $campanha->cobrancas()->where('status', 'nao_paga')->get()->each(function (Cobranca $c) {
                $c->forceFill(['status' => 'pendente'])->save();
                $this->recalcular($c);
            });

            // RF-NOT-07: todos que ainda podem pagar, inclusive os que voltaram de "Não pago".
            $campanha->cobrancas()->where('status', 'pendente')->get()
                ->filter(fn (Cobranca $c) => $c->aberta())
                ->each(fn (Cobranca $c) => $this->emails->paraCobranca('prazo_prorrogado', $c));

            return $reabertas;
        });
    }

    /** Admin cancela uma reserva antes do pagamento; a cobrança do cliente é recalculada. */
    public function cancelar(Pedido $pedido, string $motivo): void
    {
        DB::transaction(function () use ($pedido, $motivo) {
            if ($pedido->cobranca_id !== null) {
                Cobranca::query()->whereKey($pedido->cobranca_id)->lockForUpdate()->first();
            }
            $this->status->cancelar($pedido, $motivo);
            if ($pedido->cobranca !== null) {
                $this->recalcular($pedido->cobranca);
            }
        });
    }

    private function criarItem(Pedido $pedido, array $linha): void
    {
        $item = $pedido->itens()->create([
            'produto_id' => $linha['_produto']->id,
            'variacao_id' => isset($linha['_variacao']) ? $linha['_variacao']->id : null,
            'nome_produto' => $linha['nome'],
            'descricao_variacao' => $linha['detalhe'],
            'quantidade' => $linha['quantidade'],
            'preco_unitario_centavos' => $linha['preco_unitario'] - ($linha['_acrescimo'] ?? 0),
            'acrescimo_personalizacao_centavos' => $linha['_acrescimo'] ?? 0,
            'personalizacao' => ($linha['_personalizacao'] ?? []) ?: null,
            'total_centavos' => $linha['subtotal'],
        ]);

        // Kit: uma linha por peça (a lista de produção conta as peças).
        foreach ($linha['_pecas'] ?? [] as $peca) {
            $pedido->itens()->create([
                'produto_id' => $peca['produto']->id,
                'variacao_id' => $peca['variacao']->id,
                'item_kit_pai_id' => $item->id,
                'nome_produto' => $peca['produto']->nome,
                'descricao_variacao' => $peca['variacao']->descricao() === 'Único' ? null : $peca['variacao']->descricao(),
                'quantidade' => $linha['quantidade'],
                'preco_unitario_centavos' => 0,
                'total_centavos' => 0,
            ]);
        }
    }
}
