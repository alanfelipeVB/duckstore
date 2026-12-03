<?php

namespace App\Modulos\Pedidos;

use App\Models\Campanha;
use App\Models\Cliente;
use App\Models\Cobranca;
use App\Models\Cupom;
use App\Models\Pedido;
use App\Modulos\Pagamentos\ConfiguracaoPagamento;
use App\Modulos\Precificacao\Calculadora;
use Illuminate\Support\Facades\DB;

/**
 * Reserva de encomenda (RF-CHK-08, fluxo 4.2): cria o pedido "Reservado" com preço e desconto garantidos
 * (RN-24), sem pagamento agora.
 *
 * Todas as reservas do mesmo e-mail na campanha ficam numa única cobrança (RN-26), criada já na primeira
 * reserva: o link dela é fixo e mostra as reservas; o pagamento só abre na Data X (M9b).
 */
class Reservas
{
    public function __construct(
        private readonly Carrinho $carrinho,
        private readonly Calculadora $calculadora,
        private readonly ConfiguracaoPagamento $configuracao,
        private readonly StatusDoPedido $status,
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

            return $pedido->fresh();
        });
    }

    /** Valor da cobrança = soma das reservas que ainda valem (canceladas saem da conta). */
    public function recalcular(Cobranca $cobranca): void
    {
        $total = $cobranca->pedidos()->whereIn('status', ['reservado', 'aguardando_pagamento'])->sum('total_centavos');
        $cobranca->forceFill(['valor_centavos' => (int) $total])->save();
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
