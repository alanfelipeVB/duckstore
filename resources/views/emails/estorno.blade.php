<x-mail::message>
@include('emails.partials.teste')
# Oi, {{ $nome }}!

O pagamento{{ $valor ? ' de '.$valor : '' }} do pedido **{{ $pedido['codigo'] }}** foi devolvido pelo Mercado Pago, e o pedido foi encerrado.

@if (count($reservas) > 1)
@include('emails.partials.reservas')
@else
@include('emails.partials.itens', ['pedido' => $pedido])
@endif

No PIX, o valor volta para a conta de origem. No cartão, o estorno pode levar até duas faturas para aparecer.

Não pediu esse estorno ou tem dúvidas? Responda este e-mail.

@include('emails.partials.rodape')
</x-mail::message>
