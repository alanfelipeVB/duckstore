<x-mail::message>
@include('emails.partials.teste')
# Oi, {{ $nome }}!

As reservas da campanha **{{ $campanha['nome'] }}** fecharam e o pagamento está liberado. Você tem até **{{ $campanha['data_y'] }}** para pagar e garantir suas peças.

@include('emails.partials.reservas')
**Total a pagar: {{ $total }}** (PIX à vista ou cartão em até {{ $parcelas_maximo }}x)

<x-mail::button :url="$link">Pagar agora</x-mail::button>

Sem pagamento até {{ $campanha['data_y'] }}, a reserva é encerrada e as peças não entram na produção.

@include('emails.partials.rodape')
</x-mail::message>
