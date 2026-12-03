# 8. Textos dos e-mails (para aprovação)

Rascunho dos 17 e-mails automáticos (RF-NOT-01 a RF-NOT-17). Os textos são fixos, ou seja, não são editáveis pelo painel (RF fora do escopo). Depois de aprovados, eles são implementados no M10, e o painel ganha uma prévia de cada um com dados de exemplo.

## Regras comuns

- **Remetente:** "DuckStore – Atlética de Odontologia".
- **Responder para:** o e-mail de contato cadastrado no painel. Se não houver, o e-mail vai sem "responder para".
- **Visual:** cabeçalho vinho com o logo DuckStore, corpo em fundo branco, um botão principal quando houver link e o rodapé padrão. Também é enviada uma versão só texto, para quem não abre HTML.
- **Rodapé padrão:** "DuckStore · Atlética de Odontologia Afya FIPMoc. Dúvidas? É só responder este e-mail." Depois vêm os contatos do painel (Instagram e WhatsApp), quando houver.
- **Pedidos de teste:** o assunto começa com "[TESTE]", e o topo do e-mail traz a faixa "Modo teste: este pedido não é real".
- **Variáveis:** aparecem entre chaves, por exemplo {primeiro nome}. A lista de itens mostra produto, variação, quantidade, personalização e valor. Depois vêm o subtotal, o desconto do cupom (se houver) e o total.
- **Datas:** formato "20/12 às 23h59".
- **Registro:** cada envio fica registrado no pedido (enviado ou falhou), e o admin pode reenviar pelo painel.

**Quando são ligados:** os e-mails marcados **M11** ou **M12** ficam prontos no M10, mas só começam a sair quando as telas deles existirem.

---

## Pronta entrega

### RF-NOT-01 · Pagamento confirmado (estoque)
**Quando:** pagamento aprovado.
**Assunto:** Pagamento confirmado: pedido {código} 🦆

> Oi, {primeiro nome}!
>
> Seu pagamento foi aprovado e suas peças já estão separadas. Agora é só buscar!
>
> **Pedido {código}**
> {lista de itens}
> Pago com {forma de pagamento} em {data}.
>
> **Como retirar**
> Local: {local de retirada}
> Horário: {horário de retirada}
> Leve o número do pedido ({código}) e um documento com foto.
>
> [Ver meu pedido] → link da página do pedido
>
> Valeu por vestir a camisa do Patão!

*Variante (pago depois do prazo e sem estoque para tudo, RN-18):* em vez de "suas peças já estão separadas", o texto diz "Recebemos seu pagamento, mas precisamos conferir algumas peças. A atlética vai falar com você por aqui ou pelo WhatsApp." O bloco "Como retirar" não aparece.

### RF-NOT-02 · Retirada registrada
**Quando:** o admin marca o pedido como Retirado.
**Assunto:** Retirada confirmada: pedido {código}

> Oi, {primeiro nome}!
>
> Este e-mail é o seu comprovante: o pedido **{código}** foi retirado em {data e hora}{ por {nome de quem levou}, se não foi o cliente}.
>
> {lista de itens}
>
> Trocas: só de tamanho, em peças de pronta entrega sem uso, em até {prazo de troca} dias. Para trocar, é só responder este e-mail.
>
> Bom uso, e até a próxima! 🦆

*Encomenda:* a frase de trocas é substituída por "Peças de encomenda não têm troca."

---

## Encomendas

### RF-NOT-03 · Reserva confirmada
**Quando:** o cliente confirma uma reserva (um e-mail por reserva).
**Assunto:** Reserva confirmada: {campanha}

> Oi, {primeiro nome}!
>
> Sua reserva **{código}** na campanha **{campanha}** está confirmada, com preço e desconto garantidos.
>
> {lista de itens}
>
> **Próximos passos**
> 1. As reservas vão até **{Data X}**. Quer mais peças? Reserve com este mesmo e-mail: tudo fica junto.
> 2. Em {Data X} o pagamento abre (PIX ou cartão) e você recebe o link por aqui. O prazo para pagar vai até **{Data Y}**.
> 3. Pagou, entrou na produção. {Previsão de entrega: {previsão}.} A atlética avisa quando ficar pronto.
>
> **Atenção:** reservar não garante a compra; só o pagamento garante. Peça sob encomenda não tem troca nem reembolso depois de paga.
>
> [Acompanhar minhas reservas] → link fixo do cliente

### RF-NOT-04 · Link de pagamento
**Quando:** Data X (automático, na hora em que as reservas fecham).
**Assunto:** Hora de pagar: {campanha} (até {Data Y})

> Oi, {primeiro nome}!
>
> As reservas da campanha **{campanha}** fecharam e o pagamento está liberado. Você tem até **{Data Y}** para pagar e garantir suas peças.
>
> {lista de reservas com itens}
> **Total a pagar: {total}** (PIX à vista ou cartão em até {máximo de parcelas}x)
>
> [Pagar agora] → link fixo do cliente
>
> Sem pagamento até {Data Y}, a reserva é encerrada e as peças não entram na produção.

### RF-NOT-05 · Lembrete: 2 dias antes
**Quando:** às 9h, dois dias antes da Data Y, só para quem ainda não pagou.
**Assunto:** Faltam 2 dias: pague sua reserva da {campanha}

> Oi, {primeiro nome}!
>
> Passando para lembrar: o pagamento da campanha **{campanha}** vai até **{Data Y}** e o seu ainda não apareceu por aqui.
>
> **Total a pagar: {total}**
>
> [Pagar agora] → link fixo do cliente
>
> Já pagou nos últimos minutos? Pode ignorar este e-mail.

### RF-NOT-06 · Lembrete: último dia
**Quando:** às 9h do dia da Data Y (se a Data Y for antes das 9h, sai 3 horas antes dela), só para quem ainda não pagou.
**Assunto:** Último dia! Sua reserva da {campanha} vence hoje às {hora}

> Oi, {primeiro nome}!
>
> É hoje: o pagamento da campanha **{campanha}** termina às **{hora da Data Y}**. Depois disso, a reserva é encerrada e o Patão fica triste. 🦆
>
> **Total a pagar: {total}**
>
> [Pagar agora] → link fixo do cliente

### RF-NOT-07 · Prazo prorrogado
**Quando:** o admin prorroga a Data Y. Vai para quem ainda não pagou, inclusive quem estava "Não pago" e voltou.
**Assunto:** Prazo estendido: pague sua reserva da {campanha} até {nova Data Y}

> Oi, {primeiro nome}!
>
> Boa notícia: o prazo de pagamento da campanha **{campanha}** foi prorrogado até **{nova Data Y}**. Suas reservas continuam valendo.
>
> **Total a pagar: {total}**
>
> [Pagar agora] → link fixo do cliente

### RF-NOT-08 · Pagamento confirmado (encomenda)
**Quando:** pagamento aprovado.
**Assunto:** Pagamento confirmado: {campanha} 🦆

> Oi, {primeiro nome}!
>
> Pagamento aprovado! Suas peças da campanha **{campanha}** estão garantidas e vão para a produção.
>
> {lista de reservas com itens}
> Pago com {forma de pagamento} em {data}.
>
> {Previsão de entrega: {previsão}.} Quando ficar pronto, você recebe um e-mail com o local e o horário de retirada.
>
> [Ver minhas reservas] → link fixo do cliente

*Variante (pago depois de "Não pago", com alerta):* "Recebemos seu pagamento depois do prazo. A atlética vai conferir se ainda dá para incluir suas peças na produção e fala com você em breve."

### RF-NOT-09 · Reserva não paga
**Quando:** a Data Y passou sem pagamento.
**Assunto:** Sua reserva da {campanha} foi encerrada

> Oi, {primeiro nome}!
>
> O prazo para pagar a campanha **{campanha}** terminou em {Data Y} e não identificamos o seu pagamento. Por isso, sua reserva foi encerrada e as peças não entram na produção.
>
> {lista de reservas com itens}
>
> Acha que houve algum engano ou já pagou? Responda este e-mail que a atlética confere.

### RF-NOT-10 · Em produção
**Quando:** o admin muda para Em produção (em lote ou individual).
**Assunto:** Suas peças da {campanha} entraram em produção

> Oi, {primeiro nome}!
>
> Suas peças da campanha **{campanha}** entraram em produção. {Previsão de entrega: {previsão}.}
>
> {lista de itens}
>
> Assim que chegarem, você recebe outro e-mail com o local e o horário de retirada.

### RF-NOT-11 · Pronto para retirada
**Quando:** o admin muda para Pronto para retirada (em lote ou individual).
**Assunto:** Chegou! Retire suas peças da {campanha} 🦆

> Oi, {primeiro nome}!
>
> Suas peças da campanha **{campanha}** chegaram e estão prontas para retirada.
>
> **Onde e quando**
> Local: {local da campanha, ou o padrão da loja}
> Horário: {horário da campanha, ou o padrão da loja}
> Leve o número do pedido (**{código}**) e um documento com foto.
>
> {lista de itens}

### RF-NOT-12 · Campanha cancelada · **M12**
**Quando:** o admin cancela a campanha.
**Assunto:** A campanha {campanha} foi cancelada

> Oi, {primeiro nome}!
>
> Infelizmente a campanha **{campanha}** foi cancelada pela atlética. {Motivo: {motivo}.} Pedimos desculpas pelo transtorno.
>
> *Se não pagou:* sua reserva foi cancelada e você não precisa fazer nada.
> *Se pagou pelo site:* o valor de {total} será devolvido automaticamente pelo Mercado Pago, na mesma forma de pagamento. No cartão, o estorno pode levar até duas faturas para aparecer.
> *Se pagou direto à atlética:* a devolução de {total} será combinada com você. Responda este e-mail com a chave PIX para o reembolso.

---

## Pagamentos e exceções

### RF-NOT-13 · Estorno de pagamento
**Quando:** pagamento estornado ou contestação perdida (pedido Estornado).
**Assunto:** Pagamento devolvido: pedido {código}

> Oi, {primeiro nome}!
>
> O pagamento de {valor} do pedido **{código}** foi devolvido pelo Mercado Pago, e o pedido foi encerrado.
>
> {lista de itens}
>
> No PIX, o valor volta para a conta de origem. No cartão, o estorno pode levar até duas faturas para aparecer.
>
> Não pediu esse estorno ou tem dúvidas? Responda este e-mail.

### RF-NOT-14 · Troca registrada · **M12**
**Quando:** o admin registra uma troca.
**Assunto:** Troca registrada: pedido {código}

> Oi, {primeiro nome}!
>
> Sua troca foi registrada em {data}:
> Devolvido: {peça e tamanho devolvidos}
> Recebido: {peça e tamanho novos}
>
> Este e-mail é o seu comprovante. Bom uso!

### RF-NOT-15 · Venda manual confirmada · **M12**
**Quando:** o admin registra uma venda manual (só se o cliente tiver e-mail).
**Assunto:** Compra confirmada: pedido {código} 🦆

> Oi, {primeiro nome}!
>
> Sua compra na atlética foi registrada. Este e-mail é o seu comprovante.
>
> **Pedido {código}**
> {lista de itens}
> Pago com {forma de pagamento} em {data}.
>
> *Encomenda:* {Previsão de entrega: {previsão}.} Quando ficar pronto, você recebe um e-mail com o local e o horário de retirada.

### RF-NOT-16 · Pagamento manual confirmado · **M12**
**Quando:** o admin registra o pagamento de uma reserva direto à atlética (só se o cliente tiver e-mail).
**Assunto:** Pagamento confirmado: {campanha} 🦆

> Oi, {primeiro nome}!
>
> A atlética registrou o pagamento de **{total}** ({forma de pagamento}, em {data}) das suas reservas da campanha **{campanha}**. Suas peças estão garantidas e vão para a produção.
>
> {lista de reservas com itens}
>
> Quando ficar pronto, você recebe um e-mail com o local e o horário de retirada.

### RF-NOT-17 · Alerta ao admin: estorno ou contestação
**Quando:** um pagamento é contestado ou estornado. Vai para todos os admins ativos.
**Assunto:** ⚠️ {Estorno | Contestação} no pedido {código}

> {Tipo}: o pagamento de {valor} ({forma de pagamento}, Mercado Pago {id}) do pedido **{código}**, de {cliente} ({e-mail}), foi {estornado | contestado}.
>
> O que o sistema já fez: {ex.: "pedido marcado como Estornado; peças devolvidas ao estoque" | "pedido marcado para atenção; nada mudou no estoque"}.
>
> O que fazer: confira no app do Mercado Pago e, depois de tratar, registre o que foi feito em "Resolver alerta" no pedido.
>
> [Abrir o pedido no painel] → link do painel
