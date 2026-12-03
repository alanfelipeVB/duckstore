@props(['produto', 'carregarJa' => false])

@php
    use App\Modulos\Catalogo\Vitrine;
    use App\Support\Dinheiro;
    use App\Support\Imagens;

    $vitrine = app(Vitrine::class);
    $situacao = $vitrine->situacao($produto);
    [$menor, $maior] = $vitrine->faixaDePreco($produto);
    $capa = $vitrine->capa($produto);
    $cores = collect($produto->opcoes_variacao['cores'] ?? [])
        ->whereIn('nome', $produto->variacoes->pluck('cor')->filter()->unique()->all());
    $esgotado = $situacao === Vitrine::ESGOTADO;
@endphp

<a href="{{ route('loja.produto', $produto->slug) }}"
   class="group flex flex-col overflow-hidden rounded-2xl border border-zinc-200 bg-white transition hover:-translate-y-0.5 hover:shadow-lg">
    <div class="relative aspect-square overflow-hidden bg-vinho-50">
        @if ($capa)
            <img src="{{ Imagens::url($capa->caminho_miniatura) }}" alt="{{ $produto->nome }}" width="500" height="500"
                 @unless ($carregarJa) loading="lazy" @endunless
                 class="size-full object-cover transition duration-300 group-hover:scale-105 {{ $esgotado ? 'opacity-50 grayscale' : '' }}">
        @else
            <div class="grid size-full place-items-center p-8">
                <x-loja.patao class="w-2/3 {{ $esgotado ? 'opacity-40 grayscale' : '' }}" />
            </div>
        @endif
        <div class="absolute top-3 left-3 flex flex-col items-start gap-1">
            @if ($situacao === Vitrine::ESGOTADO)
                <span class="selo bg-zinc-800 text-white">Esgotado</span>
            @elseif ($situacao === Vitrine::ULTIMAS)
                <span class="selo bg-(--apoio) text-(--apoio-texto)">Últimas unidades</span>
            @elseif ($situacao === Vitrine::EM_BREVE)
                <span class="selo bg-vinho-700 text-white">Encomenda · em breve</span>
            @elseif ($situacao === Vitrine::RESERVAR)
                <span class="selo bg-vinho-700 text-white">Encomenda · reserve já</span>
            @elseif ($situacao === Vitrine::ENCERRADA)
                <span class="selo bg-zinc-800 text-white">Reservas encerradas</span>
            @endif
            @if ($produto->eh_kit)
                <span class="selo bg-white text-vinho-800 shadow-sm">Kit</span>
            @endif
        </div>
    </div>
    <div class="flex flex-1 flex-col gap-1 p-4">
        @if ($produto->categoria?->ativo)
            <p class="text-xs font-semibold tracking-wide text-vinho-600 uppercase">{{ $produto->categoria->nome }}</p>
        @endif
        <h3 class="leading-snug font-semibold text-zinc-900">{{ $produto->nome }}</h3>
        @if ($produto->eh_kit)
            <p class="text-sm text-zinc-600">{{ $produto->itensKit->map(fn ($i) => ($i->quantidade > 1 ? $i->quantidade.'× ' : '').$i->componente->nome)->join(' + ') }}</p>
        @endif
        <div class="mt-auto flex flex-wrap items-center gap-x-2 gap-y-1 pt-2">
            @foreach ($cores as $cor)
                <span class="size-3.5 rounded-full border border-zinc-300" style="background: {{ $cor['hex'] }}" title="{{ $cor['nome'] }}"></span>
            @endforeach
            <span class="ml-auto text-right text-lg font-bold whitespace-nowrap text-vinho-800">
                @if ($menor !== $maior)<span class="text-xs font-medium text-zinc-500">a partir de</span>@endif
                {{ Dinheiro::formatar($menor) }}
            </span>
        </div>
    </div>
</a>
