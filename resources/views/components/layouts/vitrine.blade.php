{{-- Layout da loja pública (cabeçalho e rodapé). --}}
@props(['titulo' => null, 'prototipo' => false])

@php
    $config = app(App\Modulos\Conteudo\Configuracoes::class);
    $logo = App\Support\Imagens::url($config->get('logo'));
    $instagram = $config->get('contato_instagram');
    $whatsapp = $config->get('contato_whatsapp');
    $email = $config->get('contato_email');
    $horario = $config->get('retirada_horario');
    $links = [
        ['rotulo' => 'Pronta entrega', 'href' => route('prototipo.inicio').'#pronta-entrega'],
        ['rotulo' => 'Encomendas', 'href' => route('prototipo.inicio').'#encomendas'],
        ['rotulo' => 'Kits', 'href' => route('prototipo.inicio').'#kits'],
        ['rotulo' => 'Equipe', 'href' => route('prototipo.equipe')],
        ['rotulo' => 'Como funciona', 'href' => route('prototipo.pagina', 'como-funciona')],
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
    @endif
    <title>{{ $titulo ? $titulo.' · ' : '' }}DuckStore</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    {{-- Cores escolhidas no painel (valores validados como #rrggbb) --}}
    <style>{!! app(App\Modulos\Conteudo\Cores::class)->css($config->get('cor_principal'), $config->get('cor_apoio')) !!}</style>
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
                <span class="grid size-10 place-items-center overflow-hidden rounded-full bg-white">
                    @if ($logo)
                        <img src="{{ $logo }}" alt="" class="size-full object-contain">
                    @else
                        <x-loja.patao class="size-9" />
                    @endif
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
                <p class="mt-2 text-sm">{{ $config->get('retirada_local') }}{{ $horario ? ' · '.$horario : '' }}</p>
                <p class="mt-1 text-sm">Todas as peças são entregues em mãos. Não fazemos envio.</p>
            </div>
            <div>
                <h2 class="titulo text-xl text-white">Ajuda</h2>
                <ul class="mt-2 space-y-1.5 text-sm">
                    <li><a href="{{ route('prototipo.pagina', 'como-funciona') }}" class="hover:text-white">Como funciona</a></li>
                    <li><a href="{{ route('prototipo.pagina', 'termos') }}" class="hover:text-white">Termos e trocas</a></li>
                    <li><a href="{{ route('prototipo.pagina', 'privacidade') }}" class="hover:text-white">Privacidade</a></li>
                </ul>
            </div>
            <div>
                <h2 class="titulo text-xl text-white">Contato</h2>
                <ul class="mt-2 space-y-1.5 text-sm">
                    @if ($instagram)
                        <li><a href="https://instagram.com/{{ $instagram }}" target="_blank" rel="noopener" class="hover:text-white">Instagram · {{ '@'.$instagram }}</a></li>
                    @endif
                    @if ($whatsapp)
                        <li><a href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener" class="hover:text-white">WhatsApp da loja</a></li>
                    @endif
                    @if ($email)
                        <li><a href="mailto:{{ $email }}" class="hover:text-white">{{ $email }}</a></li>
                    @endif
                    @if (! $instagram && ! $whatsapp && ! $email)
                        <li class="text-white/50">Contatos ainda não informados.</li>
                    @endif
                </ul>
            </div>
        </div>
        <p class="border-t border-white/10 py-4 text-center text-xs text-white/50">Quack! Feito pela atlética, para a atlética.</p>
    </footer>

    @livewireScripts
</body>
</html>
