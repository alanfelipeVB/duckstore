@php
    use App\Support\Dinheiro;
    $validas = $reservas->whereIn('status', ['reservado', 'aguardando_pagamento']);
    $primeiroNome = str($cobranca->cliente->nome)->before(' ');
    $quando = fn ($data) => $data->format('d/m').' às '.$data->format('H\hi');
@endphp

<x-layouts.vitrine titulo="Suas reservas · {{ $campanha->nome }}">
    <div class="mx-auto max-w-3xl px-4 py-8">
        <div class="flex flex-col items-center gap-3 text-center">
            <x-loja.patao humor="festa" class="size-32" />
            <h1 class="titulo text-5xl text-vinho-800">{{ $validas->isNotEmpty() ? 'Reserva confirmada!' : 'Sem reservas ativas' }}</h1>
            <p class="max-w-xl text-zinc-700">
                @if ($validas->isNotEmpty())
                    Valeu, {{ $primeiroNome }}! Suas peças da campanha <strong>{{ $campanha->nome }}</strong> estão reservadas com preço e desconto garantidos.
                @else
                    As reservas deste link foram canceladas. Dúvidas? Fale com a atlética.
                @endif
            </p>
        </div>

        @if ($validas->isNotEmpty())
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
        @endif

        <section class="mt-8 space-y-4">
            @foreach ($reservas as $pedido)
                <div class="rounded-2xl border border-zinc-200 p-5 {{ in_array($pedido->status, ['reservado', 'aguardando_pagamento'], true) ? '' : 'opacity-60' }}">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-semibold">Reserva {{ $pedido->codigo }}</h2>
                        <span class="selo bg-zinc-200 text-zinc-800">{{ $pedido->rotuloStatus() }}</span>
                    </div>
                    @include('loja.partials.itens-pedido', ['pedido' => $pedido])
                </div>
            @endforeach
        </section>

        @if ($validas->count() > 1)
            <p class="mt-4 flex items-baseline justify-between rounded-2xl bg-zinc-50 p-5 text-lg">
                <span class="font-semibold">Total a pagar</span>
                <span class="text-2xl font-bold text-vinho-800">{{ Dinheiro::formatar($cobranca->valor_centavos) }}</span>
            </p>
        @endif

        <p class="mt-6 text-center text-xs text-zinc-500">Peça sob encomenda não tem troca nem reembolso depois de paga. Reservas só são alteradas ou canceladas pela atlética.</p>
    </div>
</x-layouts.vitrine>
