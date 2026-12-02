# 6. Arquitetura do sistema

## 6.1 Visão geral

Uma única aplicação **Laravel 13** (monólito modular), com a loja pública em `/` e o painel em `/admin`.

```mermaid
flowchart LR
    Cli[Cliente<br/>celular/navegador] -->|HTTPS| App
    Adm[Admin<br/>celular/computador] -->|HTTPS /admin| App
    subgraph Hostinger
      App[Laravel 13<br/>Livewire 4 + Tailwind]
      DB[(MySQL/MariaDB)]
      Disco[(Arquivos:<br/>fotos, comprovantes)]
      Cron[Cron hPanel<br/>schedule:run 1/min]
    end
    App --> DB
    App --> Disco
    Cron --> App
    App <-->|API + webhook| MP[Mercado Pago]
    App -->|SMTP/API| Brevo[Brevo<br/>e-mail]
    Cli -->|anti-robô| TS[Cloudflare Turnstile]
    Cli -->|estatísticas sem cookies| CWA[Cloudflare Web Analytics]
    Adm -->|wa.me| WA[WhatsApp do admin]
```

## 6.2 Stack

| Camada | Tecnologia | Motivo |
|---|---|---|
| Back-end | Laravel 13 (PHP 8.3) | Stack já dominada; SDK oficial do Mercado Pago em PHP |
| Interface | Blade + Livewire 4 | Telas interativas sem um front-end separado |
| Estilo | Tailwind CSS | Visual de marca própria; cores do painel aplicadas por variáveis CSS |
| Banco | MySQL/MariaDB | Incluído na Hostinger |
| Dinheiro | brick/math | Cálculo exato (mesma do SocorrePay) |
| Imagens | Intervention Image (GD) | Redimensionar e converter para WebP |
| Pagamento | SDK PHP do Mercado Pago | PIX, cartão, estornos, consulta |
| E-mail | Brevo (SMTP/API) | Plano gratuito de ~300/dia para começar |
| Anti-robô | Cloudflare Turnstile | Invisível e gratuito |
| Estatísticas | Cloudflare Web Analytics | Sem cookies e gratuito |
| Testes | Pest | Padrão dos outros projetos |
| Exportação | Biblioteca de Excel/CSV a definir | Apresentada antes de ser adicionada |

## 6.3 Módulos internos

| Módulo | Responsabilidade |
|---|---|
| **Catalogo** | Categorias, produtos, variações, imagens, tabelas de medidas, kits, personalização |
| **Estoque** | Disponibilidade, reserva de checkout, movimentações, alertas |
| **Campanhas** | Ciclo Data X/Y, prorrogação, status em lote, produção, cancelamento |
| **Pedidos** | Carrinho, checkout, máquina de status, retirada, trocas |
| **Precificacao** | Motor de cálculo: subtotal, personalização, cupom, desconto manual, juros (regra RN-53) |
| **Cupons** | Validação e controle de uso |
| **Pagamentos** | Cobranças, pagamentos, reembolsos; interface `GatewayPagamento` com implementação `MercadoPagoGateway` (e uma falsa para testes) |
| **Notificacoes** | E-mails em fila, registro de envios, reenvio |
| **Conteudo** | Configurações, banners, páginas, equipe, cores |
| **Relatorios** | Relatórios, financeiro, exportação |
| **Auditoria** | Registro imutável (trait `Auditavel` + triggers, como no SocorrePay) |

Regra: controllers e componentes Livewire não falam com o Mercado Pago diretamente; somente o módulo **Pagamentos**, pela interface `GatewayPagamento`.

## 6.4 Tarefas agendadas (cron a cada minuto)

| Tarefa | Frequência | O que faz |
|---|---|---|
| `campanhas:fechar` | 1 min | Campanhas que passaram da Data X → bloqueia, agrupa cobranças, envia links |
| `campanhas:lembretes` | 15 min | Envia lembretes de 2 dias e último dia (idempotente) |
| `campanhas:encerrar-cobrancas` | 1 min | Prazo final vencido → cobranças "não pago" |
| `pedidos:expirar` | 1 min | Pedidos de estoque com mais de 30 min sem pagamento → Expirado |
| `pagamentos:conferir` | 5 min | Consulta no Mercado Pago os pagamentos pendentes (rede de segurança do webhook) |
| `queue:work --stop-when-empty` | 1 min | Processa a fila de e-mails (hospedagem compartilhada não mantém processos permanentes) |
| `backup:executar` | diário | Backup do banco e arquivos |

Todas idempotentes: executar duas vezes não duplica efeitos.

## 6.5 Pagamentos — detalhes técnicos

- **Checkout Transparente**: cartão tokenizado no navegador pelo SDK JS do Mercado Pago (o número do cartão nunca passa pelo servidor da DuckStore); o servidor cria o pagamento com o valor já com juros da tabela própria e o número de parcelas.
- **PIX**: pagamento criado com expiração de 30 minutos; a tela consulta o status a cada poucos segundos (Livewire polling).
- **Webhook**: rota pública `/webhooks/mercado-pago`, validação de assinatura, registro em `eventos_webhook` (idempotência por `evento_id`), processamento em fila.
- **Ambientes**: credenciais de teste/produção separadas; pedidos em ambiente de teste marcados `teste = true`.
- **Pré-requisito de conta**: parcelamento configurado para o vendedor absorver o custo (RN-55).

## 6.6 Concorrência de estoque

Criação do pedido de estoque dentro de uma transação: `SELECT ... FOR UPDATE` nas variações envolvidas, cálculo do disponível (físico − reservas ativas), criação do pedido. Teste automatizado com compras simultâneas da última peça.

## 6.7 Segurança

HTTPS · CSRF · senhas com hash · sessão do painel com expiração · rate limit (checkout, pagamento, login) · Turnstile · credenciais criptografadas (`encrypted` cast com `APP_KEY`) · assinatura de webhook · tokens de cobrança aleatórios (≥ 32 caracteres) · uploads validados (tipo e tamanho) e servidos sem execução · auditoria imutável.

## 6.8 Hospedagem e implantação

- **Hostinger**, no plano já existente, como site separado com domínio **duckstore.com.br**.
- Código em repositório **privado** no GitHub; deploy pelo Git do hPanel (mesmo processo do SocorrePay, incluindo as particularidades: PHP 8.3 via `/opt/alt/php83`, `proc_open` bloqueado).
- **DNS**: registros do Brevo (SPF, DKIM, DMARC) para os e-mails não caírem no spam.
- **Checklist de implantação** (entregue no M14): domínio, SSL, `.env`, cron, Brevo, credenciais MP de produção, webhook cadastrado no MP, configuração de parcelamento na conta MP, Turnstile, analytics, backup, admin inicial, teste ponta a ponta com valor real baixo.
- **Plano de migração** documentado (RNF-25).

## 6.9 Ambientes

| Ambiente | Onde | Mercado Pago |
|---|---|---|
| Local | Máquina do desenvolvedor (XAMPP/Laragon) | Teste |
| Produção | Hostinger | Teste durante a homologação → Produção no lançamento |
