@php
    use App\Models\Pagamento;
    use App\Models\Pedido;
    use App\Support\Dinheiro;
@endphp

<x-layouts.admin :titulo="'Pedido '.$pedido->codigo">
    <div class="mb-4 flex flex-wrap items-center gap-2">
        <a href="{{ route('admin.pedidos.index') }}" class="text-sm font-semibold text-vinho-700 hover:underline">← Pedidos</a>
        <span class="selo bg-zinc-200 text-zinc-800">{{ $pedido->rotuloStatus() }}</span>
        @if ($pedido->teste) <span class="selo bg-amber-100 text-amber-900">Pedido de teste</span> @endif
        @if ($pedido->canal === 'manual') <span class="selo bg-sky-100 text-sky-900">Registrado no painel{{ $pedido->criadoPor ? ' por '.$pedido->criadoPor->nome : '' }}</span> @endif
        @if ($pedido->campanha) <a href="{{ route('admin.campanhas.edit', $pedido->campanha) }}" class="selo bg-vinho-100 text-vinho-800 hover:underline">Encomenda · {{ $pedido->campanha->nome }}</a> @endif
        @if ($pedido->cobranca) <a href="{{ route('loja.pagamento', $pedido->cobranca) }}" target="_blank" class="text-sm font-semibold text-vinho-700 hover:underline">Página do cliente ↗</a> @endif
    </div>

    @if ($pedido->precisa_atencao)
        <p class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-900" role="alert">
            Este pedido precisa de atenção: veja o histórico abaixo e resolva com o cliente.
            Depois, registre o que foi feito em “Resolver alerta”, no fim da página.
        </p>
    @endif

    <div class="grid gap-4 lg:grid-cols-3">
        <section class="cartao p-5 lg:col-span-2">
            <h2 class="mb-3 font-semibold">Itens</h2>
            @include('loja.partials.itens-pedido', ['pedido' => $pedido])
        </section>

        <section class="cartao space-y-1 p-5 text-sm">
            <h2 class="mb-2 font-semibold">Cliente</h2>
            <p class="font-medium">{{ $pedido->cliente_nome }}</p>
            @if ($pedido->cliente_email)
                <p><a href="mailto:{{ $pedido->cliente_email }}" class="text-vinho-700 hover:underline">{{ $pedido->cliente_email }}</a></p>
            @else
                <p class="text-zinc-500">Sem e-mail (não recebe e-mails)</p>
            @endif
            @if ($pedido->cliente_whatsapp) <p>WhatsApp: {{ $pedido->cliente_whatsapp }}</p> @endif
            @if ($pedido->cliente_curso || $pedido->cliente_periodo)
                <p class="text-zinc-600">{{ $pedido->cliente_curso }} · {{ $pedido->cliente_periodo }}</p>
            @endif
            @if ($pedido->desconto_manual_centavos > 0)
                <p class="pt-2 text-xs text-zinc-600">Desconto manual de {{ Dinheiro::formatar($pedido->desconto_manual_centavos) }}: {{ $pedido->justificativa_desconto }}</p>
            @endif
            <p class="pt-2 text-xs text-zinc-500">Pedido feito em {{ $pedido->created_at->format('d/m/Y H:i') }}{{ $pedido->pago_em ? ' · pago em '.$pedido->pago_em->format('d/m/Y H:i') : '' }}</p>
        </section>

        <section class="cartao p-5 lg:col-span-2">
            <h2 class="mb-3 font-semibold">Pagamentos</h2>
            @forelse ($pedido->cobranca?->pagamentos ?? [] as $pagamento)
                <div class="flex flex-wrap justify-between gap-2 border-b border-zinc-100 py-2 text-sm last:border-0">
                    <span>{{ $pagamento->rotuloMetodo() }}{{ $pagamento->parcelas > 1 ? " em {$pagamento->parcelas}x" : '' }}
                        @if ($pagamento->ehManual())
                            <span class="text-xs text-zinc-500">· registro manual{{ $pagamento->registradoPor ? ' por '.$pagamento->registradoPor->nome : '' }} · pago em {{ $pagamento->pago_em?->format('d/m/Y') }}</span>
                            @if ($pagamento->comprovante)
                                <a href="{{ route('admin.pagamentos.comprovante', $pagamento) }}" target="_blank" class="block text-xs font-semibold text-vinho-700 hover:underline">Ver comprovante ↗</a>
                            @endif
                        @else
                            <span class="text-xs text-zinc-500">· {{ $pagamento->origem === 'simulador' ? 'simulador' : 'Mercado Pago' }} · {{ $pagamento->created_at->format('d/m H:i') }}</span>
                        @endif
                        @if ($pagamento->motivo_recusa) <span class="block text-xs text-red-700">{{ $pagamento->motivo_recusa }}</span> @endif
                    </span>
                    <span class="text-right">{{ Dinheiro::formatar($pagamento->valor_bruto_centavos) }}
                        <span class="block text-xs text-zinc-500">{{ Pagamento::STATUS[$pagamento->status] ?? $pagamento->status }}{{ $pagamento->juros_centavos ? ' · juros '.Dinheiro::formatar($pagamento->juros_centavos) : '' }}</span>
                    </span>
                </div>
            @empty
                <p class="text-sm text-zinc-600">Nenhuma tentativa de pagamento ainda.</p>
            @endforelse
        </section>

        <section class="cartao p-5 lg:col-span-2">
            <h2 class="mb-3 font-semibold">E-mails</h2>
            @include('admin.emails.partials.lista', ['envios' => $emails])
        </section>

        <section class="cartao p-5 text-sm">
            <h2 class="mb-3 font-semibold">Histórico</h2>
            <ol class="space-y-2">
                @foreach ($pedido->historico as $linha)
                    <li>
                        <span class="font-medium">{{ $linha->de === $linha->para ? 'Ocorrência' : (Pedido::STATUS[$linha->para] ?? $linha->para) }}</span>
                        <span class="block text-xs text-zinc-500">{{ $linha->created_at->format('d/m/Y H:i') }} · {{ $linha->usuario?->nome ?? 'cliente / sistema' }}</span>
                        @if ($linha->observacao) <span class="block text-xs text-zinc-700">{{ $linha->observacao }}</span> @endif
                    </li>
                @endforeach
            </ol>
        </section>
    </div>

    {{-- Operação (M11): produção individual e retirada --}}
    @if ($pedido->status === 'retirado')
        <p class="cartao mt-4 max-w-xl p-5 text-sm">Retirado em <strong>{{ $pedido->retirado_em?->format('d/m/Y H:i') }}</strong>{{ $pedido->entreguePor ? ', entregue por '.$pedido->entreguePor->nome : '' }}{{ $pedido->retirado_por_nome ? '. Levou: '.$pedido->retirado_por_nome : '' }}.</p>
    @elseif ($pedido->status === ($pedido->tipo === 'encomenda' ? 'pronto_retirada' : 'pago'))
        <p class="cartao mt-4 max-w-xl p-5 text-sm">Pronto para retirada. <a href="{{ route('admin.retirada.index', ['busca' => $pedido->codigo]) }}" class="font-semibold text-vinho-700 hover:underline">Registrar a retirada →</a></p>
    @endif
    @if ($pedido->tipo === 'encomenda' && in_array($pedido->status, ['pago', 'em_producao'], true))
        <form method="POST" action="{{ route('admin.pedidos.avancar', $pedido) }}" class="cartao mt-4 max-w-xl space-y-3 p-5"
              onsubmit="return confirm('Mudar o status deste pedido? O cliente recebe e-mail.')">
            @csrf
            @method('PATCH')
            <h2 class="font-semibold">Produção</h2>
            <p class="text-sm text-zinc-600">Ajuste individual; em lote, use a lista de produção da campanha.</p>
            @error('acao') <p class="text-sm text-red-700" role="alert">{{ $message }}</p> @enderror
            @if ($pedido->status === 'pago')
                <button name="acao" value="em_producao" class="btn btn-primario">Marcar “Em produção”</button>
            @else
                <button name="acao" value="pronto_retirada" class="btn btn-primario">Marcar “Pronto para retirada”</button>
            @endif
        </form>
    @endif

    @php
        $cobranca = $pedido->cobranca;
        $pagavelManual = $pedido->tipo === 'encomenda' && $cobranca !== null && in_array($cobranca->status, ['pendente', 'nao_paga'], true)
            && $cobranca->valor_centavos > 0 && in_array($cobranca->campanha?->status, ['em_cobranca', 'encerrada', 'em_producao', 'pronta_retirada'], true);
    @endphp
    @if ($pagavelManual)
        @php $codigos = $cobranca->pedidos()->whereIn('status', [...Pedido::RESERVAS_VALENDO, 'nao_pago'])->orderBy('id')->pluck('codigo'); @endphp
        <form method="POST" action="{{ route('admin.pedidos.pagamento-manual', $pedido) }}" enctype="multipart/form-data" class="cartao mt-4 max-w-xl space-y-3 p-5"
              onsubmit="return confirm('Registrar o pagamento de {{ Dinheiro::formatar($cobranca->valor_centavos) }}? As reservas ficam pagas.')">
            @csrf
            <h2 class="font-semibold">Registrar pagamento manual</h2>
            <p class="text-sm text-zinc-600">Quando o cliente pagou direto à atlética. Vale pelo total da cobrança:
                <strong>{{ Dinheiro::formatar($cobranca->valor_centavos) }}</strong> ({{ $codigos->implode(', ') }}).
                @if ($cobranca->status === 'nao_paga') A Data Y já passou: confira se ainda entra na produção. @endif
            </p>
            @error('pagamento_manual') <p class="text-sm text-red-700" role="alert">{{ $message }}</p> @enderror
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="campo-metodo" class="rotulo">Forma de pagamento</label>
                    <select id="campo-metodo" name="metodo" required class="campo @error('metodo') campo-erro @enderror">
                        <option value="">Escolha…</option>
                        @foreach (Pagamento::METODOS_MANUAIS as $chave)
                            <option value="{{ $chave }}" @selected(old('metodo') === $chave)>{{ Pagamento::METODOS[$chave] }}</option>
                        @endforeach
                    </select>
                    @error('metodo') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <x-campo nome="pago_em" rotulo="Data do pagamento" tipo="date" :valor="now()->toDateString()" :max="now()->toDateString()" required />
            </div>
            <div>
                <label for="campo-comprovante" class="rotulo">Comprovante (opcional)</label>
                <input id="campo-comprovante" name="comprovante" type="file" accept=".jpg,.jpeg,.png,.pdf" class="campo">
                <p class="mt-1 text-xs text-zinc-500">JPG, PNG ou PDF, até 5 MB. Só admins veem.</p>
                @error('comprovante') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="btn btn-primario">Registrar pagamento</button>
        </form>
    @endif

    @if ($pedido->tipo === 'encomenda' && in_array($pedido->status, Pedido::CANCELAVEIS_ENCOMENDA, true))
        <form method="POST" action="{{ route('admin.pedidos.cancelar', $pedido) }}" class="cartao mt-4 max-w-xl space-y-3 p-5"
              onsubmit="return confirm('Cancelar a reserva {{ $pedido->codigo }}? Ela não volta, nem se a Data Y for prorrogada.')">
            @csrf
            @method('PATCH')
            <h2 class="font-semibold">Cancelar reserva</h2>
            <p class="text-sm text-zinc-600">Só antes do pagamento. O valor a pagar das outras reservas do cliente é recalculado; um PIX já gerado com o valor antigo deixa de valer.</p>
            <x-campo nome="motivo" rotulo="Motivo" maxlength="200" required />
            <button type="submit" class="btn btn-perigo">Cancelar reserva</button>
        </form>
    @elseif ($pedido->tipo !== 'encomenda' && in_array($pedido->status, ['aguardando_pagamento', 'expirado'], true))
        <form method="POST" action="{{ route('admin.pedidos.cancelar', $pedido) }}" class="cartao mt-4 max-w-xl space-y-3 p-5"
              onsubmit="return confirm('Cancelar o pedido {{ $pedido->codigo }}?')">
            @csrf
            @method('PATCH')
            <h2 class="font-semibold">Cancelar pedido não pago</h2>
            <x-campo nome="motivo" rotulo="Motivo" maxlength="200" required />
            <button type="submit" class="btn btn-perigo">Cancelar pedido</button>
        </form>
    @endif

    @if ($pedido->precisa_atencao)
        <form method="POST" action="{{ route('admin.pedidos.resolver', $pedido) }}" class="cartao mt-4 max-w-xl space-y-3 p-5">
            @csrf
            @method('PATCH')
            <h2 class="font-semibold">Resolver alerta</h2>
            <p class="text-sm text-zinc-600">Ex.: “Estornei pelo app do Mercado Pago”, “Cliente aceitou receber depois”. Fica no histórico.</p>
            <x-campo nome="nota" rotulo="O que foi feito" maxlength="180" required />
            <button type="submit" class="btn btn-primario">Marcar como resolvido</button>
        </form>
    @endif

    @if ($simulavel)
        <form method="POST" action="{{ route('admin.pedidos.simular', $pedido) }}" class="mt-4 max-w-xl rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm">
            @csrf
            <p class="font-semibold text-amber-900">Simulador (só no computador de desenvolvimento)</p>
            <p class="mt-1 text-amber-900">Simula um aviso do Mercado Pago sobre o pagamento {{ $simulavel->mp_pagamento_id }}.</p>
            <div class="mt-2 flex flex-wrap gap-2">
                <button name="resultado" value="estornado" class="btn btn-secundario">Simular estorno</button>
                <button name="resultado" value="contestado" class="btn btn-secundario">Simular contestação aberta</button>
                @if ($simulavel->status === 'contestado')
                    <button name="resultado" value="aprovado" class="btn btn-secundario">Simular contestação ganha</button>
                @endif
            </div>
        </form>
    @endif
</x-layouts.admin>
