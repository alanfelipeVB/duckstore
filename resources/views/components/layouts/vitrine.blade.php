{{-- Layout da loja pública (cabeçalho, rodapé e, no protótipo, o seletor de opções visuais). --}}
@props(['titulo' => null, 'prototipo' => false])

@php
    $links = [
        ['rotulo' => 'Pronta entrega', 'href' => route('prototipo.inicio').'#pronta-entrega'],
        ['rotulo' => 'Encomendas', 'href' => route('prototipo.inicio').'#encomendas'],
        ['rotulo' => 'Kits', 'href' => route('prototipo.inicio').'#kits'],
        ['rotulo' => 'Equipe', 'href' => route('prototipo.inicio').'#equipe'],
        ['rotulo' => 'Como funciona', 'href' => '#'],
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="loja scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if ($prototipo)
        <meta name="robots" content="noindex, nofollow">
        <script>
            // Aplica as opções do protótipo antes de desenhar a página (evita piscar).
            document.documentElement.dataset.tipografia = localStorage.getItem('prototipo.tipografia') || 'bebas';
            document.documentElement.dataset.apoio = localStorage.getItem('prototipo.apoio') || 'dourado';
        </script>
    @endif
    <title>{{ $titulo ? $titulo.' · ' : '' }}DuckStore</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="flex min-h-screen flex-col bg-white text-zinc-900 antialiased"
      x-data="{ menuAberto: false, itens: 0 }" @carrinho.window="itens += $event.detail">

    @if ($prototipo)
        <div class="bg-zinc-900 px-4 py-1.5 text-center text-xs text-white/80">
            Protótipo para aprovação · produtos, preços e datas são fictícios
        </div>
    @endif

    {{-- Cabeçalho --}}
    <header class="sticky top-0 z-40 border-b border-vinho-800 bg-vinho-700 text-white">
        <div class="mx-auto flex max-w-6xl items-center gap-4 px-4 py-2.5">
            <button type="button" class="-ml-2 rounded-md p-2 hover:bg-white/10 md:hidden" @click="menuAberto = !menuAberto"
                    :aria-expanded="menuAberto" aria-controls="menu-loja" aria-label="Abrir menu">
                <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16" />
                </svg>
            </button>

            <a href="{{ route('prototipo.inicio') }}" class="flex items-center gap-2">
                <span class="grid size-10 place-items-center rounded-full bg-white">
                    <x-loja.patao class="size-9" />
                </span>
                <span class="titulo text-3xl">Duck<span class="text-(--apoio)">Store</span></span>
            </a>

            <nav class="ml-auto hidden items-center gap-6 text-sm font-semibold md:flex" aria-label="Principal">
                @foreach ($links as $link)
                    <a href="{{ $link['href'] }}" class="text-white/85 transition hover:text-white">{{ $link['rotulo'] }}</a>
                @endforeach
            </nav>

            <a href="#" class="relative ml-auto rounded-md p-2 hover:bg-white/10 md:ml-2" aria-label="Carrinho">
                <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 8H6.2M10 21a1 1 0 1 0 0-2 1 1 0 0 0 0 2Zm8 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" />
                </svg>
                <span x-show="itens > 0" x-cloak x-text="itens"
                      class="absolute -top-0.5 -right-0.5 grid size-5 place-items-center rounded-full bg-(--apoio) text-xs font-bold text-(--apoio-texto)"></span>
            </a>
        </div>

        <nav id="menu-loja" x-show="menuAberto" x-cloak x-transition.opacity @click.outside="menuAberto = false"
             class="border-t border-white/10 bg-vinho-800 md:hidden" aria-label="Principal">
            @foreach ($links as $link)
                <a href="{{ $link['href'] }}" @click="menuAberto = false"
                   class="block border-b border-white/5 px-5 py-3.5 font-semibold">{{ $link['rotulo'] }}</a>
            @endforeach
        </nav>
    </header>

    <main class="flex-1">
        {{ $slot }}
    </main>

    {{-- Rodapé --}}
    <footer class="pegadas bg-vinho-900 text-white/80">
        <div class="mx-auto grid max-w-6xl gap-8 px-4 py-12 sm:grid-cols-2 lg:grid-cols-4">
            <div class="sm:col-span-2 lg:col-span-1">
                <div class="flex items-center gap-2">
                    <x-loja.patao tom="branco" class="size-12" />
                    <span class="titulo text-3xl text-white">DuckStore</span>
                </div>
                <p class="mt-3 text-sm">A loja da Atlética de Odontologia da Afya FIPMoc · Montes Claros-MG.</p>
            </div>
            <div>
                <h2 class="titulo text-xl text-white">Retirada</h2>
                <p class="mt-2 text-sm">Sala da atlética · terças e quintas, 12h às 13h30 <span class="text-white/50">(exemplo)</span></p>
                <p class="mt-1 text-sm">Todas as peças são entregues em mãos. Não fazemos envio.</p>
            </div>
            <div>
                <h2 class="titulo text-xl text-white">Ajuda</h2>
                <ul class="mt-2 space-y-1.5 text-sm">
                    <li><a href="#" class="hover:text-white">Como funciona</a></li>
                    <li><a href="#" class="hover:text-white">Termos e trocas</a></li>
                    <li><a href="#" class="hover:text-white">Privacidade</a></li>
                </ul>
            </div>
            <div>
                <h2 class="titulo text-xl text-white">Contato</h2>
                <ul class="mt-2 space-y-1.5 text-sm">
                    <li><a href="#" class="hover:text-white">Instagram da atlética</a></li>
                    <li><a href="#" class="hover:text-white">WhatsApp da loja</a></li>
                    <li><a href="#" class="hover:text-white">contato@duckstore.com.br</a></li>
                </ul>
            </div>
        </div>
        <p class="border-t border-white/10 py-4 text-center text-xs text-white/50">Quack! Feito pela atlética, para a atlética.</p>
    </footer>

    @if ($prototipo)
        {{-- Seletor das opções visuais em avaliação --}}
        <div x-data="{
                aberto: localStorage.getItem('prototipo.aberto') !== 'nao',
                tipografia: document.documentElement.dataset.tipografia,
                apoio: document.documentElement.dataset.apoio,
             }"
             x-effect="document.documentElement.dataset.tipografia = tipografia; localStorage.setItem('prototipo.tipografia', tipografia);
                       document.documentElement.dataset.apoio = apoio; localStorage.setItem('prototipo.apoio', apoio);
                       localStorage.setItem('prototipo.aberto', aberto ? 'sim' : 'nao')"
             class="fixed right-3 bottom-3 z-50 w-64 rounded-xl border border-zinc-200 bg-white text-sm shadow-xl">
            <button type="button" @click="aberto = !aberto" class="flex w-full items-center justify-between px-4 py-2.5 font-semibold">
                Opções em avaliação
                <span x-text="aberto ? '–' : '+'" class="text-lg leading-none text-zinc-500"></span>
            </button>
            <div x-show="aberto" class="space-y-3 border-t border-zinc-100 px-4 pt-3 pb-4">
                <fieldset>
                    <legend class="mb-1.5 text-xs font-semibold tracking-wide text-zinc-500 uppercase">Tipografia</legend>
                    @foreach (['bebas' => 'A · Bebas Neue + Inter', 'oswald' => 'B · Oswald + Inter', 'barlow' => 'C · Barlow Condensed + Barlow'] as $valor => $rotulo)
                        <label class="flex items-center gap-2 py-0.5">
                            <input type="radio" value="{{ $valor }}" x-model="tipografia" class="accent-vinho-700"> {{ $rotulo }}
                        </label>
                    @endforeach
                </fieldset>
                <fieldset>
                    <legend class="mb-1.5 text-xs font-semibold tracking-wide text-zinc-500 uppercase">Cor de apoio</legend>
                    @foreach (['dourado' => ['Dourado', '#e0b354'], 'creme' => ['Creme', '#f3e3c3'], 'grafite' => ['Grafite', '#27272a']] as $valor => [$rotulo, $hex])
                        <label class="flex items-center gap-2 py-0.5">
                            <input type="radio" value="{{ $valor }}" x-model="apoio" class="accent-vinho-700">
                            <span class="size-4 rounded-full border border-zinc-300" style="background: {{ $hex }}"></span> {{ $rotulo }}
                        </label>
                    @endforeach
                </fieldset>
            </div>
        </div>
    @endif

    @livewireScripts
</body>
</html>
