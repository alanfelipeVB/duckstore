<x-mail::message>
@include('emails.partials.teste')
# Oi, {{ $nome }}!

Sua troca foi registrada em {{ $data }}:

- Devolvido: {{ $devolvido }}
- Recebido: {{ $recebido }}

Este e-mail é o seu comprovante. Bom uso!

@include('emails.partials.rodape')
</x-mail::message>
