<x-mail::message>
@include('emails.partials.teste')
# Oi, {{ $nome }}!

A atlética registrou o pagamento de **{{ $pagamento['valor'] ?? $total }}** ({{ $pagamento['forma'] }}, em {{ $pagamento['data'] }}) das suas reservas da campanha **{{ $campanha['nome'] }}**. Suas peças estão garantidas e vão para a produção.

@include('emails.partials.reservas')
Quando ficar pronto, você recebe um e-mail com o local e o horário de retirada.

@include('emails.partials.rodape')
</x-mail::message>
