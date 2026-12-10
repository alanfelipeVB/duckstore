<x-layouts.acesso titulo="Esqueci minha senha">
    <p class="mb-4 text-sm text-zinc-600">Informe o seu e-mail. Se ele estiver cadastrado, enviaremos um link para você criar uma nova senha.</p>

    <form method="POST" action="{{ route('admin.senha.enviar-link') }}" class="space-y-4">
        @csrf
        <x-campo nome="email" rotulo="E-mail" tipo="email" autocomplete="username" required autofocus />
        <x-turnstile />
        <button type="submit" class="btn btn-primario w-full">Enviar link</button>
    </form>

    <p class="mt-5 text-center text-sm">
        <a href="{{ route('admin.login') }}" class="font-medium text-vinho-700 underline-offset-4 hover:underline">Voltar para o login</a>
    </p>
</x-layouts.acesso>
