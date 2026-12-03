<x-mail::message>
@include('emails.partials.teste')
# Oi, {{ $nome }}!

Sua reserva **{{ $pedido['codigo'] }}** na campanha **{{ $campanha['nome'] }}** está confirmada, com preço e desconto garantidos.

@include('emails.partials.itens', ['pedido' => $pedido])

**Próximos passos**

1. As reservas vão até **{{ $campanha['data_x'] }}**. Quer mais peças? Reserve com este mesmo e-mail: tudo fica junto.
2. Em {{ $campanha['data_x'] }} o pagamento abre (PIX ou cartão) e você recebe o link por aqui. O prazo para pagar vai até **{{ $campanha['data_y'] }}**.
3. Pagou, entrou na produção. @include('emails.partials.previsao')A atlética avisa quando ficar pronto.

<x-mail::panel>
**Atenção:** reservar não garante a compra; só o pagamento garante. Peça sob encomenda não tem troca nem reembolso depois de paga.
</x-mail::panel>

<x-mail::button :url="$link">Acompanhar minhas reservas</x-mail::button>

@include('emails.partials.rodape')
</x-mail::message>
