{{-- Campo de envio de imagem com miniatura da imagem atual e da escolhida. --}}
@props(['nome', 'rotulo', 'atual' => null, 'ajuda' => null, 'obrigatorio' => false, 'proporcao' => 'aspect-video', 'remover' => null])

@php $erro = $errors->first($nome); @endphp

<div x-data="{ previa: @js($atual) }">
    <label for="campo-{{ $nome }}" class="rotulo">{{ $rotulo }}</label>
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start">
        <div class="{{ $proporcao }} w-full shrink-0 overflow-hidden rounded-lg bg-zinc-100 ring-1 ring-zinc-200 sm:w-48">
            <template x-if="previa"><img :src="previa" alt="" class="size-full object-cover"></template>
            <div x-show="!previa" class="grid size-full place-items-center text-xs text-zinc-400">Sem imagem</div>
        </div>
        <div class="min-w-0 flex-1 space-y-2">
            <input id="campo-{{ $nome }}" type="file" name="{{ $nome }}" accept="image/png,image/jpeg,image/webp" @required($obrigatorio)
                   @change="const f = $event.target.files[0]; if (f) previa = URL.createObjectURL(f)"
                   class="block w-full text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-vinho-50 file:px-3 file:py-2 file:font-semibold file:text-vinho-800">
            @if ($ajuda)
                <p class="text-xs text-zinc-500">{{ $ajuda }}</p>
            @endif
            @if ($erro)
                <p class="text-sm text-red-700">{{ $erro }}</p>
            @endif
            @if ($remover && $atual)
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="{{ $remover }}" value="1" class="accent-vinho-700"> Remover imagem
                </label>
            @endif
        </div>
    </div>
</div>
