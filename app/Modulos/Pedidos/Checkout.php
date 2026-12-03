<?php

namespace App\Modulos\Pedidos;

use App\Models\Cliente;
use App\Models\Cobranca;
use App\Models\Cupom;
use App\Models\Pedido;
use App\Models\Variacao;
use App\Modulos\Estoque\Estoque;
use App\Modulos\Notificacoes\Emails;
use App\Modulos\Pagamentos\ConfiguracaoPagamento;
use App\Modulos\Precificacao\Calculadora;
use Illuminate\Support\Facades\DB;

/**
 * Finaliza o carrinho de pronta entrega: cria o pedido "Aguardando pagamento" e reserva as peças
 * por 30 minutos (RN-13). Tudo numa transação que trava as variações e o cupom (doc 6.6),
 * para duas pessoas não levarem a última peça ou a última vaga do cupom.
 */
class Checkout
{
    public function __construct(
        private readonly Carrinho $carrinho,
        private readonly Estoque $estoque,
        private readonly Calculadora $calculadora,
        private readonly ConfiguracaoPagamento $configuracao,
        private readonly StatusDoPedido $status,
        private readonly Emails $emails,
    ) {}

    /**
     * @param  array{nome: string, email: string, whatsapp: string, curso: string, periodo: string, whatsapp_autorizado: bool}  $cliente
     *
     * @throws CarrinhoMudou quando estoque, preço ou cupom não permitem fechar como está
     */
    public function finalizar(array $itens, ?string $cupom, array $cliente): Pedido
    {
        $email = Cliente::normalizarEmail($cliente['email']);

        return DB::transaction(function () use ($itens, $cupom, $cliente, $email) {
            // Trava (em ordem de id, para não haver impasse) as variações pedidas e o cupom.
            $variacoes = $this->carrinho->paraPedido($itens, null, null)['variacoes'];
            Variacao::query()->whereKey($variacoes)->orderBy('id')->lockForUpdate()->get();
            if ($cupom !== null && trim($cupom) !== '') {
                Cupom::query()->where('codigo', Cupom::normalizarCodigo($cupom))->lockForUpdate()->first();
            }
            $this->estoque->esquecerReservas();

            $conferido = $this->carrinho->paraPedido($itens, $cupom, $email);
            $resumo = $conferido['resumo'];

            if (! $resumo['pode_finalizar'] || $resumo['tipo'] !== 'estoque') {
                throw new CarrinhoMudou($resumo, $resumo['aviso'] ?? 'Alguns itens mudaram. Confira o carrinho.');
            }
            if ($resumo['cupom'] !== null && ! $resumo['cupom']['valido']) {
                throw new CarrinhoMudou($resumo, $resumo['cupom']['mensagem'] ?? 'O cupom não pôde ser aplicado.');
            }

            $conta = $this->calculadora->calcular($resumo['subtotal'], $resumo['desconto']);

            $registro = Cliente::query()->updateOrCreate(['email' => $email], [
                'nome' => $cliente['nome'],
                'whatsapp' => $cliente['whatsapp'],
                'curso' => $cliente['curso'],
                'periodo' => $cliente['periodo'],
                'whatsapp_autorizado' => $cliente['whatsapp_autorizado'],
            ]);

            $cobranca = Cobranca::create([
                'tipo' => 'estoque',
                'cliente_id' => $registro->id,
                'valor_centavos' => $conta['total'],
                'status' => 'pendente',
                'expira_em' => now()->addMinutes(Cobranca::MINUTOS_RESERVA),
                'teste' => $this->configuracao->modoTeste(),
            ]);

            $pedido = Pedido::create([
                'tipo' => 'estoque',
                'canal' => 'online',
                'cliente_id' => $registro->id,
                'cobranca_id' => $cobranca->id,
                'cliente_nome' => $cliente['nome'],
                'cliente_email' => $email,
                'cliente_whatsapp' => $cliente['whatsapp'],
                'cliente_curso' => $cliente['curso'],
                'cliente_periodo' => $cliente['periodo'],
                'status' => 'aguardando_pagamento',
                'subtotal_centavos' => $conta['subtotal'],
                'cupom_id' => $resumo['cupom'] !== null ? Cupom::porCodigo($resumo['cupom']['codigo'])?->id : null,
                'desconto_cupom_centavos' => $conta['desconto_cupom'],
                'total_centavos' => $conta['total'],
                'aceite_termos_em' => now(),
                'teste' => $cobranca->teste,
            ]);

            foreach ($conferido['linhas'] as $linha) {
                $this->criarItem($pedido, $linha);
            }
            $this->status->iniciar($pedido);

            // Cupom de 100%: nada a pagar, o pedido já nasce pago.
            if ($conta['total'] === 0) {
                $cobranca->forceFill(['status' => 'paga', 'paga_em' => now()])->save();
                $this->status->pagar($pedido);
                $this->emails->pagamentoConfirmado($cobranca);
            }

            return $pedido->fresh();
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
            'preco_unitario_centavos' => $linha['preco_unitario'],
            'total_centavos' => $linha['subtotal'],
        ]);

        // Kit: uma linha por peça, com a variação escolhida (é ela que reserva e baixa o estoque).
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
