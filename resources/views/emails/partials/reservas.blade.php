@foreach ($reservas as $reserva)
**Reserva {{ $reserva['codigo'] }}**

@include('emails.partials.itens', ['pedido' => $reserva])

@endforeach
