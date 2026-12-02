# 1. Requisitos funcionais

Convenção: **RF-XXX-nn**. "Cliente" = qualquer visitante que compra (sem login). "Admin" = administrador do painel (todos com o mesmo acesso).

## 1.1 Loja — navegação e conteúdo (LOJ)

| ID | Requisito |
|---|---|
| RF-LOJ-01 | Página inicial com: carrossel de banners, destaque da campanha de encomenda aberta com contagem regressiva até a Data X, vitrine de pronta entrega, vitrine de kits, chamada para a página Equipe e rodapé com contatos e redes. |
| RF-LOJ-02 | Catálogo dividido em duas áreas: **Pronta entrega** (estoque) e **Encomendas** (agrupadas por campanha). |
| RF-LOJ-03 | Navegação por categorias, filtro por tamanho, busca por nome e ordenação (ordem definida pelo admin, menor preço, maior preço). |
| RF-LOJ-04 | Produto esgotado aparece com selo "Esgotado" e sem botão de compra. |
| RF-LOJ-05 | Página de produto com galeria de fotos que muda conforme a cor selecionada, seleção de variações (tamanho, cor, modelo), tabela de medidas (quando houver) e preço. |
| RF-LOJ-06 | Em produto de estoque com quantidade abaixo do limite de alerta, exibir "Últimas unidades" (sem mostrar o número). |
| RF-LOJ-07 | Em produto de encomenda, exibir: campanha, Data X, Data Y, previsão de entrega (se informada) e o aviso "Reservar não garante a compra; o link de pagamento chega por e-mail após [Data X]". |
| RF-LOJ-08 | Em produto personalizável, exibir os campos de personalização definidos pelo admin, com limites e acréscimo de preço (se houver). |
| RF-LOJ-09 | Kits: o cliente escolhe a variação de cada peça do kit. |
| RF-LOJ-10 | Página **Equipe**: integrantes agrupados por diretoria, com foto, nome e cargo; descrição e Instagram opcionais. |
| RF-LOJ-11 | Páginas institucionais: Como funciona, Termos e trocas, Política de privacidade (conteúdo editável no painel). |
| RF-LOJ-12 | Interface com estados ilustrados do Patão: carrinho vazio, carregamento, compra confirmada e página não encontrada. |
| RF-LOJ-13 | Faixa "MODO TESTE" visível em toda a loja quando o Mercado Pago estiver em ambiente de testes. |

## 1.2 Carrinho e checkout (CHK)

| ID | Requisito |
|---|---|
| RF-CHK-01 | Carrinho salvo no navegador do cliente. |
| RF-CHK-02 | O carrinho não aceita itens de estoque e de encomenda juntos; ao tentar misturar, o sistema explica e oferece finalizar ou esvaziar o carrinho atual. |
| RF-CHK-03 | Carrinho de encomenda contém itens de **uma única campanha**. **[assumido]** |
| RF-CHK-04 | Checkout em página única: nome, e-mail, WhatsApp, curso e período (texto livre), cupom, resumo de valores. |
| RF-CHK-05 | O navegador lembra os dados do cliente para a próxima compra (armazenamento local, apenas no aparelho). |
| RF-CHK-06 | Aceites: Termos + Política de privacidade (obrigatório); "Estou ciente de que, após o pagamento, não há reembolso" (obrigatório em encomenda); autorização de contato por WhatsApp (opcional). |
| RF-CHK-07 | Checkout de **estoque** termina no pagamento (PIX ou cartão). |
| RF-CHK-08 | Checkout de **encomenda** termina em "Confirmar reserva", sem pagamento. |
| RF-CHK-09 | Verificação anti-robô invisível (Cloudflare Turnstile) no envio do checkout. |
| RF-CHK-10 | Tela de confirmação com número do pedido, resumo e instruções (retirada ou próximos passos da encomenda). |

## 1.3 Pagamento (PAG)

| ID | Requisito |
|---|---|
| RF-PAG-01 | Pagamento dentro da loja (Checkout Transparente do Mercado Pago): PIX e cartão de crédito. |
| RF-PAG-02 | PIX: exibir QR Code e código copia-e-cola com contador de 30 minutos; a tela confirma automaticamente quando o pagamento é aprovado. |
| RF-PAG-03 | Cartão: exibir opções de parcelamento conforme a tabela de juros do painel, respeitando máximo de parcelas e parcela mínima; mostrar total com juros antes de confirmar. |
| RF-PAG-04 | Pagamento recusado: o cliente pode tentar de novo enquanto o prazo estiver aberto. |
| RF-PAG-05 | Página de pagamento de encomenda acessada pelo link único do e-mail, com resumo de todas as reservas do cliente na campanha. |
| RF-PAG-06 | Confirmação de pagamentos por webhook do Mercado Pago e por conferência periódica dos pagamentos pendentes. |
| RF-PAG-07 | Tratamento de estorno e contestação: pedido passa a "Estornado", alerta no painel e e-mail aos admins. |

## 1.4 Painel — acesso e segurança (ACE)

| ID | Requisito |
|---|---|
| RF-ACE-01 | Login individual por e-mail e senha; recuperação de senha por e-mail. |
| RF-ACE-02 | Qualquer admin cria, edita e desativa outros admins; não é possível desativar o último admin ativo. |
| RF-ACE-03 | Registro de atividades imutável (quem, o quê, quando, valores antes/depois) para: preços, estoque, pagamentos manuais, cancelamentos, cupons, datas de campanha, configurações de pagamento, admins. |
| RF-ACE-04 | Consulta do registro de atividades com filtros (admin, período, tipo de ação). |

## 1.5 Painel — início e alertas (DSH)

| ID | Requisito |
|---|---|
| RF-DSH-01 | Indicadores: vendas do dia e do mês, valor recebido, valor pendente. |
| RF-DSH-02 | Campanhas abertas/em cobrança com contagem de reservas, pagas e não pagas. |
| RF-DSH-03 | Alertas: estoque baixo, estornos/contestações, reembolsos pendentes, pedidos prontos não retirados. |

## 1.6 Painel — personalização e conteúdo (CNT)

| ID | Requisito |
|---|---|
| RF-CNT-01 | Alterar logo da loja. |
| RF-CNT-02 | Definir cor principal e secundária; o sistema gera os tons e alerta quando o contraste prejudicar a leitura. |
| RF-CNT-03 | Banners: imagem para computador e para celular, link de destino, ordem, data de início e de fim, ativo/inativo. |
| RF-CNT-04 | Editar contatos (Instagram, WhatsApp, e-mail) e local/horário de retirada padrão. |
| RF-CNT-05 | Editar páginas institucionais. |
| RF-CNT-06 | Equipe: CRUD de diretorias e integrantes, com ordenação. |

## 1.7 Painel — catálogo (CAT)

| ID | Requisito |
|---|---|
| RF-CAT-01 | CRUD de categorias com ordenação. |
| RF-CAT-02 | CRUD de produtos com tipo **estoque** ou **encomenda** (imutável após a primeira venda/reserva). |
| RF-CAT-03 | Variações por produto (tamanho, cor, modelo), cada uma com preço opcional próprio (P1) e, em estoque, quantidade. |
| RF-CAT-04 | Imagens por produto, opcionalmente vinculadas a uma cor; reordenação; redimensionamento e conversão para WebP automáticos. |
| RF-CAT-05 | Tabelas de medidas reutilizáveis, vinculáveis a produtos. |
| RF-CAT-06 | Campos de personalização por produto (somente encomenda): rótulo, tipo (texto/número), limite de caracteres ou faixa numérica, obrigatório, e acréscimo de preço do produto. |
| RF-CAT-07 | Kits: produto composto por outros produtos do mesmo tipo (estoque ou encomenda), com preço próprio. |
| RF-CAT-08 | Limite de alerta de estoque baixo por produto (padrão 3). |
| RF-CAT-09 | Ativar/desativar produto e definir ordem de exibição. |

## 1.8 Painel — estoque (EST)

| ID | Requisito |
|---|---|
| RF-EST-01 | Registrar movimentações: entrada, ajuste (+/−), perda/avaria, com observação. |
| RF-EST-02 | Movimentações automáticas: venda online, venda manual, troca, estorno (devolução ao estoque). |
| RF-EST-03 | Histórico de movimentações por variação, com data, tipo, quantidade, pedido relacionado e autor. |
| RF-EST-04 | Visão de estoque físico, reservado em checkout (pedidos aguardando pagamento) e disponível. |

## 1.9 Painel — campanhas de encomenda (CMP)

| ID | Requisito |
|---|---|
| RF-CMP-01 | CRUD de campanhas: nome, descrição, abertura das reservas, Data X, Data Y, previsão de entrega, local/horário de retirada. |
| RF-CMP-02 | Preços dos produtos da campanha ficam bloqueados após a Data X. |
| RF-CMP-03 | Prorrogar a Data Y (os links pendentes passam a valer até a nova data; e-mail de prorrogação). |
| RF-CMP-04 | Lista de reservas com filtros por status (reservado, aguardando pagamento, pago, não pago, cancelado...). |
| RF-CMP-05 | Botão "Cobrar no WhatsApp" por cliente não pagante: abre o WhatsApp do admin com mensagem pronta e link de pagamento. |
| RF-CMP-06 | Lista de produção: totais pagos por produto/cor/tamanho/modelo + lista de personalizações; exportação Excel/CSV. |
| RF-CMP-07 | Mudança de status em lote por campanha (Em produção, Pronto para retirada) com ajuste individual. |
| RF-CMP-08 | Cancelar campanha: avisa todos os clientes, estorna pagamentos do Mercado Pago e cria "Reembolso pendente" para pagamentos manuais. |
| RF-CMP-09 | Admin pode alterar ou cancelar uma reserva individual (antes do pagamento). |

## 1.10 Painel — pedidos, retirada e trocas (PED)

| ID | Requisito |
|---|---|
| RF-PED-01 | Lista de pedidos (estoque e encomenda) com busca e filtros por status, tipo, período, forma de pagamento. |
| RF-PED-02 | Detalhe do pedido: itens, personalizações, pagamentos, histórico de status, e-mails enviados. |
| RF-PED-03 | Tela de retirada (otimizada para celular): busca por nome ou número, conferência de itens, marcar como retirado (registra data e admin). |
| RF-PED-04 | Registrar troca de tamanho em pedido de estoque retirado, dentro do prazo configurado, com ajuste automático de estoque. |
| RF-PED-05 | Cancelar pedido de estoque não pago. |

## 1.11 Painel — vendas e pagamentos manuais (MAN)

| ID | Requisito |
|---|---|
| RF-MAN-01 | Venda manual de estoque: cliente (nome obrigatório; e-mail, WhatsApp, curso, período opcionais), itens, forma de pagamento (PIX, dinheiro, maquininha, outro), data, comprovante opcional; baixa no estoque. |
| RF-MAN-02 | Reserva manual em campanha de encomenda, permitida até a Data Y. |
| RF-MAN-03 | Cupom e desconto manual (com justificativa obrigatória) em vendas manuais. |
| RF-MAN-04 | Pagamento manual de cobrança de encomenda: forma, data, comprovante opcional; sempre pelo valor total. |
| RF-MAN-05 | Registrar reembolso manual concluído (para "Reembolso pendente"). |

## 1.12 Painel — cupons e juros (CUP / JUR)

| ID | Requisito |
|---|---|
| RF-CUP-01 | CRUD de cupons: código, tipo (percentual ou valor fixo), valor, validade, limite total, limite por e-mail, valor mínimo, produtos específicos, lista de e-mails exclusivos, nome de campanha promocional, ativo. |
| RF-CUP-02 | Consulta de usos por cupom (pedidos, valores descontados). |
| RF-JUR-01 | Tabela de juros: percentual por número de parcelas (1x a Nx). |
| RF-JUR-02 | Configurar máximo de parcelas e valor mínimo da parcela. |

## 1.13 Painel — relatórios e financeiro (REL)

| ID | Requisito |
|---|---|
| RF-REL-01 | Relatórios: vendas por período, por produto/variação, por forma de pagamento, por curso/período; recebido × pendente; cupons usados; descontos manuais com justificativa. |
| RF-REL-02 | Financeiro: valor bruto, juros, taxas do Mercado Pago e valor líquido por pagamento e por período. |
| RF-REL-03 | Exportação de relatórios para Excel/CSV. |
| RF-REL-04 | Lista de reembolsos (pendentes e concluídos). |

## 1.14 Painel — configurações de pagamento (CFG)

| ID | Requisito |
|---|---|
| RF-CFG-01 | Credenciais do Mercado Pago de teste e de produção, armazenadas criptografadas e exibidas mascaradas. |
| RF-CFG-02 | Chave para alternar ambiente de teste/produção. |
| RF-CFG-03 | Ativar/desativar formas de pagamento (PIX, cartão). |
| RF-CFG-04 | Exibir a URL de webhook a ser cadastrada no Mercado Pago e o status do último evento recebido. |
| RF-CFG-05 | Configurar prazo de troca (padrão 7 dias). |

## 1.15 Notificações por e-mail (NOT)

Remetente "DuckStore – Atlética de Odontologia"; resposta para o e-mail de contato do painel. Textos fixos, aprovados antes da implementação.

| ID | E-mail | Gatilho |
|---|---|---|
| RF-NOT-01 | Pagamento confirmado (estoque) | Pagamento aprovado |
| RF-NOT-02 | Retirada registrada | Admin marca retirado |
| RF-NOT-03 | Reserva confirmada | Cliente confirma reserva |
| RF-NOT-04 | Link de pagamento | Data X (automático) |
| RF-NOT-05 | Lembrete — 2 dias antes | 2 dias antes da Data Y |
| RF-NOT-06 | Lembrete — último dia | Dia da Data Y |
| RF-NOT-07 | Prazo prorrogado | Admin prorroga Data Y |
| RF-NOT-08 | Pagamento confirmado (encomenda) | Pagamento aprovado |
| RF-NOT-09 | Reserva não paga | Prazo final encerrado |
| RF-NOT-10 | Em produção | Status em lote/individual |
| RF-NOT-11 | Pronto para retirada (local e horário) | Status em lote/individual |
| RF-NOT-12 | Campanha cancelada | Admin cancela campanha |
| RF-NOT-13 | Estorno de pagamento | Estorno/contestação |
| RF-NOT-14 | Troca registrada | Admin registra troca |
| RF-NOT-15 | Venda manual confirmada | Admin registra venda (se houver e-mail) |
| RF-NOT-16 | Pagamento manual confirmado | Admin registra pagamento (se houver e-mail) |
| RF-NOT-17 | Alerta ao admin: estorno/contestação | Estorno/contestação |

Os e-mails ficam registrados por pedido (enviado, falhou) e podem ser reenviados pelo admin.

## 1.16 LGPD (LGP)

| ID | Requisito |
|---|---|
| RF-LGP-01 | Anonimizar cliente a pedido (P5): remove nome, e-mail, WhatsApp, curso e período, mantendo os valores para o financeiro. |

## 1.17 Fora do escopo desta versão

Área do cliente / consulta de pedidos · Login de cliente · "Avise-me quando chegar" · Preço promocional sem cupom · Boleto · Frete/entrega por transportadora · Mensagens automáticas por WhatsApp (fase 2, API oficial da Meta) · Controle do mínimo de produção · Edição dos textos de e-mail pelo painel · Verificação em duas etapas · Nota fiscal · Ingressos/eventos.
