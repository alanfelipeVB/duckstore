<x-layouts.admin :titulo="'Produção · '.$campanha->nome">
    <div class="mb-4 flex flex-wrap items-center gap-2">
        <a href="{{ route('admin.campanhas.edit', $campanha) }}" class="text-sm font-semibold text-vinho-700 hover:underline">← {{ $campanha->nome }}</a>
        <span class="selo bg-zinc-200 text-zinc-800">{{ $campanha->rotuloStatus() }}</span>
        <a href="{{ route('admin.campanhas.producao.exportar', $campanha) }}" class="btn btn-secundario ml-auto">Baixar planilha (.xlsx)</a>
    </div>

    @unless ($liberada)
        <p class="mb-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
            Prévia: o pagamento vai até {{ $campanha->data_y->format('d/m/Y H:i') }}. A lista ainda pode crescer, e “Em produção” só libera depois da Data Y.
        </p>
    @endunless

    <div class="grid gap-4 lg:grid-cols-3">
        <section class="cartao p-5 text-sm">
            <h2 class="mb-1 font-semibold">Totais pagos</h2>
            <p class="mb-3 text-xs text-zinc-500">{{ $lista['pecas'] }} peça(s) de {{ $lista['pedidos'] }} pedido(s) pago(s). Kits contam pelas peças.</p>
            <table class="w-full text-left">
                <thead class="text-xs text-zinc-500"><tr><th class="py-1 font-medium">Produto</th><th class="py-1 font-medium">Variação</th><th class="py-1 text-right font-medium">Qtd.</th></tr></thead>
                <tbody class="divide-y divide-zinc-100">
                    @forelse ($lista['totais'] as $linha)
                        <tr><td class="py-1.5 pr-2">{{ $linha['produto'] }}</td><td class="py-1.5 pr-2">{{ $linha['variacao'] }}</td><td class="py-1.5 text-right font-semibold tabular-nums">{{ $linha['quantidade'] }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="py-3 text-zinc-500">Nenhuma peça paga ainda.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section class="cartao p-5 text-sm lg:col-span-2">
            <h2 class="mb-3 font-semibold">Personalizações ({{ count($lista['personalizacoes']) }})</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead class="text-xs text-zinc-500"><tr><th class="py-1 pr-2 font-medium">Pedido</th><th class="py-1 pr-2 font-medium">Cliente</th><th class="py-1 pr-2 font-medium">Peça</th><th class="py-1 font-medium">Personalização</th></tr></thead>
                    <tbody class="divide-y divide-zinc-100">
                        @forelse ($lista['personalizacoes'] as $linha)
                            <tr>
                                <td class="py-1.5 pr-4 whitespace-nowrap">{{ $linha['codigo'] }}</td>
                                <td class="py-1.5 pr-2">{{ $linha['cliente'] }}</td>
                                <td class="py-1.5 pr-2">{{ $linha['quantidade'] }}× {{ $linha['produto'] }} <span class="text-zinc-500">({{ $linha['variacao'] }})</span></td>
                                <td class="py-1.5">@foreach ($linha['campos'] as $rotulo => $valor)<span class="block">{{ $rotulo }}: <strong>{{ $valor }}</strong></span>@endforeach</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-3 text-zinc-500">Nenhuma peça personalizada.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- Status em lote (RF-CMP-07) --}}
    <form method="POST" action="{{ route('admin.campanhas.producao.status', $campanha) }}" class="cartao mt-4 p-5 text-sm"
          x-data="{ marcados: [] }">
        @csrf
        @method('PATCH')
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-semibold">Pedidos pagos ({{ $pedidos->count() }})</h2>
            @if ($liberada)
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn btn-secundario" @click="marcados = @js($pedidos->where('status', 'pago')->pluck('id')->values())">Selecionar os pagos</button>
                    <button type="button" class="btn btn-secundario" @click="marcados = @js($pedidos->where('status', 'em_producao')->pluck('id')->values())">Selecionar os em produção</button>
                </div>
            @endif
        </div>
        @error('pedidos') <p class="mb-3 rounded-lg bg-red-50 p-3 text-red-900" role="alert">{{ $message }}</p> @enderror

        <ul class="divide-y divide-zinc-100">
            @forelse ($pedidos as $pedido)
                <li class="flex flex-wrap items-center gap-3 py-2">
                    <input type="checkbox" name="pedidos[]" value="{{ $pedido->id }}" x-model.number="marcados" class="accent-vinho-700"
                           aria-label="Selecionar {{ $pedido->codigo }}" @disabled(! $liberada || ! in_array($pedido->status, ['pago', 'em_producao'], true))>
                    <a href="{{ route('admin.pedidos.show', $pedido) }}" class="font-semibold text-vinho-700 hover:underline">{{ $pedido->codigo }}</a>
                    <span>{{ $pedido->cliente_nome }}</span>
                    <span class="text-zinc-500">{{ $pedido->itensPrincipais->sum('quantidade') }} peça(s)</span>
                    <span class="selo ml-auto bg-zinc-200 text-zinc-800">{{ $pedido->rotuloStatus() }}</span>
                    @if ($pedido->precisa_atencao) <span class="selo bg-red-100 text-red-800">Atenção</span> @endif
                </li>
            @empty
                <li class="py-3 text-zinc-500">Nenhum pedido pago.</li>
            @endforelse
        </ul>

        @if ($liberada && $pedidos->whereIn('status', ['pago', 'em_producao'])->isNotEmpty())
            <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-zinc-100 pt-4">
                <span class="text-zinc-600"><span x-text="marcados.length"></span> selecionado(s):</span>
                <button name="acao" value="em_producao" class="btn btn-primario" :disabled="marcados.length === 0"
                        onclick="return confirm('Marcar como Em produção? Os clientes recebem e-mail.')">Marcar “Em produção”</button>
                <button name="acao" value="pronto_retirada" class="btn btn-primario" :disabled="marcados.length === 0"
                        onclick="return confirm('Marcar como Pronto para retirada? Os clientes recebem e-mail com local e horário.')">Marcar “Pronto para retirada”</button>
                <p class="w-full text-xs text-zinc-500">“Em produção” vale para os pagos; “Pronto para retirada”, para os em produção. Os outros selecionados são ignorados.</p>
            </div>
        @endif
    </form>
</x-layouts.admin>
