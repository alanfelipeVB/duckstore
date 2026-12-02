@php
    use App\Support\Prototipo\Vitrine;
    $encomenda = $produto['modelo'] === 'encomenda';
    $disponivel = Vitrine::disponivel($produto);
    $primeiroTamanho = collect($produto['tamanhos'])->filter(fn ($q) => $q === null || $q > 0)->keys()->first();
    $personalizacao = $produto['personalizacao'] ?? [];
@endphp

<x-layouts.vitrine :titulo="$produto['nome']" prototipo>
    <div class="mx-auto max-w-6xl px-4 py-6 md:py-10"
         x-data="{
            cor: @js($produto['cores'][0]),
            tamanho: @js($primeiroTamanho),
            qtd: 1,
            medidas: false,
            adicionado: false,
            campos: @js(array_fill(0, count($personalizacao), '')),
            acrescimos: @js(array_column($personalizacao, 'acrescimo')),
            get total() {
                let extra = this.campos.reduce((soma, valor, i) => soma + (valor.trim() ? this.acrescimos[i] : 0), 0);
                return ({{ $produto['preco'] }} + extra) * this.qtd;
            },
            reais(c) { return (c / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }) },
            adicionar() { $dispatch('carrinho', this.qtd); this.adicionado = true; setTimeout(() => this.adicionado = false, 2500) },
         }">

        <nav class="mb-4 text-sm text-zinc-500" aria-label="Você está em">
            <a href="{{ route('prototipo.inicio') }}" class="hover:text-vinho-700">Início</a>
            <span class="mx-1">/</span>
            <a href="{{ route('prototipo.inicio') }}#{{ $encomenda ? 'encomendas' : 'pronta-entrega' }}" class="hover:text-vinho-700">{{ $encomenda ? 'Encomendas' : 'Pronta entrega' }}</a>
            <span class="mx-1">/</span>
            <span class="text-zinc-800">{{ $produto['nome'] }}</span>
        </nav>

        <div class="grid gap-8 md:grid-cols-2 md:gap-12">
            {{-- Galeria por cor --}}
            <div>
                <div class="relative aspect-square overflow-hidden rounded-3xl bg-vinho-50 p-10">
                    @foreach ($produto['cores'] as $cor)
                        <div x-show="cor === @js($cor)" @if (! $loop->first) x-cloak @endif x-transition.opacity class="size-full">
                            <x-loja.peca :tipo="$produto['tipo']" :cor="$cor" class="size-full {{ $disponivel ? '' : 'opacity-40 grayscale' }}" />
                        </div>
                    @endforeach
                    @if ($encomenda)
                        <span class="selo absolute top-4 left-4 bg-vinho-700 text-white">Encomenda</span>
                    @elseif (! $disponivel)
                        <span class="selo absolute top-4 left-4 bg-zinc-800 text-white">Esgotado</span>
                    @endif
                </div>
                <div class="mt-3 flex gap-3">
                    @foreach ($produto['cores'] as $cor)
                        <button type="button" @click="cor = @js($cor)" class="size-20 rounded-xl bg-vinho-50 p-2 ring-2 transition"
                                :class="cor === @js($cor) ? 'ring-vinho-700' : 'ring-transparent hover:ring-vinho-200'"
                                aria-label="Ver na cor {{ Vitrine::CORES[$cor]['nome'] }}">
                            <x-loja.peca :tipo="$produto['tipo']" :cor="$cor" class="size-full" />
                        </button>
                    @endforeach
                </div>
            </div>

            {{-- Informações e compra --}}
            <div>
                <p class="text-sm font-semibold tracking-wide text-vinho-600 uppercase">{{ $produto['categoria'] }}</p>
                <h1 class="titulo mt-1 text-5xl text-zinc-900 sm:text-6xl">{{ $produto['nome'] }}</h1>

                <div class="mt-4">
                    <p class="text-3xl font-bold text-vinho-800" x-text="reais(total)">{{ Vitrine::preco($produto['preco']) }}</p>
                    <p class="mt-1 text-sm text-zinc-600">À vista no PIX ou em até 6x no cartão (com juros).</p>
                </div>

                @if ($encomenda)
                    <div class="mt-5 rounded-2xl border border-vinho-200 bg-vinho-50 p-4">
                        <p class="font-semibold text-vinho-800">{{ $campanha['nome'] }}</p>
                        <ul class="mt-2 space-y-1.5 text-sm text-zinc-700">
                            <li><span class="font-semibold">Reservas até:</span> {{ $campanha['data_x']->translatedFormat('d/m (l), H\hi') }}</li>
                            <li><span class="font-semibold">Pagamento até:</span> {{ $campanha['data_y']->translatedFormat('d/m (l)') }}, pelo link que chega no seu e-mail</li>
                            <li><span class="font-semibold">Previsão de retirada:</span> {{ $campanha['previsao'] }}</li>
                        </ul>
                        <p class="mt-3 text-xs text-zinc-600">Peça feita sob encomenda: depois de pago, não há troca nem reembolso. O preço da reserva fica garantido.</p>
                    </div>
                @endif

                {{-- Cor --}}
                <div class="mt-6">
                    <p class="text-sm font-semibold text-zinc-800">Cor: <span class="font-normal" x-text="@js(collect(Vitrine::CORES)->map->nome)[cor]"></span></p>
                    <div class="mt-2 flex gap-2">
                        @foreach ($produto['cores'] as $cor)
                            <button type="button" @click="cor = @js($cor)" class="size-9 rounded-full border border-zinc-300 ring-2 ring-offset-2 transition"
                                    :class="cor === @js($cor) ? 'ring-vinho-700' : 'ring-transparent'"
                                    style="background: {{ Vitrine::CORES[$cor]['hex'] }}" aria-label="{{ Vitrine::CORES[$cor]['nome'] }}"></button>
                        @endforeach
                    </div>
                </div>

                {{-- Tamanho --}}
                <div class="mt-5">
                    <div class="flex items-center justify-between">
                        <p class="text-sm font-semibold text-zinc-800">Tamanho</p>
                        <button type="button" @click="medidas = true" class="text-sm font-semibold text-vinho-700 underline">Tabela de medidas</button>
                    </div>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($produto['tamanhos'] as $tamanho => $quantidade)
                            @php $esgotado = $quantidade === 0; @endphp
                            <button type="button" @click="tamanho = @js($tamanho)" @disabled($esgotado)
                                    class="min-w-12 rounded-lg border px-3 py-2.5 text-sm font-semibold transition disabled:cursor-not-allowed disabled:border-zinc-200 disabled:text-zinc-300 disabled:line-through"
                                    :class="tamanho === @js($tamanho) ? 'border-vinho-700 bg-vinho-700 text-white' : 'border-zinc-300 hover:border-vinho-400'">
                                {{ $tamanho }}
                            </button>
                        @endforeach
                    </div>
                    @if (! $encomenda)
                        <p class="mt-2 h-5 text-sm font-medium text-amber-700"
                           x-text="({{ json_encode($produto['tamanhos']) }})[tamanho] <= 3 ? 'Últimas unidades: restam ' + ({{ json_encode($produto['tamanhos']) }})[tamanho] : ''"></p>
                    @endif
                </div>

                {{-- Personalização (só encomenda) --}}
                @foreach ($personalizacao as $i => $campo)
                    <div class="mt-4">
                        <label for="campo-{{ $i }}" class="rotulo">
                            {{ $campo['rotulo'] }}
                            @if ($campo['acrescimo'] > 0)
                                <span class="font-normal text-zinc-500">(+ {{ Vitrine::preco($campo['acrescimo']) }})</span>
                            @endif
                        </label>
                        <input id="campo-{{ $i }}" type="text" maxlength="20" x-model="campos[{{ $i }}]" class="campo" placeholder="{{ $campo['ajuda'] }}">
                    </div>
                @endforeach

                {{-- Quantidade e botão --}}
                <div class="mt-6 flex gap-3">
                    <div class="flex items-center rounded-lg border border-zinc-300">
                        <button type="button" @click="qtd = Math.max(1, qtd - 1)" class="px-3 py-3 text-lg" aria-label="Diminuir quantidade">−</button>
                        <span class="w-8 text-center font-semibold" x-text="qtd">1</span>
                        <button type="button" @click="qtd++" class="px-3 py-3 text-lg" aria-label="Aumentar quantidade">+</button>
                    </div>
                    @if ($disponivel)
                        <button type="button" @click="adicionar()" class="btn btn-primario flex-1 py-3 text-base">
                            {{ $encomenda ? 'Reservar' : 'Adicionar ao carrinho' }}
                        </button>
                    @else
                        <button type="button" disabled class="btn flex-1 bg-zinc-200 py-3 text-base text-zinc-500">Esgotado</button>
                    @endif
                </div>

                <div x-show="adicionado" x-cloak x-transition class="mt-3 flex items-center gap-3 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800">
                    <x-loja.patao humor="festa" class="size-10 shrink-0" />
                    <span>Quack! {{ $encomenda ? 'Reserva adicionada ao carrinho.' : 'Peça adicionada ao carrinho.' }}</span>
                </div>

                <div class="mt-8 space-y-4 border-t border-zinc-200 pt-6 text-sm text-zinc-700">
                    <p>{{ $produto['descricao'] }}</p>
                    <p class="flex gap-2">
                        <svg class="size-5 shrink-0 text-vinho-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21Zm0-9a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z" /></svg>
                        Retirada em mãos na sala da atlética. Você recebe um e-mail quando estiver pronto.
                    </p>
                </div>
            </div>
        </div>

        {{-- Tabela de medidas --}}
        <div x-show="medidas" x-cloak class="fixed inset-0 z-50 grid place-items-end bg-black/50 sm:place-items-center" @keydown.escape.window="medidas = false">
            <div @click.outside="medidas = false" x-show="medidas" x-transition
                 class="w-full rounded-t-3xl bg-white p-6 sm:max-w-md sm:rounded-3xl" role="dialog" aria-modal="true" aria-labelledby="titulo-medidas">
                <div class="flex items-center justify-between">
                    <h2 id="titulo-medidas" class="titulo text-3xl text-vinho-800">Tabela de medidas</h2>
                    <button type="button" @click="medidas = false" class="rounded-md p-1 text-2xl leading-none text-zinc-500" aria-label="Fechar">×</button>
                </div>
                <table class="mt-4 w-full text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-left text-zinc-500">
                            <th class="py-2 font-semibold">Tamanho</th>
                            @foreach ($medidas['colunas'] as $coluna)
                                <th class="py-2 font-semibold">{{ $coluna }} (cm)</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($medidas['linhas'] as $tamanho => $valores)
                            <tr class="border-b border-zinc-100">
                                <td class="py-2 font-semibold">{{ $tamanho }}</td>
                                @foreach ($valores as $valor)
                                    <td class="py-2">{{ $valor }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="mt-3 text-xs text-zinc-500">Medidas da peça estendida. Pode variar até 2 cm.</p>
            </div>
        </div>
    </div>

    {{-- Outras peças --}}
    <section class="bg-zinc-50">
        <div class="mx-auto max-w-6xl px-4 py-10">
            <h2 class="titulo text-3xl text-zinc-900 sm:text-4xl">Você também pode gostar</h2>
            <div class="mt-5 grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4">
                @foreach ($relacionados as $slugRelacionado => $relacionado)
                    <x-loja.cartao-produto :slug="$slugRelacionado" :produto="$relacionado" />
                @endforeach
            </div>
        </div>
    </section>
</x-layouts.vitrine>
