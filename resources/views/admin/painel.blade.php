@php
    use App\Models\Campanha;
    use App\Modulos\Relatorios\PainelInicial;
    use App\Support\Dinheiro;
    $maior = max(1, max(array_column($dados['ultimos_dias'], 'valor')));
    $alertas = $dados['alertas'];
@endphp

<x-layouts.admin titulo="Início">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <p class="text-lg font-semibold">Olá, {{ auth()->user()->nome }}!</p>
        <form method="GET" class="text-sm">
            <label class="flex items-center gap-2">
                <input type="checkbox" name="teste" value="1" @checked($incluirTeste) onchange="this.form.submit()">
                Incluir pedidos de teste
            </label>
        </form>
    </div>

    <section aria-label="Indicadores" class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
        <div class="cartao p-4">
            <p class="text-xs uppercase text-zinc-500">Vendas hoje</p>
            <p class="whitespace-nowrap text-xl font-bold">{{ Dinheiro::formatar($dados['hoje']['valor']) }}</p>
            <p class="text-sm text-zinc-600">{{ $dados['hoje']['quantidade'] }} pedido(s) pago(s)</p>
        </div>
        <div class="cartao p-4">
            <p class="text-xs uppercase text-zinc-500">Vendas no mês</p>
            <p class="whitespace-nowrap text-xl font-bold">{{ Dinheiro::formatar($dados['mes']['valor']) }}</p>
            <p class="text-sm text-zinc-600">{{ $dados['mes']['quantidade'] }} pedido(s) pago(s)</p>
        </div>
        <div class="cartao p-4">
            <p class="text-xs uppercase text-zinc-500">Recebido no mês</p>
            <p class="whitespace-nowrap text-xl font-bold">{{ Dinheiro::formatar($dados['recebido_mes']) }}</p>
            <p class="text-sm text-zinc-600">bruto, com juros</p>
        </div>
        <div class="cartao p-4">
            <p class="text-xs uppercase text-zinc-500">A receber agora</p>
            <p class="whitespace-nowrap text-xl font-bold">{{ Dinheiro::formatar($dados['a_receber']['valor']) }}</p>
            <p class="text-sm text-zinc-600">{{ $dados['a_receber']['quantidade'] }} cobrança(s) em aberto</p>
        </div>
        <div class="cartao p-4">
            <p class="text-xs uppercase text-zinc-500">Reservado</p>
            <p class="whitespace-nowrap text-xl font-bold">{{ Dinheiro::formatar($dados['reservado']['valor']) }}</p>
            <p class="text-sm text-zinc-600">{{ $dados['reservado']['quantidade'] }} reserva(s) antes da Data X</p>
        </div>
    </section>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <section class="cartao p-4" aria-labelledby="alertas">
            <h2 id="alertas" class="mb-3 font-bold">Alertas</h2>
            <ul class="space-y-2 text-sm">
                <li class="flex justify-between gap-2">
                    <a href="{{ route('admin.estoque.index') }}" class="hover:underline">Estoque baixo</a>
                    <span class="selo {{ $alertas['estoque'] ? 'bg-amber-100 text-amber-900' : 'bg-zinc-100 text-zinc-600' }}">{{ $alertas['estoque'] }}</span>
                </li>
                <li class="flex justify-between gap-2">
                    <a href="{{ route('admin.pedidos.index', ['atencao' => 1]) }}" class="hover:underline">Pedidos que precisam de atenção (estornos e contestações)</a>
                    <span class="selo {{ $alertas['atencao'] ? 'bg-red-100 text-red-800' : 'bg-zinc-100 text-zinc-600' }}">{{ $alertas['atencao'] }}</span>
                </li>
                <li class="flex justify-between gap-2">
                    <a href="{{ route('admin.reembolsos.index') }}" class="hover:underline">Reembolsos em aberto</a>
                    <span class="selo {{ $alertas['reembolsos'] ? 'bg-amber-100 text-amber-900' : 'bg-zinc-100 text-zinc-600' }}">{{ $alertas['reembolsos'] }}</span>
                </li>
                <li>
                    <div class="flex justify-between gap-2">
                        <a href="{{ route('admin.retirada.index') }}" class="hover:underline">Prontos e não retirados há mais de {{ PainelInicial::DIAS_PARADO }} dias</a>
                        <span class="selo {{ $alertas['parados']->isNotEmpty() ? 'bg-amber-100 text-amber-900' : 'bg-zinc-100 text-zinc-600' }}">{{ $alertas['parados']->count() }}</span>
                    </div>
                    @if ($alertas['parados']->isNotEmpty())
                        <ul class="mt-1 space-y-1 pl-3 text-zinc-600">
                            @foreach ($alertas['parados']->take(10) as $parado)
                                <li>
                                    <a href="{{ route('admin.pedidos.show', $parado['pedido']) }}" class="font-semibold text-vinho-700 hover:underline">{{ $parado['pedido']->codigo }}</a>
                                    {{ $parado['pedido']->cliente_nome }} · há {{ $parado['dias'] }} dias
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            </ul>
        </section>

        <section class="cartao p-4" aria-labelledby="ultimos-dias">
            <h2 id="ultimos-dias" class="mb-3 font-bold">Vendas nos últimos 14 dias</h2>
            <div class="flex h-36 items-end gap-1" role="img" aria-label="Barras com o valor vendido por dia">
                @foreach ($dados['ultimos_dias'] as $dia)
                    <div class="flex flex-1 flex-col items-center justify-end gap-1 h-full" title="{{ $dia['dia'] }}: {{ Dinheiro::formatar($dia['valor']) }}">
                        <div class="w-full rounded-t bg-vinho-600" style="height: {{ $dia['valor'] ? max(2, round($dia['valor'] / $maior * 100)) : 0 }}%"></div>
                        <span class="text-[10px] text-zinc-500">{{ $loop->even || $loop->last ? $dia['dia'] : '' }}</span>
                    </div>
                @endforeach
            </div>
            <a href="{{ route('admin.relatorios.index') }}" class="mt-3 inline-block text-sm font-semibold text-vinho-700 hover:underline">Ver relatórios</a>
        </section>
    </div>

    <section class="cartao mt-4 overflow-x-auto p-4" aria-labelledby="campanhas">
        <h2 id="campanhas" class="mb-3 font-bold">Campanhas em andamento</h2>
        @if ($dados['campanhas']->isEmpty())
            <p class="text-sm text-zinc-600">Nenhuma campanha aberta, em cobrança ou encerrada.</p>
        @else
            <table class="w-full text-sm">
                <thead class="text-left text-zinc-500">
                    <tr><th class="py-1">Campanha</th><th>Situação</th><th>Data X</th><th>Data Y</th><th class="text-right">Reservas</th><th class="text-right">Pagas</th><th class="text-right">Não pagas</th></tr>
                </thead>
                <tbody>
                    @foreach ($dados['campanhas'] as $campanha)
                        <tr class="border-t border-zinc-100">
                            <td class="py-1"><a href="{{ route('admin.campanhas.edit', $campanha) }}" class="font-semibold text-vinho-700 hover:underline">{{ $campanha->nome }}</a></td>
                            <td>{{ Campanha::STATUS[$campanha->status] ?? $campanha->status }}</td>
                            <td>{{ $campanha->data_x?->format('d/m H:i') }}</td>
                            <td>{{ $campanha->data_y?->format('d/m H:i') }}</td>
                            <td class="text-right">{{ $campanha->reservas }}</td>
                            <td class="text-right">{{ $campanha->pagas }}</td>
                            <td class="text-right">{{ $campanha->nao_pagas }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</x-layouts.admin>
