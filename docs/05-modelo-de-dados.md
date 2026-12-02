# 5. Modelagem do banco de dados

MySQL/MariaDB. Nomes em português, como no SocorrePay. Valores em **centavos** (`BIGINT`). Datas em America/Sao_Paulo. Todas as tabelas têm `id` e `created_at`/`updated_at`, salvo indicação contrária.

## 5.1 Diagrama (principais relações)

```mermaid
erDiagram
    campanhas ||--o{ produtos : "contém (encomenda)"
    categorias ||--o{ produtos : agrupa
    tabelas_medidas ||--o{ produtos : usa
    produtos ||--o{ variacoes : tem
    produtos ||--o{ imagens_produto : tem
    produtos ||--o{ campos_personalizacao : tem
    produtos ||--o{ itens_kit : "kit contém"
    variacoes ||--o{ movimentacoes_estoque : registra
    clientes ||--o{ pedidos : faz
    campanhas ||--o{ pedidos : recebe
    pedidos ||--o{ itens_pedido : contém
    cobrancas ||--o{ pedidos : "agrupa"
    cobrancas ||--o{ pagamentos : recebe
    pagamentos ||--o{ reembolsos : gera
    cupons ||--o{ pedidos : "aplicado em"
    cupons ||--o{ cupom_produtos : restringe
    cupons ||--o{ cupom_emails : restringe
    pedidos ||--o{ trocas : tem
    pedidos ||--o{ historico_status : registra
    diretorias ||--o{ integrantes : agrupa
    usuarios ||--o{ auditoria : executa
```

## 5.2 Administração e configuração

**usuarios** (admins) — `nome`, `email` (único), `password`, `ativo`, `ultimo_acesso_em`, `remember_token`.

**configuracoes** — chave/valor: `chave` (única), `valor` (JSON), `criptografado` (bool). Guarda logo, cores, contatos, retirada padrão, prazo de troca, máximo de parcelas, parcela mínima, formas de pagamento ativas, ambiente MP e credenciais (criptografadas).

**tabela_juros** — `parcelas` (1..N, único), `percentual_centesimos` (ex.: 450 = 4,50%), `ativo`.

**banners** — `titulo`, `imagem_desktop`, `imagem_mobile`, `link`, `ordem`, `inicia_em`, `termina_em`, `ativo`.

**paginas** — `slug` (único: como-funciona, termos, privacidade), `titulo`, `conteudo`, `atualizado_por`.

**diretorias** — `nome`, `ordem`.
**integrantes** — `diretoria_id`, `nome`, `cargo`, `descricao`, `foto`, `instagram`, `ordem`, `ativo`.

**auditoria** (imutável, sem `updated_at`) — `usuario_id`, `acao`, `entidade_tipo`, `entidade_id`, `antes` (JSON), `depois` (JSON), `ip`, `created_at`. Triggers impedem UPDATE/DELETE.

## 5.3 Catálogo

**categorias** — `nome`, `slug`, `ordem`, `ativo`.

**tabelas_medidas** — `nome` (ex.: "Camiseta tradicional"), `colunas` (JSON), `linhas` (JSON).

**campanhas** — `nome`, `slug`, `descricao`, `reservas_abrem_em`, `data_x`, `data_y`, `data_y_original`, `previsao_entrega` (texto), `local_retirada`, `horario_retirada`, `status` (rascunho, aberta, em_cobranca, encerrada, em_producao, pronta_retirada, finalizada, cancelada), `fechada_em`, `cancelada_em`, `motivo_cancelamento`.

**produtos** — `tipo` (estoque, encomenda), `campanha_id` (nulo em estoque), `categoria_id`, `tabela_medidas_id`, `nome`, `slug`, `descricao`, `preco_centavos`, `acrescimo_personalizacao_centavos` (padrão 0), `eh_kit`, `limite_alerta_estoque` (padrão 3), `ordem`, `ativo`, `deleted_at`.

**variacoes** — `produto_id`, `tamanho`, `cor`, `modelo` (todos opcionais), `preco_centavos` (nulo = preço do produto), `estoque_fisico` (só estoque; nunca negativo), `ordem`, `ativo`. Único: (`produto_id`, `tamanho`, `cor`, `modelo`).

**imagens_produto** — `produto_id`, `cor` (nulo = todas), `caminho`, `ordem`.

**campos_personalizacao** — `produto_id`, `rotulo`, `tipo` (texto, numero), `max_caracteres`, `minimo`, `maximo`, `obrigatorio`, `ordem`.

**itens_kit** — `kit_produto_id`, `componente_produto_id`, `quantidade`.

**movimentacoes_estoque** (sem `updated_at`) — `variacao_id`, `tipo` (entrada, ajuste, perda, venda_online, venda_manual, troca_entrada, troca_saida, devolucao_estorno), `quantidade` (com sinal), `estoque_apos`, `pedido_id`, `usuario_id`, `observacao`, `created_at`.

## 5.4 Clientes, pedidos e cobranças

**clientes** — `email` (único, normalizado), `nome`, `whatsapp`, `curso`, `periodo` (últimos informados), `whatsapp_autorizado`, `anonimizado_em`.

**cobrancas** — agrupa os pedidos pagos juntos. Estoque: 1 pedido. Encomenda: todas as reservas do mesmo e-mail na campanha.
`codigo`, `token` (link de pagamento, aleatório, único), `tipo`, `cliente_id`, `campanha_id`, `valor_centavos`, `status` (pendente, paga, expirada, nao_paga, cancelada, estornada), `expira_em` (estoque: +30 min; encomenda: nulo → usa Data Y da campanha), `paga_em`, `teste` (bool).

**pedidos** — `codigo` (público, ex.: DS-000123), `tipo` (estoque, encomenda), `canal` (online, manual), `cliente_id`, `cobranca_id`, `campanha_id`, fotografia do cliente (`cliente_nome`, `cliente_email`, `cliente_whatsapp`, `cliente_curso`, `cliente_periodo`), `status`, `subtotal_centavos`, `cupom_id`, `desconto_cupom_centavos`, `desconto_manual_centavos`, `justificativa_desconto`, `total_centavos`, `aceite_termos_em`, `aceite_sem_reembolso_em`, `pago_em`, `retirado_em`, `retirado_por`, `cancelado_em`, `motivo_cancelamento`, `criado_por` (admin, em vendas manuais), `precisa_atencao` (bool, RN-18), `teste` (bool).

**itens_pedido** — `pedido_id`, `produto_id`, `variacao_id`, `item_kit_pai_id` (peças de um kit apontam para o item do kit), fotografia (`nome_produto`, `descricao_variacao`), `quantidade`, `preco_unitario_centavos`, `acrescimo_personalizacao_centavos`, `personalizacao` (JSON: rótulo → valor), `total_centavos`.

**historico_status** (sem `updated_at`) — `pedido_id`, `de`, `para`, `usuario_id` (nulo = sistema), `observacao`, `created_at`.

## 5.5 Pagamentos

**pagamentos** — `cobranca_id`, `origem` (mercado_pago, manual), `metodo` (pix, cartao, dinheiro, maquininha, outro), `mp_pagamento_id` (único, nulo em manual), `status` (pendente, aprovado, recusado, cancelado, estornado, contestado), `motivo_recusa`, `parcelas`, `valor_base_centavos`, `juros_centavos`, `valor_bruto_centavos`, `taxa_mp_centavos`, `valor_liquido_centavos`, `pix_qr_base64`, `pix_copia_cola`, `pix_expira_em`, `comprovante`, `registrado_por`, `pago_em`, `resposta_mp` (JSON).

**reembolsos** — `pagamento_id`, `pedido_id`, `tipo` (automatico, manual), `valor_centavos`, `status` (pendente, concluido, falhou), `motivo`, `registrado_por`, `concluido_em`.

**eventos_webhook** — `origem`, `evento_id` (único — idempotência), `tipo`, `payload` (JSON), `processado_em`, `erro`.

## 5.6 Cupons

**cupons** — `codigo` (único, sem diferenciar maiúsculas), `tipo` (percentual, fixo), `valor` (percentual em centésimos ou centavos), `inicia_em`, `termina_em`, `limite_total`, `limite_por_email`, `valor_minimo_centavos`, `campanha_promocional`, `ativo`.
**cupom_produtos** — `cupom_id`, `produto_id`.
**cupom_emails** — `cupom_id`, `email`.

Uso do cupom: calculado a partir de `pedidos` (pagos = consumidos; aguardando pagamento/reservados dentro do prazo = ocupando vaga). Verificação feita em transação com bloqueio do registro do cupom.

## 5.7 Operação

**trocas** — `pedido_id`, `item_pedido_id`, `variacao_origem_id`, `variacao_destino_id`, `usuario_id`, `observacao`.

**emails_enviados** — `tipo` (RF-NOT-xx), `destinatario`, `pedido_id`, `cobranca_id`, `status` (na_fila, enviado, falhou), `erro`, `enviado_em`.

**lembretes_enviados** — `cobranca_id`, `tipo` (dois_dias, ultimo_dia), `referencia_data_y`. Único (`cobranca_id`, `tipo`, `referencia_data_y`) — garante que cada lembrete seja enviado uma vez por prazo (inclusive após prorrogação).

Tabelas padrão do Laravel: `sessions`, `cache`, `jobs`, `failed_jobs`, `password_reset_tokens`.

## 5.8 Índices importantes

- `pedidos (status, tipo)`, `pedidos (campanha_id, status)`, `pedidos (cliente_email)`, `pedidos (cupom_id, status)`
- `cobrancas (status, expira_em)`, `cobrancas (campanha_id, cliente_id)` único para encomenda
- `pagamentos (mp_pagamento_id)` único, `pagamentos (status, created_at)`
- `movimentacoes_estoque (variacao_id, created_at)`
- `auditoria (entidade_tipo, entidade_id)`, `auditoria (usuario_id, created_at)`
