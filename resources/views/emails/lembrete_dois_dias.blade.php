<x-mail::message>
@include('emails.partials.teste')
# Oi, {{ $nome }}!

Passando para lembrar: o pagamento da campanha **{{ $campanha['nome'] }}** vai até **{{ $campanha['data_y'] }}** e o seu ainda não apareceu por aqui.

**Total a pagar: {{ $total }}**

<x-mail::button :url="$link">Pagar agora</x-mail::button>

Já pagou nos últimos minutos? Pode ignorar este e-mail.

@include('emails.partials.rodape')
</x-mail::message>
