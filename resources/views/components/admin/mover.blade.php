{{-- Botões de subir/descer na ordem manual. --}}
@props(['acao', 'primeiro' => false, 'ultimo' => false, 'nome' => 'item'])

<div class="flex shrink-0 flex-col">
    @foreach (['cima' => ['Subir', 'M6 15l6-6 6 6', $primeiro], 'baixo' => ['Descer', 'M6 9l6 6 6-6', $ultimo]] as $direcao => [$rotulo, $seta, $desabilitado])
        <form method="POST" action="{{ $acao }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="direcao" value="{{ $direcao }}">
            <button type="submit" @disabled($desabilitado) aria-label="{{ $rotulo }} {{ $nome }}"
                    class="rounded p-1 text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900 disabled:opacity-25 disabled:hover:bg-transparent">
                <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $seta }}" />
                </svg>
            </button>
        </form>
    @endforeach
</div>
