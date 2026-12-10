<?php

namespace App\Modulos\Relatorios;

use App\Models\Cobranca;
use App\Models\ItemPedido;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Models\Reembolso;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Relatórios (RF-REL-01..04). Venda = pedido pago (online ou manual), na data do pagamento; estornos e
 * devoluções entram à parte, na data em que aconteceram. Pedidos de teste ficam fora, salvo se pedido (RN-64).
 */
class Relatorios
{
    public const ABAS = [
        'resumo' => 'Resumo',
        'produtos' => 'Por produto',
        'formas' => 'Por forma de pagamento',
        'cursos' => 'Por curso/período',
        'descontos' => 'Cupons e descontos',
        'financeiro' => 'Financeiro',
        'reembolsos' => 'Reembolsos',
    ];

    /** @return list<Tabela> */
    public function aba(string $aba, Periodo $periodo): array
    {
        return match ($aba) {
            'resumo' => $this->resumo($periodo),
            'produtos' => [$this->porProduto($periodo)],
            'formas' => [$this->porFormaDePagamento($periodo)],
            'cursos' => [$this->porCurso($periodo)],
            'descontos' => $this->cuponsEDescontos($periodo),
            'financeiro' => $this->financeiro($periodo),
            'reembolsos' => [$this->reembolsos($periodo)],
        };
    }

    /** @return list<Tabela> */
    public function resumo(Periodo $periodo): array
    {
        $vendas = $this->pedidosPagos($periodo);
        $quantidade = (clone $vendas)->count();
        $valor = (int) (clone $vendas)->sum('total_centavos');
        [$estornos, $valorEstornos] = $this->estornos($periodo);
        $pagamentos = $this->pagamentosRecebidos($periodo)->get();

        $indicadores = new Tabela('Resumo do período', ['Indicador' => Tabela::TEXTO, 'Quantidade' => Tabela::INTEIRO, 'Valor' => Tabela::DINHEIRO], [
            ['Vendas (pedidos pagos)', $quantidade, $valor],
            ['Estornos e devoluções', $estornos, -$valorEstornos],
            ['Vendas menos estornos', null, $valor - $valorEstornos],
            ['Recebido (bruto, com juros)', $pagamentos->count(), (int) $pagamentos->sum('valor_bruto_centavos')],
            ['Taxas do Mercado Pago', null, -(int) $pagamentos->sum('taxa_mp_centavos')],
            ['Recebido líquido', null, (int) $pagamentos->sum(fn (Pagamento $p) => $this->liquido($p))],
        ]);

        $porDia = (clone $vendas)->selectRaw('DATE(pago_em) AS dia, COUNT(*) AS pedidos, SUM(total_centavos) AS valor')
            ->groupBy('dia')->orderBy('dia')->get()
            ->map(fn ($l) => [Carbon::parse($l->dia)->format('d/m/Y'), (int) $l->pedidos, (int) $l->valor])->all();

        return [
            $indicadores,
            Tabela::comTotal('Vendas por dia', ['Dia' => Tabela::TEXTO, 'Pedidos' => Tabela::INTEIRO, 'Valor' => Tabela::DINHEIRO], $porDia),
            $this->situacaoAtual($periodo->incluirTeste),
        ];
    }

    /**
     * A receber agora (cobranças que já podem ser pagas), reservado (antes da Data X) e não pago.
     * Fotografia de agora: não depende do período.
     */
    public function situacaoAtual(bool $incluirTeste = false): Tabela
    {
        $linha = fn (string $rotulo, Builder $consulta) => [$rotulo, (clone $consulta)->count(), (int) (clone $consulta)->sum('valor_centavos')];

        return new Tabela('Situação agora (não depende do período)', ['Situação' => Tabela::TEXTO, 'Cobranças' => Tabela::INTEIRO, 'Valor' => Tabela::DINHEIRO], [
            $linha('A receber agora', $this->aReceberAgora($incluirTeste)),
            $linha('Reservado (antes da Data X)', $this->reservado($incluirTeste)),
            $linha('Não pago (Data Y passou)', $this->cobrancas($incluirTeste)->where('status', 'nao_paga')),
        ]);
    }

    /** Cobranças pendentes que o cliente já pode pagar: pronta entrega no prazo e encomenda em cobrança. */
    public function aReceberAgora(bool $incluirTeste = false): Builder
    {
        return $this->cobrancas($incluirTeste)->where('status', 'pendente')->where('valor_centavos', '>', 0)
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('tipo', 'estoque')->where('expira_em', '>', now()))
                ->orWhere(fn ($q) => $q->where('tipo', 'encomenda')->whereHas('campanha',
                    fn ($c) => $c->where('status', 'em_cobranca')->where('data_y', '>', now()))));
    }

    /** Reservas de campanhas que ainda não chegaram à Data X. */
    public function reservado(bool $incluirTeste = false): Builder
    {
        return $this->cobrancas($incluirTeste)->where('status', 'pendente')->where('tipo', 'encomenda')
            ->whereHas('campanha', fn ($c) => $c->where('status', 'aberta'));
    }

    public function porProduto(Periodo $periodo): Tabela
    {
        $linhas = ItemPedido::query()
            ->join('pedidos', 'pedidos.id', '=', 'itens_pedido.pedido_id')
            ->whereBetween('pedidos.pago_em', $periodo->intervalo())
            ->when(! $periodo->incluirTeste, fn ($q) => $q->where('pedidos.teste', false))
            ->whereNull('itens_pedido.item_kit_pai_id')
            ->selectRaw('itens_pedido.nome_produto AS produto, COALESCE(itens_pedido.descricao_variacao, \'\') AS variacao, '
                .'SUM(itens_pedido.quantidade) AS quantidade, SUM(itens_pedido.total_centavos) AS valor')
            ->groupBy('produto', 'variacao')->orderBy('produto')->orderBy('variacao')->get()
            ->map(fn ($l) => [$l->produto, $l->variacao ?: 'Único', (int) $l->quantidade, (int) $l->valor])->all();

        return Tabela::comTotal('Vendas por produto e variação',
            ['Produto' => Tabela::TEXTO, 'Variação' => Tabela::TEXTO, 'Quantidade' => Tabela::INTEIRO, 'Valor dos itens' => Tabela::DINHEIRO],
            $linhas, 'Valor dos itens antes de cupom e desconto manual; kit conta como um item.');
    }

    public function porFormaDePagamento(Periodo $periodo): Tabela
    {
        $linhas = $this->pagamentosRecebidos($periodo)->get()
            ->groupBy(fn (Pagamento $p) => $this->rotuloForma($p))
            ->map(fn ($grupo, $forma) => [
                $forma,
                $grupo->count(),
                (int) $grupo->sum('valor_bruto_centavos'),
                (int) $grupo->sum('juros_centavos'),
                (int) $grupo->sum('taxa_mp_centavos'),
                (int) $grupo->sum(fn (Pagamento $p) => $this->liquido($p)),
            ])
            ->sortKeys()->values()->all();

        return Tabela::comTotal('Recebido por forma de pagamento', [
            'Forma' => Tabela::TEXTO, 'Pagamentos' => Tabela::INTEIRO, 'Bruto' => Tabela::DINHEIRO,
            'Juros' => Tabela::DINHEIRO, 'Taxa MP' => Tabela::DINHEIRO, 'Líquido' => Tabela::DINHEIRO,
        ], $linhas, 'Pagamentos aprovados no período, inclusive os estornados depois.');
    }

    public function porCurso(Periodo $periodo): Tabela
    {
        $linhas = $this->pedidosPagos($periodo)
            ->selectRaw("COALESCE(NULLIF(cliente_curso, ''), 'Não informado') AS curso, COALESCE(NULLIF(cliente_periodo, ''), 'Não informado') AS periodo, "
                .'COUNT(*) AS pedidos, SUM(total_centavos) AS valor')
            ->groupBy('curso', 'periodo')->orderBy('curso')->orderBy('periodo')->get()
            ->map(fn ($l) => [$l->curso, $l->periodo, (int) $l->pedidos, (int) $l->valor])->all();

        return Tabela::comTotal('Vendas por curso e período',
            ['Curso' => Tabela::TEXTO, 'Período' => Tabela::TEXTO, 'Pedidos' => Tabela::INTEIRO, 'Valor' => Tabela::DINHEIRO], $linhas);
    }

    /** @return list<Tabela> */
    public function cuponsEDescontos(Periodo $periodo): array
    {
        $cupons = $this->pedidosPagos($periodo)->whereNotNull('cupom_id')->with('cupom')->get()
            ->groupBy(fn (Pedido $p) => $p->cupom?->codigo ?? '—')
            ->map(fn ($grupo, $codigo) => [(string) $codigo, $grupo->count(), (int) $grupo->sum('total_centavos'), (int) $grupo->sum('desconto_cupom_centavos')])
            ->sortKeys()->values()->all();

        $manuais = $this->pedidosPagos($periodo)->where('desconto_manual_centavos', '>', 0)->with('criadoPor')->orderBy('pago_em')->get()
            ->map(fn (Pedido $p) => [
                $p->codigo, $p->pago_em->format('d/m/Y'), $p->cliente_nome, (string) $p->justificativa_desconto,
                (string) $p->criadoPor?->nome, (int) $p->desconto_manual_centavos,
            ])->all();

        return [
            Tabela::comTotal('Cupons usados', ['Cupom' => Tabela::TEXTO, 'Pedidos' => Tabela::INTEIRO, 'Vendas' => Tabela::DINHEIRO, 'Desconto' => Tabela::DINHEIRO], $cupons),
            Tabela::comTotal('Descontos manuais (RN-59)', [
                'Pedido' => Tabela::TEXTO, 'Pago em' => Tabela::TEXTO, 'Cliente' => Tabela::TEXTO,
                'Justificativa' => Tabela::TEXTO, 'Registrado por' => Tabela::TEXTO, 'Desconto' => Tabela::DINHEIRO,
            ], $manuais),
        ];
    }

    /** @return list<Tabela> */
    public function financeiro(Periodo $periodo): array
    {
        $pagamentos = $this->pagamentosRecebidos($periodo)->with('cobranca.pedidos', 'cobranca.cliente')->orderBy('pago_em')->get();
        $colunasValor = ['Bruto' => Tabela::DINHEIRO, 'Juros' => Tabela::DINHEIRO, 'Taxa MP' => Tabela::DINHEIRO, 'Líquido' => Tabela::DINHEIRO];
        $valores = fn ($p) => [(int) $p->valor_bruto_centavos, (int) $p->juros_centavos, (int) $p->taxa_mp_centavos, $this->liquido($p)];

        $porDia = $pagamentos->groupBy(fn (Pagamento $p) => $p->pago_em->format('Y-m-d'))
            ->map(fn ($grupo, $dia) => [
                Carbon::parse($dia)->format('d/m/Y'), $grupo->count(),
                ...array_map(fn ($i) => (int) $grupo->sum(fn ($p) => $valores($p)[$i]), [0, 1, 2, 3]),
            ])->values()->all();

        $lista = $pagamentos->map(fn (Pagamento $p) => [
            $p->pago_em->format('d/m/Y H:i'),
            $p->cobranca->pedidos->pluck('codigo')->implode(', '),
            (string) $p->cobranca->cliente?->nome,
            $this->rotuloForma($p).($p->parcelas > 1 ? " {$p->parcelas}x" : ''),
            Pagamento::STATUS[$p->status] ?? $p->status,
            ...$valores($p),
        ])->all();

        return [
            Tabela::comTotal('Por dia', ['Dia' => Tabela::TEXTO, 'Pagamentos' => Tabela::INTEIRO, ...$colunasValor], $porDia),
            Tabela::comTotal('Por pagamento', [
                'Pago em' => Tabela::TEXTO, 'Pedidos' => Tabela::TEXTO, 'Cliente' => Tabela::TEXTO, 'Forma' => Tabela::TEXTO, 'Situação' => Tabela::TEXTO,
                ...$colunasValor,
            ], $lista, 'Taxas não devolvidas em estornos são custo da atlética (RN-37). Pagamento manual não tem taxa.'),
        ];
    }

    /** RF-REL-04: os em aberto (de qualquer data) e os criados no período. */
    public function reembolsos(Periodo $periodo): Tabela
    {
        $linhas = Reembolso::query()
            ->with('cobranca.pedidos', 'cobranca.cliente')
            ->whereHas('cobranca', fn ($q) => $q->when(! $periodo->incluirTeste, fn ($q) => $q->where('teste', false)))
            ->where(fn ($q) => $q->emAberto()->orWhereBetween('created_at', $periodo->intervalo()))
            ->orderBy('created_at')->get()
            ->map(fn (Reembolso $r) => [
                $r->created_at->format('d/m/Y'),
                (string) $r->cobranca->cliente?->nome,
                $r->cobranca->pedidos->pluck('codigo')->implode(', '),
                Reembolso::TIPOS[$r->tipo] ?? $r->tipo,
                $r->motivo,
                $r->rotuloStatus(),
                $r->concluido_em?->format('d/m/Y') ?? '',
                $r->valor_centavos,
            ])->all();

        return Tabela::comTotal('Reembolsos (em aberto e do período)', [
            'Criado em' => Tabela::TEXTO, 'Cliente' => Tabela::TEXTO, 'Pedidos' => Tabela::TEXTO, 'Tipo' => Tabela::TEXTO,
            'Motivo' => Tabela::TEXTO, 'Situação' => Tabela::TEXTO, 'Concluído em' => Tabela::TEXTO, 'Valor' => Tabela::DINHEIRO,
        ], $linhas);
    }

    /** Pedidos pagos no período (qualquer status atual: estornos são descontados à parte). */
    public function pedidosPagos(Periodo $periodo): Builder
    {
        return Pedido::query()
            ->whereBetween('pago_em', $periodo->intervalo())
            ->when(! $periodo->incluirTeste, fn ($q) => $q->where('teste', false));
    }

    /**
     * Estornos e devoluções concluídos no período: reembolsos concluídos e estornos que vieram só pelo
     * aviso do provedor (sem reembolso registrado), na data em que aconteceram.
     *
     * @return array{0: int, 1: int} quantidade, valor
     */
    public function estornos(Periodo $periodo): array
    {
        $teste = fn ($q) => $q->when(! $periodo->incluirTeste, fn ($q) => $q->where('teste', false));

        $reembolsos = Reembolso::query()->where('status', 'concluido')->whereBetween('concluido_em', $periodo->intervalo())
            ->whereHas('cobranca', $teste);
        $avisos = Pagamento::query()->where('status', 'estornado')->whereBetween('updated_at', $periodo->intervalo())
            ->whereDoesntHave('reembolsos')->whereHas('cobranca', $teste);

        return [
            (clone $reembolsos)->count() + (clone $avisos)->count(),
            (int) (clone $reembolsos)->sum('valor_centavos') + (int) (clone $avisos)->sum('valor_bruto_centavos'),
        ];
    }

    /** Valor bruto recebido no período (com juros). */
    public function recebido(Periodo $periodo): int
    {
        return (int) $this->pagamentosRecebidos($periodo)->sum('valor_bruto_centavos');
    }

    /** Pagamentos aprovados no período, mesmo que estornados ou contestados depois. */
    private function pagamentosRecebidos(Periodo $periodo): Builder
    {
        return Pagamento::query()
            ->whereIn('status', ['aprovado', 'estornado', 'contestado'])
            ->whereBetween('pago_em', $periodo->intervalo())
            ->whereHas('cobranca', fn ($q) => $q->when(! $periodo->incluirTeste, fn ($q) => $q->where('teste', false)));
    }

    private function cobrancas(bool $incluirTeste): Builder
    {
        return Cobranca::query()->when(! $incluirTeste, fn ($q) => $q->where('teste', false));
    }

    private function liquido(Pagamento $p): int
    {
        return (int) ($p->valor_liquido_centavos ?? ($p->valor_bruto_centavos - (int) $p->taxa_mp_centavos));
    }

    private function rotuloForma(Pagamento $p): string
    {
        return $p->rotuloMetodo().' ('.match ($p->origem) {
            'manual' => 'direto à atlética',
            'simulador' => 'simulador',
            default => 'Mercado Pago',
        }.')';
    }
}
