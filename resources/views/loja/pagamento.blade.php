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
                    <div class="flex gap-2" role="tablist" aria-label="Forma de pagamento">
                        <button type="button" role="tab" class="btn flex-1" x-show="pixAtivo" :aria-selected="aba === 'pix'"
                                :class="aba === 'pix' ? 'btn-primario' : 'btn-secundario'" @click="aba = 'pix'; mensagem = null">PIX</button>
                        <button type="button" role="tab" class="btn flex-1" x-show="cartaoAtivo" :aria-selected="aba === 'cartao'"
                                :class="aba === 'cartao' ? 'btn-primario' : 'btn-secundario'" @click="aba = 'cartao'; mensagem = null; montarCartao()">Cartão de crédito</button>
                    </div>

                    <p class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-900" x-show="mensagem" x-text="mensagem" role="alert"></p>

                    {{-- PIX (RF-PAG-02) --}}
                    <div x-show="aba === 'pix'" class="cartao mt-4 space-y-4 p-5" role="tabpanel">
                        <template x-if="!pix">
                            <div class="space-y-3">
                                <p class="text-sm text-zinc-700">Pague <strong>{{ Dinheiro::formatar($cobranca->valor_centavos) }}</strong> à vista, sem acréscimo. A confirmação é automática.</p>
                                <button type="button" class="btn btn-primario w-full py-3 text-base" @click="gerarPix()" :disabled="enviando"
                                        x-text="enviando ? 'Gerando PIX…' : 'Gerar PIX'"></button>
                            </div>
                        </template>
                        <template x-if="pix">
                            <div class="space-y-3 text-center">
                                <template x-if="pix.qr"><img :src="'data:image/png;base64,' + pix.qr" alt="QR Code do PIX" class="mx-auto size-56"></template>
                                <template x-if="!pix.qr">
                                    <div class="mx-auto flex size-56 items-center justify-center rounded-xl border-2 border-dashed border-zinc-300 p-4 text-sm text-zinc-500">
                                        QR Code do simulador (não é um PIX real)
                                    </div>
                                </template>
                                <p class="text-sm text-zinc-700">Abra o app do banco, escolha PIX e leia o QR Code, ou use o código copia e cola:</p>
                                <div class="flex gap-2">
                                    <input readonly :value="pix.copia_cola" class="campo min-w-0 flex-1 font-mono text-xs" aria-label="Código PIX copia e cola">
                                    <button type="button" class="btn btn-secundario" @click="copiar()" x-text="copiado ? 'Copiado!' : 'Copiar'"></button>
                                </div>
                                <p class="flex items-center justify-center gap-2 text-sm text-zinc-600" role="status">
                                    <span class="size-2 animate-pulse rounded-full bg-emerald-500"></span> Aguardando o pagamento…
                                </p>
                                <template x-if="pix.simulador">
                                    <div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm">
                                        <p class="font-semibold text-amber-900">Simulador</p>
                                        <div class="mt-2 flex flex-wrap justify-center gap-2">
                                            <button type="button" class="btn btn-primario" @click="simular('aprovado')">Simular PIX pago</button>
                                            <button type="button" class="btn btn-secundario" @click="simular('cancelado')">Simular PIX cancelado</button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>

                    {{-- Cartão (RF-PAG-03) --}}
                    <form x-show="aba === 'cartao'" class="cartao mt-4 space-y-4 p-5" role="tabpanel" @submit.prevent="pagarCartao()" novalidate>
                        <div>
                            <label for="parcelas" class="rotulo">Parcelas</label>
                            <select id="parcelas" x-model.number="parcelas" class="campo">
                                <template x-for="opcao in opcoes" :key="opcao.parcelas">
                                    <option :value="opcao.parcelas" x-text="rotuloParcela(opcao)"></option>
                                </template>
                            </select>
                            <p class="mt-1 text-sm text-zinc-700" x-show="opcaoEscolhida?.juros > 0">
                                Total no cartão: <strong x-text="reais(opcaoEscolhida?.total ?? 0)"></strong>
                                (juros de <span x-text="reais(opcaoEscolhida?.juros ?? 0)"></span>)
                            </p>
                        </div>

                        @if ($simulador)
                            <div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm">
                                <p class="font-semibold text-amber-900">Simulador: nenhum cartão real é usado.</p>
                                <label class="mt-2 flex items-center gap-2">Resultado:
                                    <select x-model="resultado" class="campo w-auto py-1">
                                        <option value="aprovado">Aprovado</option>
                                        <option value="recusado">Recusado</option>
                                    </select>
                                </label>
                            </div>
                        @else
                            {{-- Campos seguros do Mercado Pago: o número do cartão não passa pelo nosso servidor. --}}
                            <div>
                                <span class="rotulo">Número do cartão</span>
                                <div id="mp-numero" class="campo h-11"></div>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div><span class="rotulo">Validade</span><div id="mp-validade" class="campo h-11"></div></div>
                                <div><span class="rotulo">Código de segurança</span><div id="mp-cvv" class="campo h-11"></div></div>
                            </div>
                            <div>
                                <label for="titular" class="rotulo">Nome impresso no cartão</label>
                                <input id="titular" x-model="titular" autocomplete="cc-name" class="campo" maxlength="60">
                            </div>
                            <div>
                                <label for="cpf" class="rotulo">CPF do titular</label>
                                <input id="cpf" x-model="cpf" inputmode="numeric" maxlength="14" class="campo" placeholder="000.000.000-00">
                            </div>
                        @endif

                        <button type="submit" class="btn btn-primario w-full py-3 text-base" :disabled="enviando">
                            <span x-text="enviando ? 'Enviando…' : 'Pagar ' + reais(opcaoEscolhida?.total ?? 0)"></span>
                        </button>
                    </form>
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
