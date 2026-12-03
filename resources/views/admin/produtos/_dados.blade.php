{{-- Campos básicos do produto (criação e edição). --}}
@php use App\Support\Dinheiro; @endphp

<div class="grid gap-4 sm:grid-cols-2">
    <div class="sm:col-span-2">
        <x-campo nome="nome" rotulo="Nome" :valor="$produto->nome" required maxlength="120" placeholder="Ex.: Camiseta Oficial Patão" />
    </div>

    @if ($produto->ehEncomenda())
        {{-- Campanha (RN-06): não muda depois da primeira reserva --}}
        <div class="sm:col-span-2">
            <label for="campo-campanha_id" class="rotulo">Campanha</label>
            @if ($campanhaTravada)
                <input type="hidden" name="campanha_id" value="{{ $produto->campanha_id }}">
                <p class="campo bg-zinc-50">{{ $produto->campanha?->nome }}</p>
                <p class="mt-1 text-xs text-zinc-500">Já tem reservas: o produto não muda de campanha.</p>
            @else
                <select id="campo-campanha_id" name="campanha_id" class="campo @error('campanha_id') campo-erro @enderror">
                    <option value="">Sem campanha (não aparece na loja)</option>
                    @foreach ($campanhas as $id => $nome)
                        <option value="{{ $id }}" @selected((int) old('campanha_id', $produto->campanha_id) === $id)>{{ $nome }}</option>
                    @endforeach
                </select>
                @error('campanha_id') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                @if ($campanhas->isEmpty())
                    <p class="mt-1 text-xs text-zinc-500"><a href="{{ route('admin.campanhas.create') }}" class="font-semibold text-vinho-700 underline">Crie uma campanha</a> para vender encomendas.</p>
                @endif
            @endif
        </div>
    @endif

    <div>
        <label for="campo-preco" class="rotulo">{{ $produto->eh_kit ? 'Preço do kit' : 'Preço' }}</label>
        <div class="relative">
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-zinc-500">R$</span>
            <input id="campo-preco" name="preco" inputmode="decimal" required value="{{ old('preco', Dinheiro::paraCampo($produto->preco_centavos)) }}"
                   placeholder="59,90" class="campo pl-10 @error('preco') campo-erro @enderror" @readonly($precoTravado)>
        </div>
        @error('preco') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
        @if ($precoTravado)
            <p class="mt-1 text-xs text-amber-800">A Data X da campanha passou: o preço está travado (RF-CMP-02).</p>
        @endif
        @unless ($produto->eh_kit)
            <p class="mt-1 text-xs text-zinc-500">Variações podem ter preço próprio (ex.: GG mais caro).</p>
        @endunless
    </div>

    <div>
        <label for="campo-categoria_id" class="rotulo">Categoria</label>
        <select id="campo-categoria_id" name="categoria_id" class="campo">
            <option value="">Sem categoria</option>
            @foreach ($categorias as $id => $nome)
                <option value="{{ $id }}" @selected((int) old('categoria_id', $produto->categoria_id) === $id)>{{ $nome }}</option>
            @endforeach
        </select>
        @if ($categorias->isEmpty())
            <p class="mt-1 text-xs text-zinc-500"><a href="{{ route('admin.categorias.index') }}" class="font-semibold text-vinho-700 underline">Crie categorias</a> para organizar a loja.</p>
        @endif
    </div>

    @unless ($produto->eh_kit)
        <div>
            <label for="campo-tabela_medidas_id" class="rotulo">Tabela de medidas</label>
            <select id="campo-tabela_medidas_id" name="tabela_medidas_id" class="campo">
                <option value="">Sem tabela</option>
                @foreach ($tabelas as $id => $nome)
                    <option value="{{ $id }}" @selected((int) old('tabela_medidas_id', $produto->tabela_medidas_id) === $id)>{{ $nome }}</option>
                @endforeach
            </select>
        </div>
    @endunless

    @if ($produto->tipo === 'estoque' && ! $produto->eh_kit)
        <x-campo nome="limite_alerta_estoque" rotulo="Alerta de estoque baixo" tipo="number" min="0" max="999" required
                 :valor="$produto->limite_alerta_estoque" ajuda="Avisa no painel quando uma variação chegar a esta quantidade." />
    @else
        <input type="hidden" name="limite_alerta_estoque" value="{{ $produto->limite_alerta_estoque ?? 3 }}">
    @endif

    <div class="sm:col-span-2">
        <label for="campo-descricao" class="rotulo">Descrição</label>
        <textarea id="campo-descricao" name="descricao" rows="4" maxlength="3000" class="campo @error('descricao') campo-erro @enderror"
                  placeholder="Tecido, caimento, estampa…">{{ old('descricao', $produto->descricao) }}</textarea>
        @error('descricao') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
    </div>

    <label class="flex items-center gap-2 text-sm font-medium sm:col-span-2">
        <input type="hidden" name="ativo" value="0">
        <input type="checkbox" name="ativo" value="1" class="accent-vinho-700" @checked(old('ativo', $produto->ativo))>
        Ativo (aparece na loja)
    </label>
</div>
