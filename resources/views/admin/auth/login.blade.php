<x-layouts.acesso titulo="Entrar">
    <form method="POST" action="{{ route('admin.login.entrar') }}" class="space-y-4">
        @csrf
        <x-campo nome="email" rotulo="E-mail" tipo="email" autocomplete="username" required autofocus />
        <x-campo nome="password" rotulo="Senha" tipo="password" autocomplete="current-password" required />

        <label class="flex items-center gap-2 text-sm text-zinc-700">
            <input type="checkbox" name="lembrar" value="1" class="size-4 rounded border-zinc-300 accent-vinho-700">
            Manter conectado neste aparelho
        </label>

        <x-turnstile />
        <button type="submit" class="btn btn-primario w-full">Entrar</button>
    </form>

    <p class="mt-5 text-center text-sm">
        <a href="{{ route('admin.senha.esqueci') }}" class="font-medium text-vinho-700 underline-offset-4 hover:underline">Esqueci minha senha</a>
    </p>
</x-layouts.acesso>
