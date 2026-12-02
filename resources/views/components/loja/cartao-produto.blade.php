@props(['slug', 'produto'])

@php
    use App\Support\Prototipo\Vitrine;
    $disponivel = Vitrine::disponivel($produto);
@endphp

<a href="{{ route('prototipo.produto', $slug) }}"
   class="group flex flex-col overflow-hidden rounded-2xl border border-zinc-200 bg-white transition hover:-translate-y-0.5 hover:shadow-lg">
    <div class="relative aspect-square bg-vinho-50 p-6">
        <x-loja.peca :tipo="$produto['tipo']" :cor="$produto['cores'][0]"
                     class="size-full transition duration-300 group-hover:scale-105 {{ $disponivel ? '' : 'opacity-40 grayscale' }}" />
        <div class="absolute top-3 left-3 flex flex-col items-start gap-1">
            @if (! $disponivel)
                <span class="selo bg-zinc-800 text-white">Esgotado</span>
            @elseif (Vitrine::ultimasUnidades($produto))
                <span class="selo bg-(--apoio) text-(--apoio-texto)">Últimas unidades</span>
            @endif
            @if ($produto['modelo'] === 'encomenda')
                <span class="selo bg-vinho-700 text-white">Encomenda</span>
            @endif
        </div>
    </div>
    <div class="flex flex-1 flex-col gap-1 p-4">
        <p class="text-xs font-semibold tracking-wide text-vinho-600 uppercase">{{ $produto['categoria'] }}</p>
        <h3 class="font-semibold leading-snug text-zinc-900">{{ $produto['nome'] }}</h3>
        <div class="mt-auto flex flex-wrap items-center gap-x-2 gap-y-1 pt-2">
            @foreach ($produto['cores'] as $cor)
                <span class="size-3.5 rounded-full border border-zinc-300" style="background: {{ Vitrine::CORES[$cor]['hex'] }}"
                      title="{{ Vitrine::CORES[$cor]['nome'] }}"></span>
            @endforeach
            <span class="ml-auto text-lg font-bold whitespace-nowrap text-vinho-800">{{ Vitrine::preco($produto['preco']) }}</span>
        </div>
    </div>
</a>
