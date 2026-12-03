<x-layouts.admin titulo="Campanhas">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-zinc-600">Encomendas são vendidas em campanhas: reservas até a Data X, pagamento até a Data Y.</p>
        <a href="{{ route('admin.campanhas.create') }}" class="btn btn-primario">Nova campanha</a>
    </div>

    @if ($campanhas->isEmpty())
        <div class="cartao flex flex-col items-center gap-2 p-10 text-center">
            <x-loja.patao humor="triste" class="size-24" />
            <p class="font-semibold">Nenhuma campanha ainda</p>
            <p class="text-sm text-zinc-600">Crie uma campanha e ligue a ela os produtos de encomenda.</p>
        </div>
    @else
        <div class="cartao overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-zinc-200 text-xs text-zinc-500 uppercase">
                    <tr>
                        <th class="p-3">Campanha</th>
                        <th class="p-3">Reservas</th>
                        <th class="p-3">Data X</th>
                        <th class="p-3">Data Y</th>
                        <th class="p-3 text-right">Produtos</th>
                        <th class="p-3 text-right">Reservas</th>
                        <th class="p-3"><span class="sr-only">Ações</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200">
                    @foreach ($campanhas as $campanha)
                        @php
                            $cor = ['aberta' => 'bg-emerald-100 text-emerald-800', 'rascunho' => 'bg-zinc-200 text-zinc-700', 'cancelada' => 'bg-red-100 text-red-800'][$campanha->status] ?? 'bg-sky-100 text-sky-800';
                            $rotulo = $campanha->status === 'aberta'
                                ? ($campanha->reservasAbertas() ? 'Reservas abertas' : ($campanha->reservasAindaNaoAbriram() ? 'Publicada · abre em breve' : 'Reservas encerradas'))
                                : $campanha->rotuloStatus();
                        @endphp
                        <tr>
                            <td class="p-3">
                                <p class="font-semibold">{{ $campanha->nome }}</p>
                                <span class="selo {{ $cor }}">{{ $rotulo }}</span>
                            </td>
                            <td class="p-3 whitespace-nowrap">desde {{ $campanha->reservas_abrem_em->format('d/m/Y H:i') }}</td>
                            <td class="p-3 whitespace-nowrap">{{ $campanha->data_x->format('d/m/Y H:i') }}</td>
                            <td class="p-3 whitespace-nowrap">{{ $campanha->data_y->format('d/m/Y H:i') }}</td>
                            <td class="p-3 text-right">{{ $campanha->produtos_count }}</td>
                            <td class="p-3 text-right">{{ $campanha->pedidos_count }}</td>
                            <td class="p-3 text-right"><a href="{{ route('admin.campanhas.edit', $campanha) }}" class="btn btn-secundario">Abrir</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.admin>
