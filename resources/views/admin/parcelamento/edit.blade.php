@php
    use App\Modulos\Precificacao\Juros;
    use App\Support\Dinheiro;
    use App\Support\Percentual;
    $percentuais = [];
    for ($n = 2; $n <= Juros::MAXIMO_ABSOLUTO; $n++) {
        $percentuais[$n] = old("percentuais.$n", isset($tabela[$n]) ? Percentual::paraCampo($tabela[$n]) : '');
    }
@endphp

<x-layouts.admin titulo="Parcelamento no cartão">
    <form method="POST" action="{{ route('admin.parcelamento.update') }}" class="grid max-w-5xl gap-6 lg:grid-cols-5"
          x-data="simuladorParcelas(@js(['maximo' => (int) old('parcelas_maximo', $maximo), 'minima' => old('parcela_minima', Dinheiro::paraCampo($minima)), 'percentuais' => $percentuais]))">
        @csrf
        @method('PUT')

        <div class="cartao space-y-5 p-6 lg:col-span-3">
            <p class="text-sm text-zinc-600">
                À vista (1x) é sempre oferecido, sem juros. De 2x em diante, só aparecem as parcelas com juros preenchidos
                e cuja parcela fica acima do mínimo. O percentual é sobre o total do pedido (não é ao mês).
            </p>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="campo-parcelas_maximo" class="rotulo">Máximo de parcelas</label>
                    <select id="campo-parcelas_maximo" name="parcelas_maximo" x-model.number="maximo" class="campo">
                        @for ($n = 1; $n <= Juros::MAXIMO_ABSOLUTO; $n++)
                            <option value="{{ $n }}" @selected((int) old('parcelas_maximo', $maximo) === $n)>{{ $n }}x</option>
                        @endfor
                    </select>
                    @error('parcelas_maximo') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <x-campo nome="parcela_minima" rotulo="Parcela mínima (R$)" :valor="Dinheiro::paraCampo($minima)" required inputmode="decimal" x-model="minima" />
            </div>

            <fieldset>
                <legend class="rotulo">Juros por número de parcelas (%)</legend>
                <p class="mb-2 text-xs text-zinc-500">Vazio = a opção não é oferecida. 0 = sem juros.</p>
                <p x-show="maximo < 2" class="text-sm text-zinc-600">Com máximo 1x, a loja só vende à vista.</p>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach ($percentuais as $n => $valor)
                        <div x-show="maximo >= {{ $n }}">
                            <label for="juros-{{ $n }}" class="text-sm font-medium">{{ $n }}x</label>
                            <input id="juros-{{ $n }}" name="percentuais[{{ $n }}]" inputmode="decimal" maxlength="7" x-model="percentuais[{{ $n }}]"
                                   class="campo @error("percentuais.$n") campo-erro @enderror" placeholder="—">
                            @error("percentuais.$n") <p class="mt-1 text-xs text-red-700">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>
            </fieldset>

            <button type="submit" class="btn btn-primario">Salvar</button>
        </div>

        <aside class="cartao h-fit space-y-3 p-6 lg:col-span-2" aria-live="polite">
            <h2 class="font-semibold">Simulador</h2>
            <div>
                <label for="simular" class="rotulo">Valor do pedido (R$)</label>
                <input id="simular" x-model="valor" inputmode="decimal" class="campo">
            </div>
            <ul class="divide-y divide-zinc-200 text-sm">
                <template x-for="opcao in opcoes()" :key="opcao.parcelas">
                    <li class="flex justify-between gap-2 py-1.5">
                        <span><strong x-text="opcao.parcelas + 'x'"></strong> de <span x-text="reais(opcao.valor_parcela)"></span></span>
                        <span class="text-zinc-600" x-text="opcao.juros ? 'total ' + reais(opcao.total) : 'sem juros'"></span>
                    </li>
                </template>
            </ul>
            <p class="text-xs text-zinc-500">Mesma conta do checkout: juros arredondados meio para cima, parcela arredondada para cima.</p>
        </aside>
    </form>
</x-layouts.admin>
