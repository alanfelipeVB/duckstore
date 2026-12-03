<x-mail::message>
@include('emails.partials.teste')
# Oi, {{ $nome }}!

É hoje: o pagamento da campanha **{{ $campanha['nome'] }}** termina às **{{ $campanha['hora_y'] }}**. Depois disso, a reserva é encerrada e o Patão fica triste. 🦆

**Total a pagar: {{ $total }}**

<x-mail::button :url="$link">Pagar agora</x-mail::button>

@include('emails.partials.rodape')
</x-mail::message>
