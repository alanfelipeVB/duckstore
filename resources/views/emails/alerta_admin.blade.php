<x-mail::message>
@include('emails.partials.teste')
# {{ $evento === 'contestacao' ? 'Contestação' : 'Estorno' }} no pedido {{ $pedido['codigo'] }}

O pagamento{{ $valor ? ' de '.$valor : '' }}{{ $forma ? ' ('.$forma.($mp_id ? ', Mercado Pago '.$mp_id : '').')' : '' }} do pedido **{{ $pedido['codigo'] }}**, de {{ $cliente }} ({{ $email }}), foi {{ $evento === 'contestacao' ? 'contestado' : 'estornado' }}.

@if ($feito)
**O que o sistema já fez:** {{ $feito }}.
@endif

**O que fazer:** confira no app do Mercado Pago e, depois de tratar, registre o que foi feito em “Resolver alerta” no pedido.

<x-mail::button :url="$link_painel">Abrir o pedido no painel</x-mail::button>
</x-mail::message>
