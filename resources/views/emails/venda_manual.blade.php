<x-mail::message>
@include('emails.partials.teste')
# Oi, {{ $nome }}!

Sua compra na atlética foi registrada. Este e-mail é o seu comprovante.

**Pedido {{ $pedido['codigo'] }}**

@include('emails.partials.itens', ['pedido' => $pedido])

Pago com {{ $pagamento['forma'] }} em {{ $pagamento['data'] }}.

@if ($encomenda)
@include('emails.partials.previsao')Quando ficar pronto, você recebe um e-mail com o local e o horário de retirada.
@endif

@include('emails.partials.rodape')
</x-mail::message>
