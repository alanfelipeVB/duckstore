@props(['titulo' => null])

@php
    $menu = [
        ['rota' => 'admin.painel', 'ativo' => 'admin.painel', 'rotulo' => 'Início'],
        ['rota' => 'admin.produtos.index', 'ativo' => 'admin.produtos.*', 'rotulo' => 'Produtos', 'grupo' => 'Catálogo'],
        ['rota' => 'admin.categorias.index', 'ativo' => 'admin.categorias.*', 'rotulo' => 'Categorias'],
        ['rota' => 'admin.estoque.index', 'ativo' => 'admin.estoque.*', 'rotulo' => 'Estoque', 'contador' => app(App\Modulos\Estoque\Estoque::class)->consultaEmAlerta()->count(), 'contador_rotulo' => 'variação(ões) com estoque baixo ou esgotado'],
        ['rota' => 'admin.medidas.index', 'ativo' => 'admin.medidas.*', 'rotulo' => 'Tabelas de medidas'],
        ['rota' => 'admin.pedidos.index', 'ativo' => 'admin.pedidos.*', 'rotulo' => 'Pedidos', 'grupo' => 'Vendas', 'contador' => App\Models\Pedido::query()->where('precisa_atencao', true)->count(), 'contador_rotulo' => 'pedido(s) precisando de atenção'],
        ['rota' => 'admin.retirada.index', 'ativo' => 'admin.retirada.*', 'rotulo' => 'Retirada'],
        ['rota' => 'admin.vendas.create', 'ativo' => 'admin.vendas.*', 'rotulo' => 'Venda manual'],
        ['rota' => 'admin.relatorios.index', 'ativo' => 'admin.relatorios.*', 'rotulo' => 'Relatórios'],
        ['rota' => 'admin.reembolsos.index', 'ativo' => 'admin.reembolsos.*', 'rotulo' => 'Reembolsos', 'contador' => App\Models\Reembolso::query()->emAberto()->count(), 'contador_rotulo' => 'reembolso(s) pendente(s) ou com falha'],
        ['rota' => 'admin.campanhas.index', 'ativo' => 'admin.campanhas.*', 'rotulo' => 'Campanhas'],
        ['rota' => 'admin.cupons.index', 'ativo' => 'admin.cupons.*', 'rotulo' => 'Cupons'],
        ['rota' => 'admin.parcelamento.edit', 'ativo' => 'admin.parcelamento.*', 'rotulo' => 'Parcelamento'],
        ['rota' => 'admin.pagamentos.edit', 'ativo' => 'admin.pagamentos.*', 'rotulo' => 'Pagamentos'],
        ['rota' => 'admin.emails.index', 'ativo' => 'admin.emails.*', 'rotulo' => 'E-mails', 'contador' => App\Models\Email::query()->where('status', 'falhou')->count(), 'contador_rotulo' => 'e-mail(s) que falharam'],
        ['rota' => 'admin.loja.edit', 'ativo' => 'admin.loja.*', 'rotulo' => 'Aparência e contatos', 'grupo' => 'Loja'],
        ['rota' => 'admin.banners.index', 'ativo' => 'admin.banners.*', 'rotulo' => 'Banners'],
        ['rota' => 'admin.paginas.index', 'ativo' => 'admin.paginas.*', 'rotulo' => 'Páginas'],
        ['rota' => 'admin.equipe.index', 'ativo' => 'admin.equipe.*', 'rotulo' => 'Equipe'],
        ['rota' => 'admin.administradores.index', 'grupo' => 'Acesso', 'ativo' => 'admin.administradores.*', 'rotulo' => 'Administradores'],
        ['rota' => 'admin.atividades', 'ativo' => 'admin.atividades', 'rotulo' => 'Registro de atividades'],
        ['rota' => 'admin.seguranca.edit', 'ativo' => 'admin.seguranca.*', 'rotulo' => 'Segurança e estatísticas'],
        ['rota' => 'admin.backups.index', 'ativo' => 'admin.backups.*', 'rotulo' => 'Backups'],
        ['rota' => 'admin.minha-conta', 'ativo' => 'admin.minha-conta*', 'rotulo' => 'Minha conta'],
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $titulo ? $titulo.' · ' : '' }}Painel DuckStore</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-zinc-100 text-zinc-900 antialiased" x-data="{ menuAberto: false }">
    {{-- Barra superior (celular) --}}
    <header class="sticky top-0 z-30 flex items-center justify-between bg-vinho-900 px-4 py-3 text-white lg:hidden">
        <a href="{{ route('admin.painel') }}" class="text-lg font-bold tracking-tight">DuckStore <span class="font-normal text-white/60">painel</span></a>
        <button type="button" class="rounded-md p-2 hover:bg-white/10" @click="menuAberto = !menuAberto"
                :aria-expanded="menuAberto" aria-controls="menu-painel" aria-label="Abrir menu">
            <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path x-show="!menuAberto" stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" />
                <path x-show="menuAberto" x-cloak stroke-linecap="round" d="M6 6l12 12M18 6L6 18" />
            </svg>
        </button>
    </header>

    <div class="lg:flex">
        {{-- Menu lateral --}}
        <nav id="menu-painel"
             class="fixed inset-y-0 left-0 z-40 w-72 -translate-x-full bg-vinho-900 text-white transition-transform lg:sticky lg:top-0 lg:h-screen lg:translate-x-0"
             :class="{ 'translate-x-0': menuAberto, '-translate-x-full': !menuAberto }" aria-label="Menu do painel">
            <div class="flex h-full flex-col">
                <div class="px-6 py-6">
                    <a href="{{ route('admin.painel') }}" class="text-xl font-bold tracking-tight">DuckStore</a>
                    <p class="text-sm text-white/60">Painel administrativo</p>
                </div>

                <ul class="min-h-0 flex-1 space-y-1 overflow-y-auto px-3 pb-2">
                    @foreach ($menu as $item)
                        @php $atual = request()->routeIs($item['ativo']); @endphp
                        @isset($item['grupo'])
                            <li class="px-3 pt-4 pb-1 text-xs font-semibold tracking-wide text-white/45 uppercase">{{ $item['grupo'] }}</li>
                        @endisset
                        <li>
                            <a href="{{ route($item['rota']) }}" @if ($atual) aria-current="page" @endif
                               class="block rounded-lg px-3 py-2.5 text-sm font-medium {{ $atual ? 'bg-white/15 text-white' : 'text-white/75 hover:bg-white/10 hover:text-white' }}">
                                <span class="flex items-center justify-between gap-2">
                                    {{ $item['rotulo'] }}
                                    @if (! empty($item['contador']))
                                        <span class="rounded-full bg-[#e0b354] px-2 py-0.5 text-xs font-bold text-[#3b2606]" title="{{ $item['contador'] }} {{ $item['contador_rotulo'] }}">
                                            {{ $item['contador'] }}<span class="sr-only"> {{ $item['contador_rotulo'] }}</span>
                                        </span>
                                    @endif
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>

                <div class="border-t border-white/10 px-6 py-4">
                    <p class="truncate text-sm font-medium">{{ auth()->user()->nome }}</p>
                    <p class="truncate text-xs text-white/60">{{ auth()->user()->email }}</p>
                    <form method="POST" action="{{ route('admin.sair') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="text-sm font-semibold text-white/80 underline-offset-4 hover:text-white hover:underline">Sair</button>
                    </form>
                </div>
            </div>
        </nav>

        {{-- Fundo escuro do menu no celular --}}
        <div x-show="menuAberto" x-cloak @click="menuAberto = false" class="fixed inset-0 z-30 bg-black/40 lg:hidden"></div>

        <main class="min-w-0 flex-1 px-4 py-6 sm:px-6 lg:px-10 lg:py-10">
            <div class="mx-auto max-w-5xl">
                @if ($titulo)
                    <h1 class="mb-6 text-2xl font-bold tracking-tight text-zinc-900">{{ $titulo }}</h1>
                @endif

                @if (session('sucesso'))
                    <div class="mb-6 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900" role="status">
                        {{ session('sucesso') }}
                    </div>
                @endif
                @if (session('erro'))
                    <div class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900" role="alert">
                        {{ session('erro') }}
                    </div>
                @endif

                @error('ativo')
                    <div class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900" role="alert">{{ $message }}</div>
                @enderror

                {{ $slot }}
            </div>
        </main>
    </div>

    @livewireScripts
</body>
</html>
