<x-mail::message>
@include('emails.partials.teste')
# Oi, {{ $nome }}!

O prazo para pagar a campanha **{{ $campanha['nome'] }}** terminou em {{ $campanha['data_y'] }} e não identificamos o seu pagamento. Por isso, sua reserva foi encerrada e as peças não entram na produção.

@include('emails.partials.reservas')
Acha que houve algum engano ou já pagou? Responda este e-mail que a atlética confere.

@include('emails.partials.rodape')
</x-mail::message>
