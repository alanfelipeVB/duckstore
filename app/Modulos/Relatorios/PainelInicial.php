<?php

namespace App\Modulos\Relatorios;

use App\Models\Campanha;
use App\Models\HistoricoStatus;
use App\Models\Pedido;
use App\Models\Reembolso;
use App\Modulos\Estoque\Estoque;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Painel inicial (RF-DSH-01..03): vendas do dia e do mês, recebido, a receber, campanhas e alertas.
 */
class PainelInicial
{
    /** Pronto para retirada há mais que isso vira alerta. */
    public const DIAS_PARADO = 7;

    public function __construct(
        private readonly Relatorios $relatorios,
        private readonly Estoque $estoque,
    ) {}

    public function dados(bool $incluirTeste = false): array
    {
        $mes = Periodo::mesAtual($incluirTeste);
        $hoje = new Periodo(now()->startOfDay(), now()->endOfDay(), $incluirTeste);
        $vendas = fn (Periodo $p) => ['quantidade' => $this->relatorios->pedidosPagos($p)->count(), 'valor' => (int) $this->relatorios->pedidosPagos($p)->sum('total_centavos')];
        $soma = fn ($consulta) => ['quantidade' => (clone $consulta)->count(), 'valor' => (int) (clone $consulta)->sum('valor_centavos')];

        return [
            'hoje' => $vendas($hoje),
            'mes' => $vendas($mes),
            'recebido_mes' => $this->relatorios->recebido($mes),
            'a_receber' => $soma($this->relatorios->aReceberAgora($incluirTeste)),
            'reservado' => $soma($this->relatorios->reservado($incluirTeste)),
            'ultimos_dias' => $this->ultimosDias($incluirTeste),
            'campanhas' => $this->campanhas($incluirTeste),
            'alertas' => [
                'estoque' => $this->estoque->consultaEmAlerta()->count(),
                'atencao' => Pedido::query()->where('precisa_atencao', true)->count(),
                'reembolsos' => Reembolso::query()->emAberto()->count(),
                'parados' => $this->parados($incluirTeste),
            ],
        ];
    }

    /** Vendas dos últimos 14 dias (inclui dias sem venda, para as barras). */
    private function ultimosDias(bool $incluirTeste): array
    {
        $periodo = new Periodo(now()->subDays(13)->startOfDay(), now()->endOfDay(), $incluirTeste);
        $valores = $this->relatorios->pedidosPagos($periodo)
            ->selectRaw('DATE(pago_em) AS dia, SUM(total_centavos) AS valor')->groupBy('dia')
            ->pluck('valor', 'dia')->map(fn ($v) => (int) $v);

        return collect(range(13, 0))->map(function (int $atras) use ($valores) {
            $dia = now()->subDays($atras);

            return ['dia' => $dia->format('d/m'), 'valor' => $valores[$dia->toDateString()] ?? 0];
        })->all();
    }

    /** Campanhas publicadas e em cobrança: reservas valendo, pagas e não pagas. */
    private function campanhas(bool $incluirTeste): Collection
    {
        $pedidos = fn ($q) => $q->when(! $incluirTeste, fn ($q) => $q->where('teste', false));

        return Campanha::query()->whereIn('status', ['aberta', 'em_cobranca', 'encerrada'])->orderBy('data_x')
            ->withCount([
                'pedidos as reservas' => fn ($q) => $pedidos($q)->whereIn('status', Pedido::RESERVAS_VALENDO),
                'pedidos as pagas' => fn ($q) => $pedidos($q)->whereIn('status', Pedido::PAGOS),
                'pedidos as nao_pagas' => fn ($q) => $pedidos($q)->where('status', 'nao_pago'),
            ])->get();
    }

    /**
     * Prontos para retirada há mais de DIAS_PARADO dias: pronta entrega paga (desde o pagamento) e
     * encomenda pronta (desde que ficou pronta), os mais antigos primeiro.
     *
     * @return Collection<int, array{pedido: Pedido, desde: Carbon, dias: int}>
     */
    private function parados(bool $incluirTeste): Collection
    {
        $limite = now()->subDays(self::DIAS_PARADO);
        $base = Pedido::query()->when(! $incluirTeste, fn ($q) => $q->where('teste', false));

        $estoque = (clone $base)->where('tipo', 'estoque')->where('status', 'pago')->where('pago_em', '<', $limite)->get()
            ->map(fn (Pedido $p) => ['pedido' => $p, 'desde' => $p->pago_em]);

        $encomendas = (clone $base)->where('tipo', 'encomenda')->where('status', 'pronto_retirada')->get();
        $prontoDesde = HistoricoStatus::query()->whereIn('pedido_id', $encomendas->pluck('id'))->where('para', 'pronto_retirada')
            ->groupBy('pedido_id')->selectRaw('pedido_id, MAX(created_at) AS desde')->pluck('desde', 'pedido_id');
        $encomendas = $encomendas
            ->map(fn (Pedido $p) => ['pedido' => $p, 'desde' => Carbon::parse($prontoDesde[$p->id] ?? $p->updated_at)])
            ->filter(fn ($l) => $l['desde']->lt($limite));

        return $estoque->concat($encomendas)
            ->map(fn ($l) => $l + ['dias' => (int) $l['desde']->diffInDays(now())])
            ->sortBy(fn ($l) => $l['desde'])->values();
    }
}
