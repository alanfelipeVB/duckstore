@php
    use App\Support\Prototipo\Vitrine;
    $estoque = collect($produtos)->where('modelo', 'estoque');
    $encomenda = collect($produtos)->where('modelo', 'encomenda');
    $slides = [
        ['selo' => 'Reservas abertas', 'titulo' => $campanha['nome'], 'texto' => 'Seu nome bordado no peito. Reserve até '.$campanha['data_x']->translatedFormat('d \d\e F').'.', 'botao' => 'Quero reservar', 'href' => '#encomendas', 'peca' => ['jaleco', 'branca'], 'fundo' => 'bg-vinho-700'],
        ['selo' => 'Pronta entrega', 'titulo' => 'Veste a camisa do Patão', 'texto' => 'Camisetas, moletons e shorts para retirar na atlética.', 'botao' => 'Ver peças', 'href' => '#pronta-entrega', 'peca' => ['camiseta', 'vinho'], 'fundo' => 'bg-vinho-900'],
        ['selo' => 'Kits', 'titulo' => 'Kit Calouro com desconto', 'texto' => 'Camiseta + shorts por um preço especial.', 'botao' => 'Ver kits', 'href' => '#kits', 'peca' => ['shorts', 'preta'], 'fundo' => 'bg-vinho-800'],
    ];
    // Com banners cadastrados no painel, o carrossel mostra os banners; sem eles, os destaques de exemplo.
    $usarBanners = $banners->isNotEmpty();
    $total = $usarBanners ? $banners->count() : count($slides);
@endphp

<x-layouts.vitrine titulo="Início" prototipo>
    {{-- Carrossel --}}
    <section x-data="{ atual: 0, total: {{ $total }}, timer: null,
                       iniciar() { this.timer = setInterval(() => this.atual = (this.atual + 1) % this.total, 6000) },
                       ir(i) { this.atual = i; clearInterval(this.timer); this.iniciar() } }"
             x-init="iniciar()" class="relative overflow-hidden" aria-roledescription="carrossel">
        @if ($usarBanners)
            @foreach ($banners as $i => $banner)
                <div x-show="atual === {{ $i }}" @if ($i > 0) x-cloak @endif
                     x-transition:enter="transition duration-500" x-transition:enter-start="opacity-0" class="bg-vinho-900">
                    @if ($banner->link)<a href="{{ $banner->link }}" class="block">@endif
                    <picture>
                        @if ($banner->imagem_mobile)
                            <source media="(max-width: 767px)" srcset="{{ App\Support\Imagens::url($banner->imagem_mobile) }}">
                        @endif
                        <img src="{{ App\Support\Imagens::url($banner->imagem_desktop) }}" alt="{{ $banner->titulo }}"
                             class="mx-auto max-h-[70vh] w-full object-cover" @if ($i > 0) loading="lazy" @endif>
                    </picture>
                    @if ($banner->link)</a>@endif
                </div>
            @endforeach
        @else
        @foreach ($slides as $i => $slide)
            <div x-show="atual === {{ $i }}" @if ($i > 0) x-cloak @endif
                 x-transition:enter="transition duration-500" x-transition:enter-start="opacity-0"
                 class="pegadas {{ $slide['fundo'] }} text-white">
                <div class="mx-auto grid max-w-6xl items-center gap-6 px-4 pt-10 pb-14 md:grid-cols-2 md:py-16">
                    <div>
                        <span class="selo bg-(--apoio) text-(--apoio-texto)">{{ $slide['selo'] }}</span>
                        <h1 class="titulo mt-3 text-5xl sm:text-6xl lg:text-7xl">{{ $slide['titulo'] }}</h1>
                        <p class="mt-4 max-w-md text-lg text-white/85">{{ $slide['texto'] }}</p>
                        <a href="{{ $slide['href'] }}" class="btn mt-6 bg-white px-6 py-3 text-base text-vinho-800 hover:bg-vinho-50">{{ $slide['botao'] }}</a>
                    </div>
                    <div class="relative mx-auto w-56 sm:w-72 md:w-80">
                        <div class="absolute inset-4 rounded-full bg-white/10"></div>
                        <x-loja.peca :tipo="$slide['peca'][0]" :cor="$slide['peca'][1]" class="relative w-full drop-shadow-2xl" />
                    </div>
                </div>
            </div>
        @endforeach
        @endif
        <div class="absolute inset-x-0 bottom-4 flex justify-center gap-2" @if ($total < 2) hidden @endif>
            @foreach (range(0, $total - 1) as $i)
                <button type="button" @click="ir({{ $i }})" class="h-2 rounded-full transition-all"
                        :class="atual === {{ $i }} ? 'w-8 bg-white' : 'w-2 bg-white/40'" aria-label="Ir para o destaque {{ $i + 1 }}"></button>
            @endforeach
        </div>
    </section>

    {{-- Destaque da campanha com contagem regressiva até a Data X --}}
    <section id="encomendas" class="scroll-mt-20 bg-vinho-50">
        <div class="mx-auto max-w-6xl px-4 py-12">
            <div class="overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-vinho-100 md:grid md:grid-cols-5">
                <div class="p-6 md:col-span-3 md:p-10">
                    <p class="text-sm font-semibold tracking-wide text-vinho-600 uppercase">Encomenda · campanha aberta</p>
                    <h2 class="titulo mt-2 text-4xl text-vinho-800 sm:text-5xl">{{ $campanha['nome'] }}</h2>
                    <p class="mt-3 text-zinc-600">{{ $campanha['resumo'] }}</p>

                    <div x-data="{ fim: {{ $campanha['data_x']->getTimestampMs() }}, d: 0, h: 0, m: 0, s: 0,
                                   tick() { let r = Math.max(0, this.fim - Date.now()) / 1000;
                                            this.d = Math.floor(r / 86400); this.h = Math.floor(r % 86400 / 3600);
                                            this.m = Math.floor(r % 3600 / 60); this.s = Math.floor(r % 60) } }"
                         x-init="tick(); setInterval(() => tick(), 1000)" class="mt-6">
                        <p class="text-sm font-medium text-zinc-500">As reservas fecham em</p>
                        <div class="mt-2 flex gap-2 sm:gap-3">
                            @foreach (['d' => 'dias', 'h' => 'horas', 'm' => 'min', 's' => 'seg'] as $chave => $rotulo)
                                <div class="w-16 rounded-xl bg-vinho-700 py-2 text-center text-white sm:w-20">
                                    <span class="titulo block text-3xl sm:text-4xl" x-text="String({{ $chave }}).padStart(2, '0')">--</span>
                                    <span class="text-[11px] tracking-wide text-white/70 uppercase">{{ $rotulo }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <ol class="mt-6 grid gap-3 text-sm sm:grid-cols-3">
                        <li class="rounded-xl bg-zinc-50 p-3"><span class="font-semibold text-vinho-700">1. Reserve</span><br>até {{ $campanha['data_x']->format('d/m') }}, sem pagar nada agora</li>
                        <li class="rounded-xl bg-zinc-50 p-3"><span class="font-semibold text-vinho-700">2. Pague</span><br>link por e-mail, até {{ $campanha['data_y']->format('d/m') }}</li>
                        <li class="rounded-xl bg-zinc-50 p-3"><span class="font-semibold text-vinho-700">3. Retire</span><br>{{ $campanha['previsao'] }}</li>
                    </ol>
                </div>
                <div class="grid grid-cols-2 gap-3 bg-vinho-700 p-4 md:col-span-2 md:grid-cols-1 md:p-6">
                    @foreach ($encomenda as $slug => $produto)
                        <a href="{{ route('prototipo.produto', $slug) }}" class="flex flex-col items-center gap-2 rounded-2xl bg-white p-3 text-center text-zinc-900 transition hover:bg-vinho-50 md:flex-row md:text-left">
                            <x-loja.peca :tipo="$produto['tipo']" :cor="$produto['cores'][0]" class="size-24 shrink-0" />
                            <span>
                                <span class="block font-semibold">{{ $produto['nome'] }}</span>
                                <span class="text-sm font-semibold text-vinho-700">{{ Vitrine::preco($produto['preco']) }}</span>
                            </span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    {{-- Pronta entrega --}}
    <section id="pronta-entrega" class="mx-auto max-w-6xl scroll-mt-20 px-4 py-12">
        <div class="flex items-end justify-between gap-4">
            <div>
                <p class="text-sm font-semibold tracking-wide text-vinho-600 uppercase">Retire na atlética</p>
                <h2 class="titulo text-4xl text-zinc-900 sm:text-5xl">Pronta entrega</h2>
            </div>
            <a href="#" class="shrink-0 text-sm font-semibold text-vinho-700 hover:underline">Ver tudo →</a>
        </div>
        <div class="mt-6 grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4">
            @foreach ($estoque as $slug => $produto)
                <x-loja.cartao-produto :slug="$slug" :produto="$produto" />
            @endforeach
        </div>
    </section>

    {{-- Kits --}}
    <section id="kits" class="scroll-mt-20 bg-zinc-50">
        <div class="mx-auto max-w-6xl px-4 py-12">
            <h2 class="titulo text-4xl text-zinc-900 sm:text-5xl">Kits</h2>
            <div class="mt-6 grid gap-4 md:grid-cols-2">
                @foreach ($kits as $kit)
                    <div class="flex flex-col items-center gap-4 rounded-2xl border border-zinc-200 bg-white p-5 text-center sm:flex-row sm:text-left">
                        <div class="flex shrink-0 -space-x-8">
                            @foreach ($kit['pecas'] as [$tipo, $cor])
                                <div class="grid size-24 place-items-center rounded-full bg-vinho-50 ring-4 ring-white sm:size-28">
                                    <x-loja.peca :tipo="$tipo" :cor="$cor" class="size-18 sm:size-20" />
                                </div>
                            @endforeach
                        </div>
                        <div class="min-w-0">
                            <h3 class="titulo text-3xl text-vinho-800">{{ $kit['nome'] }}</h3>
                            <p class="text-sm text-zinc-600">{{ $kit['itens'] }}</p>
                            <p class="mt-2">
                                <span class="text-sm text-zinc-400 line-through">{{ Vitrine::preco($kit['de']) }}</span>
                                <span class="ml-1 text-xl font-bold whitespace-nowrap text-vinho-800">{{ Vitrine::preco($kit['preco']) }}</span>
                            </p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Chamada para a Equipe --}}
    <section id="equipe" class="mx-auto max-w-6xl scroll-mt-20 px-4 py-12">
        <div class="pegadas flex flex-col items-center gap-6 overflow-hidden rounded-3xl bg-vinho-800 p-8 text-center text-white sm:flex-row sm:text-left">
            <x-loja.patao humor="festa" tom="branco" class="balanco size-36 shrink-0" />
            <div>
                <h2 class="titulo text-4xl sm:text-5xl">Quem faz a atlética</h2>
                <p class="mt-2 max-w-xl text-white/85">Conheça a diretoria que organiza os jogos, as festas e cada peça desta loja.</p>
                <a href="{{ route('prototipo.equipe') }}" class="btn mt-5 bg-(--apoio) px-6 py-3 text-base text-(--apoio-texto) hover:opacity-90">Conhecer a equipe</a>
            </div>
        </div>
    </section>

    {{-- Atalho para os estados do Patão (só no protótipo) --}}
    <p class="pb-10 text-center text-sm text-zinc-500">
        Protótipo: veja também os <a href="{{ route('prototipo.estados') }}" class="font-semibold text-vinho-700 underline">estados do Patão</a>
        (carrinho vazio, pedido confirmado e página não encontrada).
    </p>
</x-layouts.vitrine>
