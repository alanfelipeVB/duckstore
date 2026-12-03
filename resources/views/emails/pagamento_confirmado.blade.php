<x-mail::message>
@include('emails.partials.teste')
# Oi, {{ $nome }}!

@if ($atencao)
Recebemos seu pagamento, mas precisamos conferir algumas peças. A atlética vai falar com você por aqui ou pelo WhatsApp.
@else
Seu pagamento foi aprovado e suas peças já estão separadas. Agora é só buscar!
@endif

**Pedido {{ $pedido['codigo'] }}**

@include('emails.partials.itens', ['pedido' => $pedido])

@if ($pagamento)
Pago com {{ $pagamento['forma'] }} em {{ $pagamento['data'] }}.
@endif

@unless ($atencao)
<x-mail::panel>
**Como retirar**  
Local: {{ $retirada['local'] }}  
@if ($retirada['horario'])
Horário: {{ $retirada['horario'] }}  
@endif
Leve o número do pedido ({{ $pedido['codigo'] }}) e um documento com foto.
</x-mail::panel>
@endunless

<x-mail::button :url="$link">Ver meu pedido</x-mail::button>

Valeu por vestir a camisa do Patão!

@include('emails.partials.rodape')
</x-mail::message>
