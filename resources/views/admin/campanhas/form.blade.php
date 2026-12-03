@php
    use App\Support\Dinheiro;
    $novo = ! $campanha->exists;
    $datas = $novo || $campanha->datasEditaveis();
    $data = fn ($valor) => $valor?->format('Y-m-d\TH:i');
@endphp

<x-layouts.admin :titulo="$novo ? 'Nova campanha' : $campanha->nome">
    @unless ($novo)
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.campanhas.index') }}" class="text-sm font-semibold text-vinho-700 hover:underline">← Campanhas</a>
            <span class="selo bg-zinc-200 text-zinc-800">{{ $campanha->rotuloStatus() }}</span>
            @if ($campanha->status === 'aberta')
                <span class="selo bg-emerald-100 text-emerald-800">{{ $campanha->reservasAbertas() ? 'Reservas abertas' : ($campanha->reservasAindaNaoAbriram() ? 'Reservas abrem em '.$campanha->reservas_abrem_em->format('d/m H:i') : 'Reservas encerradas') }}</span>
                <a href="{{ route('loja.encomendas') }}#campanha-{{ $campanha->slug }}" target="_blank" class="text-sm font-semibold text-vinho-700 hover:underline">Ver na loja ↗</a>
            @endif
        </div>
    @endunless

    @error('nome')
        @unless ($novo)
            <p class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-900" role="alert">{{ $message }}</p>
        @endunless
    @enderror

    <div class="grid gap-4 lg:grid-cols-3">
        <form method="POST" class="cartao space-y-5 p-6 lg:col-span-2"
              action="{{ $novo ? route('admin.campanhas.store') : route('admin.campanhas.update', $campanha) }}">
            @csrf
            @unless ($novo)
                @method('PUT')
            @endunless

            <x-campo nome="nome" rotulo="Nome da campanha" :valor="$campanha->nome" required maxlength="120" ajuda="Ex.: Moletons 2027.1" />

            <div>
                <label for="campo-descricao" class="rotulo">Descrição (opcional)</label>
                <textarea id="campo-descricao" name="descricao" rows="3" maxlength="3000" class="campo">{{ old('descricao', $campanha->descricao) }}</textarea>
            </div>

            <fieldset class="space-y-3">
                <legend class="rotulo">Datas</legend>
                @if ($datas)
                    <div class="grid gap-4 sm:grid-cols-3">
                        <x-campo nome="reservas_abrem_em" rotulo="Reservas abrem em" tipo="datetime-local" :valor="$data($campanha->reservas_abrem_em)" required />
                        <x-campo nome="data_x" rotulo="Data X (fim das reservas)" tipo="datetime-local" :valor="$data($campanha->data_x)" required />
                        <x-campo nome="data_y" rotulo="Data Y (fim do pagamento)" tipo="datetime-local" :valor="$data($campanha->data_y)" required />
                    </div>
                    <p class="text-xs text-zinc-500">Na Data X as reservas fecham, os preços travam e o pagamento abre. Depois dela, as datas não mudam aqui.</p>
                @else
                    <dl class="grid gap-3 rounded-lg bg-zinc-50 p-3 text-sm sm:grid-cols-3">
                        <div><dt class="text-zinc-500">Reservas abriram</dt><dd class="font-semibold">{{ $campanha->reservas_abrem_em->format('d/m/Y H:i') }}</dd></div>
                        <div><dt class="text-zinc-500">Data X</dt><dd class="font-semibold">{{ $campanha->data_x->format('d/m/Y H:i') }}</dd></div>
                        <div><dt class="text-zinc-500">Data Y</dt><dd class="font-semibold">{{ $campanha->data_y->format('d/m/Y H:i') }}</dd></div>
                    </dl>
                @endif
            </fieldset>

            <div class="grid gap-4 sm:grid-cols-3">
                <x-campo nome="previsao_entrega" rotulo="Previsão de entrega (opcional)" :valor="$campanha->previsao_entrega" maxlength="120" ajuda="Texto livre. Ex.: fim de março" />
                <x-campo nome="local_retirada" rotulo="Local de retirada (opcional)" :valor="$campanha->local_retirada" maxlength="200" ajuda="Vazio: usa o padrão da loja." />
                <x-campo nome="horario_retirada" rotulo="Horário de retirada (opcional)" :valor="$campanha->horario_retirada" maxlength="200" />
            </div>

            <button type="submit" class="btn btn-primario">{{ $novo ? 'Criar campanha' : 'Salvar' }}</button>
        </form>

        @unless ($novo)
            <aside class="space-y-4">
                <section class="cartao space-y-3 p-5 text-sm">
                    <h2 class="font-semibold">Publicação</h2>
                    @if ($campanha->status === 'rascunho')
                        <p class="text-zinc-600">Rascunho não aparece na loja. Publique quando os produtos estiverem prontos.</p>
                        @error('data_x') <p class="text-red-700">{{ $message }}</p> @enderror
                        <form method="POST" action="{{ route('admin.campanhas.publicar', $campanha) }}">
                            @csrf @method('PATCH')
                            <button class="btn btn-primario w-full">Publicar campanha</button>
                        </form>
                        @if ($campanha->produtos->isEmpty() && $reservas === 0)
                            <form method="POST" action="{{ route('admin.campanhas.destroy', $campanha) }}" onsubmit="return confirm('Excluir esta campanha?')">
                                @csrf @method('DELETE')
                                <button class="btn btn-perigo w-full">Excluir rascunho</button>
                            </form>
                        @endif
                    @elseif ($campanha->status === 'aberta' && $reservas === 0)
                        <p class="text-zinc-600">Publicada. Sem reservas ainda: dá para voltar para rascunho.</p>
                        <form method="POST" action="{{ route('admin.campanhas.despublicar', $campanha) }}">
                            @csrf @method('PATCH')
                            <button class="btn btn-secundario w-full">Voltar para rascunho</button>
                        </form>
                    @else
                        <p class="text-zinc-600">{{ $reservas }} reserva(s) de {{ $clientes }} cliente(s).</p>
                    @endif
                </section>

                <section class="cartao p-5 text-sm">
                    <div class="mb-2 flex items-center justify-between">
                        <h2 class="font-semibold">Produtos ({{ $campanha->produtos->count() }})</h2>
                        <a href="{{ route('admin.produtos.create', ['tipo' => 'encomenda']) }}" class="font-semibold text-vinho-700 hover:underline">Novo produto</a>
                    </div>
                    <p class="mb-2 text-xs text-zinc-500">A campanha é escolhida no cadastro de cada produto de encomenda.</p>
                    <ul class="divide-y divide-zinc-100">
                        @forelse ($campanha->produtos as $produto)
                            <li class="flex justify-between gap-2 py-2">
                                <a href="{{ route('admin.produtos.edit', $produto) }}" class="text-vinho-700 hover:underline">{{ $produto->nome }}</a>
                                <span class="text-zinc-500">{{ $produto->ativo ? Dinheiro::formatar($produto->preco_centavos) : 'inativo' }}</span>
                            </li>
                        @empty
                            <li class="py-2 text-zinc-500">Nenhum produto ligado.</li>
                        @endforelse
                    </ul>
                </section>
            </aside>
        @endunless
    </div>

    @if (! $novo && $cobrancas->isNotEmpty())
        <section class="cartao mt-4 p-5 text-sm">
            <h2 class="mb-1 font-semibold">Clientes com reserva</h2>
            <p class="mb-3 text-xs text-zinc-500">Cada cliente tem um link fixo para acompanhar as reservas e, depois da Data X, pagar. Lista completa e filtros na próxima parte (M9b).</p>
            <ul class="divide-y divide-zinc-100">
                @foreach ($cobrancas as $cobranca)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2" x-data="{ copiado: false }">
                        <span>{{ $cobranca->cliente->nome }} <span class="text-zinc-500">· {{ $cobranca->cliente->email }} · {{ Dinheiro::formatar($cobranca->valor_centavos) }}</span></span>
                        <button type="button" class="btn btn-secundario"
                                @click="navigator.clipboard.writeText(@js(route('loja.pagamento', $cobranca))); copiado = true; setTimeout(() => copiado = false, 2000)"
                                x-text="copiado ? 'Copiado!' : 'Copiar link do cliente'"></button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.admin>
