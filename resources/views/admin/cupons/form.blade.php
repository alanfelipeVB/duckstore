@php
    use App\Support\Dinheiro;
    use App\Support\Percentual;
    $novo = ! $cupom->exists;
    $valorCampo = $cupom->valor === null ? '' : ($cupom->tipo === 'percentual' ? Percentual::paraCampo($cupom->valor) : Dinheiro::paraCampo($cupom->valor));
    $marcados = collect(old('produtos', $cupom->relationLoaded('produtos') ? $cupom->produtos->pluck('id')->all() : []))->map(fn ($id) => (int) $id)->all();
    $emails = old('emails', $cupom->relationLoaded('emails') ? $cupom->emails->pluck('email')->implode("\n") : '');
    $errosEmail = collect($errors->get('emails_lista*'))->flatten()->unique();
@endphp

<x-layouts.admin :titulo="$novo ? 'Novo cupom' : 'Editar cupom '.$cupom->codigo">
    <form method="POST" class="cartao max-w-3xl space-y-5 p-6" x-data="{ tipo: @js(old('tipo', $cupom->tipo)) }"
          action="{{ $novo ? route('admin.cupons.store') : route('admin.cupons.update', $cupom) }}">
        @csrf
        @unless ($novo)
            @method('PUT')
        @endunless

        @if (! $novo && ($usos ?? 0) > 0)
            <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Este cupom já foi usado {{ $usos }} vez(es). Mudanças valem só para os próximos pedidos.</p>
        @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <x-campo nome="codigo" rotulo="Código" :valor="$cupom->codigo" required maxlength="40" class="font-mono uppercase"
                     ajuda="Letras, números, hífen e sublinhado. Ex.: PATAO10." />
            <x-campo nome="campanha_promocional" rotulo="Campanha (opcional)" :valor="$cupom->campanha_promocional" maxlength="80"
                     ajuda="Só para organizar no painel. Ex.: Calourada 2027." />
        </div>

        <fieldset>
            <legend class="rotulo">Tipo de desconto</legend>
            <div class="flex flex-wrap gap-4">
                @foreach (\App\Models\Cupom::TIPOS as $chave => $rotulo)
                    <label class="flex items-center gap-2 text-sm">
                        <input type="radio" name="tipo" value="{{ $chave }}" x-model="tipo" class="accent-vinho-700" @checked(old('tipo', $cupom->tipo) === $chave)> {{ $rotulo }}
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-campo nome="valor" rotulo="Valor do desconto" :valor="$valorCampo" required inputmode="decimal" maxlength="12" />
                <p class="mt-1 text-xs text-zinc-500" x-text="tipo === 'percentual' ? 'Em %, ex.: 10 ou 12,5. Centavos arredondados meio para cima.' : 'Em reais, ex.: 15,00. Nunca passa do valor dos itens.'"></p>
            </div>
            <x-campo nome="valor_minimo" rotulo="Compra mínima (opcional)" :valor="$cupom->valor_minimo_centavos ? Dinheiro::paraCampo($cupom->valor_minimo_centavos) : ''"
                     inputmode="decimal" maxlength="14" ajuda="Em reais, sobre os produtos que o cupom aceita." />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-campo nome="inicia_em" rotulo="Começa a valer em (opcional)" tipo="datetime-local" :valor="$cupom->inicia_em?->format('Y-m-d\TH:i')" />
            <x-campo nome="termina_em" rotulo="Expira em (opcional)" tipo="datetime-local" :valor="$cupom->termina_em?->format('Y-m-d\TH:i')" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-campo nome="limite_total" rotulo="Limite total de usos (opcional)" tipo="number" min="1" :valor="$cupom->limite_total" />
            <x-campo nome="limite_por_email" rotulo="Limite por e-mail (opcional)" tipo="number" min="1" :valor="$cupom->limite_por_email" />
        </div>

        <fieldset>
            <legend class="rotulo">Vale só para estes produtos (opcional)</legend>
            <p class="mb-2 text-xs text-zinc-500">Sem nenhum marcado, vale para o carrinho todo.</p>
            <div class="grid max-h-64 gap-1 overflow-y-auto rounded-lg border border-zinc-200 p-3 sm:grid-cols-2">
                @forelse ($produtosDisponiveis as $produto)
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="produtos[]" value="{{ $produto->id }}" class="accent-vinho-700" @checked(in_array($produto->id, $marcados, true))>
                        <span>{{ $produto->nome }}
                            <span class="text-xs text-zinc-500">{{ $produto->eh_kit ? 'kit' : ($produto->tipo === 'encomenda' ? 'encomenda' : 'pronta entrega') }}{{ $produto->ativo ? '' : ' · inativo' }}</span>
                        </span>
                    </label>
                @empty
                    <p class="text-sm text-zinc-500">Nenhum produto cadastrado.</p>
                @endforelse
            </div>
            @error('produtos*') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
        </fieldset>

        <div>
            <label for="campo-emails" class="rotulo">E-mails que podem usar (opcional)</label>
            <textarea id="campo-emails" name="emails" rows="4" class="campo font-mono text-sm {{ $errosEmail->isNotEmpty() ? 'campo-erro' : '' }}"
                      placeholder="um e-mail por linha">{{ $emails }}</textarea>
            @if ($errosEmail->isNotEmpty())
                @foreach ($errosEmail as $erro) <p class="mt-1 text-sm text-red-700">{{ $erro }}</p> @endforeach
            @else
                <p class="mt-1 text-xs text-zinc-500">Vazio: qualquer e-mail. Separe por linha, vírgula ou espaço. Conferido no checkout.</p>
            @endif
        </div>

        <label class="flex items-center gap-2 text-sm font-medium">
            <input type="hidden" name="ativo" value="0">
            <input type="checkbox" name="ativo" value="1" class="accent-vinho-700" @checked(old('ativo', $cupom->ativo))> Ativo
        </label>

        <div class="flex flex-wrap gap-2 pt-2">
            <button type="submit" class="btn btn-primario">{{ $novo ? 'Criar cupom' : 'Salvar' }}</button>
            <a href="{{ route('admin.cupons.index') }}" class="btn btn-secundario">Cancelar</a>
        </div>
    </form>
</x-layouts.admin>
