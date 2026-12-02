@php $novo = ! $administrador->exists; @endphp

<x-layouts.admin :titulo="$novo ? 'Novo administrador' : 'Editar administrador'">
    <form method="POST" class="cartao max-w-xl space-y-4 p-6"
          action="{{ $novo ? route('admin.administradores.store') : route('admin.administradores.update', $administrador) }}">
        @csrf
        @unless ($novo)
            @method('PUT')
        @endunless

        <x-campo nome="nome" rotulo="Nome" :valor="$administrador->nome" required maxlength="120" />
        <x-campo nome="email" rotulo="E-mail" tipo="email" :valor="$administrador->email" required />

        @if ($novo)
            <p class="text-sm text-zinc-600">O novo administrador receberá um e-mail com um link para criar a própria senha. O link vale por 48 horas.</p>
        @endif

        <div class="flex flex-wrap gap-2 pt-2">
            <button type="submit" class="btn btn-primario">{{ $novo ? 'Cadastrar e enviar convite' : 'Salvar' }}</button>
            <a href="{{ route('admin.administradores.index') }}" class="btn btn-secundario">Cancelar</a>
        </div>
    </form>
</x-layouts.admin>
