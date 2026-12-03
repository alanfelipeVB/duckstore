<x-mail::message>
@include('emails.partials.teste')
# Oi, {{ $nome }}!

Suas peças da campanha **{{ $campanha['nome'] }}** chegaram e estão prontas para retirada.

<x-mail::panel>
**Onde e quando**  
Local: {{ $retirada['local'] }}  
@if ($retirada['horario'])
Horário: {{ $retirada['horario'] }}  
@endif
Leve o número do pedido (**{{ $pedido['codigo'] }}**) e um documento com foto.
</x-mail::panel>

@include('emails.partials.itens', ['pedido' => $pedido])

@include('emails.partials.rodape')
</x-mail::message>
