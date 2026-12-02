@php
    use App\Models\Auditoria;

    $corDaAcao = fn (string $acao) => match (true) {
        in_array($acao, ['login_falhou', 'administrador_desativado', 'excluido'], true) => 'bg-red-100 text-red-800',
        in_array($acao, ['login', 'logout'], true) => 'bg-zinc-200 text-zinc-700',
        $acao === 'alterado' => 'bg-amber-100 text-amber-900',
        default => 'bg-vinho-100 text-vinho-800',
    };
    $formatarValor = fn ($valor) => match (true) {
        is_array($valor) => json_encode($valor, JSON_UNESCAPED_UNICODE),
        is_bool($valor) => $valor ? 'sim' : 'não',
        $valor === null => '—',
        default => (string) $valor,
    };
@endphp

<x-layouts.admin titulo="Registro de atividades">
    <p class="mb-4 text-sm text-zinc-600">Tudo o que é feito no painel fica registrado aqui. Estes registros não podem ser alterados nem apagados.</p>

    <form method="GET" class="cartao mb-6 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
        <div>
            <label for="usuario" class="rotulo">Administrador</label>
            <select id="usuario" name="usuario" class="campo">
                <option value="">Todos</option>
                @foreach ($usuarios as $usuario)
                    <option value="{{ $usuario->id }}" @selected((string) ($filtros['usuario'] ?? '') === (string) $usuario->id)>{{ $usuario->nome }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="acao" class="rotulo">Ação</label>
            <select id="acao" name="acao" class="campo">
                <option value="">Todas</option>
                @foreach (Auditoria::ROTULOS as $valor => $rotulo)
                    <option value="{{ $valor }}" @selected(($filtros['acao'] ?? '') === $valor)>{{ $rotulo }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="de" class="rotulo">De</label>
            <input type="date" id="de" name="de" value="{{ $filtros['de'] ?? '' }}" class="campo">
        </div>
        <div>
            <label for="ate" class="rotulo">Até</label>
            <input type="date" id="ate" name="ate" value="{{ $filtros['ate'] ?? '' }}" @class(['campo', 'campo-erro' => $errors->has('ate')])>
            @error('ate') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
        </div>
        <button type="submit" class="btn btn-secundario">Filtrar</button>
    </form>

    @if ($registros->isEmpty())
        <div class="cartao p-10 text-center text-sm text-zinc-500">Nenhuma atividade encontrada.</div>
    @else
        <ul class="cartao divide-y divide-zinc-200">
            @foreach ($registros as $registro)
                <li class="p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="selo {{ $corDaAcao($registro->acao) }}">{{ $registro->rotulo() }}</span>
                            @if ($registro->entidade_tipo)
                                <span class="text-sm text-zinc-600">{{ $registro->rotuloEntidade() }} #{{ $registro->entidade_id }}</span>
                            @endif
                        </div>
                        <time class="text-xs text-zinc-500" datetime="{{ $registro->created_at->toIso8601String() }}">
                            {{ $registro->created_at->format('d/m/Y H:i:s') }}
                        </time>
                    </div>

                    <p class="mt-1 text-sm text-zinc-600">
                        {{ $registro->usuario?->nome ?? 'Sem administrador logado' }}
                        · {{ $registro->origem === 'console' ? 'Terminal do servidor' : 'IP '.$registro->ip }}
                    </p>

                    @if ($registro->antes || $registro->depois)
                        <details class="mt-2">
                            <summary class="cursor-pointer text-sm font-medium text-vinho-700">Detalhes</summary>
                            <div class="mt-2 overflow-x-auto">
                                <table class="w-full text-left text-sm">
                                    <thead class="text-xs uppercase text-zinc-500">
                                        <tr><th class="py-1 pr-4">Campo</th><th class="py-1 pr-4">Antes</th><th class="py-1">Depois</th></tr>
                                    </thead>
                                    <tbody class="divide-y divide-zinc-100">
                                        @foreach (array_unique(array_merge(array_keys($registro->antes ?? []), array_keys($registro->depois ?? []))) as $campo)
                                            <tr>
                                                <td class="whitespace-nowrap py-1 pr-4 font-medium">{{ $campo }}</td>
                                                <td class="break-all py-1 pr-4">{{ $formatarValor(($registro->antes ?? [])[$campo] ?? null) }}</td>
                                                <td class="break-all py-1">{{ $formatarValor(($registro->depois ?? [])[$campo] ?? null) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    @endif
                </li>
            @endforeach
        </ul>

        <div class="mt-4">{{ $registros->links() }}</div>
    @endif
</x-layouts.admin>
