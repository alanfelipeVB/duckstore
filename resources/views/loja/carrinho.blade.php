<x-layouts.vitrine titulo="Carrinho">
    <div class="mx-auto max-w-4xl px-4 py-8" x-data="paginaCarrinho(@js(route('loja.carrinho.conferir')))">
        <h1 class="titulo text-5xl text-zinc-900">Carrinho</h1>

        {{-- Carregando --}}
        <div x-show="carregando" class="flex flex-col items-center gap-3 py-16 text-center" role="status">
            <x-loja.patao class="balanco size-24" />
            <p class="text-sm text-zinc-600">O Patão está conferindo suas peças…</p>
        </div>

        <div x-show="!carregando" x-cloak>
            {{-- Vazio --}}
            <div x-show="!$store.carrinho.itens.length" class="flex flex-col items-center gap-3 py-16 text-center">
                <x-loja.patao humor="triste" class="size-36" />
                <p class="titulo text-4xl text-vinho-800">Carrinho vazio</p>
                <p class="max-w-sm text-zinc-600">O Patão procurou, mas não achou nada aqui. Que tal dar uma olhada nas peças?</p>
                <a href="{{ route('loja.pronta-entrega') }}" class="btn btn-primario mt-2 px-6 py-3 text-base">Ver pronta entrega</a>
            </div>

            <div x-show="falhou" class="mt-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-900" role="alert">
                Não conseguimos conferir o carrinho agora. Verifique sua internet e
                <button type="button" @click="conferir()" class="font-semibold underline">tente de novo</button>.
            </div>

            <div x-show="$store.carrinho.itens.length && !falhou" class="mt-6 grid gap-6 md:grid-cols-3">
                <ul class="divide-y divide-zinc-200 rounded-2xl border border-zinc-200 md:col-span-2">
                    <template x-for="linha in linhas" :key="linha.chave">
                        <li class="flex gap-3 p-4">
                            <a :href="linha.url ?? '#'" class="size-20 shrink-0 overflow-hidden rounded-xl bg-vinho-50">
                                <template x-if="linha.foto"><img :src="linha.foto" alt="" class="size-full object-cover"></template>
                            </a>
                            <div class="min-w-0 flex-1">
                                <a :href="linha.url ?? '#'" class="font-semibold hover:text-vinho-700" x-text="linha.nome"></a>
                                <p class="text-sm text-zinc-600" x-show="linha.detalhe" x-text="linha.detalhe"></p>
                                <template x-for="campo in (linha.personalizacao ?? [])" :key="campo.rotulo">
                                    <p class="text-xs text-vinho-800"><span x-text="campo.rotulo"></span>: <strong x-text="campo.valor"></strong></p>
                                </template>
                                <p class="mt-1 text-sm font-medium text-red-700" x-show="linha.erro" x-text="linha.erro"></p>
                                <div class="mt-2 flex flex-wrap items-center gap-3">
                                    <div class="flex items-center rounded-lg border border-zinc-300">
                                        <button type="button" class="px-2.5 py-1.5" @click="$store.carrinho.alterar(linha.chave, linha.quantidade - 1)"
                                                :disabled="linha.quantidade <= 1" :aria-label="'Diminuir quantidade de ' + linha.nome">−</button>
                                        <span class="w-7 text-center text-sm font-semibold" x-text="linha.quantidade"></span>
                                        <button type="button" class="px-2.5 py-1.5" @click="$store.carrinho.alterar(linha.chave, linha.quantidade + 1)"
                                                :disabled="linha.quantidade >= 10" :aria-label="'Aumentar quantidade de ' + linha.nome">+</button>
                                    </div>
                                    <button type="button" class="text-sm font-semibold text-red-700 hover:underline" @click="$store.carrinho.remover(linha.chave)">Remover</button>
                                </div>
                            </div>
                            <p class="font-bold whitespace-nowrap text-vinho-800" x-show="linha.ok" x-text="reais(linha.subtotal)"></p>
                        </li>
                    </template>
                </ul>

                <aside class="h-fit rounded-2xl bg-zinc-50 p-5">
                    {{-- Cupom (prévia; o checkout confere de novo, inclusive as regras por e-mail) --}}
                    <div class="mb-4 border-b border-zinc-200 pb-4">
                        <template x-if="!$store.carrinho.cupom">
                            <form @submit.prevent="aplicar()" class="flex gap-2">
                                <label for="cupom" class="sr-only">Cupom de desconto</label>
                                <input id="cupom" x-model="codigo" maxlength="40" placeholder="Cupom de desconto" autocomplete="off"
                                       class="campo min-w-0 flex-1 uppercase placeholder:normal-case">
                                <button type="submit" class="btn btn-secundario">Aplicar</button>
                            </form>
                        </template>
                        <template x-if="$store.carrinho.cupom">
                            <div class="text-sm">
                                <div class="flex items-center justify-between gap-2">
                                    <span>Cupom <strong x-text="$store.carrinho.cupom"></strong></span>
                                    <button type="button" class="font-semibold text-zinc-600 hover:underline" @click="$store.carrinho.aplicarCupom('')">Remover</button>
                                </div>
                                <p class="mt-1" :class="resposta.cupom?.valido ? 'text-emerald-700' : 'text-red-700'" x-show="resposta.cupom"
                                   x-text="resposta.cupom?.valido ? (resposta.cupom.mensagem ?? 'Cupom aplicado!') : resposta.cupom?.mensagem" aria-live="polite"></p>
                            </div>
                        </template>
                    </div>

                    <dl class="space-y-1 text-sm">
                        <div class="flex justify-between" x-show="resposta.desconto > 0">
                            <dt>Subtotal</dt><dd x-text="reais(resposta.subtotal)"></dd>
                        </div>
                        <div class="flex justify-between text-emerald-700" x-show="resposta.desconto > 0">
                            <dt>Desconto do cupom</dt><dd x-text="'− ' + reais(resposta.desconto)"></dd>
                        </div>
                    </dl>
                    <p class="mt-2 flex items-baseline justify-between text-lg">
                        <span class="font-semibold">Total</span>
                        <span class="text-2xl font-bold text-vinho-800" x-text="reais(resposta.total)"></span>
                    </p>
                    <p class="text-right text-xs text-zinc-600" x-show="resposta.parcelamento"
                       x-text="resposta.parcelamento ? 'ou até ' + resposta.parcelamento.parcelas + 'x de ' + reais(resposta.parcelamento.valor_parcela) + ' no cartão (com juros)' : ''"></p>
                    <p class="mt-2 text-sm text-amber-800" x-show="resposta.aviso" x-text="resposta.aviso"></p>
                    <p class="mt-2 text-sm text-amber-800" x-show="!resposta.aviso && !resposta.pode_finalizar">Resolva os itens marcados em vermelho para continuar.</p>
                    <a href="{{ route('loja.checkout') }}" class="btn btn-primario mt-4 w-full py-3 text-base"
                       x-show="resposta.pode_finalizar" x-text="resposta.tipo === 'encomenda' ? 'Continuar para a reserva' : 'Finalizar compra'"></a>
                    <button type="button" disabled class="btn btn-primario mt-4 w-full py-3 text-base opacity-60"
                            x-show="!resposta.pode_finalizar">Finalizar compra</button>
                    <p class="mt-2 text-xs text-zinc-500" x-show="resposta.campanha"
                       x-text="resposta.campanha ? 'Encomenda da campanha ' + resposta.campanha.nome + ': você não paga agora. O pagamento abre em ' + new Date(resposta.campanha.data_x).toLocaleDateString('pt-BR') + '.' : ''"></p>
                    <p class="mt-3 text-xs text-zinc-500">Retirada em mãos na atlética. Os preços e a disponibilidade são conferidos de novo ao finalizar.</p>
                    <button type="button" class="mt-4 text-sm font-semibold text-zinc-600 hover:underline"
                            @click="if (confirm('Esvaziar o carrinho?')) $store.carrinho.esvaziar()">Esvaziar carrinho</button>
                </aside>
            </div>
        </div>
    </div>
</x-layouts.vitrine>
