<?php

namespace App\Modulos\Estoque;

use App\Models\MovimentacaoEstoque;
use App\Models\Produto;
use App\Models\Variacao;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Único caminho para mudar a quantidade em estoque: toda mudança gera uma movimentação permanente.
 *
 * Físico = peças na atlética. Reservado = peças em pedidos aguardando pagamento dentro do prazo (RN-14).
 * Disponível = físico − reservado.
 */
class Estoque
{
    /** Movimentações automáticas feitas pelo cliente ou pelo provedor de pagamento. */
    private const SEM_AUTOR = ['venda_online', 'devolucao_estorno'];

    /** @var ?array<int, int> variacao_id => peças reservadas (lido uma vez por instância) */
    private ?array $reservas = null;

    public function entrada(Variacao $variacao, int $quantidade, ?string $observacao = null): MovimentacaoEstoque
    {
        $this->exigirPositiva($quantidade);

        return $this->aplicar($variacao, 'entrada', fn () => $quantidade, $observacao);
    }

    public function perda(Variacao $variacao, int $quantidade, ?string $observacao = null): MovimentacaoEstoque
    {
        $this->exigirPositiva($quantidade);

        return $this->aplicar($variacao, 'perda', fn () => -$quantidade, $observacao);
    }

    /**
     * Ajuste por contagem: o admin informa quantas peças contou e o sistema registra a diferença.
     * Retorna null se a contagem já batia com o sistema (nada a registrar).
     */
    public function ajustarParaContagem(Variacao $variacao, int $contado, ?string $observacao = null): ?MovimentacaoEstoque
    {
        if ($contado < 0) {
            throw new InvalidArgumentException('A contagem não pode ser negativa.');
        }

        return $this->aplicar($variacao, 'ajuste', fn (int $fisico) => $contado - $fisico, $observacao, permitirZero: true);
    }

    /**
     * Entrada de uma remessa com várias variações do mesmo produto, tudo ou nada.
     *
     * @param  array<int, int>  $quantidades  variacao_id => quantidade (zeros são ignorados)
     * @return int peças lançadas
     */
    public function entradaEmLote(Produto $produto, array $quantidades, ?string $observacao = null): int
    {
        $quantidades = array_filter($quantidades, fn ($q) => $q > 0);
        $variacoes = $produto->variacoes()->whereKey(array_keys($quantidades))->get();

        if ($variacoes->count() !== count($quantidades)) {
            throw new InvalidArgumentException('Há variações que não são deste produto.');
        }

        return DB::transaction(function () use ($variacoes, $quantidades, $observacao) {
            foreach ($variacoes as $variacao) {
                $this->entrada($variacao, $quantidades[$variacao->id], $observacao);
            }

            return array_sum($quantidades);
        });
    }

    /** Para os módulos de pedidos (M8+): venda, troca e estorno. Quantidade com sinal. */
    public function movimentar(Variacao $variacao, string $tipo, int $quantidade, ?string $observacao = null, ?int $pedidoId = null): MovimentacaoEstoque
    {
        if (! array_key_exists($tipo, MovimentacaoEstoque::MANUAIS + MovimentacaoEstoque::AUTOMATICAS)) {
            throw new InvalidArgumentException("Tipo de movimentação desconhecido: {$tipo}.");
        }

        return $this->aplicar($variacao, $tipo, fn () => $quantidade, $observacao, pedidoId: $pedidoId);
    }

    /** Peças em pedidos aguardando pagamento dentro do prazo (inclui peças de kits). */
    public function reservado(Variacao $variacao): int
    {
        $this->reservas ??= $this->consultaReservas()->pluck('reservado', 'variacao_id')->map(fn ($q) => (int) $q)->all();

        return $this->reservas[$variacao->id] ?? 0;
    }

    /** Descarta a leitura das reservas (o checkout chama depois de travar as variações). */
    public function esquecerReservas(): void
    {
        $this->reservas = null;
    }

    /** variacao_id, reservado: soma das peças em pedidos que ainda seguram estoque. */
    public function consultaReservas(): QueryBuilder
    {
        return DB::table('itens_pedido')
            ->join('pedidos', 'pedidos.id', '=', 'itens_pedido.pedido_id')
            ->join('cobrancas', 'cobrancas.id', '=', 'pedidos.cobranca_id')
            ->where('pedidos.tipo', 'estoque')
            ->where('pedidos.status', 'aguardando_pagamento')
            ->where('cobrancas.expira_em', '>', now())
            ->whereNotNull('itens_pedido.variacao_id')
            ->groupBy('itens_pedido.variacao_id')
            ->select('itens_pedido.variacao_id', DB::raw('sum(itens_pedido.quantidade) as reservado'));
    }

    public function disponivel(Variacao $variacao): int
    {
        return max(0, $variacao->estoque_fisico - $this->reservado($variacao));
    }

    public function emAlerta(Variacao $variacao, Produto $produto): bool
    {
        return $this->disponivel($variacao) <= $produto->limite_alerta_estoque;
    }

    /**
     * Variações à venda com disponível igual ou abaixo do limite do produto (RN-19), inclusive esgotadas.
     * Só produtos ativos de pronta entrega, para não alertar sobre o que ainda está sendo cadastrado.
     *
     * @return Builder<Variacao>
     */
    public function consultaEmAlerta(): Builder
    {
        return Variacao::query()
            ->select('variacoes.*')
            ->join('produtos', 'produtos.id', '=', 'variacoes.produto_id')
            ->whereNull('produtos.deleted_at')
            ->where('produtos.tipo', 'estoque')
            ->where('produtos.eh_kit', false)
            ->where('produtos.ativo', true)
            ->where('variacoes.ativo', true)
            ->leftJoinSub($this->consultaReservas(), 'reservas', 'reservas.variacao_id', '=', 'variacoes.id')
            ->whereRaw('variacoes.estoque_fisico - coalesce(reservas.reservado, 0) <= produtos.limite_alerta_estoque');
    }

    /**
     * Trava a variação, calcula a diferença a partir do físico atual e grava a movimentação.
     *
     * @param  callable(int): int  $diferenca  recebe o físico atual travado
     */
    private function aplicar(Variacao $variacao, string $tipo, callable $diferenca, ?string $observacao, bool $permitirZero = false, ?int $pedidoId = null): ?MovimentacaoEstoque
    {
        return DB::transaction(function () use ($variacao, $tipo, $diferenca, $observacao, $permitirZero, $pedidoId) {
            /** @var Variacao $travada */
            $travada = Variacao::query()->whereKey($variacao->id)->lockForUpdate()->firstOrFail();
            $produto = Produto::withTrashed()->findOrFail($travada->produto_id);

            if ($produto->tipo !== 'estoque' || $produto->eh_kit) {
                throw new InvalidArgumentException('Só variações de produtos de pronta entrega (que não sejam kit) têm estoque.');
            }

            $quantidade = $diferenca($travada->estoque_fisico);

            if ($quantidade === 0) {
                if ($permitirZero) {
                    return null;
                }
                throw new InvalidArgumentException('A quantidade precisa ser diferente de zero.');
            }

            $novo = $travada->estoque_fisico + $quantidade;
            if ($novo < 0) {
                throw EstoqueInsuficienteException::para($travada, $travada->estoque_fisico, -$quantidade);
            }

            $travada->forceFill(['estoque_fisico' => $novo])->save();
            $variacao->setRawAttributes($travada->getAttributes(), true);

            return MovimentacaoEstoque::create([
                'variacao_id' => $travada->id,
                'tipo' => $tipo,
                'quantidade' => $quantidade,
                'estoque_apos' => $novo,
                'pedido_id' => $pedidoId,
                // Venda online e devolução por estorno acontecem sem admin (mesmo com sessão do painel aberta no navegador).
                'usuario_id' => in_array($tipo, self::SEM_AUTOR, true) ? null : auth()->id(),
                'observacao' => $observacao !== null && trim($observacao) !== '' ? trim($observacao) : null,
            ]);
        });
    }

    private function exigirPositiva(int $quantidade): void
    {
        if ($quantidade <= 0) {
            throw new InvalidArgumentException('A quantidade precisa ser maior que zero.');
        }
    }
}
