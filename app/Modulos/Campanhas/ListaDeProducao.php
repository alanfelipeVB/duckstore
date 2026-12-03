<?php

namespace App\Modulos\Campanhas;

use App\Models\Campanha;
use App\Models\ItemPedido;
use App\Models\Pedido;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Lista de produção da campanha (RF-CMP-06): quantas peças pagas de cada produto/variação e as
 * personalizações uma a uma. Kits contam pelas peças. Exporta em .xlsx (abas Totais e Personalizações).
 */
class ListaDeProducao
{
    /**
     * @return array{
     *     pedidos: int,
     *     pecas: int,
     *     totais: list<array{produto: string, variacao: string, quantidade: int}>,
     *     personalizacoes: list<array{codigo: string, cliente: string, produto: string, variacao: string, quantidade: int, campos: array<string, string>}>
     * }
     */
    public function montar(Campanha $campanha): array
    {
        $pedidos = $campanha->pedidos()
            ->whereIn('status', Pedido::PAGOS)
            ->with(['itens' => fn ($q) => $q->orderBy('id')])
            ->orderBy('cliente_nome')->orderBy('id')
            ->get();

        // Linhas que viram peça: itens simples e as peças dos kits (a linha "pai" do kit não é produzida).
        $pecas = $pedidos->flatMap(fn (Pedido $p) => $p->itens
            ->reject(fn (ItemPedido $i) => $p->itens->contains('item_kit_pai_id', $i->id))
            ->map(fn (ItemPedido $i) => ['pedido' => $p, 'item' => $i]));

        $totais = $pecas
            ->groupBy(fn ($l) => $l['item']->nome_produto."\0".($l['item']->descricao_variacao ?? ''))
            ->map(fn ($linhas) => [
                'produto' => $linhas->first()['item']->nome_produto,
                'variacao' => $linhas->first()['item']->descricao_variacao ?? 'Único',
                'quantidade' => (int) $linhas->sum(fn ($l) => $l['item']->quantidade),
            ])
            ->sortBy([['produto', 'asc'], ['variacao', 'asc']])
            ->values()->all();

        $personalizacoes = $pedidos->flatMap(fn (Pedido $p) => $p->itens
            ->filter(fn (ItemPedido $i) => ! empty($i->personalizacao))
            ->map(fn (ItemPedido $i) => [
                'codigo' => $p->codigo,
                'cliente' => $p->cliente_nome,
                'produto' => $i->nome_produto,
                'variacao' => $i->descricao_variacao ?? 'Único',
                'quantidade' => $i->quantidade,
                'campos' => $i->personalizacao,
            ]))->values()->all();

        return [
            'pedidos' => $pedidos->count(),
            'pecas' => (int) collect($totais)->sum('quantidade'),
            'totais' => $totais,
            'personalizacoes' => $personalizacoes,
        ];
    }

    /** Grava a planilha num arquivo temporário e devolve o caminho. */
    public function exportar(Campanha $campanha): string
    {
        $lista = $this->montar($campanha);
        $negrito = (new Style)->withFontBold(true);
        $caminho = tempnam(sys_get_temp_dir(), 'producao').'.xlsx';

        $planilha = new Writer;
        $planilha->openToFile($caminho);

        $planilha->getCurrentSheet()->setName('Totais');
        $planilha->addRow(Row::fromValuesWithStyle(['Produto', 'Variação', 'Quantidade'], $negrito));
        foreach ($lista['totais'] as $linha) {
            $planilha->addRow(Row::fromValues([$linha['produto'], $linha['variacao'], $linha['quantidade']]));
        }
        $planilha->addRow(Row::fromValuesWithStyle(['Total de peças', '', $lista['pecas']], $negrito));

        $planilha->addNewSheetAndMakeItCurrent()->setName('Personalizações');
        $rotulos = collect($lista['personalizacoes'])->flatMap(fn ($l) => array_keys($l['campos']))->unique()->values()->all();
        $planilha->addRow(Row::fromValuesWithStyle(['Pedido', 'Cliente', 'Produto', 'Variação', 'Quantidade', ...$rotulos], $negrito));
        foreach ($lista['personalizacoes'] as $linha) {
            $planilha->addRow(Row::fromValues([
                $linha['codigo'], $linha['cliente'], $linha['produto'], $linha['variacao'], $linha['quantidade'],
                ...array_map(fn ($rotulo) => (string) ($linha['campos'][$rotulo] ?? ''), $rotulos),
            ]));
        }

        $planilha->close();

        return $caminho;
    }
}
