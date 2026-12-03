<x-mail::message>
@include('emails.partials.teste')
# Oi, {{ $nome }}!

Infelizmente a campanha **{{ $campanha['nome'] }}** foi cancelada pela atlética.@if ($motivo) Motivo: {{ $motivo }}.@endif Pedimos desculpas pelo transtorno.

@if ($situacao === 'pagou_site')
O valor de **{{ $total }}** será devolvido automaticamente pelo Mercado Pago, na mesma forma de pagamento. No cartão, o estorno pode levar até duas faturas para aparecer.
@elseif ($situacao === 'pagou_manual')
A devolução de **{{ $total }}** será combinada com você. Responda este e-mail com a chave PIX para o reembolso.
@else
Sua reserva foi cancelada e você não precisa fazer nada.
@endif

@include('emails.partials.rodape')
</x-mail::message>
