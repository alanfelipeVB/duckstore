@php
    use App\Models\Reembolso;
    use App\Support\Dinheiro;
    $cores = ['pendente' => 'bg-amber-100 text-amber-900', 'concluido' => 'bg-emerald-100 text-emerald-800', 'falhou' => 'bg-red-100 text-red-800'];
@endphp

<x-layouts.admin titulo="Reembolsos">
    <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="Filtrar reembolsos">
        <a href="{{ route('admin.reembolsos.index') }}" class="selo {{ $status === null ? 'bg-vinho-700 text-white' : 'bg-zinc-200 text-zinc-800' }}">Em aberto</a>
        @foreach (Reembolso::STATUS as $chave => $rotulo)
            <a href="{{ route('admin.reembolsos.index', ['status' => $chave]) }}" class="selo {{ $status === $chave ? 'bg-vinho-700 text-white' : 'bg-zinc-200 text-zinc-800' }}">{{ $rotulo }}</a>
        @endforeach
    </nav>

    <p class="mb-4 text-sm text-zinc-600">
        Estornos pelo Mercado Pago são feitos automaticamente; os que falharem aparecem aqui para tentar de novo.
        Pagamentos feitos direto à atlética precisam ser devolvidos por vocês: registre aqui cada devolução.
    </p>

    <div class="space-y-3">
        @forelse ($reembolsos as $reembolso)
            @php $cobranca = $reembolso->cobranca; $pedidos = $cobranca->pedidos; @endphp
            <article class="cartao p-4 text-sm">
                <header class="mb-2 flex flex-wrap items-center gap-2">
                    <h2 class="text-base font-bold">{{ Dinheiro::formatar($reembolso->valor_centavos) }}</h2>
                    <span class="selo {{ $cores[$reembolso->status] ?? '' }}">{{ $reembolso->rotuloStatus() }}</span>
                    <span class="selo bg-zinc-100 text-zinc-700">{{ Reembolso::TIPOS[$reembolso->tipo] }}</span>
                    @if ($cobranca->campanha) <span class="selo bg-vinho-100 text-vinho-800">{{ $cobranca->campanha->nome }}</span> @endif
                </header>
                <p class="font-medium">{{ $cobranca->cliente->nome }} <span class="text-zinc-500">{{ $cobranca->cliente->email ?? 'sem e-mail' }}{{ $cobranca->cliente->whatsapp ? ' · '.$cobranca->cliente->whatsapp : '' }}</span></p>
                <p class="text-zinc-600">
                    Pedidos:
                    @foreach ($pedidos as $p)
                        <a href="{{ route('admin.pedidos.show', $p) }}" class="font-semibold text-vinho-700 hover:underline">{{ $p->codigo }}</a>@if (! $loop->last), @endif
                    @endforeach
                    · pago com {{ $reembolso->pagamento->rotuloMetodo() }} · {{ $reembolso->motivo }}
                </p>
                @if ($reembolso->erro) <p class="mt-1 text-red-700">Erro: {{ $reembolso->erro }} ({{ $reembolso->tentativas }} tentativa(s))</p> @endif
                @error('reembolso_'.$reembolso->id) <p class="mt-1 text-red-700" role="alert">{{ $message }}</p> @enderror

                @if ($reembolso->status === 'concluido')
                    <p class="mt-2 text-zinc-600">Concluído em {{ $reembolso->concluido_em?->format('d/m/Y') }}
                        @if ($reembolso->metodo) · {{ \App\Models\Pagamento::METODOS[$reembolso->metodo] ?? $reembolso->metodo }} @endif
                        @if ($reembolso->registradoPor) · por {{ $reembolso->registradoPor->nome }} @endif
                        @if ($reembolso->comprovante) · <a href="{{ route('admin.reembolsos.comprovante', $reembolso) }}" target="_blank" class="font-semibold text-vinho-700 hover:underline">comprovante ↗</a> @endif
                    </p>
                @elseif ($reembolso->tipo === 'automatico' && $reembolso->status === 'falhou')
                    <form method="POST" action="{{ route('admin.reembolsos.tentar', $reembolso) }}" class="mt-3">
                        @csrf @method('PATCH')
                        <button class="btn btn-secundario">Tentar de novo</button>
                    </form>
                @elseif ($reembolso->tipo === 'automatico')
                    <p class="mt-2 text-zinc-600">Enviado ao Mercado Pago, aguardando confirmação.</p>
                @else
                    <form method="POST" action="{{ route('admin.reembolsos.concluir', $reembolso) }}" enctype="multipart/form-data" class="mt-3 grid gap-3 sm:grid-cols-4 sm:items-end"
                          onsubmit="return confirm('Confirmar que {{ Dinheiro::formatar($reembolso->valor_centavos) }} foram devolvidos ao cliente?')">
                        @csrf @method('PATCH')
                        <div>
                            <label for="metodo-{{ $reembolso->id }}" class="rotulo">Devolvido por</label>
                            <select id="metodo-{{ $reembolso->id }}" name="metodo" class="campo" required>
                                @foreach ($metodos as $chave => $rotulo)
                                    <option value="{{ $chave }}">{{ $rotulo }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="data-{{ $reembolso->id }}" class="rotulo">Data</label>
                            <input id="data-{{ $reembolso->id }}" name="devolvido_em" type="date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="campo" required>
                        </div>
                        <div>
                            <label for="comprovante-{{ $reembolso->id }}" class="rotulo">Comprovante (opcional)</label>
                            <input id="comprovante-{{ $reembolso->id }}" name="comprovante" type="file" accept=".jpg,.jpeg,.png,.pdf" class="campo">
                        </div>
                        <button class="btn btn-primario">Registrar devolução</button>
                    </form>
                @endif
            </article>
        @empty
            <div class="cartao flex flex-col items-center gap-2 p-10 text-center">
                <x-loja.patao humor="feliz" class="size-24" />
                <p class="font-semibold">Nenhum reembolso {{ $status ? mb_strtolower(Reembolso::STATUS[$status]) : 'em aberto' }}</p>
            </div>
        @endforelse
    </div>

    <div class="mt-4">{{ $reembolsos->links() }}</div>
</x-layouts.admin>
