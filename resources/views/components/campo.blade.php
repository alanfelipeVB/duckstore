@props(['nome', 'rotulo', 'tipo' => 'text', 'valor' => null, 'bolsa' => 'default', 'ajuda' => null])

@php
    $erro = $errors->getBag($bolsa)->first($nome);
    $id = $attributes->get('id', 'campo-'.$nome);
@endphp

<div>
    <label for="{{ $id }}" class="rotulo">{{ $rotulo }}</label>
    <input id="{{ $id }}" name="{{ $nome }}" type="{{ $tipo }}"
           @if ($tipo !== 'password') value="{{ old($nome, $valor) }}" @endif
           @if ($erro) aria-invalid="true" aria-describedby="{{ $id }}-erro" @endif
           {{ $attributes->except('id')->class(['campo', 'campo-erro' => $erro]) }}>
    @if ($ajuda && ! $erro)
        <p class="mt-1 text-xs text-zinc-500">{{ $ajuda }}</p>
    @endif
    @if ($erro)
        <p id="{{ $id }}-erro" class="mt-1 text-sm text-red-700">{{ $erro }}</p>
    @endif
</div>
