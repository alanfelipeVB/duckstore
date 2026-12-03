@php
    $ambiente = old('pagamento_ambiente', $pagamento->ambiente());
@endphp

<x-layouts.admin titulo="Pagamentos">
    <form method="POST" action="{{ route('admin.pagamentos.update') }}" class="max-w-3xl space-y-6" x-data="{ ambiente: @js($ambiente) }">
        @csrf
        @method('PUT')

        <p @class(['rounded-lg p-3 text-sm', 'bg-emerald-50 text-emerald-900' => $pagamento->disponivel(), 'bg-amber-50 text-amber-900' => ! $pagamento->disponivel()])>
            @if ($pagamento->disponivel())
                A loja está recebendo pagamentos {{ $pagamento->modoTeste() ? 'em modo de teste (a faixa “MODO TESTE” aparece na loja)' : 'de verdade' }}.
            @else
                A loja ainda <strong>não</strong> consegue receber pagamentos: escolha o ambiente e cadastre as credenciais.
            @endif
        </p>

        <section class="cartao space-y-4 p-6">
            <h2 class="font-semibold">Ambiente</h2>
            <div class="space-y-2">
                @foreach ($ambientes as $chave => $rotulo)
                    <label class="flex items-center gap-2 text-sm">
                        <input type="radio" name="pagamento_ambiente" value="{{ $chave }}" x-model="ambiente" class="accent-vinho-700" @checked($ambiente === $chave)> {{ $rotulo }}
                    </label>
                @endforeach
            </div>
            <p class="text-xs text-zinc-500" x-show="ambiente === 'simulador'">Nada sai do computador: a página de pagamento ganha botões para aprovar ou recusar.</p>
            <p class="text-xs text-zinc-500" x-show="ambiente === 'teste'">Usa o ambiente de testes do Mercado Pago: cartões e PIX de teste, sem dinheiro de verdade.</p>
            <p class="text-xs text-red-700" x-show="ambiente === 'producao'">Pagamentos reais. Antes, confira no Mercado Pago se o custo do parcelamento está configurado para o vendedor (senão o cliente paga juros em dobro).</p>
        </section>

        <section class="cartao space-y-4 p-6">
            <h2 class="font-semibold">Credenciais do Mercado Pago</h2>
            <p class="text-xs text-zinc-500">Em mercadopago.com.br/developers → Suas integrações → Credenciais. Os Access Tokens ficam criptografados e não aparecem de novo: deixe o campo vazio para manter o atual.</p>
            @foreach (['teste' => 'Teste', 'producao' => 'Produção'] as $chave => $rotulo)
                <fieldset class="space-y-3 rounded-lg border border-zinc-200 p-4">
                    <legend class="px-1 text-sm font-semibold">{{ $rotulo }}</legend>
                    <x-campo nome="mp_{{ $chave }}_public_key" rotulo="Public Key" :valor="$configuracoes->get('mp_'.$chave.'_public_key')" maxlength="100" autocomplete="off" />
                    <div>
                        <x-campo nome="mp_{{ $chave }}_access_token" rotulo="Access Token" tipo="password" maxlength="200" autocomplete="new-password"
                                 :placeholder="$tokens['mp_'.$chave.'_access_token'] ? '•••••••• (cadastrado)' : 'não cadastrado'" />
                        @if ($tokens['mp_'.$chave.'_access_token'])
                            <label class="mt-1 flex items-center gap-2 text-xs text-zinc-600">
                                <input type="checkbox" name="remover[]" value="mp_{{ $chave }}_access_token" class="accent-vinho-700"> Apagar o token cadastrado
                            </label>
                        @endif
                    </div>
                </fieldset>
            @endforeach
        </section>

        <section class="cartao space-y-3 p-6">
            <h2 class="font-semibold">Formas de pagamento</h2>
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="pagamento_pix_ativo" value="0">
                <input type="checkbox" name="pagamento_pix_ativo" value="1" class="accent-vinho-700" @checked(old('pagamento_pix_ativo', $pagamento->pixAtivo()))> PIX
            </label>
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="pagamento_cartao_ativo" value="0">
                <input type="checkbox" name="pagamento_cartao_ativo" value="1" class="accent-vinho-700" @checked(old('pagamento_cartao_ativo', $pagamento->cartaoAtivo()))> Cartão de crédito
            </label>
            @error('pagamento_pix_ativo') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
        </section>

        <section class="cartao space-y-3 p-6">
            <h2 class="font-semibold">Avisos do Mercado Pago (webhook)</h2>
            <p class="text-sm text-zinc-700">Endereço para cadastrar no Mercado Pago (Webhooks → evento “Pagamentos”):</p>
            <input readonly value="{{ url('/webhooks/mercado-pago') }}" class="campo font-mono text-xs" aria-label="URL do webhook">
            <x-campo nome="mp_webhook_segredo" rotulo="Assinatura secreta do webhook" tipo="password" maxlength="200" autocomplete="new-password"
                     :placeholder="$tokens['mp_webhook_segredo'] ? '•••••••• (cadastrada)' : 'não cadastrada'"
                     ajuda="Sem ela, os avisos são recusados; a loja confere os pagamentos pendentes no Mercado Pago a cada 5 minutos." />

            {{-- Situação dos avisos (RF-CFG-04) --}}
            <div class="rounded-lg bg-zinc-50 p-3 text-sm" role="status">
                @if ($ultimoEvento)
                    <p>Último aviso recebido: <strong>{{ $ultimoEvento->created_at->format('d/m/Y H:i') }}</strong>
                        — {{ $ultimoEvento->erro ? 'com erro: '.$ultimoEvento->erro : ($ultimoEvento->resultado ?? 'processado') }}</p>
                @else
                    <p class="text-zinc-600">Nenhum aviso recebido até agora.</p>
                @endif
                @if ($ultimaRecusa && (! $ultimoEvento || $ultimoEvento->created_at->lt($ultimaRecusa['em'])))
                    <p class="mt-1 text-red-800">Último aviso recusado em {{ \Illuminate\Support\Carbon::parse($ultimaRecusa['em'])->format('d/m/Y H:i') }}: {{ $ultimaRecusa['motivo'] }}</p>
                @endif
            </div>
        </section>

        <section class="cartao p-6">
            <x-campo nome="troca_prazo_dias" rotulo="Prazo de troca (dias após a retirada)" tipo="number" min="0" max="90"
                     :valor="$configuracoes->get('troca_prazo_dias')" required />
        </section>

        <button type="submit" class="btn btn-primario">Salvar</button>
    </form>
</x-layouts.admin>
