@php $novo = ! $tabela->exists; @endphp

<x-layouts.admin :titulo="$novo ? 'Nova tabela de medidas' : 'Editar tabela de medidas'">
    <form method="POST" class="space-y-4" action="{{ $novo ? route('admin.medidas.store') : route('admin.medidas.update', $tabela) }}"
          x-data="{
              colunas: @js(old('colunas', $tabela->colunas)),
              linhas: @js(old('linhas', $tabela->linhas)),
              addColuna() { this.colunas.push(''); this.linhas.forEach(l => l.valores.push('')) },
              tirarColuna(i) { this.colunas.splice(i, 1); this.linhas.forEach(l => l.valores.splice(i, 1)) },
              addLinha() { this.linhas.push({ tamanho: '', valores: this.colunas.map(() => '') }) },
          }">
        @csrf
        @unless ($novo)
            @method('PUT')
        @endunless

        <div class="cartao space-y-4 p-6">
            <x-campo nome="nome" rotulo="Nome da tabela" :valor="$tabela->nome" required maxlength="80" placeholder="Ex.: Camiseta tradicional" />
        </div>

        @if ($errors->any())
            <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900" role="alert">
                <ul class="list-disc pl-5">@foreach ($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach</ul>
            </div>
        @endif

        <div class="cartao overflow-x-auto p-4">
            <p class="mb-3 text-sm text-zinc-600">Medidas em centímetros. Edite os nomes das colunas e preencha os valores.</p>
            <table class="text-sm">
                <thead>
                    <tr>
                        <th class="px-1 pb-2 text-left font-semibold">Tamanho</th>
                        <template x-for="(coluna, i) in colunas" :key="i">
                            <th class="px-1 pb-2">
                                <div class="flex items-center gap-1">
                                    <input :name="`colunas[${i}]`" x-model="colunas[i]" required maxlength="30" class="campo w-28 font-semibold" aria-label="Nome da medida">
                                    <button type="button" @click="tirarColuna(i)" x-show="colunas.length > 1" class="text-zinc-400 hover:text-red-600" aria-label="Remover medida">×</button>
                                </div>
                            </th>
                        </template>
                        <th class="px-1 pb-2">
                            <button type="button" @click="addColuna()" x-show="colunas.length < 8" class="btn btn-secundario whitespace-nowrap">+ Medida</button>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="(linha, l) in linhas" :key="l">
                        <tr>
                            <td class="p-1"><input :name="`linhas[${l}][tamanho]`" x-model="linha.tamanho" required maxlength="20" class="campo w-20 font-semibold" aria-label="Tamanho"></td>
                            <template x-for="(valor, v) in linha.valores" :key="v">
                                <td class="p-1"><input :name="`linhas[${l}][valores][${v}]`" x-model="linha.valores[v]" maxlength="15" inputmode="decimal" class="campo w-28" aria-label="Medida"></td>
                            </template>
                            <td class="p-1">
                                <button type="button" @click="linhas.splice(l, 1)" x-show="linhas.length > 1" class="text-sm font-semibold text-red-700 hover:underline">Remover</button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
            <button type="button" @click="addLinha()" x-show="linhas.length < 20" class="btn btn-secundario mt-3">+ Tamanho</button>
        </div>

        <div class="cartao p-6">
            <label for="campo-observacao" class="rotulo">Observação (opcional)</label>
            <input id="campo-observacao" name="observacao" value="{{ old('observacao', $tabela->observacao) }}" maxlength="300" class="campo"
                   placeholder="Ex.: Medidas da peça estendida. Pode variar até 2 cm.">
        </div>

        <div class="flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primario">{{ $novo ? 'Criar tabela' : 'Salvar' }}</button>
            <a href="{{ route('admin.medidas.index') }}" class="btn btn-secundario">Cancelar</a>
        </div>
    </form>
</x-layouts.admin>
