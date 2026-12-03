<x-mail::message>
@include('emails.partials.teste')
# Oi, {{ $nome }}!

@if ($atencao)
Recebemos seu pagamento depois do prazo. A atlética vai conferir se ainda dá para incluir suas peças na produção e fala com você em breve.
@else
Pagamento aprovado! Suas peças da campanha **{{ $campanha['nome'] }}** estão garantidas e vão para a produção.
@endif

@include('emails.partials.reservas')
@if ($pagamento)
Pago com {{ $pagamento['forma'] }} em {{ $pagamento['data'] }}.
@endif

@include('emails.partials.previsao')Quando ficar pronto, você recebe um e-mail com o local e o horário de retirada.

<x-mail::button :url="$link">Ver minhas reservas</x-mail::button>

@include('emails.partials.rodape')
</x-mail::message>
