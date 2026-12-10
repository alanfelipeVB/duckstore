<x-layouts.vitrine titulo="Finalizar">
    <div class="mx-auto max-w-5xl px-4 py-8"
         x-data="paginaCheckout(@js(['conferir' => route('loja.carrinho.conferir'), 'finalizar' => route('loja.checkout.finalizar'), 'carrinho' => route('loja.carrinho')]))">
        <h1 class="titulo text-5xl text-zinc-900" x-text="encomenda ? 'Confirmar reserva' : 'Finalizar compra'">Finalizar compra</h1>

        @unless ($disponivel)
            <div x-show="!encomenda" class="mt-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" role="alert">
                O pagamento online está indisponível no momento. Fale com a atlética para comprar.
            </div>
        @endunless

        <div x-show="carregando" class="flex flex-col items-center gap-3 py-16 text-center" role="status">
            <x-loja.patao class="balanco size-24" />
            <p class="text-sm text-zinc-600">Conferindo seu carrinho…</p>
        </div>

        <div x-show="!carregando && !resumo.pode_finalizar" x-cloak class="mt-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <span x-text="$store.carrinho.itens.length ? 'Alguns itens do carrinho precisam de atenção.' : 'Seu carrinho está vazio.'"></span>
            <a href="{{ route('loja.carrinho') }}" class="font-semibold underline">Voltar ao carrinho</a>
        </div>

        <form x-show="!carregando && resumo.pode_finalizar" x-cloak @submit.prevent="enviar()" class="mt-6 grid gap-6 md:grid-cols-5" novalidate>
            <div class="space-y-4 md:col-span-3">
                <fieldset class="cartao space-y-4 p-5">
                    <legend class="sr-only">Seus dados</legend>
                    <h2 class="font-semibold">Seus dados</h2>
                    <template x-for="campo in campos" :key="campo.nome">
                        <div>
                            <label :for="'checkout-' + campo.nome" class="rotulo" x-text="campo.rotulo"></label>
                            <input :id="'checkout-' + campo.nome" :type="campo.tipo" :autocomplete="campo.auto" :inputmode="campo.modo"
                                   :placeholder="campo.exemplo" :maxlength="campo.max" x-model="dados[campo.nome]" required
                                   class="campo" :class="erros[campo.nome] && 'campo-erro'"
                                   :aria-invalid="!!erros[campo.nome]" :aria-describedby="erros[campo.nome] ? 'erro-' + campo.nome : null">
                            <p :id="'erro-' + campo.nome" class="mt-1 text-sm text-red-700" x-show="erros[campo.nome]" x-text="erros[campo.nome]"></p>
                        </div>
                    </template>
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" x-model="lembrar" class="mt-0.5 accent-vinho-700">
                        <span>Lembrar meus dados neste aparelho para a próxima compra</span>
                    </label>
                </fieldset>

                <fieldset class="cartao space-y-3 p-5">
                    <legend class="sr-only">Aceites</legend>
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" x-model="dados.aceite_termos" class="mt-0.5 accent-vinho-700" required>
                        <span>Li e aceito os <a href="{{ route('loja.pagina', 'termos') }}" target="_blank" class="font-semibold underline">Termos e trocas</a>
                            e a <a href="{{ route('loja.pagina', 'privacidade') }}" target="_blank" class="font-semibold underline">Política de privacidade</a>.</span>
                    </label>
                    <p class="text-sm text-red-700" x-show="erros.aceite_termos" x-text="erros.aceite_termos"></p>
                    <template x-if="encomenda">
                        <div>
                            <label class="flex items-start gap-2 text-sm">
                                <input type="checkbox" x-model="dados.aceite_sem_reembolso" class="mt-0.5 accent-vinho-700" required>
                                <span>Estou ciente de que, após o pagamento, não há reembolso nem troca (peça feita sob encomenda).</span>
                            </label>
                            <p class="text-sm text-red-700" x-show="erros.aceite_sem_reembolso" x-text="erros.aceite_sem_reembolso"></p>
                        </div>
                    </template>
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" x-model="dados.whatsapp_autorizado" class="mt-0.5 accent-vinho-700">
                        <span>Autorizo a atlética a falar comigo pelo WhatsApp sobre este pedido (opcional).</span>
                    </label>
                </fieldset>
            </div>

            <aside class="h-fit space-y-3 rounded-2xl bg-zinc-50 p-5 md:col-span-2">
                <h2 class="font-semibold">Resumo</h2>
                <ul class="space-y-2 text-sm">
                    <template x-for="(item, i) in resumo.itens" :key="i">
                        <li class="flex justify-between gap-3">
                            <span><span x-text="item.quantidade + '× ' + item.nome"></span>
                                <span class="block text-xs text-zinc-500" x-show="item.detalhe" x-text="item.detalhe"></span>
                                <template x-for="campo in (item.personalizacao ?? [])" :key="campo.rotulo">
                                    <span class="block text-xs text-vinho-800" x-text="campo.rotulo + ': ' + campo.valor"></span>
                                </template></span>
                            <span class="whitespace-nowrap" x-text="reais(item.subtotal)"></span>
                        </li>
                    </template>
                </ul>
                <dl class="space-y-1 border-t border-zinc-200 pt-3 text-sm">
                    <div class="flex justify-between"><dt>Subtotal</dt><dd x-text="reais(resumo.subtotal)"></dd></div>
                    <div class="flex justify-between text-emerald-700" x-show="resumo.desconto > 0">
                        <dt x-text="'Cupom ' + (resumo.cupom?.codigo ?? '')"></dt><dd x-text="'− ' + reais(resumo.desconto)"></dd>
                    </div>
                </dl>
                <p class="text-sm text-red-700" x-show="resumo.cupom && !resumo.cupom.valido" x-text="resumo.cupom?.mensagem"></p>
                <p class="flex items-baseline justify-between text-lg">
                    <span class="font-semibold">Total</span>
                    <span class="text-2xl font-bold text-vinho-800" x-text="reais(resumo.total)"></span>
                </p>
                <p class="text-xs text-zinc-600" x-show="!encomenda">No cartão, os juros do parcelamento aparecem na próxima tela, antes de você confirmar.</p>
                <p class="text-xs text-zinc-600" x-show="encomenda" x-cloak>Você não paga nada agora. Preço e desconto ficam garantidos; o pagamento abre quando as reservas fecharem.</p>

                <x-turnstile x-ignore />
                <p class="rounded-lg bg-red-50 p-3 text-sm text-red-900" x-show="mensagem" x-text="mensagem" role="alert"></p>

                <button type="submit" class="btn btn-primario w-full py-3 text-base" :disabled="enviando || (!encomenda && {{ $disponivel ? 'false' : 'true' }})">
                    <span x-text="enviando ? (encomenda ? 'Confirmando…' : 'Reservando suas peças…') : (encomenda ? 'Confirmar reserva' : 'Ir para o pagamento')"></span>
                </button>
                <p class="text-xs text-zinc-500" x-show="!encomenda">Suas peças ficam reservadas por 30 minutos para você pagar com PIX ou cartão. Retirada em mãos na atlética.</p>
            </aside>
        </form>
    </div>
</x-layouts.vitrine>
