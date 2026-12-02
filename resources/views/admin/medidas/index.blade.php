<x-layouts.admin titulo="Tabelas de medidas">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-zinc-600">Cada tabela pode ser usada por vários produtos (ex.: "Camiseta tradicional", "Babylook").</p>
        <a href="{{ route('admin.medidas.create') }}" class="btn btn-primario">Nova tabela</a>
    </div>

    @if ($tabelas->isEmpty())
        <div class="cartao flex flex-col items-center gap-2 p-10 text-center">
            <x-loja.patao humor="perdido" class="size-24" />
            <p class="font-semibold">Nenhuma tabela de medidas ainda</p>
        </div>
    @else
        <ul class="cartao divide-y divide-zinc-200">
            @foreach ($tabelas as $tabela)
                <li class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="font-semibold">{{ $tabela->nome }}</p>
                        <p class="text-sm text-zinc-600">
                            {{ implode(', ', array_column($tabela->linhas, 'tamanho')) }} · {{ implode(', ', $tabela->colunas) }}
                            · usada em {{ $tabela->produtos_count }} {{ $tabela->produtos_count === 1 ? 'produto' : 'produtos' }}
                        </p>
                    </div>
                    <div class="flex gap-2">
                        <a href="{{ route('admin.medidas.edit', $tabela) }}" class="btn btn-secundario">Editar</a>
                        @if ($tabela->produtos_count === 0)
                            <form method="POST" action="{{ route('admin.medidas.destroy', $tabela) }}" onsubmit="return confirm('Excluir a tabela {{ e($tabela->nome) }}?')">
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
