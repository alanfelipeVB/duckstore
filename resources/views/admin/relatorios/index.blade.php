@php
    use App\Modulos\Relatorios\Relatorios;
    use App\Modulos\Relatorios\Tabela;
    use App\Support\Dinheiro;
    $celula = function (Tabela $tabela, int $i, $valor) {
        $tipo = $tabela->tipos()[$i];
        if ($valor === null || $valor === '') {
            return '';
        }

        return match ($tipo) {
            Tabela::DINHEIRO => ((int) $valor < 0 ? '−' : '').Dinheiro::formatar(abs((int) $valor)),
            Tabela::INTEIRO => number_format((int) $valor, 0, ',', '.'),
            default => $valor,
        };
    };
    $filtros = $periodo->query() + ['aba' => $aba];
@endphp

<x-layouts.admin titulo="Relatórios">
    <form method="GET" class="cartao mb-4 flex flex-wrap items-end gap-3 p-4 text-sm">
        <input type="hidden" name="aba" value="{{ $aba }}">
        <label class="flex flex-col gap-1">De
            <input type="date" name="de" value="{{ $periodo->inicio->toDateString() }}" class="campo">
        </label>
        <label class="flex flex-col gap-1">Até
            <input type="date" name="ate" value="{{ $periodo->fim->toDateString() }}" class="campo">
        </label>
        <label class="flex items-center gap-2 pb-2">
            <input type="checkbox" name="teste" value="1" @checked($periodo->incluirTeste)> Incluir pedidos de teste
        </label>
        <button class="btn btn-primario">Aplicar</button>
        <span class="ml-auto flex gap-2">
            <a href="{{ route('admin.relatorios.exportar', ['formato' => 'xlsx'] + $filtros) }}" class="btn btn-secundario">Exportar Excel</a>
            <a href="{{ route('admin.relatorios.exportar', ['formato' => 'csv'] + $filtros) }}" class="btn btn-secundario">Exportar CSV</a>
        </span>
    </form>

    <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="Relatórios">
        @foreach (Relatorios::ABAS as $chave => $rotulo)
            <a href="{{ route('admin.relatorios.index', ['aba' => $chave] + $periodo->query()) }}"
               @if ($aba === $chave) aria-current="page" @endif
               class="selo {{ $aba === $chave ? 'bg-vinho-700 text-white' : 'bg-zinc-200 text-zinc-800' }}">{{ $rotulo }}</a>
        @endforeach
    </nav>

    <p class="mb-3 text-sm text-zinc-600">
        Período: {{ $periodo->descricao() }}. Venda = pedido pago (online ou direto à atlética), na data do pagamento.
    </p>

    <div class="space-y-4">
        @foreach ($tabelas as $tabela)
            @php
                $barras = $tabela->titulo === 'Vendas por dia' && count($tabela->linhas) > 0;
                $maior = $barras ? max(1, max(array_column($tabela->linhas, 2))) : 1;
            @endphp
            <section class="cartao overflow-x-auto p-4">
                <h2 class="mb-2 font-bold">{{ $tabela->titulo }}</h2>
                @if (empty($tabela->linhas))
                    <p class="text-sm text-zinc-600">Nada no período.</p>
                @else
                    <table class="w-full text-sm">
                        <thead class="text-left text-zinc-500">
                            <tr>
                                @foreach ($tabela->colunas as $rotulo => $tipo)
                                    <th class="py-1 pr-3 {{ $tipo === Tabela::TEXTO ? '' : 'text-right' }}">{{ $rotulo }}</th>
                                @endforeach
                                @if ($barras) <th class="w-1/3"><span class="sr-only">Gráfico</span></th> @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tabela->linhas as $linha)
                                <tr class="border-t border-zinc-100">
                                    @foreach (array_values($linha) as $i => $valor)
                                        <td class="py-1 pr-3 {{ $tabela->tipos()[$i] === Tabela::TEXTO ? '' : 'text-right tabular-nums' }}">{{ $celula($tabela, $i, $valor) }}</td>
                                    @endforeach
                                    @if ($barras)
                                        <td aria-hidden="true"><div class="h-3 rounded bg-vinho-600" style="width: {{ max(1, round($linha[2] / $maior * 100)) }}%"></div></td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                        @if ($tabela->total !== null)
                            <tfoot>
                                <tr class="border-t-2 border-zinc-300 font-bold">
                                    @foreach (array_values($tabela->total) as $i => $valor)
                                        <td class="py-1 pr-3 {{ $tabela->tipos()[$i] === Tabela::TEXTO ? '' : 'text-right tabular-nums' }}">{{ $celula($tabela, $i, $valor) }}</td>
                                    @endforeach
                                    @if ($barras) <td></td> @endif
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                @endif
                @if ($tabela->nota) <p class="mt-2 text-xs text-zinc-500">{{ $tabela->nota }}</p> @endif
            </section>
        @endforeach
    </div>
</x-layouts.admin>
