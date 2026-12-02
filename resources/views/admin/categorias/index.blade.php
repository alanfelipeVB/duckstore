<x-layouts.admin titulo="Categorias">
    <p class="mb-4 text-sm text-zinc-600">Usadas para filtrar o catálogo da loja (ex.: Camisetas, Moletons). A ordem abaixo é a ordem do menu de categorias.</p>

    <form method="POST" action="{{ route('admin.categorias.store') }}" class="cartao mb-6 flex flex-col gap-3 p-4 sm:flex-row sm:items-end">
        @csrf
        <div class="flex-1">
            <x-campo nome="nome" id="nova-categoria" rotulo="Nova categoria" bolsa="categoria" required maxlength="80" placeholder="Ex.: Camisetas" />
        </div>
        <button type="submit" class="btn btn-primario">Criar categoria</button>
    </form>

    @if ($categorias->isEmpty())
        <div class="cartao flex flex-col items-center gap-2 p-10 text-center">
            <x-loja.patao humor="perdido" class="size-24" />
            <p class="font-semibold">Nenhuma categoria ainda</p>
        </div>
    @else
        <ul class="cartao divide-y divide-zinc-200">
            @foreach ($categorias as $categoria)
                <li class="flex items-center gap-3 p-3" x-data="{ renomeando: false }">
                    <x-admin.mover :acao="route('admin.categorias.mover', $categoria)" :primeiro="$loop->first" :ultimo="$loop->last" :nome="$categoria->nome" />

                    <div x-show="!renomeando" class="min-w-0 flex-1">
                        <p class="flex flex-wrap items-center gap-2 font-semibold">
                            {{ $categoria->nome }}
                            @unless ($categoria->ativo)
                                <span class="selo bg-zinc-200 text-zinc-700">Oculta</span>
                            @endunless
                        </p>
                        <p class="text-sm text-zinc-600">{{ $categoria->produtos_count }} {{ $categoria->produtos_count === 1 ? 'produto' : 'produtos' }}</p>
                    </div>
                    <form x-show="renomeando" x-cloak method="POST" action="{{ route('admin.categorias.update', $categoria) }}" class="flex flex-1 gap-2">
                        @csrf
                        @method('PUT')
                        <label for="renomear-{{ $categoria->id }}" class="sr-only">Nome da categoria</label>
                        <input id="renomear-{{ $categoria->id }}" name="nome" value="{{ $categoria->nome }}" required maxlength="80" class="campo">
                        <button type="submit" class="btn btn-primario">Salvar</button>
                        <button type="button" @click="renomeando = false" class="btn btn-secundario">Cancelar</button>
                    </form>

                    <div x-show="!renomeando" class="flex shrink-0 flex-wrap justify-end gap-2">
                        <button type="button" @click="renomeando = true" class="btn btn-secundario">Renomear</button>
                        <form method="POST" action="{{ route('admin.categorias.ativo', $categoria) }}">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="btn btn-secundario">{{ $categoria->ativo ? 'Ocultar' : 'Mostrar' }}</button>
                        </form>
                        @if ($categoria->produtos_count === 0)
                            <form method="POST" action="{{ route('admin.categorias.destroy', $categoria) }}" onsubmit="return confirm('Excluir a categoria {{ e($categoria->nome) }}?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-perigo">Excluir</button>
                            </form>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.admin>
