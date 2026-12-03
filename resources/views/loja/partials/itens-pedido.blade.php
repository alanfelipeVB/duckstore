@php use App\Support\Dinheiro; @endphp
<ul class="space-y-2 text-sm">
    @foreach ($pedido->itensPrincipais as $item)
        <li class="flex justify-between gap-3">
            <span>{{ $item->quantidade }}× {{ $item->nome_produto }}
                @if ($item->pecas->isNotEmpty())
                    <span class="block text-xs text-zinc-500">{{ $item->pecas->map(fn ($p) => $p->nome_produto.($p->descricao_variacao ? " ({$p->descricao_variacao})" : ''))->implode(' + ') }}</span>
                @elseif ($item->descricao_variacao)
                    <span class="block text-xs text-zinc-500">{{ $item->descricao_variacao }}</span>
                @endif
                @foreach ($item->personalizacao ?? [] as $rotulo => $valor)
                    <span class="block text-xs text-vinho-800">{{ $rotulo }}: <strong>{{ $valor }}</strong></span>
                @endforeach
            </span>
            <span class="whitespace-nowrap">{{ Dinheiro::formatar($item->total_centavos) }}</span>
        </li>
    @endforeach
</ul>
<dl class="mt-3 space-y-1 border-t border-zinc-200 pt-3 text-sm">
    <div class="flex justify-between"><dt>Subtotal</dt><dd>{{ Dinheiro::formatar($pedido->subtotal_centavos) }}</dd></div>
    @if ($pedido->desconto_cupom_centavos > 0)
        <div class="flex justify-between text-emerald-700"><dt>Cupom {{ $pedido->cupom?->codigo }}</dt><dd>− {{ Dinheiro::formatar($pedido->desconto_cupom_centavos) }}</dd></div>
    @endif
    @if ($pedido->desconto_manual_centavos > 0)
        <div class="flex justify-between text-emerald-700"><dt>Desconto</dt><dd>− {{ Dinheiro::formatar($pedido->desconto_manual_centavos) }}</dd></div>
    @endif
    <div class="flex justify-between text-base font-bold"><dt>Total</dt><dd class="text-vinho-800">{{ Dinheiro::formatar($pedido->total_centavos) }}</dd></div>
</dl>
