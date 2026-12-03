@foreach ($pedido['itens'] as $item)
- {{ $item['quantidade'] }}× {{ $item['nome'] }}{{ $item['detalhe'] ? ' ('.$item['detalhe'].')' : '' }}: {{ $item['total'] }}  
@foreach ($item['personalizacao'] as $rotulo => $valor)
  {{ $rotulo }}: **{{ $valor }}**  
@endforeach
@endforeach

Subtotal: {{ $pedido['subtotal'] }}  
@if ($pedido['cupom'])
Cupom {{ $pedido['cupom'] }}: − {{ $pedido['desconto'] }}  
@endif
**Total: {{ $pedido['total'] }}**
