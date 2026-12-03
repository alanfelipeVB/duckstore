<x-layouts.vitrine titulo="Página não encontrada">
    <div class="mx-auto flex max-w-xl flex-col items-center px-4 py-16 text-center">
        <x-loja.patao humor="perdido" class="size-40" />
        <h1 class="titulo mt-4 text-5xl text-vinho-800">Página não encontrada</h1>
        <p class="mt-2 text-zinc-600">Esse caminho o Patão não conhece. Talvez o link tenha mudado ou a peça saiu da loja.</p>
        <div class="mt-6 flex flex-wrap justify-center gap-2">
            <a href="{{ route('loja.inicio') }}" class="btn btn-primario px-6 py-3 text-base">Ir para o início</a>
            <a href="{{ route('loja.pronta-entrega') }}" class="btn btn-secundario px-6 py-3 text-base">Ver peças</a>
        </div>
    </div>
</x-layouts.vitrine>
