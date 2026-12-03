<?php

namespace App\Modulos\Pedidos;

use App\Models\Pedido;

/**
 * Grava as linhas conferidas pelo Carrinho como itens do pedido (checkout, reserva e vendas manuais).
 */
final class ItensDoPedido
{
    /** @param array<string, mixed> $linha linha válida de Carrinho::paraPedido (com _produto, _variacao, _pecas...) */
    public static function criar(Pedido $pedido, array $linha): void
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

        // Kit: uma linha por peça, com a variação escolhida (baixa o estoque e entra na lista de produção).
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
