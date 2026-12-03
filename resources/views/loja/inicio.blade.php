@php use App\Support\Imagens; @endphp

<x-layouts.vitrine>
    {{-- Carrossel de banners (sem banners cadastrados, um destaque padrão) --}}
    @if ($banners->isNotEmpty())
        <section x-data="{ atual: 0, total: {{ $banners->count() }}, timer: null,
                           iniciar() { if (this.total > 1) this.timer = setInterval(() => this.atual = (this.atual + 1) % this.total, 6000) },
                           ir(i) { this.atual = i; clearInterval(this.timer); this.iniciar() } }"
                 x-init="iniciar()" class="relative overflow-hidden bg-vinho-900" aria-roledescription="carrossel" aria-label="Destaques">
            @foreach ($banners as $i => $banner)
                <div x-show="atual === {{ $i }}" @if ($i > 0) x-cloak @endif
                     x-transition:enter="transition duration-500" x-transition:enter-start="opacity-0"
                     aria-roledescription="slide" aria-label="{{ $i + 1 }} de {{ $banners->count() }}">
                    @if ($banner->link)<a href="{{ $banner->link }}" class="block">@endif
                    <picture>
                        @if ($banner->imagem_mobile)
                            <source media="(max-width: 767px)" srcset="{{ Imagens::url($banner->imagem_mobile) }}">
                        @endif
                        <img src="{{ Imagens::url($banner->imagem_desktop) }}" alt="{{ $banner->titulo }}"
                             class="mx-auto max-h-[70vh] w-full object-cover" @if ($i > 0) loading="lazy" @else fetchpriority="high" @endif>
                    </picture>
                    @if ($banner->link)</a>@endif
                </div>
            @endforeach
            @if ($banners->count() > 1)
                <div class="absolute inset-x-0 bottom-4 flex justify-center gap-2">
                    @foreach ($banners as $i => $banner)
                        <button type="button" @click="ir({{ $i }})" class="h-2 rounded-full transition-all"
                                :class="atual === {{ $i }} ? 'w-8 bg-white' : 'w-2 bg-white/40'" aria-label="Ir para o destaque {{ $i + 1 }}"></button>
                    @endforeach
                </div>
            @endif
        </section>
    @else
        <section class="pegadas bg-vinho-900 text-white">
            <div class="mx-auto grid max-w-6xl items-center gap-6 px-4 pt-10 pb-14 md:grid-cols-2 md:py-16">
                <div>
                    <span class="selo bg-(--apoio) text-(--apoio-texto)">Atlética de Odontologia</span>
                    <h1 class="titulo mt-3 text-5xl sm:text-6xl lg:text-7xl">Veste a camisa do Patão</h1>
                    <p class="mt-4 max-w-md text-lg text-white/85">Peças oficiais da atlética, para retirar em mãos.</p>
                    <a href="{{ route('loja.pronta-entrega') }}" class="btn mt-6 bg-white px-6 py-3 text-base text-vinho-800 hover:bg-vinho-50">Ver peças</a>
                </div>
                <div class="relative mx-auto w-56 sm:w-72 md:w-80">
                    <div class="absolute inset-4 rounded-full bg-white/10"></div>
                    <x-loja.patao humor="festa" tom="branco" class="balanco relative w-full drop-shadow-2xl" />
                </div>
            </div>
        </section>
    @endif

    {{-- Destaque da campanha de encomenda (RF-LOJ-01): contagem regressiva até a Data X --}}
    @if ($campanha && $encomendas->isNotEmpty())
        @php
            $alvo = $campanha->reservasAindaNaoAbriram() ? $campanha->reservas_abrem_em : $campanha->data_x;
            $abertas = $campanha->reservasAbertas();
        @endphp
        <section id="encomendas" class="scroll-mt-20 bg-vinho-50">
            <div class="mx-auto max-w-6xl px-4 py-12">
                <div class="flex flex-col gap-6 md:flex-row md:items-end md:justify-between">
                    <div>
                        <p class="text-sm font-semibold tracking-wide text-vinho-600 uppercase">Encomenda · {{ $abertas ? 'reservas abertas' : 'em breve' }}</p>
                        <h2 class="titulo text-4xl text-zinc-900 sm:text-5xl">{{ $campanha->nome }}</h2>
                        <p class="mt-1 max-w-xl text-sm text-zinc-600">
                            {{ $abertas ? 'Reserve agora e pague depois: preço e desconto garantidos na reserva.' : 'As reservas abrem em breve. Reserve sem pagar nada na hora.' }}
                        </p>
                    </div>
                    @if ($alvo->isFuture())
                        <div x-data="contagem(@js($alvo->toIso8601String()))" class="shrink-0 self-start text-center md:self-auto" role="timer"
                             aria-label="{{ $abertas ? 'Tempo para as reservas fecharem' : 'Tempo para as reservas abrirem' }}">
                            <p class="text-xs font-semibold text-vinho-700 uppercase">{{ $abertas ? 'Reservas fecham em' : 'Reservas abrem em' }}</p>
                            <div class="mt-1 flex gap-2">
                                <template x-for="parte in partes" :key="parte.rotulo">
                                    <div class="min-w-14 rounded-xl bg-vinho-700 px-2 py-1.5 text-white">
                                        <p class="titulo text-3xl tabular-nums" x-text="parte.valor"></p>
                                        <p class="text-[10px] uppercase" x-text="parte.rotulo"></p>
                                    </div>
                                </template>
                            </div>
                        </div>
                    @endif
                </div>
                <div class="mt-6 grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4">
                    @foreach ($encomendas as $produto)
                        <x-loja.cartao-produto :produto="$produto" />
                    @endforeach
                </div>
                <a href="{{ route('loja.encomendas') }}" class="btn btn-primario mt-6">Ver todas as encomendas</a>
            </div>
        </section>
    @endif
    {{-- Pronta entrega --}}
    @if ($prontaEntrega->isNotEmpty())
        <section id="pronta-entrega" class="mx-auto max-w-6xl scroll-mt-20 px-4 py-12">
            <div class="flex items-end justify-between gap-4">
                <div>
                    <p class="text-sm font-semibold tracking-wide text-vinho-600 uppercase">Retire na atlética</p>
                    <h2 class="titulo text-4xl text-zinc-900 sm:text-5xl">Pronta entrega</h2>
                </div>
                @if ($totalProntaEntrega > $prontaEntrega->count())
                    <a href="{{ route('loja.pronta-entrega') }}" class="shrink-0 text-sm font-semibold text-vinho-700 hover:underline">Ver tudo →</a>
                @endif
            </div>
            <div class="mt-6 grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4">
                @foreach ($prontaEntrega as $produto)
                    <x-loja.cartao-produto :produto="$produto" :carregar-ja="$loop->index < 4" />
                @endforeach
            </div>
        </section>
    @endif

    {{-- Kits --}}
    @if ($kits->isNotEmpty())
        <section id="kits" class="scroll-mt-20 bg-zinc-50">
            <div class="mx-auto max-w-6xl px-4 py-12">
                <div class="flex items-end justify-between gap-4">
                    <div>
                        <p class="text-sm font-semibold tracking-wide text-vinho-600 uppercase">Combo com preço especial</p>
                        <h2 class="titulo text-4xl text-zinc-900 sm:text-5xl">Kits</h2>
                    </div>
                    <a href="{{ route('loja.pronta-entrega', ['kits' => 1]) }}" class="shrink-0 text-sm font-semibold text-vinho-700 hover:underline">Ver kits →</a>
                </div>
                <div class="mt-6 grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4">
                    @foreach ($kits as $produto)
                        <x-loja.cartao-produto :produto="$produto" />
                    @endforeach
                </div>
            </div>
        </section>
    @endif


    @if ($prontaEntrega->isEmpty() && $kits->isEmpty() && $encomendas->isEmpty())
        <section class="mx-auto flex max-w-xl flex-col items-center px-4 py-16 text-center">
            <x-loja.patao humor="perdido" class="size-36" />
            <h2 class="titulo mt-4 text-4xl text-vinho-800">Prateleiras sendo abastecidas</h2>
            <p class="mt-2 text-zinc-600">O Patão está arrumando as peças. Volte em breve ou siga a atlética para saber das novidades.</p>
        </section>
    @endif

    {{-- Chamada para a Equipe --}}
    @if ($temEquipe)
        <section id="equipe" class="mx-auto max-w-6xl scroll-mt-20 px-4 py-12">
            <div class="pegadas flex flex-col items-center gap-6 overflow-hidden rounded-3xl bg-vinho-800 p-8 text-center text-white sm:flex-row sm:text-left">
                <x-loja.patao humor="festa" tom="branco" class="balanco size-36 shrink-0" />
                <div>
                    <h2 class="titulo text-4xl sm:text-5xl">Quem faz a atlética</h2>
                    <p class="mt-2 max-w-xl text-white/85">Conheça a diretoria que organiza os jogos, as festas e cada peça desta loja.</p>
                    <a href="{{ route('loja.equipe') }}" class="btn mt-5 bg-(--apoio) px-6 py-3 text-base text-(--apoio-texto) hover:opacity-90">Conhecer a equipe</a>
                </div>
            </div>
        </section>
    @endif
</x-layouts.vitrine>
