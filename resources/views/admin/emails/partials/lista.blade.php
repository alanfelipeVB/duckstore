{{-- Registro de envios (RNF-16): $envios = coleção de App\Models\Email --}}
<ul class="divide-y divide-zinc-100 text-sm">
    @forelse ($envios as $envio)
        <li class="flex flex-wrap items-center justify-between gap-2 py-2">
            <span>
                <span class="font-medium">{{ $envio->rotuloTipo() }}</span>
                <span class="text-zinc-500">· {{ $envio->destinatario }} · {{ $envio->created_at->format('d/m H:i') }}</span>
                @if ($mostrarPedido ?? false)
                    @if ($envio->pedido) · <a href="{{ route('admin.pedidos.show', $envio->pedido) }}" class="text-vinho-700 hover:underline">{{ $envio->pedido->codigo }}</a>
                    @elseif ($envio->campanha) · <span class="text-zinc-500">{{ $envio->campanha->nome }}</span>
                    @endif
                @endif
                @if ($envio->usuario_id) <span class="text-xs text-zinc-500">(reenviado)</span> @endif
                @if ($envio->status === 'falhou' && $envio->erro) <span class="block text-xs text-red-700">{{ str($envio->erro)->limit(160) }}</span> @endif
            </span>
            <span class="flex items-center gap-2">
                <span @class(['selo', 'bg-emerald-100 text-emerald-800' => $envio->status === 'enviado', 'bg-red-100 text-red-800' => $envio->status === 'falhou', 'bg-zinc-200 text-zinc-800' => $envio->status === 'pendente'])>{{ $envio->rotuloStatus() }}</span>
                @if ($envio->status !== 'pendente')
                    <form method="POST" action="{{ route('admin.emails.reenviar', $envio) }}">
                        @csrf
                        <button class="btn btn-secundario py-1">Reenviar</button>
                    </form>
                @endif
            </span>
        </li>
    @empty
        <li class="py-2 text-zinc-500">Nenhum e-mail ainda.</li>
    @endforelse
</ul>
