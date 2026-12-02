<x-layouts.admin titulo="Páginas">
    <p class="mb-4 text-sm text-zinc-600">Textos das páginas institucionais da loja. Os links para elas ficam no rodapé e no checkout.</p>

    <ul class="cartao divide-y divide-zinc-200">
        @foreach ($paginas as $pagina)
            <li class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="font-semibold">{{ $pagina->titulo }}</p>
                    <p class="text-sm text-zinc-600">
                        @if ($pagina->autor)
                            Atualizada em {{ $pagina->updated_at->format('d/m/Y H:i') }} por {{ $pagina->autor->nome }}
                        @else
                            <span class="selo bg-amber-100 text-amber-800">Rascunho inicial</span> ainda não revisado pela atlética
                        @endif
                    </p>
                </div>
                <a href="{{ route('admin.paginas.edit', $pagina) }}" class="btn btn-secundario">Editar</a>
            </li>
        @endforeach
    </ul>
</x-layouts.admin>
