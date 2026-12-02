@php use App\Support\Imagens; @endphp

<x-layouts.admin titulo="Produtos">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <form method="GET" class="flex flex-1 flex-wrap gap-2">
            <label for="busca" class="sr-only">Buscar</label>
            <input id="busca" name="busca" value="{{ $filtros['busca'] ?? '' }}" placeholder="Buscar por nome" class="campo w-full sm:w-56">
            <label for="filtro-tipo" class="sr-only">Tipo</label>
            <select id="filtro-tipo" name="tipo" class="campo w-auto" onchange="this.form.submit()">
                <option value="">Todos os tipos</option>
                @foreach (App\Models\Produto::TIPOS as $valor => $rotulo)
                    <option value="{{ $valor }}" @selected(($filtros['tipo'] ?? '') === $valor)>{{ $rotulo }}</option>
                @endforeach
            </select>
            <label for="filtro-categoria" class="sr-only">Categoria</label>
            <select id="filtro-categoria" name="categoria" class="campo w-auto" onchange="this.form.submit()">
                <option value="">Todas as categorias</option>
                @foreach ($categorias as $id => $nome)
                    <option value="{{ $id }}" @selected((int) ($filtros['categoria'] ?? 0) === $id)>{{ $nome }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-secundario">Filtrar</button>
            @if ($filtrando)
                <a href="{{ route('admin.produtos.index') }}" class="btn btn-secundario">Limpar</a>
            @endif
        </form>
        <div class="flex gap-2">
            <a href="{{ route('admin.produtos.create') }}" class="btn btn-primario">Novo produto</a>
            <a href="{{ route('admin.produtos.create', ['kit' => 1]) }}" class="btn btn-secundario">Novo kit</a>
        </div>
    </div>

    @if ($produtos->isEmpty())
        <div class="cartao flex flex-col items-center gap-2 p-10 text-center">
            <x-loja.patao humor="triste" class="size-24" />
            <p class="font-semibold">{{ $filtrando ? 'Nenhum produto encontrado' : 'Nenhum produto ainda' }}</p>
        </div>
    @else
        @if ($filtrando)
            <p class="mb-2 text-xs text-zinc-500">Para mudar a ordem de exibição, limpe os filtros.</p>
        @endif
        @foreach ($produtos->groupBy('tipo') as $tipo => $grupo)
            <h2 class="mt-6 mb-2 text-sm font-semibold tracking-wide text-zinc-500 uppercase first:mt-0">{{ App\Models\Produto::TIPOS[$tipo] }}</h2>
            <ul class="cartao divide-y divide-zinc-200">
                @foreach ($grupo as $produto)
                    @php
                        $foto = $produto->imagens->first();
                        $pendencias = $produto->pendencias();
                    @endphp
                    <li class="flex items-center gap-3 p-3">
                        @unless ($filtrando)
                            <x-admin.mover :acao="route('admin.produtos.mover', $produto)" :primeiro="$loop->first" :ultimo="$loop->last" :nome="$produto->nome" />
                        @endunless
                        <div class="size-14 shrink-0 overflow-hidden rounded-lg bg-zinc-100">
                            @if ($foto)
                                <img src="{{ Imagens::url($foto->caminho_miniatura) }}" alt="" class="size-full object-cover">
                            @endif
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="flex flex-wrap items-center gap-2 font-semibold">
                                {{ $produto->nome }}
                                @if ($produto->eh_kit)<span class="selo bg-sky-100 text-sky-800">Kit</span>@endif
                                @unless ($produto->ativo)<span class="selo bg-zinc-200 text-zinc-700">Inativo</span>@endunless
                            </p>
                            <p class="text-sm text-zinc-600">
                                {{ $produto->faixaDePreco() }} · {{ $produto->categoria?->nome ?? 'sem categoria' }}
                                · {{ $produto->eh_kit ? $produto->itensKit->count().' peça(s)' : $produto->variacoes->where('ativo', true)->count().' variação(ões)' }}
                            </p>
                            @if ($pendencias)
                                <p class="text-xs text-amber-700">Falta: {{ implode(', ', $pendencias) }}</p>
                            @endif
                        </div>
                        <a href="{{ route('admin.produtos.edit', $produto) }}" class="btn btn-secundario">Editar</a>
                    </li>
                @endforeach
            </ul>
        @endforeach
    @endif
</x-layouts.admin>
