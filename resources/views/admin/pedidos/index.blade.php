@php
    use App\Models\Pedido;
    use App\Support\Dinheiro;
    $cores = ['aguardando_pagamento' => 'bg-amber-100 text-amber-800', 'pago' => 'bg-emerald-100 text-emerald-800', 'retirado' => 'bg-sky-100 text-sky-800', 'estornado' => 'bg-red-100 text-red-800'];
@endphp

<x-layouts.admin titulo="Pedidos">
    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
        <div class="min-w-48 flex-1">
            <label for="busca" class="rotulo">Buscar</label>
            <input id="busca" name="busca" value="{{ $filtros['busca'] ?? '' }}" class="campo" placeholder="Número, nome ou e-mail">
        </div>
        <div>
            <label for="status" class="rotulo">Status</label>
            <select id="status" name="status" class="campo">
                <option value="">Todos</option>
                @foreach (Pedido::STATUS as $chave => $rotulo)
                    <option value="{{ $chave }}" @selected(($filtros['status'] ?? '') === $chave)>{{ $rotulo }}</option>
                @endforeach
            </select>
        </div>
        <label class="flex items-center gap-2 pb-2 text-sm">
            <input type="checkbox" name="atencao" value="1" class="accent-vinho-700" @checked(request()->boolean('atencao'))> Precisa de atenção
        </label>
        <button type="submit" class="btn btn-secundario">Filtrar</button>
        <a href="{{ route('admin.vendas.create') }}" class="btn btn-primario ml-auto">Venda manual</a>
    </form>

    @if ($pedidos->isEmpty())
        <div class="cartao flex flex-col items-center gap-2 p-10 text-center">
            <x-loja.patao humor="perdido" class="size-24" />
            <p class="font-semibold">Nenhum pedido encontrado</p>
            <p class="text-sm text-zinc-600">Os pedidos feitos na loja aparecem aqui.</p>
        </div>
    @else
        <div class="cartao overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-zinc-200 text-xs text-zinc-500 uppercase">
                    <tr><th class="p-3">Pedido</th><th class="p-3">Cliente</th><th class="p-3">Status</th><th class="p-3 text-right">Total</th><th class="p-3">Data</th></tr>
                </thead>
                <tbody class="divide-y divide-zinc-200">
                    @foreach ($pedidos as $pedido)
                        <tr class="hover:bg-zinc-50">
                            <td class="p-3 font-mono font-semibold">
                                <a href="{{ route('admin.pedidos.show', $pedido) }}" class="text-vinho-700 hover:underline">{{ $pedido->codigo }}</a>
                                @if ($pedido->teste) <span class="selo bg-amber-100 font-sans text-amber-900">teste</span> @endif
                                @if ($pedido->precisa_atencao) <span class="selo bg-red-100 font-sans text-red-800">atenção</span> @endif
                            </td>
                            <td class="p-3">{{ $pedido->cliente_nome }}<span class="block text-xs text-zinc-500">{{ $pedido->cliente_email }}</span></td>
                            <td class="p-3"><span class="selo {{ $cores[$pedido->status] ?? 'bg-zinc-200 text-zinc-700' }}">{{ $pedido->rotuloStatus() }}</span></td>
                            <td class="p-3 text-right whitespace-nowrap">{{ Dinheiro::formatar($pedido->total_centavos) }}</td>
                            <td class="p-3 whitespace-nowrap text-zinc-600">{{ $pedido->created_at->format('d/m/Y H:i') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $pedidos->links() }}</div>
    @endif
</x-layouts.admin>
