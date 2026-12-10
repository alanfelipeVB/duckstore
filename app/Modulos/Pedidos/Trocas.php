<?php

namespace App\Modulos\Pedidos;

use App\Models\HistoricoStatus;
use App\Models\ItemPedido;
use App\Models\Pedido;
use App\Models\Troca;
use App\Models\Variacao;
use App\Modulos\Conteudo\Configuracoes;
use App\Modulos\Estoque\Estoque;
use App\Modulos\Notificacoes\Emails;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Troca de tamanho (RF-PED-04, RN-39..41, fluxo 4.10): só pronta entrega retirada, só o tamanho (mesmo
 * produto, cor e modelo), peça sem uso, tamanho novo com estoque e sem custar mais. Fora do prazo só como
 * exceção com motivo. Estoque: entrada da devolvida e saída da nova; e-mail ao cliente.
 */
class Trocas
{
    public function __construct(
        private readonly Estoque $estoque,
        private readonly Configuracoes $configuracoes,
        private readonly Emails $emails,
    ) {}

    /** Prazo final da troca (retirada + dias configurados); null se o pedido não foi retirado. */
    public function prazo(Pedido $pedido): ?Carbon
    {
        return $pedido->retirado_em?->copy()->addDays((int) $this->configuracoes->get('troca_prazo_dias'))->endOfDay();
    }

    public function dentroDoPrazo(Pedido $pedido): bool
    {
        $prazo = $this->prazo($pedido);

        return $prazo !== null && now()->lte($prazo);
    }

    /** Pedido que admite troca: pronta entrega já retirada (RN-39/RN-41). */
    public function permitida(Pedido $pedido): bool
    {
        return $pedido->tipo === 'estoque' && $pedido->status === 'retirado';
    }

    /**
     * Itens que podem ser trocados (peças com variação; a linha "pai" do kit não) e, para cada um,
     * os outros tamanhos possíveis.
     *
     * @return Collection<int, array{item: ItemPedido, destinos: Collection<int, Variacao>}>
     */
    public function opcoes(Pedido $pedido): Collection
    {
        return $pedido->itens()->whereNotNull('variacao_id')->with('variacao')->orderBy('id')->get()
            ->filter(fn (ItemPedido $i) => $i->variacao !== null)
            ->map(fn (ItemPedido $i) => ['item' => $i, 'destinos' => $this->destinos($i->variacao)])
            ->values();
    }

    /** Outros tamanhos do mesmo produto, cor e modelo, ativos e sem custar mais. */
    public function destinos(Variacao $origem): Collection
    {
        return Variacao::query()
            ->where('produto_id', $origem->produto_id)->whereKeyNot($origem->id)
            ->where('cor', $origem->cor)->where('modelo', $origem->modelo)->where('tamanho', '!=', $origem->tamanho)
            ->where('ativo', true)->with('produto')->orderBy('ordem')->get()
            ->filter(fn (Variacao $v) => $v->precoFinal() <= $origem->precoFinal())
            ->values();
    }

    /**
     * @throws InvalidArgumentException
     */
    public function registrar(Pedido $pedido, ItemPedido $item, Variacao $destino, int $quantidade, bool $semUso, ?string $excecao): Troca
    {
        return DB::transaction(function () use ($pedido, $item, $destino, $quantidade, $semUso, $excecao) {
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $item = ItemPedido::query()->whereKey($item->id)->where('pedido_id', $pedido->id)->lockForUpdate()->first();

            if (! $this->permitida($pedido)) {
                throw new InvalidArgumentException('Só pedidos de pronta entrega já retirados podem ter troca.');
            }
            if ($item === null || $item->variacao_id === null) {
                throw new InvalidArgumentException('Escolha uma peça deste pedido.');
            }
            if (! $semUso) {
                throw new InvalidArgumentException('Confirme que a peça está sem uso (RN-39).');
            }
            if ($quantidade < 1 || $quantidade > $item->quantidade) {
                throw new InvalidArgumentException("Quantidade inválida: este item tem {$item->quantidade} peça(s).");
            }
            $excecao = filled($excecao) ? trim($excecao) : null;
            if (! $this->dentroDoPrazo($pedido) && $excecao === null) {
                throw new InvalidArgumentException('O prazo de troca terminou em '.$this->prazo($pedido)->format('d/m/Y').'. Para trocar mesmo assim, marque a exceção e escreva o motivo.');
            }

            $origem = Variacao::query()->with('produto')->findOrFail($item->variacao_id);
            if (! $this->destinos($origem)->contains('id', $destino->id)) {
                throw new InvalidArgumentException('Só dá para trocar o tamanho (mesma peça, cor e modelo), por um tamanho que não custe mais.');
            }

            // Trava as duas variações em ordem de id e confere o disponível (descontando reservas online).
            Variacao::query()->whereKey([$origem->id, $destino->id])->orderBy('id')->lockForUpdate()->get();
            $this->estoque->esquecerReservas();
            $destino = $destino->fresh('produto');
            if ($this->estoque->disponivel($destino) < $quantidade) {
                throw new InvalidArgumentException('O tamanho '.$destino->descricao().' não tem estoque suficiente.');
            }

            $devolvido = $item->nome_produto.' ('.$origem->descricao().')';
            $recebido = $item->nome_produto.' ('.$destino->descricao().')';
            $this->trocarItem($item, $destino, $quantidade);

            $this->estoque->movimentar($origem, 'troca_entrada', $quantidade, "Troca do pedido {$pedido->codigo}", $pedido->id);
            $this->estoque->movimentar($destino, 'troca_saida', -$quantidade, "Troca do pedido {$pedido->codigo}", $pedido->id);

            $troca = Troca::create([
                'pedido_id' => $pedido->id,
                'item_pedido_id' => $item->id,
                'variacao_origem_id' => $origem->id,
                'variacao_destino_id' => $destino->id,
                'quantidade' => $quantidade,
                'usuario_id' => auth()->id(),
                'excecao_prazo' => $excecao !== null && ! $this->dentroDoPrazo($pedido),
                'observacao' => $excecao !== null ? mb_substr($excecao, 0, 200) : null,
            ]);

            HistoricoStatus::create([
                'pedido_id' => $pedido->id,
                'de' => $pedido->status,
                'para' => $pedido->status,
                'usuario_id' => auth()->id(),
                'observacao' => mb_substr("Troca: {$quantidade}× {$devolvido} → {$recebido}.".($troca->excecao_prazo ? " Fora do prazo (exceção): {$excecao}" : ''), 0, 200),
            ]);

            $this->emails->paraPedido('troca_registrada', $pedido, [ // RF-NOT-14
                'devolvido' => "{$quantidade}× {$devolvido}",
                'recebido' => "{$quantidade}× {$recebido}",
            ]);

            return $troca;
        });
    }

    /** Troca a variação do item; troca parcial separa as peças trocadas numa linha nova. */
    private function trocarItem(ItemPedido $item, Variacao $destino, int $quantidade): void
    {
        $descricao = $destino->descricao() === 'Único' ? null : $destino->descricao();

        if ($quantidade === $item->quantidade) {
            $item->forceFill(['variacao_id' => $destino->id, 'descricao_variacao' => $descricao])->save();

            return;
        }

        $unitario = intdiv($item->total_centavos, $item->quantidade);
        $nova = $item->replicate();
        $nova->forceFill([
            'variacao_id' => $destino->id,
            'descricao_variacao' => $descricao,
            'quantidade' => $quantidade,
            'total_centavos' => $unitario * $quantidade,
        ])->save();
        $item->forceFill([
            'quantidade' => $item->quantidade - $quantidade,
            'total_centavos' => $item->total_centavos - $unitario * $quantidade,
        ])->save();
    }
}
