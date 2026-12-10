@php
    use App\Http\Controllers\Admin\CampanhaController;
    use App\Support\Dinheiro;
    $novo = ! $campanha->exists;
    $datas = $novo || $campanha->datasEditaveis();
    $data = fn ($valor) => $valor?->format('Y-m-d\TH:i');
    // RF-CMP-05: só para quem autorizou contato por WhatsApp no checkout e ainda pode pagar.
    $cobrarNoWhatsApp = fn ($pedido) => $pedido->status === 'aguardando_pagamento' && $pedido->cliente?->whatsapp_autorizado && $pedido->cobranca
        ? App\Support\WhatsApp::link($pedido->cliente_whatsapp, 'Oi, '.str($pedido->cliente_nome)->before(' ').'! Aqui é da DuckStore, da Atlética de Odontologia 🦆 '
            .'Suas reservas da campanha '.$campanha->nome.' estão aguardando pagamento ('.Dinheiro::formatar($pedido->cobranca->valor_centavos).'), '
            .'e o prazo vai até '.$campanha->data_y->format('d/m').' às '.$campanha->data_y->format('H\hi').'. É só pagar por este link: '.route('loja.pagamento', $pedido->cobranca))
        : null;
@endphp

<x-layouts.admin :titulo="$novo ? 'Nova campanha' : $campanha->nome">
    @unless ($novo)
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.campanhas.index') }}" class="text-sm font-semibold text-vinho-700 hover:underline">← Campanhas</a>
            <span class="selo bg-zinc-200 text-zinc-800">{{ $campanha->rotuloStatus() }}</span>
            @if ($campanha->precosTravados() && $campanha->status !== 'rascunho')
                <a href="{{ route('admin.campanhas.producao', $campanha) }}" class="btn btn-secundario ml-auto">Lista de produção</a>
            @endif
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

                    @if ($campanha->prorrogavel())
                        <form method="POST" action="{{ route('admin.campanhas.prorrogar', $campanha) }}" class="space-y-2 border-t border-zinc-100 pt-3"
                              onsubmit="return confirm('Prorrogar a Data Y? Reservas não pagas voltam a aceitar pagamento até a nova data.')">
                            @csrf @method('PATCH')
                            <h3 class="font-semibold">Prorrogar pagamento</h3>
                            <p class="text-zinc-600">
                                Data Y atual: <strong>{{ $campanha->data_y->format('d/m/Y H:i') }}</strong>
                                @if (! $campanha->data_y->equalTo($campanha->data_y_original))
                                    <span class="block text-xs text-zinc-500">Original: {{ $campanha->data_y_original->format('d/m/Y H:i') }}</span>
                                @endif
                            </p>
                            <x-campo nome="data_y" rotulo="Nova Data Y" tipo="datetime-local" :valor="$data($campanha->data_y->copy()->addDays(2))" required />
                            <p class="text-xs text-zinc-500">Reservas “Não pago” voltam a “Aguardando pagamento”; as canceladas não voltam.</p>
                            <button class="btn btn-secundario w-full">Prorrogar Data Y</button>
                        </form>
                    @endif

                    @if ($campanha->status === 'cancelada')
                        <p class="border-t border-zinc-100 pt-3 text-red-800">Cancelada em {{ $campanha->cancelada_em?->format('d/m/Y H:i') }}. Motivo: {{ $campanha->motivo_cancelamento }}.
                            <a href="{{ route('admin.reembolsos.index') }}" class="font-semibold text-vinho-700 hover:underline">Ver reembolsos</a></p>
                    @elseif (in_array($campanha->status, \App\Modulos\Campanhas\CancelamentoDeCampanha::CANCELAVEIS, true))
                        <form method="POST" action="{{ route('admin.campanhas.cancelar', $campanha) }}" class="space-y-2 border-t border-zinc-100 pt-3"
                              onsubmit="return confirm('Cancelar a campanha {{ $campanha->nome }}? Todas as reservas são canceladas, os pagamentos pelo Mercado Pago são estornados e todos os clientes recebem e-mail. Não dá para desfazer.')">
                            @csrf @method('PATCH')
                            <h3 class="font-semibold text-red-800">Cancelar campanha</h3>
                            <p class="text-zinc-600">Cancela todas as reservas. Pagamentos pelo Mercado Pago são estornados automaticamente; pagamentos feitos à atlética viram “Reembolso pendente”. Só até antes da produção.</p>
                            @error('cancelar') <p class="text-red-700" role="alert">{{ $message }}</p> @enderror
                            <x-campo nome="motivo" rotulo="Motivo (vai no e-mail aos clientes)" maxlength="180" required />
                            <button class="btn btn-perigo w-full">Cancelar campanha</button>
                        </form>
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

    @if (! $novo && $reservas > 0)
        {{-- Reservas da campanha (RF-CMP-04) --}}
        <section class="cartao mt-4 p-5 text-sm" id="reservas">
            <h2 class="mb-3 font-semibold">Reservas</h2>

            <nav class="mb-3 flex flex-wrap gap-2" aria-label="Filtrar reservas por situação">
                <a href="{{ route('admin.campanhas.edit', [$campanha, 'busca' => $filtros['busca'] ?? null]) }}#reservas"
                   class="selo {{ empty($filtros['situacao']) ? 'bg-vinho-700 text-white' : 'bg-zinc-100 text-zinc-800 hover:bg-zinc-200' }}">Todas · {{ $reservas }}</a>
                @foreach (CampanhaController::FILTROS as $chave => $filtro)
                    <a href="{{ route('admin.campanhas.edit', [$campanha, 'situacao' => $chave, 'busca' => $filtros['busca'] ?? null]) }}#reservas"
                       class="selo {{ ($filtros['situacao'] ?? null) === $chave ? 'bg-vinho-700 text-white' : 'bg-zinc-100 text-zinc-800 hover:bg-zinc-200' }}">{{ $filtro['rotulo'] }} · {{ $contadores[$chave] }}</a>
                @endforeach
            </nav>

            <form method="GET" action="{{ route('admin.campanhas.edit', $campanha) }}#reservas" class="mb-3 flex gap-2">
                @if (! empty($filtros['situacao'])) <input type="hidden" name="situacao" value="{{ $filtros['situacao'] }}"> @endif
                <label for="busca-reservas" class="sr-only">Buscar por nome, e-mail ou código</label>
                <input id="busca-reservas" name="busca" value="{{ $filtros['busca'] ?? '' }}" class="campo max-w-xs" placeholder="Nome, e-mail ou código">
                <button class="btn btn-secundario">Buscar</button>
            </form>

            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead class="text-xs text-zinc-500">
                        <tr>
                            <th class="py-2 pr-3 font-medium">Reserva</th>
                            <th class="py-2 pr-3 font-medium">Cliente</th>
                            <th class="py-2 pr-3 font-medium">Peças</th>
                            <th class="py-2 pr-3 font-medium">Total</th>
                            <th class="py-2 pr-3 font-medium">Situação</th>
                            <th class="py-2 font-medium"><span class="sr-only">Link do cliente</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        @forelse ($lista as $pedido)
                            <tr>
                                <td class="py-2 pr-3"><a href="{{ route('admin.pedidos.show', $pedido) }}" class="font-semibold text-vinho-700 hover:underline">{{ $pedido->codigo }}</a></td>
                                <td class="py-2 pr-3">{{ $pedido->cliente_nome }}<span class="block text-xs text-zinc-500">{{ $pedido->cliente_email }}</span></td>
                                <td class="py-2 pr-3">{{ $pedido->itensPrincipais->sum('quantidade') }}</td>
                                <td class="py-2 pr-3 whitespace-nowrap">{{ Dinheiro::formatar($pedido->total_centavos) }}</td>
                                <td class="py-2 pr-3">
                                    <span class="selo bg-zinc-200 text-zinc-800">{{ $pedido->rotuloStatus() }}</span>
                                    @if ($pedido->precisa_atencao) <span class="selo bg-red-100 text-red-800">Atenção</span> @endif
                                </td>
                                <td class="py-2 text-right" x-data="{ copiado: false }">
                                    @php $whatsapp = $cobrarNoWhatsApp($pedido); @endphp
                                    @if ($whatsapp)
                                        <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="btn btn-secundario mb-1 whitespace-nowrap">Cobrar no WhatsApp</a>
                                    @elseif ($pedido->status === 'aguardando_pagamento' && ! $pedido->cliente?->whatsapp_autorizado)
                                        <span class="mb-1 block text-xs text-zinc-500">Não autorizou WhatsApp</span>
                                    @endif
                                    @if ($pedido->cobranca)
                                        <button type="button" class="btn btn-secundario whitespace-nowrap"
                                                @click="navigator.clipboard.writeText(@js(route('loja.pagamento', $pedido->cobranca))); copiado = true; setTimeout(() => copiado = false, 2000)"
                                                x-text="copiado ? 'Copiado!' : 'Copiar link'"></button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-4 text-center text-zinc-500">Nenhuma reserva encontrada.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="mt-2 text-xs text-zinc-500">O link do cliente é o mesmo para todas as reservas dele na campanha: mostra as reservas e, depois da Data X, o pagamento.</p>
            <div class="mt-3">{{ $lista->fragment('reservas')->links() }}</div>
        </section>
    @endif
</x-layouts.admin>
