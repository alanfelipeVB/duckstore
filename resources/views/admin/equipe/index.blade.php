@php use App\Support\Imagens; @endphp

<x-layouts.admin titulo="Equipe">
    <p class="mb-4 text-sm text-zinc-600">Diretorias e integrantes que aparecem na página Equipe da loja, nesta ordem. Integrantes desativados ficam ocultos.</p>

    {{-- Nova diretoria --}}
    <form method="POST" action="{{ route('admin.equipe.diretorias.store') }}" class="cartao mb-6 flex flex-col gap-3 p-4 sm:flex-row sm:items-end">
        @csrf
        <div class="flex-1">
            <x-campo nome="nome" id="nova-diretoria" rotulo="Nova diretoria" bolsa="diretoria" required maxlength="80" placeholder="Ex.: Presidência, Esportes, Eventos" />
        </div>
        <button type="submit" class="btn btn-primario">Criar diretoria</button>
    </form>

    @if ($diretorias->isEmpty())
        <div class="cartao flex flex-col items-center gap-2 p-10 text-center">
            <x-loja.patao humor="perdido" class="size-24" />
            <p class="font-semibold">Nenhuma diretoria ainda</p>
            <p class="text-sm text-zinc-600">Crie a primeira diretoria acima para começar a cadastrar a equipe.</p>
        </div>
    @endif

    <div class="space-y-6">
        @foreach ($diretorias as $diretoria)
            <section class="cartao overflow-hidden" x-data="{ renomeando: false }">
                <header class="flex items-center gap-2 border-b border-zinc-200 bg-zinc-50 px-3 py-2">
                    <x-admin.mover :acao="route('admin.equipe.diretorias.mover', $diretoria)" :primeiro="$loop->first" :ultimo="$loop->last" :nome="$diretoria->nome" />

                    <h2 x-show="!renomeando" class="min-w-0 flex-1 truncate text-lg font-semibold">{{ $diretoria->nome }}</h2>
                    <form x-show="renomeando" x-cloak method="POST" action="{{ route('admin.equipe.diretorias.update', $diretoria) }}" class="flex flex-1 gap-2">
                        @csrf
                        @method('PUT')
                        <label for="renomear-{{ $diretoria->id }}" class="sr-only">Nome da diretoria</label>
                        <input id="renomear-{{ $diretoria->id }}" name="nome" value="{{ $diretoria->nome }}" required maxlength="80" class="campo">
                        <button type="submit" class="btn btn-primario">Salvar</button>
                    </form>

                    <div class="flex shrink-0 flex-wrap justify-end gap-2">
                        <button type="button" x-show="!renomeando" @click="renomeando = true" class="btn btn-secundario">Renomear</button>
                        <button type="button" x-show="renomeando" x-cloak @click="renomeando = false" class="btn btn-secundario">Cancelar</button>
                        <a href="{{ route('admin.equipe.integrantes.create', ['diretoria' => $diretoria->id]) }}" class="btn btn-secundario">+ Integrante</a>
                        @if ($diretoria->integrantes->isEmpty())
                            <form method="POST" action="{{ route('admin.equipe.diretorias.destroy', $diretoria) }}" onsubmit="return confirm('Excluir a diretoria {{ e($diretoria->nome) }}?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-perigo">Excluir</button>
                            </form>
                        @endif
                    </div>
                </header>

                @if ($diretoria->integrantes->isEmpty())
                    <p class="p-4 text-sm text-zinc-500">Nenhum integrante nesta diretoria.</p>
                @else
                    <ul class="divide-y divide-zinc-200">
                        @foreach ($diretoria->integrantes as $integrante)
                            <li class="flex items-center gap-3 p-3">
                                <x-admin.mover :acao="route('admin.equipe.integrantes.mover', $integrante)" :primeiro="$loop->first" :ultimo="$loop->last" :nome="$integrante->nome" />
                                @if ($integrante->foto)
                                    <img src="{{ Imagens::url($integrante->foto) }}" alt="" class="size-12 shrink-0 rounded-full object-cover">
                                @else
                                    <span class="grid size-12 shrink-0 place-items-center rounded-full bg-vinho-50"><x-loja.patao class="size-9" /></span>
                                @endif
                                <div class="min-w-0 flex-1">
                                    <p class="flex flex-wrap items-center gap-2 font-semibold">
                                        {{ $integrante->nome }}
                                        @unless ($integrante->ativo)
                                            <span class="selo bg-zinc-200 text-zinc-700">Oculto</span>
                                        @endunless
                                    </p>
                                    <p class="truncate text-sm text-zinc-600">{{ $integrante->cargo }}{{ $integrante->instagram ? ' · @'.$integrante->instagram : '' }}</p>
                                </div>
                                <a href="{{ route('admin.equipe.integrantes.edit', $integrante) }}" class="btn btn-secundario">Editar</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endforeach
    </div>
</x-layouts.admin>
