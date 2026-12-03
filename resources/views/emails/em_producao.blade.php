<x-mail::message>
@include('emails.partials.teste')
# Oi, {{ $nome }}!

Suas peças da campanha **{{ $campanha['nome'] }}** entraram em produção. @include('emails.partials.previsao')

@include('emails.partials.itens', ['pedido' => $pedido])

Assim que chegarem, você recebe outro e-mail com o local e o horário de retirada.

@include('emails.partials.rodape')
</x-mail::message>
