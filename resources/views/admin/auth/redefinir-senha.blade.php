<x-layouts.acesso :titulo="$convite ? 'Criar minha senha' : 'Nova senha'">
    <form method="POST" action="{{ route('admin.senha.salvar') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        @if ($convite)
            <input type="hidden" name="convite" value="1">
        @endif

        <x-campo nome="email" rotulo="E-mail" tipo="email" :valor="$email" autocomplete="username" required />
        <x-campo nome="password" rotulo="Nova senha" tipo="password" autocomplete="new-password" required autofocus
                 ajuda="Mínimo de 10 caracteres, com letras maiúsculas, minúsculas e números." />
        <x-campo nome="password_confirmation" rotulo="Repita a nova senha" tipo="password" autocomplete="new-password" required />

        <button type="submit" class="btn btn-primario w-full">Salvar senha</button>
    </form>
</x-layouts.acesso>
