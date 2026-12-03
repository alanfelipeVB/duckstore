<x-layouts.admin :titulo="'Histórico de estoque · '.$produto->nome">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('admin.estoque.index').'#produto-'.$produto->id }}" class="text-sm font-semibold text-vinho-700 hover:underline">← Voltar ao estoque</a>
        <form method="GET" class="flex gap-2">
            <label for="filtro-variacao" class="sr-only">Variação</label>
            <select id="filtro-variacao" name="variacao" class="campo w-auto" onchange="this.form.submit()">
                <option value="">Todas as variações</option>
                @foreach ($variacoes as $variacao)
                    <option value="{{ $variacao->id }}" @selected($variacaoId === $variacao->id)>{{ $variacao->descricao() }}</option>
                @endforeach
            </select>
            <noscript><button type="submit" class="btn btn-secundario">Filtrar</button></noscript>
        </form>
    </div>

    @if ($movimentacoes->isEmpty())
        <div class="cartao flex flex-col items-center gap-2 p-10 text-center">
            <x-loja.patao humor="perdido" class="size-24" />
            <p class="font-semibold">Nenhuma movimentação ainda</p>
        </div>
    @else
        <div class="cartao overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-zinc-50 text-left text-xs tracking-wide text-zinc-500 uppercase">
                    <tr>
                        <th class="px-4 py-2 font-semibold">Quando</th>
                        <th class="px-4 py-2 font-semibold">Variação</th>
                        <th class="px-4 py-2 font-semibold">Tipo</th>
                        <th class="px-4 py-2 text-right font-semibold">Qtd.</th>
                        <th class="px-4 py-2 text-right font-semibold">Ficou</th>
                        <th class="px-4 py-2 font-semibold">Quem</th>
                        <th class="px-4 py-2 font-semibold">Observação</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100">
                    @foreach ($movimentacoes as $mov)
                        <tr>
                            <td class="px-4 py-2 whitespace-nowrap tabular-nums">{{ $mov->created_at->format('d/m/Y H:i') }}</td>
                            <td class="px-4 py-2">{{ $mov->variacao->descricao() }}</td>
                            <td class="px-4 py-2">
                                {{ $mov->rotulo() }}
                                @if ($mov->pedido_id)<span class="text-zinc-500">· pedido #{{ $mov->pedido_id }}</span>@endif
                            </td>
                            <td class="px-4 py-2 text-right font-semibold tabular-nums {{ $mov->quantidade > 0 ? 'text-emerald-700' : 'text-red-700' }}">
                                {{ sprintf('%+d', $mov->quantidade) }}
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ $mov->estoque_apos }}</td>
                            <td class="px-4 py-2">{{ $mov->usuario?->nome ?? 'Sistema' }}</td>
                            <td class="px-4 py-2 text-zinc-600">{{ $mov->observacao }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $movimentacoes->links() }}</div>
    @endif
</x-layouts.admin>
