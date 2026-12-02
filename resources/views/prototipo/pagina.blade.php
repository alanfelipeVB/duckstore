<x-layouts.vitrine :titulo="$pagina->titulo" prototipo>
    <div class="pegadas bg-vinho-700 text-white">
        <div class="mx-auto max-w-3xl px-4 py-10">
            <h1 class="titulo text-5xl sm:text-6xl">{{ $pagina->titulo }}</h1>
            <p class="mt-2 text-sm text-white/70">Atualizada em {{ $pagina->updated_at->format('d/m/Y') }}</p>
        </div>
    </div>
    <article class="conteudo mx-auto max-w-3xl px-4 py-10">
        {!! $pagina->html() !!}
    </article>
</x-layouts.vitrine>
