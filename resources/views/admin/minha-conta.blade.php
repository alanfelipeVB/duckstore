<x-layouts.admin titulo="Minha conta">
    <div class="grid gap-6 lg:grid-cols-2">
        <form method="POST" action="{{ route('admin.minha-conta.dados') }}" class="cartao space-y-4 p-6">
            @csrf
            @method('PUT')
            <h2 class="text-lg font-semibold">Meus dados</h2>
            <x-campo nome="nome" rotulo="Nome" :valor="$usuario->nome" required maxlength="120" />
            <x-campo nome="email" rotulo="E-mail" tipo="email" :valor="$usuario->email" required />
            <button type="submit" class="btn btn-primario">Salvar dados</button>
        </form>

        <form method="POST" action="{{ route('admin.minha-conta.senha') }}" class="cartao space-y-4 p-6">
            @csrf
            @method('PUT')
            <h2 class="text-lg font-semibold">Alterar senha</h2>
            <x-campo nome="senha_atual" rotulo="Senha atual" tipo="password" bolsa="senha" autocomplete="current-password" required />
            <x-campo nome="password" rotulo="Nova senha" tipo="password" bolsa="senha" autocomplete="new-password" required
                     id="nova-senha" ajuda="Mínimo de 10 caracteres, com letras maiúsculas, minúsculas e números." />
            <x-campo nome="password_confirmation" rotulo="Repita a nova senha" tipo="password" bolsa="senha" autocomplete="new-password" required />
            <button type="submit" class="btn btn-primario">Alterar senha</button>
        </form>
    </div>
</x-layouts.admin>
