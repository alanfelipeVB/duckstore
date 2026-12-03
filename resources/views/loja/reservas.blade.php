@php
    use App\Models\Pedido;
    use App\Support\Dinheiro;
    $estado = $situacao['status']; // reservada (antes da Data X) | aberta (pagamento) | paga | encerrada
    $validas = $reservas->whereIn('status', Pedido::RESERVAS_VALENDO);
    $primeiroNome = str($cobranca->cliente->nome)->before(' ');
    $quando = fn ($data) => $data->format('d/m').' às '.$data->format('H\hi');
    $simulador = $configuracao->usaSimulador();
    $atencao = $reservas->contains('precisa_atencao', true);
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

<x-layouts.vitrine titulo="Suas reservas · {{ $campanha->nome }}">
    <div class="mx-auto max-w-3xl px-4 py-8" x-data="paginaPagamento(@js($dadosPagina))">
        @if ($estado === 'reservada')
            <div class="flex flex-col items-center gap-3 text-center">
                <x-loja.patao humor="festa" class="size-32" />
                <h1 class="titulo text-5xl text-vinho-800">Reserva confirmada!</h1>
                <p class="max-w-xl text-zinc-700">
                    Valeu, {{ $primeiroNome }}! Suas peças da campanha <strong>{{ $campanha->nome }}</strong> estão reservadas com preço e desconto garantidos.
                </p>
            </div>

            {{-- Próximos passos (RF-CHK-10) --}}
            <ol class="mt-8 grid gap-3 text-sm sm:grid-cols-3">
                <li class="rounded-2xl bg-vinho-50 p-4">
                    <p class="font-semibold text-vinho-900">1. Reservas até {{ $quando($campanha->data_x) }}</p>
                    <p class="mt-1 text-zinc-700">Quer mais peças? Reserve com o mesmo e-mail: tudo fica junto neste link.</p>
                </li>
                <li class="rounded-2xl bg-vinho-50 p-4">
                    <p class="font-semibold text-vinho-900">2. Pague até {{ $quando($campanha->data_y) }}</p>
                    <p class="mt-1 text-zinc-700">O pagamento (PIX ou cartão) abre em {{ $quando($campanha->data_x) }}, aqui mesmo. Reservar não garante a compra: só o pagamento.</p>
                </li>
                <li class="rounded-2xl bg-vinho-50 p-4">
                    <p class="font-semibold text-vinho-900">3. Retire quando ficar pronto</p>
                    <p class="mt-1 text-zinc-700">{{ $campanha->previsao_entrega ? 'Previsão: '.$campanha->previsao_entrega.'. ' : '' }}A atlética avisa quando as peças chegarem.</p>
                </li>
            </ol>

            <p class="mt-6 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
                <strong>Guarde este link</strong> (favoritos ou print): é por ele que você acompanha e paga suas reservas.
            </p>
        @elseif ($estado === 'aberta')
            {{-- Pagamento da encomenda (RF-PAG-01..04): tudo ou nada, até a Data Y --}}
            <h1 class="titulo text-5xl text-zinc-900">Pague suas reservas</h1>
            <p class="mt-1 text-zinc-700">
                {{ $primeiroNome }}, as reservas da campanha <strong>{{ $campanha->nome }}</strong> fecharam. Pague até
                <strong>{{ $quando($campanha->data_y) }}</strong> <span class="text-zinc-500" aria-live="polite">(faltam <span class="tabular-nums" x-text="restante"></span>)</span>
                para garantir suas peças.
            </p>

            @if ($configuracao->disponivel())
                <section class="mt-6">
                    @include('loja.partials.formas-pagamento', ['cobranca' => $cobranca, 'simulador' => $simulador])
                </section>
                @unless ($simulador)
                    <script src="https://sdk.mercadopago.com/js/v2"></script>
                @endunless
            @else
                <p class="mt-6 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900" role="alert">
                    O pagamento online está indisponível no momento. Tente de novo mais tarde ou fale com a atlética. Seu prazo continua até {{ $quando($campanha->data_y) }}.
                </p>
            @endif
        @elseif ($estado === 'paga')
            <div class="flex flex-col items-center gap-3 text-center">
                <x-loja.patao humor="festa" class="size-36" />
                <h1 class="titulo text-5xl text-vinho-800">Pagamento confirmado!</h1>
                <p class="max-w-xl text-zinc-700">
                    Valeu, {{ $primeiroNome }}! Suas peças da campanha <strong>{{ $campanha->nome }}</strong> estão garantidas e entram na produção.
                    {{ $campanha->previsao_entrega ? 'Previsão de entrega: '.$campanha->previsao_entrega.'.' : '' }}
                    A atlética avisa quando estiverem prontas para retirada.
                </p>
            </div>
            @if ($atencao)
                <p class="mx-auto mt-6 max-w-xl rounded-xl bg-amber-50 p-4 text-sm text-amber-900">
                    Recebemos seu pagamento, mas precisamos conferir algumas reservas. A atlética vai falar com você pelo e-mail ou WhatsApp informado.
                </p>
            @endif
            <p class="mt-6 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
                <strong>Guarde este link</strong>: ele mostra suas peças até a retirada.
            </p>
        @else
            <div class="flex flex-col items-center gap-3 text-center">
                <x-loja.patao humor="triste" class="size-32" />
                @if ($cobranca->status === 'estornada')
                    <h1 class="titulo text-4xl text-zinc-900">Pagamento estornado</h1>
                    <p class="max-w-xl text-zinc-600">O pagamento destas reservas foi devolvido e elas foram encerradas. Dúvidas? Fale com a atlética.</p>
                @elseif ($cobranca->status === 'nao_paga')
                    <h1 class="titulo text-4xl text-zinc-900">O prazo para pagar terminou</h1>
                    <p class="max-w-xl text-zinc-600">O pagamento das reservas da campanha <strong>{{ $campanha->nome }}</strong> ia até {{ $quando($campanha->data_y) }}. Sem o pagamento, as peças não entram na produção. Dúvidas? Fale com a atlética.</p>
                @elseif ($cobranca->status === 'cancelada')
                    <h1 class="titulo text-4xl text-zinc-900">Sem reservas ativas</h1>
                    <p class="max-w-xl text-zinc-600">As reservas deste link foram canceladas. Dúvidas? Fale com a atlética.</p>
                @else
                    <h1 class="titulo text-4xl text-zinc-900">Pagamento indisponível</h1>
                    <p class="max-w-xl text-zinc-600">Este link não está aceitando pagamento agora. Fale com a atlética.</p>
                @endif
            </div>
        @endif

        <section class="mt-8 space-y-4">
            <h2 class="sr-only">Suas reservas</h2>
            @foreach ($reservas as $pedido)
                <div class="rounded-2xl border border-zinc-200 p-5 {{ in_array($pedido->status, ['cancelado', 'nao_pago', 'estornado'], true) ? 'opacity-60' : '' }}">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <h3 class="font-semibold">Reserva {{ $pedido->codigo }}</h3>
                        <span class="selo bg-zinc-200 text-zinc-800">{{ $pedido->rotuloStatus() }}</span>
                    </div>
                    @include('loja.partials.itens-pedido', ['pedido' => $pedido])
                </div>
            @endforeach
        </section>

        @if ($validas->count() > 1 || ($estado === 'aberta' && $validas->isNotEmpty()))
            <p class="mt-4 flex items-baseline justify-between rounded-2xl bg-zinc-50 p-5 text-lg">
                <span class="font-semibold">Total a pagar</span>
                <span class="text-2xl font-bold text-vinho-800">{{ Dinheiro::formatar($cobranca->valor_centavos) }}</span>
            </p>
        @endif

        <p class="mt-6 text-center text-xs text-zinc-500">Peça sob encomenda não tem troca nem reembolso depois de paga. Reservas só são alteradas ou canceladas pela atlética.</p>
    </div>
</x-layouts.vitrine>
