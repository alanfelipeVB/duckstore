# 4. Fluxos de utilização

## 4.1 Compra de pronta entrega (estoque)

1. Cliente navega em **Pronta entrega**, escolhe produto e variação, adiciona ao carrinho.
2. No checkout, informa nome, e-mail, WhatsApp, curso e período; aplica cupom (opcional); aceita os Termos.
3. Escolhe PIX ou cartão (com parcelas, se quiser) e confirma.
4. Sistema cria o pedido **Aguardando pagamento** e reserva as peças por 30 minutos.
5. PIX: tela com QR Code, copia-e-cola e contador. Cartão: resposta imediata.
6. Mercado Pago aprova → webhook (ou conferência periódica) → pedido **Pago**, baixa no estoque, e-mail "Pagamento confirmado" com instruções de retirada.
7. Sem pagamento em 30 min → pedido **Expirado**, peças liberadas.
8. No dia da entrega, admin marca **Retirado** → e-mail de comprovante.

```mermaid
stateDiagram-v2
    [*] --> AguardandoPagamento: checkout
    AguardandoPagamento --> Pago: pagamento aprovado
    AguardandoPagamento --> Expirado: 30 min sem pagamento
    AguardandoPagamento --> Cancelado: admin cancela
    Pago --> Retirado: admin marca retirada
    Pago --> Estornado: estorno/contestação
    Retirado --> Estornado: contestação
    Retirado --> Retirado: troca de tamanho
```

## 4.2 Reserva de encomenda

1. Cliente abre a campanha em **Encomendas**, escolhe produto, variação e personalização.
2. No checkout, informa os dados, cupom (opcional), aceita Termos e o aviso "sem reembolso após pagamento".
3. Clica em **Confirmar reserva** → pedido **Reservado** (preço e desconto garantidos) → e-mail "Reserva confirmada".
4. Cliente pode fazer outras reservas na mesma campanha com o mesmo e-mail.

## 4.3 Ciclo da campanha (automático)

```mermaid
sequenceDiagram
    participant Cron as Agendador (cron 1/min)
    participant Sis as Sistema
    participant Cli as Cliente
    participant MP as Mercado Pago
    Note over Sis: Data X
    Cron->>Sis: fechar campanha
    Sis->>Sis: bloqueia reservas e preços
    Sis->>Sis: agrupa reservas por e-mail em cobranças
    Sis->>Cli: e-mail com link de pagamento
    Note over Sis: Data Y − 2 dias / Data Y
    Cron->>Sis: lembretes às cobranças pendentes
    Sis->>Cli: e-mails de lembrete
    Cli->>Sis: abre o link, escolhe PIX ou cartão
    Sis->>MP: cria pagamento
    MP-->>Sis: webhook aprovado
    Sis->>Cli: e-mail "Pagamento confirmado"
    Note over Sis: Prazo final (Data Y ou prorrogada)
    Cron->>Sis: encerrar cobranças pendentes
    Sis->>Cli: e-mail "Reserva não paga"
```

```mermaid
stateDiagram-v2
    [*] --> Reservado: cliente confirma reserva
    Reservado --> AguardandoPagamento: Data X
    Reservado --> Cancelado: admin cancela
    AguardandoPagamento --> Pago: pagamento (online ou manual)
    AguardandoPagamento --> NaoPago: prazo final encerrado
    NaoPago --> Pago: pagamento manual
    Pago --> EmProducao: admin (lote/individual)
    EmProducao --> ProntoRetirada: admin (lote/individual)
    ProntoRetirada --> Retirado: admin marca retirada
    Pago --> Estornado: estorno/contestação
    Reservado --> Cancelado: campanha cancelada
    AguardandoPagamento --> Cancelado: campanha cancelada
    Pago --> Cancelado: campanha cancelada (com estorno/reembolso)
```

## 4.4 Prorrogação da Data Y

1. Admin abre a campanha e informa a nova Data Y.
2. Sistema registra na auditoria, mantém os links das cobranças pendentes válidos até a nova data e envia "Prazo prorrogado" aos pendentes.
3. Lembretes são recalculados pela nova data.

## 4.5 Cobrança de quem não pagou

1. Admin filtra a campanha por **Aguardando pagamento** ou **Não pago**.
2. Clica em **Cobrar no WhatsApp** → abre o WhatsApp do próprio admin com mensagem pronta e link de pagamento.
3. Se o cliente pagar por fora, admin usa **Registrar pagamento manual**.

## 4.6 Produção e retirada

1. Após o prazo final, admin abre **Lista de produção** → exporta totais por produto/cor/tamanho/modelo e a lista de personalizações → envia ao fornecedor.
2. Admin muda a campanha para **Em produção** → e-mail aos pagantes.
3. Peças chegam → **Pronto para retirada** com local e horário → e-mail aos pagantes.
4. No dia da entrega, admin usa a **Tela de retirada** no celular: busca, confere, marca **Retirado**.

## 4.7 Venda manual

1. Admin → Vendas → **Nova venda manual**.
2. Escolhe tipo (estoque ou campanha de encomenda), itens, cliente, cupom ou desconto manual com justificativa.
3. Informa forma de pagamento, data e comprovante (opcional).
4. Estoque: pedido Pago e baixa no estoque. Encomenda: reserva criada (RN-31).
5. E-mail de confirmação se houver e-mail; ação registrada na auditoria.

## 4.8 Cancelamento de campanha

1. Admin → Campanha → **Cancelar campanha** → confirma (com motivo).
2. Sistema cancela todas as reservas.
3. Pagamentos Mercado Pago → estorno automático; pagamentos manuais → **Reembolso pendente**.
4. E-mail "Campanha cancelada" a todos os clientes.
5. Admin devolve o dinheiro dos manuais e marca cada reembolso como concluído.

## 4.9 Estorno / contestação (webhook)

1. Mercado Pago avisa estorno ou contestação.
2. Pedido → **Estornado**; peças não retiradas voltam ao estoque.
3. Alerta no painel + e-mail aos admins + e-mail ao cliente.

## 4.10 Troca de tamanho

1. Cliente procura a atlética com a peça sem uso, dentro do prazo.
2. Admin abre o pedido → **Registrar troca** → escolhe a variação nova (só disponíveis).
3. Estoque: entrada da devolvida, saída da nova. E-mail ao cliente.
