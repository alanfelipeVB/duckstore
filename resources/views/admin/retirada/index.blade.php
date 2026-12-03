<x-layouts.admin titulo="Retirada">
    <form method="GET" action="{{ route('admin.retirada.index') }}" class="mb-4 flex gap-2">
        <label for="busca" class="sr-only">Nome, e-mail ou número do pedido</label>
        <input id="busca" name="busca" value="{{ $busca }}" class="campo flex-1 py-3 text-base" placeholder="Nome, e-mail ou número do pedido" autofocus autocomplete="off" inputmode="search">
        <button class="btn btn-primario px-5">Buscar</button>
    </form>

    <p class="mb-3 text-sm text-zinc-600">
        @if ($busca === '')
            Prontos para retirar: {{ $pedidos->count() }} pedido(s) (pronta entrega paga e encomendas prontas).
        @else
            {{ $pedidos->count() }} resultado(s) para “{{ $busca }}”. <a href="{{ route('admin.retirada.index') }}" class="font-semibold text-vinho-700 hover:underline">Limpar</a>
        @endif
    </p>

    <div class="space-y-3">
        @forelse ($pedidos as $pedido)
            @php
                $pronto = $pedido->status === ($pedido->tipo === 'encomenda' ? 'pronto_retirada' : 'pago');
            @endphp
            <article class="cartao p-4">
                <header class="mb-2 flex flex-wrap items-center gap-2">
                    <h2 class="text-lg font-bold">{{ $pedido->codigo }}</h2>
                    <span class="selo {{ $pronto ? 'bg-emerald-100 text-emerald-800' : 'bg-zinc-200 text-zinc-800' }}">{{ $pedido->status === 'pago' && $pedido->tipo === 'estoque' ? 'Pronto para retirada' : $pedido->rotuloStatus() }}</span>
                    @if ($pedido->campanha) <span class="selo bg-vinho-100 text-vinho-800">{{ $pedido->campanha->nome }}</span> @endif
                    <a href="{{ route('admin.pedidos.show', $pedido) }}" class="ml-auto text-sm font-semibold text-vinho-700 hover:underline">Detalhe</a>
                </header>
                <p class="font-medium">{{ $pedido->cliente_nome }}</p>
                <p class="mb-3 text-sm text-zinc-500">{{ $pedido->cliente_email }}{{ $pedido->cliente_curso ? ' · '.$pedido->cliente_curso.' '.$pedido->cliente_periodo : '' }}</p>

                @if ($pedido->precisa_atencao)
                    <p class="mb-3 rounded-lg bg-red-50 p-3 text-sm text-red-900">Pedido com alerta: veja o detalhe antes de entregar.</p>
                @endif

                <div class="rounded-lg bg-zinc-50 p-3">@include('loja.partials.itens-pedido', ['pedido' => $pedido])</div>

                @if ($pronto)
                    <form method="POST" action="{{ route('admin.pedidos.retirar', $pedido) }}" class="mt-3 space-y-2"
                          onsubmit="return confirm('Confirmar a entrega do pedido {{ $pedido->codigo }}?')">
                        @csrf
                        @method('PATCH')
                        @error('retirada_'.$pedido->id) <p class="text-sm text-red-700" role="alert">{{ $message }}</p> @enderror
                        <label for="retirado-{{ $pedido->id }}" class="rotulo">Retirado por (se não for o cliente)</label>
                        <input id="retirado-{{ $pedido->id }}" name="retirado_por_nome" maxlength="120" class="campo" placeholder="Opcional" autocomplete="off">
                        <button class="btn btn-primario w-full py-3 text-base">Confirmar retirada</button>
                    </form>
                @elseif ($pedido->status === 'retirado')
                    <p class="mt-3 text-sm text-zinc-600">Retirado em {{ $pedido->retirado_em?->format('d/m/Y H:i') }}{{ $pedido->entreguePor ? ', entregue por '.$pedido->entreguePor->nome : '' }}{{ $pedido->retirado_por_nome ? ' (levou: '.$pedido->retirado_por_nome.')' : '' }}.</p>
                @else
                    <p class="mt-3 text-sm text-amber-800">Ainda não está pronto para retirada.</p>
                @endif
            </article>
        @empty
            <div class="cartao p-6 text-center text-zinc-500">{{ $busca === '' ? 'Nada esperando retirada agora.' : 'Nenhum pedido pago encontrado.' }}</div>
        @endforelse
    </div>
</x-layouts.admin>
