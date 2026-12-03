<x-mail::message>
@include('emails.partials.teste')
# Oi, {{ $nome }}!

Este e-mail é o seu comprovante: o pedido **{{ $pedido['codigo'] }}** foi retirado em {{ $retirado_em }}{{ $retirado_por ? ' por '.$retirado_por : '' }}.

@include('emails.partials.itens', ['pedido' => $pedido])

@if ($encomenda)
Peças de encomenda não têm troca.
@else
Trocas: só de tamanho, em peças de pronta entrega sem uso, em até {{ $prazo_troca }} dias. Para trocar, é só responder este e-mail.
@endif

Bom uso, e até a próxima! 🦆

@include('emails.partials.rodape')
</x-mail::message>
