@php
    $inicial = [
        'tipo' => old('tipo', 'estoque'),
        'campanha_id' => old('campanha_id') ? (int) old('campanha_id') : null,
        'linhas' => json_decode((string) old('itens', '[]'), true) ?: [],
        'ja_pago' => (bool) old('ja_pago'),
        'desconto' => old('desconto_manual', ''),
    ];
@endphp

<x-layouts.admin titulo="Venda manual">
    <form method="POST" action="{{ route('admin.vendas.store') }}" enctype="multipart/form-data" class="max-w-4xl space-y-5"
          x-data="vendaManual({ produtos: @js($produtos), campanhas: @js($campanhas), inicial: @js($inicial) })">
        @csrf
        <input type="hidden" name="itens" :value="json">

        @if ($errors->any())
            <div class="rounded-lg bg-red-50 p-3 text-sm text-red-900" role="alert">
                @error('itens') <p class="font-semibold">{{ $message }}</p> @else <p>Confira os campos destacados.</p> @enderror
            </div>
        @endif

        {{-- 1. O que foi vendido --}}
        <section class="cartao space-y-4 p-6">
            <h2 class="text-lg font-bold">1. Itens</h2>

            <fieldset class="flex flex-wrap gap-4">
                <legend class="sr-only">Tipo de venda</legend>
                <label class="flex items-center gap-2"><input type="radio" name="tipo" value="estoque" x-model="tipo" @change="recomecar()" class="accent-vinho-700"> Pronta entrega</label>
                <label class="flex items-center gap-2"><input type="radio" name="tipo" value="encomenda" x-model="tipo" @change="recomecar()" class="accent-vinho-700" :disabled="campanhas.length === 0"> Reserva de encomenda</label>
                <span x-show="campanhas.length === 0" class="text-sm text-zinc-500">(nenhuma campanha aceitando reservas)</span>
            </fieldset>

            <div x-show="tipo === 'encomenda'" x-cloak>
                <label for="campanha" class="rotulo">Campanha</label>
                <select id="campanha" name="campanha_id" x-model.number="campanhaId" @change="recomecar()" class="campo">
                    <template x-for="c in campanhas" :key="c.id">
                        <option :value="c.id" x-text="c.nome + (c.em_cobranca ? ' (em cobrança)' : ' (reservas abertas)')"></option>
                    </template>
                </select>
                <p class="mt-1 text-xs text-zinc-500" x-show="campanha && campanha.em_cobranca">Depois da Data X a cobrança já nasce aberta e o cliente recebe o link de pagamento (RN-31).</p>
            </div>

            <div class="flex gap-2">
                <label for="produto" class="sr-only">Produto</label>
                <select id="produto" x-model="escolhido" class="campo flex-1">
                    <option value="">Escolha um produto…</option>
                    <template x-for="p in disponiveis" :key="p.id">
                        <option :value="p.id" x-text="p.nome + ' — ' + p.preco_formatado"></option>
                    </template>
                </select>
                <button type="button" class="btn btn-secundario" @click="adicionar()" :disabled="!escolhido">Adicionar</button>
            </div>

            <template x-for="(linha, i) in linhas" :key="i">
                <div class="rounded-lg border border-zinc-200 p-4" x-data="{ get p() { return produto(linha.produto_id) } }">
                    <div class="mb-3 flex items-start gap-3">
                        <p class="flex-1 font-semibold" x-text="p ? p.nome : 'Produto indisponível'"></p>
                        <p class="text-sm" x-text="reais(unitario(linha) * (parseInt(linha.quantidade) || 0))"></p>
                        <button type="button" class="text-sm font-semibold text-red-700 hover:underline" @click="remover(i)">Remover</button>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-3" x-show="p">
                        <template x-if="p && !p.eh_kit && p.variacoes.length > 1">
                            <div class="sm:col-span-2">
                                <label class="rotulo" :for="'variacao-' + i">Opção</label>
                                <select :id="'variacao-' + i" x-model.number="linha.variacao_id" class="campo">
                                    <option value="">Escolha…</option>
                                    <template x-for="v in p.variacoes" :key="v.id">
                                        <option :value="v.id" x-text="v.descricao + ' — ' + reais(v.preco) + (v.disponivel !== null ? ' (' + v.disponivel + ' em estoque)' : '')" :disabled="v.disponivel === 0"></option>
                                    </template>
                                </select>
                            </div>
                        </template>
                        <template x-if="p && p.eh_kit">
                            <div class="grid gap-3 sm:col-span-2 sm:grid-cols-2">
                                <template x-for="(peca, j) in p.pecas" :key="j">
                                    <div>
                                        <label class="rotulo" :for="'peca-' + i + '-' + j" x-text="peca.nome"></label>
                                        <select :id="'peca-' + i + '-' + j" x-model.number="linha.pecas[j]" class="campo">
                                            <option value="">Escolha…</option>
                                            <template x-for="v in peca.variacoes" :key="v.id">
                                                <option :value="v.id" x-text="v.descricao + (v.disponivel !== null ? ' (' + v.disponivel + ' em estoque)' : '')" :disabled="v.disponivel === 0"></option>
                                            </template>
                                        </select>
                                    </div>
                                </template>
                            </div>
                        </template>
                        <div>
                            <label class="rotulo" :for="'qtd-' + i">Quantidade</label>
                            <input type="number" min="1" max="10" :id="'qtd-' + i" x-model="linha.quantidade" class="campo">
                        </div>
                    </div>
                    <template x-if="p && p.campos.length">
                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                            <template x-for="c in p.campos" :key="c.id">
                                <div>
                                    <label class="rotulo" :for="'pers-' + i + '-' + c.id" x-text="c.rotulo + (c.obrigatorio ? '' : ' (opcional)')"></label>
                                    <input :id="'pers-' + i + '-' + c.id" x-model="linha.personalizacao[c.id]" class="campo"
                                           :type="c.tipo === 'numero' ? 'number' : 'text'" :maxlength="c.max || 60" :min="c.minimo" :max="c.maximo">
                                </div>
                            </template>
                            <p class="text-xs text-zinc-500 sm:col-span-2" x-show="p.acrescimo" x-text="'Personalizar acrescenta ' + reais(p.acrescimo) + ' por peça.'"></p>
                        </div>
                    </template>
                </div>
            </template>
            <p x-show="linhas.length === 0" class="text-sm text-zinc-500">Nenhum item adicionado.</p>
        </section>

        {{-- 2. Cliente --}}
        <section class="cartao space-y-4 p-6">
            <h2 class="text-lg font-bold">2. Cliente</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-campo nome="nome" rotulo="Nome" required maxlength="120" autocomplete="off" />
                <x-campo nome="email" rotulo="E-mail (opcional)" tipo="email" maxlength="254" autocomplete="off"
                         ajuda="Com e-mail, o cliente recebe o comprovante e a compra fica no histórico dele." />
                <x-campo nome="whatsapp" rotulo="WhatsApp (opcional)" maxlength="20" inputmode="tel" autocomplete="off" />
                <div class="grid grid-cols-2 gap-3">
                    <x-campo nome="curso" rotulo="Curso (opcional)" maxlength="80" autocomplete="off" />
                    <x-campo nome="periodo" rotulo="Período (opcional)" maxlength="40" autocomplete="off" />
                </div>
            </div>
        </section>

        {{-- 3. Valores --}}
        <section class="cartao space-y-4 p-6">
            <h2 class="text-lg font-bold">3. Descontos</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                <x-campo nome="cupom" rotulo="Cupom (opcional)" maxlength="40" class="font-mono uppercase" autocomplete="off"
                         ajuda="Segue as regras do cupom (validade, limite, e-mail)." />
                <div>
                    <label for="campo-desconto_manual" class="rotulo">Desconto manual (R$)</label>
                    <input id="campo-desconto_manual" name="desconto_manual" x-model="descontoTexto" inputmode="decimal" placeholder="0,00"
                           class="campo @error('desconto_manual') campo-erro @enderror" autocomplete="off">
                    @error('desconto_manual') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div x-show="desconto > 0" x-cloak>
                    <x-campo nome="justificativa_desconto" rotulo="Justificativa do desconto" maxlength="200" autocomplete="off" />
                </div>
            </div>
            <dl class="grid max-w-xs grid-cols-2 gap-1 text-sm">
                <dt>Subtotal</dt><dd class="text-right" x-text="reais(subtotal)"></dd>
                <dt x-show="desconto > 0">Desconto manual</dt><dd x-show="desconto > 0" class="text-right" x-text="'− ' + reais(Math.min(desconto, subtotal))"></dd>
                <dt class="font-bold">Total (sem cupom)</dt><dd class="text-right font-bold" x-text="reais(total)"></dd>
            </dl>
            <p class="text-xs text-zinc-500">O cupom é aplicado ao salvar; o total final aparece no pedido.</p>
        </section>

        {{-- 4. Pagamento --}}
        <section class="cartao space-y-4 p-6">
            <h2 class="text-lg font-bold">4. Pagamento</h2>

            <label class="flex items-center gap-2" x-show="tipo === 'encomenda'" x-cloak>
                <input type="checkbox" name="ja_pago" value="1" x-model="jaPago" class="accent-vinho-700" :disabled="!campanha || !campanha.em_cobranca">
                Já pago (registrar o pagamento agora)
            </label>
            <p class="text-sm text-zinc-500" x-show="tipo === 'encomenda' && campanha && !campanha.em_cobranca" x-cloak>
                Antes da Data X o pagamento ainda não abre: a reserva fica só reservada.
            </p>

            <div class="grid gap-4 sm:grid-cols-3" x-show="tipo === 'estoque' || jaPago">
                <div>
                    <label for="campo-metodo" class="rotulo">Forma de pagamento</label>
                    <select id="campo-metodo" name="metodo" class="campo @error('metodo') campo-erro @enderror">
                        <option value="">Escolha…</option>
                        @foreach ($metodos as $chave => $rotulo)
                            <option value="{{ $chave }}" @selected(old('metodo') === $chave)>{{ $rotulo }}</option>
                        @endforeach
                    </select>
                    @error('metodo') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <x-campo nome="pago_em" rotulo="Data do pagamento" tipo="date" :valor="now()->toDateString()" :max="now()->toDateString()" />
                <div>
                    <label for="campo-comprovante" class="rotulo">Comprovante (opcional)</label>
                    <input id="campo-comprovante" name="comprovante" type="file" accept=".jpg,.jpeg,.png,.pdf" class="campo @error('comprovante') campo-erro @enderror">
                    <p class="mt-1 text-xs text-zinc-500">JPG, PNG ou PDF, até 5 MB. Só admins veem.</p>
                    @error('comprovante') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
            </div>

            <label class="flex items-center gap-2" x-show="tipo === 'estoque'">
                <input type="hidden" name="entregue" value="0">
                <input type="checkbox" name="entregue" value="1" class="accent-vinho-700" @checked(old('entregue', '1') === '1')>
                Entregue agora (desmarque se o cliente vai buscar depois: o pedido aparece na Retirada)
            </label>
        </section>

        <div class="flex items-center gap-3">
            <button class="btn btn-primario" :disabled="linhas.length === 0" x-text="tipo === 'estoque' ? 'Registrar venda' : (jaPago ? 'Registrar reserva paga' : 'Registrar reserva')">Registrar</button>
            <a href="{{ route('admin.pedidos.index') }}" class="text-sm font-semibold text-zinc-600 hover:underline">Cancelar</a>
        </div>
    </form>
</x-layouts.admin>
