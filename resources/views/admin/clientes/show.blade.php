@php use App\Support\Dinheiro; @endphp

<x-layouts.admin :titulo="'Cliente: '.$cliente->nome">
    <div class="grid gap-4 lg:grid-cols-3">
        <section class="cartao space-y-1 p-5 text-sm">
            <h2 class="mb-2 font-semibold">Dados</h2>
            <p class="font-medium">{{ $cliente->nome }}</p>
            <p>{{ $cliente->email ?? 'Sem e-mail' }}</p>
            @if ($cliente->whatsapp) <p>WhatsApp: {{ $cliente->whatsapp }}{{ $cliente->whatsapp_autorizado ? ' (autorizou mensagens)' : '' }}</p> @endif
            @if ($cliente->curso || $cliente->periodo) <p class="text-zinc-600">{{ $cliente->curso }} · {{ $cliente->periodo }}</p> @endif
            <p class="pt-2 text-xs text-zinc-500">Cliente desde {{ $cliente->created_at->format('d/m/Y') }}</p>
            @if ($cliente->anonimizado_em)
                <p class="mt-2 rounded-lg bg-zinc-100 p-2 text-xs text-zinc-700">Anonimizado em {{ $cliente->anonimizado_em->format('d/m/Y H:i') }} (LGPD).</p>
            @endif
        </section>

        <section class="cartao p-5 text-sm lg:col-span-2">
            <h2 class="mb-3 font-semibold">Pedidos ({{ $pedidos->count() }})</h2>
            <ul class="divide-y divide-zinc-100">
                @forelse ($pedidos as $pedido)
                    <li class="flex flex-wrap justify-between gap-2 py-2">
                        <a href="{{ route('admin.pedidos.show', $pedido) }}" class="font-semibold text-vinho-700 hover:underline">{{ $pedido->codigo }}</a>
                        <span class="text-zinc-600">{{ $pedido->rotuloStatus() }} · {{ $pedido->created_at->format('d/m/Y') }}</span>
                        <span>{{ Dinheiro::formatar($pedido->total_centavos) }}</span>
                    </li>
                @empty
                    <li class="py-2 text-zinc-500">Nenhum pedido.</li>
                @endforelse
            </ul>
        </section>
    </div>

    @unless ($cliente->anonimizado_em)
        <section class="cartao mt-4 max-w-xl space-y-3 p-5 text-sm">
            <h2 class="font-semibold">Excluir dados pessoais (LGPD)</h2>
            <p class="text-zinc-600">A pedido do cliente: apaga nome, e-mail, WhatsApp, curso, período, personalizações e os dados do pagador.
                Pedidos e valores continuam para o financeiro, sem identificar a pessoa. Não dá para desfazer.</p>
            @error('anonimizar') <p class="text-red-700" role="alert">{{ $message }}</p> @enderror
            @if ($impedimentos !== [])
                <div class="rounded-lg bg-amber-50 p-3 text-amber-900">
                    <p class="font-semibold">Ainda não dá para anonimizar:</p>
                    <ul class="list-disc pl-5">
                        @foreach ($impedimentos as $impedimento) <li>{{ $impedimento }}</li> @endforeach
                    </ul>
                </div>
            @else
                <form method="POST" action="{{ route('admin.clientes.anonimizar', $cliente) }}" class="space-y-3"
                      onsubmit="return confirm('Anonimizar {{ $cliente->nome }}? Os dados pessoais serão apagados para sempre.')">
                    @csrf @method('PATCH')
                    <label class="flex items-center gap-2"><input type="checkbox" name="confirmacao" value="1" class="accent-vinho-700" required> O cliente pediu a exclusão dos dados.</label>
                    @error('confirmacao') <p class="text-red-700">{{ $message }}</p> @enderror
                    <button class="btn btn-perigo">Anonimizar cliente</button>
                </form>
            @endif
        </section>
    @endunless
</x-layouts.admin>
