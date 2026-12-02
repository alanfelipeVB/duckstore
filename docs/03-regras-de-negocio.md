# 3. Regras de negócio

Convenção: **RN-nn**. Itens **[assumido]** estão listados como pendências no [README](README.md).

## 3.1 Clientes

- **RN-01** Qualquer pessoa pode comprar, sem cadastro nem login.
- **RN-02** O cliente é identificado por **e-mail** (normalizado: minúsculas, sem espaços). O nome acompanha o e-mail.
- **RN-03** Dados coletados em toda compra/reserva: nome, e-mail, WhatsApp, curso e período (texto livre).
- **RN-04** Não há área do cliente; toda comunicação é por e-mail (WhatsApp manual pelo admin na fase 1).

## 3.2 Produtos

- **RN-05** Todo produto é **estoque** ou **encomenda**; um mesmo produto nunca está nos dois modelos. O tipo não pode ser alterado depois da primeira venda ou reserva. **[assumido]**
- **RN-06** Produto de encomenda pertence a exatamente uma campanha.
- **RN-07** Variações combinam tamanho, cor e modelo, conforme o produto. Cada variação pode ter preço próprio; se vazio, vale o preço do produto. **[assumido — P1]**
- **RN-08** Personalização existe somente em produtos de encomenda; o acréscimo de preço é opcional, por produto (padrão R$ 0).
- **RN-09** Kit é um produto composto por outros produtos do mesmo tipo, com preço próprio. O cliente escolhe a variação de cada peça. Em estoque, a disponibilidade do kit é a menor disponibilidade entre as peças escolhidas e a venda dá baixa em cada peça. **[assumido — P7]**

## 3.3 Carrinho

- **RN-10** O carrinho contém só itens de estoque **ou** só itens de encomenda.
- **RN-11** Carrinho de encomenda contém itens de uma única campanha. **[assumido]**
- **RN-12** Não há limite de unidades por cliente.

## 3.4 Venda de estoque

- **RN-13** Ao finalizar o checkout, o pedido é criado em **Aguardando pagamento** e as peças ficam reservadas por **30 minutos**.
- **RN-14** Estoque disponível = estoque físico − peças reservadas em pedidos aguardando pagamento ainda dentro do prazo.
- **RN-15** Se o pagamento não for aprovado em 30 minutos, o pedido vira **Expirado** e as peças voltam a ficar disponíveis. Nenhum e-mail é enviado.
- **RN-16** Pagamento recusado não cancela o pedido: o cliente pode tentar de novo dentro dos 30 minutos.
- **RN-17** Com o pagamento aprovado, o pedido vira **Pago (pronto para retirada)** e é registrada a movimentação "venda online".
- **RN-18** Se um pagamento for aprovado após a expiração (ex.: PIX pago no último segundo e confirmado depois), o sistema aceita o pagamento se houver estoque; se não houver, o pedido fica marcado para o admin resolver (estorno ou entrega posterior) e gera alerta. **[assumido]**
- **RN-19** Produto esgotado continua visível, sem botão de compra. Alerta de estoque baixo quando a disponibilidade fica igual ou abaixo do limite do produto (padrão 3).

## 3.5 Movimentações de estoque

- **RN-20** Tipos: entrada, ajuste (+/−), perda/avaria (manuais); venda online, venda manual, troca (saída e entrada), devolução por estorno (automáticos).
- **RN-21** Toda movimentação registra data, tipo, quantidade, autor, pedido relacionado (se houver) e observação. O estoque físico nunca fica negativo.

## 3.6 Encomendas e campanhas

- **RN-22** Encomendas são organizadas em campanhas com: abertura das reservas, **Data X** (fim das reservas) e **Data Y** (fim do pagamento). Datas com hora; padrão 23h59. **[assumido — P2]**
- **RN-23** Reservar não garante a compra. A reserva é confirmada só com o pagamento.
- **RN-24** Na reserva, o **preço** e o **desconto de cupom** ficam garantidos.
- **RN-25** O cliente não altera nem cancela a reserva; só o admin, antes do pagamento.
- **RN-26** Na **Data X**, automaticamente: novas reservas são bloqueadas, os preços da campanha ficam travados, as reservas do mesmo e-mail são unificadas em **uma cobrança**, as reservas passam a **Aguardando pagamento** e o link de pagamento é enviado por e-mail.
- **RN-27** O pagamento é sempre do **valor total** da cobrança.
- **RN-28** Lembretes por e-mail: 2 dias antes da Data Y e no dia da Data Y (apenas para cobranças pendentes).
- **RN-29** O admin pode **prorrogar a Data Y**; os links pendentes passam a valer até a nova data e os clientes pendentes recebem e-mail de prorrogação. Os lembretes passam a seguir a nova data.
- **RN-30** Encerrado o prazo final, cobranças pendentes ficam **Não pago** e o link expira. O admin ainda pode registrar pagamento manual.
- **RN-31** Reserva manual pelo admin é permitida até a Data Y; se feita após a Data X, a cobrança é gerada na hora (ou somada à cobrança pendente do mesmo e-mail). **[assumido]**
- **RN-32** Status da reserva: Reservado → Aguardando pagamento → Pago → Em produção → Pronto para retirada → Retirado; saídas: Não pago, Cancelado, Estornado.
- **RN-33** Mudanças para Em produção e Pronto para retirada são feitas por campanha (em lote, só para pedidos pagos), com ajuste individual. Cada mudança envia e-mail.
- **RN-34** O controle do pedido mínimo de produção fica fora do sistema.

## 3.7 Cancelamentos e reembolsos

- **RN-35** Após o pagamento, **não há reembolso** por desistência do cliente (aceite obrigatório no checkout de encomenda).
- **RN-36** **Cancelar campanha**: todas as reservas são canceladas; pagamentos pelo Mercado Pago são estornados automaticamente; pagamentos manuais geram **Reembolso pendente** até o admin registrar a devolução; todos os clientes recebem e-mail.
- **RN-37** Taxas do Mercado Pago não devolvidas em estornos são custo da atlética.
- **RN-38** Estorno ou contestação iniciado pelo cliente/cartão: pedido vira **Estornado**, alerta no painel e e-mail aos admins. Se a peça de estoque ainda não foi retirada, volta ao estoque.

## 3.8 Trocas

- **RN-39** Apenas troca de **tamanho**, apenas em produtos de **estoque**, peça sem uso, com o tamanho desejado disponível, dentro do prazo configurado (padrão 7 dias após a retirada). **[assumido — P6]**
- **RN-40** A troca é registrada pelo admin: entrada da peça devolvida e saída da nova no estoque; o cliente recebe e-mail.
- **RN-41** Itens de encomenda e personalizados não têm troca.

## 3.9 Retirada

- **RN-42** Entrega em mãos. O admin marca o pedido como **Retirado** (data e admin registrados) e o cliente recebe e-mail de comprovante.

## 3.10 Cupons

- **RN-43** Tipos: percentual ou valor fixo. O desconto nunca deixa o total abaixo de R$ 0,00.
- **RN-44** Regras opcionais por cupom: período de validade, limite total, limite por e-mail, valor mínimo do pedido, produtos específicos, lista de e-mails exclusivos, nome de campanha promocional.
- **RN-45** Vale em estoque e em encomenda. Um cupom por pedido.
- **RN-46** Valor mínimo e produtos específicos consideram o subtotal dos itens elegíveis, antes de juros. Em cupom restrito a produtos, o desconto incide só sobre esses itens.
- **RN-47** Uso de cupom: pedido pendente **ocupa** uma vaga do limite enquanto não expira; o uso só é **consumido** quando o pedido é pago; se o pedido expirar, ficar não pago ou for cancelado, a vaga volta. **[assumido — P3]**
- **RN-48** Desconto garantido na reserva de encomenda é honrado no pagamento mesmo que o cupom tenha vencido ou esgotado depois. **[assumido — P4]**
- **RN-49** Cupom pode ser usado em venda manual.

## 3.11 Pagamentos e juros

- **RN-50** Formas aceitas online: PIX e cartão de crédito. Sem boleto.
- **RN-51** PIX e cartão à vista: sem acréscimo.
- **RN-52** Parcelamento: tabela própria (percentual por número de parcelas), máximo de parcelas e parcela mínima configuráveis; a mesma tabela vale para estoque e encomenda.
- **RN-53** Ordem de cálculo: subtotal (itens + personalização) → − desconto do cupom → − desconto manual (só venda manual) → = total do pedido → + juros do parcelamento (sobre o total da cobrança) → = valor pago.
- **RN-54** Juros = total × percentual da faixa escolhida; arredondamento ao centavo (meio para cima). **[assumido]**
- **RN-55** A conta Mercado Pago deve estar configurada para **absorver** o custo do parcelamento (o comprador paga apenas os juros da tabela da DuckStore) — item obrigatório do checklist de implantação.
- **RN-56** Um PIX gerado vale 30 minutos; na encomenda, pode ser gerado novamente até o prazo final.
- **RN-57** Recebimento numa conta Mercado Pago no CPF de um diretor. Sem nota fiscal.

## 3.12 Vendas e pagamentos manuais

- **RN-58** Venda manual: nome obrigatório; e-mail, WhatsApp, curso e período opcionais; formas: PIX, dinheiro, maquininha, outro; comprovante opcional. Estoque: baixa imediata e pedido já como Pago. Encomenda: segue RN-31.
- **RN-59** Desconto manual exige justificativa e aparece nos relatórios.
- **RN-60** Pagamento manual de cobrança: forma, data, comprovante opcional, sempre pelo valor total.
- **RN-61** Venda e pagamento manuais enviam e-mail de confirmação quando houver e-mail.

## 3.13 Administração

- **RN-62** Todos os admins têm o mesmo acesso.
- **RN-63** As ações listadas em RF-ACE-03 são registradas de forma imutável.
- **RN-64** Com o Mercado Pago em ambiente de testes, a loja exibe a faixa "MODO TESTE" e pedidos de teste são marcados e excluídos dos relatórios financeiros. **[assumido]**
