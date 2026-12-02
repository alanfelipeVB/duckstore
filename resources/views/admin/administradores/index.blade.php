<x-layouts.admin titulo="Administradores">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-zinc-600">Todos os administradores têm o mesmo acesso ao painel.</p>
        <a href="{{ route('admin.administradores.create') }}" class="btn btn-primario">Novo administrador</a>
    </div>

    <ul class="cartao divide-y divide-zinc-200">
        @foreach ($administradores as $administrador)
            <li class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <p class="flex flex-wrap items-center gap-2 font-semibold">
                        {{ $administrador->nome }}
                        @if ($administrador->is(auth()->user()))
                            <span class="selo bg-vinho-100 text-vinho-800">Você</span>
                        @endif
                        @unless ($administrador->ativo)
                            <span class="selo bg-zinc-200 text-zinc-700">Desativado</span>
                        @endunless
                    </p>
                    <p class="truncate text-sm text-zinc-600">{{ $administrador->email }}</p>
                    <p class="text-xs text-zinc-500">
                        Último acesso: {{ $administrador->ultimo_acesso_em?->format('d/m/Y H:i') ?? 'nunca entrou' }}
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('admin.administradores.edit', $administrador) }}" class="btn btn-secundario">Editar</a>

                    @if ($administrador->ativo && ! $administrador->is(auth()->user()))
                        <form method="POST" action="{{ route('admin.administradores.link-senha', $administrador) }}">
                            @csrf
                            <button type="submit" class="btn btn-secundario">Enviar link de senha</button>
                        </form>
                    @endif

                    @unless ($administrador->is(auth()->user()))
                        <form method="POST" action="{{ route('admin.administradores.ativo', $administrador) }}"
                              @if ($administrador->ativo) onsubmit="return confirm('Desativar o acesso de {{ e($administrador->nome) }} ao painel?')" @endif>
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="btn {{ $administrador->ativo ? 'btn-perigo' : 'btn-secundario' }}">
                                {{ $administrador->ativo ? 'Desativar' : 'Reativar' }}
                            </button>
                        </form>
                    @endunless
                </div>
            </li>
        @endforeach
    </ul>
</x-layouts.admin>
