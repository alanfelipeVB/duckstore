@props(['titulo'])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $titulo }} · Painel DuckStore</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen items-center justify-center bg-vinho-900 px-4 py-10 text-zinc-900 antialiased">
    <main class="w-full max-w-sm">
        <div class="mb-6 text-center text-white">
            <p class="text-3xl font-bold tracking-tight">DuckStore</p>
            <p class="text-sm text-white/70">Painel administrativo</p>
        </div>

        <div class="cartao p-6 sm:p-8">
            <h1 class="mb-5 text-xl font-bold">{{ $titulo }}</h1>

            @if (session('sucesso'))
                <div class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900" role="status">
                    {{ session('sucesso') }}
                </div>
            @endif

            {{ $slot }}
        </div>
    </main>
</body>
</html>
