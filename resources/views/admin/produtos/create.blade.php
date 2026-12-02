<x-layouts.admin :titulo="$produto->eh_kit ? 'Novo kit' : 'Novo produto'">
    <form method="POST" action="{{ route('admin.produtos.store') }}" class="cartao max-w-3xl space-y-6 p-6">
        @csrf
        <input type="hidden" name="eh_kit" value="{{ $produto->eh_kit ? 1 : 0 }}">

        <fieldset>
            <legend class="rotulo">Como este {{ $produto->eh_kit ? 'kit' : 'produto' }} é vendido?</legend>
            <div class="mt-1 grid gap-3 sm:grid-cols-2">
                @foreach (['estoque' => 'Peças já prontas, compra e paga na hora, retira na atlética.', 'encomenda' => 'Produzido sob encomenda dentro de uma campanha (reserva, depois pagamento).'] as $tipo => $ajuda)
                    <label class="flex cursor-pointer gap-3 rounded-xl border border-zinc-300 p-4 has-checked:border-vinho-700 has-checked:bg-vinho-50">
                        <input type="radio" name="tipo" value="{{ $tipo }}" class="mt-1 accent-vinho-700" @checked(old('tipo', $produto->tipo) === $tipo)>
                        <span>
                            <span class="block font-semibold">{{ App\Models\Produto::TIPOS[$tipo] }}</span>
                            <span class="text-sm text-zinc-600">{{ $ajuda }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            <p class="mt-2 text-xs text-zinc-500">Não pode ser alterado depois. Um produto nunca está nos dois modelos ao mesmo tempo.</p>
            @error('tipo') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
        </fieldset>

        @include('admin.produtos._dados')

        <div class="flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primario">Criar e continuar</button>
            <a href="{{ route('admin.produtos.index') }}" class="btn btn-secundario">Cancelar</a>
        </div>
    </form>
</x-layouts.admin>
