@php
    $estados = [
        ['humor' => 'triste', 'titulo' => 'Carrinho vazio', 'texto' => 'O Patão procurou, mas não achou nada aqui. Que tal dar uma olhada nas peças?', 'botao' => 'Ver pronta entrega'],
        ['humor' => 'festa', 'titulo' => 'Pedido confirmado!', 'texto' => 'Pagamento recebido. Mandamos os detalhes para o seu e-mail. Agora é só esperar o aviso de retirada.', 'botao' => 'Voltar para a loja'],
        ['humor' => 'perdido', 'titulo' => 'Página não encontrada', 'texto' => 'Esse caminho o Patão não conhece. Talvez o link tenha mudado.', 'botao' => 'Ir para o início'],
    ];
@endphp

<x-layouts.vitrine titulo="Estados do Patão" prototipo>
    <div class="mx-auto max-w-6xl px-4 py-12">
        <h1 class="titulo text-5xl text-zinc-900">Estados do Patão</h1>
        <p class="mt-2 text-zinc-600">O mascote aparece em momentos especiais da loja, sempre com uma frase curta e bem-humorada.</p>

        <div class="mt-8 grid gap-5 md:grid-cols-3">
            @foreach ($estados as $estado)
                <div class="flex flex-col items-center rounded-3xl border border-zinc-200 p-8 text-center">
                    <x-loja.patao :humor="$estado['humor']" class="size-40 {{ $estado['humor'] === 'festa' ? 'balanco' : '' }}" />
                    <h2 class="titulo mt-4 text-3xl text-vinho-800">{{ $estado['titulo'] }}</h2>
                    <p class="mt-2 text-sm text-zinc-600">{{ $estado['texto'] }}</p>
                    <a href="{{ route('prototipo.inicio') }}" class="btn btn-primario mt-5">{{ $estado['botao'] }}</a>
                </div>
            @endforeach
        </div>

        <h2 class="titulo mt-14 text-4xl text-zinc-900">Em fundo vinho</h2>
        <div class="pegadas mt-4 flex flex-wrap items-center justify-center gap-8 rounded-3xl bg-vinho-700 p-8">
            @foreach (['feliz', 'festa', 'triste', 'perdido'] as $humor)
                <x-loja.patao :humor="$humor" tom="branco" class="size-28" />
            @endforeach
        </div>
    </div>
</x-layouts.vitrine>
