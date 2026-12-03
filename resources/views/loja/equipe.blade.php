@php use App\Support\Imagens; @endphp

<x-layouts.vitrine titulo="Equipe" descricao="A diretoria da Atlética de Odontologia da Afya FIPMoc.">
    <div class="pegadas bg-vinho-700 text-white">
        <div class="mx-auto flex max-w-6xl items-center gap-6 px-4 py-10">
            <div class="flex-1">
                <h1 class="titulo text-5xl sm:text-6xl">Quem faz a atlética</h1>
                <p class="mt-2 max-w-xl text-white/85">A diretoria que organiza os jogos, as festas e cada peça desta loja.</p>
            </div>
            <x-loja.patao humor="festa" tom="branco" class="balanco hidden size-32 shrink-0 sm:block" />
        </div>
    </div>

    <div class="mx-auto max-w-6xl space-y-12 px-4 py-12">
        @forelse ($diretorias as $diretoria)
            <section>
                <h2 class="titulo text-4xl text-vinho-800">{{ $diretoria->nome }}</h2>
                <div class="mt-5 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                    @foreach ($diretoria->integrantes as $integrante)
                        <article class="flex flex-col items-center rounded-2xl border border-zinc-200 p-4 text-center">
                            @if ($integrante->foto)
                                <img src="{{ Imagens::url($integrante->foto) }}" alt="Foto de {{ $integrante->nome }}" loading="lazy"
                                     class="aspect-square w-full max-w-40 rounded-full object-cover">
                            @else
                                <div class="grid aspect-square w-full max-w-40 place-items-center rounded-full bg-vinho-50">
                                    <x-loja.patao class="w-2/3" />
                                </div>
                            @endif
                            <h3 class="mt-3 font-semibold">{{ $integrante->nome }}</h3>
                            <p class="text-sm font-medium text-vinho-700">{{ $integrante->cargo }}</p>
                            @if ($integrante->descricao)
                                <p class="mt-2 text-sm text-zinc-600">{{ $integrante->descricao }}</p>
                            @endif
                            @if ($integrante->instagram)
                                <a href="{{ $integrante->linkInstagram() }}" target="_blank" rel="noopener"
                                   class="mt-2 text-sm font-semibold text-vinho-700 hover:underline">{{ '@'.$integrante->instagram }}</a>
                            @endif
                        </article>
                    @endforeach
                </div>
            </section>
        @empty
            <div class="flex flex-col items-center gap-3 py-10 text-center">
                <x-loja.patao humor="perdido" class="size-32" />
                <p class="font-semibold">A equipe ainda está se apresentando.</p>
                <p class="text-sm text-zinc-600">Em breve você conhece quem faz a atlética por aqui.</p>
            </div>
        @endforelse
    </div>
</x-layouts.vitrine>
