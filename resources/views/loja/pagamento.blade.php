@php
    use App\Support\Dinheiro;
    $simulador = $configuracao->usaSimulador();
    $dadosPagina = [
        'urls' => [
            'situacao' => route('loja.pagamento.situacao', $cobranca),
            'pix' => route('loja.pagamento.pix', $cobranca),
            'cartao' => route('loja.pagamento.cartao', $cobranca),
            'simular' => route('loja.pagamento.simular', $cobranca),
        ],
        'situacao' => $situacao,
        'simulador' => $simulador,
        'publicKey' => $simulador ? null : $configuracao->publicKey(),
        'pixAtivo' => $configuracao->pixAtivo(),
        'cartaoAtivo' => $configuracao->cartaoAtivo(),
        'opcoes' => $opcoes,
    ];
@endphp

<x-layouts.vitrine titulo="Pedido {{ $pedido->codigo }}">
    <div class="mx-auto max-w-4xl px-4 py-8" x-data="paginaPagamento(@js($dadosPagina))">
        <p class="text-sm font-semibold text-zinc-500">Pedido {{ $pedido->codigo }}</p>

        @if ($situacao['status'] === 'paga')
            {{-- Confirmação (RF-CHK-10) --}}
            <div class="flex flex-col items-center gap-3 py-8 text-center">
                <x-loja.patao humor="festa" class="size-36" />
                <h1 class="titulo text-5xl text-vinho-800">Pagamento confirmado!</h1>
                <p class="max-w-md text-zinc-700">Valeu, {{ str($pedido->cliente_nome)->before(' ') }}! Seu pedido está separado e pronto para retirada.</p>
            </div>
            @if ($pedido->precisa_atencao)
                <p class="mx-auto mb-6 max-w-xl rounded-xl bg-amber-50 p-4 text-sm text-amber-900">
                    Recebemos seu pagamento, mas precisamos conferir algumas peças. A atlética vai falar com você pelo e-mail ou WhatsApp informado.
                </p>
            @endif
            <div class="mx-auto max-w-xl rounded-2xl bg-vinho-50 p-5 text-sm">
                <h2 class="font-semibold text-vinho-900">Como retirar</h2>
                <p class="mt-1">Local: <strong>{{ $retirada['local'] }}</strong></p>
                @if ($retirada['horario'])
                    <p>Horário: <strong>{{ $retirada['horario'] }}</strong></p>
                @endif
                <p class="mt-2">Leve o número do pedido (<strong>{{ $pedido->codigo }}</strong>) e um documento com foto. Guarde este link: ele mostra o seu pedido.</p>
            </div>
        @elseif ($situacao['status'] === 'encerrada')
            <div class="flex flex-col items-center gap-3 py-12 text-center">
                <x-loja.patao humor="triste" class="size-32" />
                @if ($pedido->status === 'estornado')
                    <h1 class="titulo text-4xl text-zinc-900">Pagamento estornado</h1>
                    <p class="max-w-md text-zinc-600">O pagamento deste pedido foi devolvido e o pedido foi encerrado. Dúvidas? Fale com a atlética.</p>
                @else
                    <h1 class="titulo text-4xl text-zinc-900">{{ $pedido->status === 'cancelado' ? 'Pedido cancelado' : 'O prazo para pagar terminou' }}</h1>
                    <p class="max-w-md text-zinc-600">As peças voltaram para a loja. Se ainda quiser, é só montar o carrinho de novo.</p>
                @endif
                <a href="{{ route('loja.pronta-entrega') }}" class="btn btn-primario mt-2 px-6 py-3 text-base">Ver pronta entrega</a>
            </div>
        @else
            <h1 class="titulo text-5xl text-zinc-900">Pagamento</h1>
            <p class="mt-1 text-sm text-zinc-700" aria-live="polite">
                Suas peças estão reservadas por mais <strong class="tabular-nums" x-text="restante"></strong>.
            </p>

            <div class="mt-6 grid gap-6 md:grid-cols-5">
                <section class="md:col-span-3">
                    @include('loja.partials.formas-pagamento', ['cobranca' => $cobranca, 'simulador' => $simulador])
                </section>

                <aside class="h-fit space-y-3 rounded-2xl bg-zinc-50 p-5 md:col-span-2">
                    <h2 class="font-semibold">Seu pedido</h2>
                    @include('loja.partials.itens-pedido', ['pedido' => $pedido])
                </aside>
            </div>

            @unless ($simulador)
                <script src="https://sdk.mercadopago.com/js/v2"></script>
            @endunless
        @endif

        @if ($situacao['status'] !== 'aberta')
            <div class="mx-auto mt-6 max-w-xl rounded-2xl bg-zinc-50 p-5">
                @include('loja.partials.itens-pedido', ['pedido' => $pedido])
            </div>
        @endif
    </div>
</x-layouts.vitrine>
