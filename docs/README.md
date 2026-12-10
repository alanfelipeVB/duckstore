# DuckStore — Documentação do projeto

Loja virtual da atlética de Odontologia da Afya FIPMoc (Montes Claros – MG). Mascote: Patão. Cor predominante: vermelho-vinho.

**Status:** Etapa 7 — documentação aguardando aprovação. Nenhum código foi escrito.

## Documentos

| # | Documento | Conteúdo |
|---|---|---|
| 1 | [Requisitos funcionais](01-requisitos-funcionais.md) | O que o sistema faz, por módulo |
| 2 | [Requisitos não funcionais](02-requisitos-nao-funcionais.md) | Desempenho, segurança, LGPD, usabilidade |
| 3 | [Regras de negócio](03-regras-de-negocio.md) | Estoque, encomendas, pagamentos, cupons, juros, cancelamentos |
| 4 | [Fluxos de utilização](04-fluxos.md) | Passo a passo e diagramas de status |
| 5 | [Modelagem do banco de dados](05-modelo-de-dados.md) | Tabelas, campos e relacionamentos |
| 6 | [Arquitetura](06-arquitetura.md) | Stack, módulos, tarefas agendadas, integrações, hospedagem |
| 7 | [Plano de desenvolvimento](07-plano-de-desenvolvimento.md) | Etapas de implementação (M0–M14) |
| 8 | [Textos dos e-mails](08-textos-dos-emails.md) | Assunto e corpo dos 17 e-mails automáticos (M10) |
| 9 | [Publicação, backup e checklist](PUBLICACAO.md) | Hostinger, domínio, DNS do e-mail, backup, homologação e virada para produção |

## Decisões de levantamento (Etapas 1–6)

Todas as decisões foram aprovadas pelo responsável do projeto em 02/12/2026 e estão consolidadas nos documentos acima. Itens marcados **[assumido]** nos documentos são detalhes que defini por padrão e que precisam de confirmação — estão listados abaixo.

## Pendências para aprovação

| # | Ponto | Proposta adotada nos documentos |
|---|---|---|
| P1 | Preço diferente por variação (ex.: GG mais caro) | Permitido: preço opcional por variação; vazio = preço do produto |
| P2 | Horário das Datas X e Y | Data **e hora** configuráveis; padrão 23h59 (horário de Brasília) |
| P3 | Limite de uso de cupom × pedidos pendentes | Pedido pendente **ocupa** a vaga enquanto não expira; o uso só é **consumido** quando pago; se expirar ou não for pago, a vaga volta |
| P4 | Cupom em encomenda e limite atingido antes do pagamento | O desconto garantido na reserva é honrado mesmo se o limite se esgotar depois |
| P5 | Pedido de exclusão de dados (LGPD) | Administrador pode **anonimizar** um cliente; registros financeiros são mantidos sem dados pessoais |
| P6 | Prazo de troca | Configurável no painel; padrão 7 dias após a retirada |
| P7 | Kit com tamanhos | O cliente escolhe a variação de cada peça do kit; disponibilidade do kit = menor disponibilidade entre as peças |
| P9 | Carrinho de encomenda com várias campanhas | Uma campanha por carrinho (cada campanha tem datas próprias) |
| P10 | Mudar produto de estoque para encomenda (ou vice-versa) | Bloqueado após a primeira venda/reserva |
| P11 | PIX aprovado depois que o pedido de estoque expirou | Aceita se houver estoque; senão, pedido marcado para o admin resolver |
| P12 | Reserva manual feita entre a Data X e a Data Y | Cobrança gerada na hora (ou somada à pendente do mesmo e-mail) |
| P13 | Arredondamento dos juros | Ao centavo, meio para cima |
| P14 | Pedidos feitos em modo de teste | Marcados como teste e excluídos dos relatórios financeiros |
| P8 | Domínio | **duckstore.com.br** — consultado em 02/12/2026 no Registro.br e sem registro (disponível naquele momento); titular: mesmo diretor da conta Mercado Pago |
