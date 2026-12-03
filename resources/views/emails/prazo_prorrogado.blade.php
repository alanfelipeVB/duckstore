<x-mail::message>
@include('emails.partials.teste')
# Oi, {{ $nome }}!

Boa notícia: o prazo de pagamento da campanha **{{ $campanha['nome'] }}** foi prorrogado até **{{ $campanha['data_y'] }}**. Suas reservas continuam valendo.

**Total a pagar: {{ $total }}**

<x-mail::button :url="$link">Pagar agora</x-mail::button>

@include('emails.partials.rodape')
</x-mail::message>
