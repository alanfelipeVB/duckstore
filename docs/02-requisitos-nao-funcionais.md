# 2. Requisitos não funcionais

| ID | Categoria | Requisito |
|---|---|---|
| RNF-01 | Usabilidade | Projeto **mobile-first**: loja e painel totalmente utilizáveis no celular (largura mínima 360 px). |
| RNF-02 | Usabilidade | Linguagem jovem com humor pontual; botões, preços, prazos e regras sempre claros e diretos. |
| RNF-03 | Acessibilidade | Contraste mínimo WCAG AA (4,5:1 para texto); navegação por teclado; textos alternativos em imagens; campos com rótulos. |
| RNF-04 | Desempenho | Páginas da loja carregam em até ~2,5 s em 4G (LCP); imagens em WebP com tamanhos responsivos; carregamento tardio de imagens fora da tela. |
| RNF-05 | Identidade visual | Visual de marca própria: fundo claro, blocos em vinho, títulos em tipografia esportiva condensada, elementos do Patão (pegadas, penas) sem tom infantil. |
| RNF-06 | Segurança | HTTPS obrigatório; proteção CSRF; senhas com hash (bcrypt/argon2); sessão do painel expira após inatividade. |
| RNF-07 | Segurança | Credenciais do Mercado Pago e do e-mail criptografadas no banco; nunca exibidas completas. |
| RNF-08 | Segurança | Webhook do Mercado Pago validado por assinatura; eventos processados de forma idempotente (o mesmo evento nunca é aplicado duas vezes). |
| RNF-09 | Segurança | Anti-robô (Turnstile) no checkout e limite de requisições por IP no checkout, pagamento e login do painel. |
| RNF-10 | Segurança | Links de pagamento com token aleatório não adivinhável. |
| RNF-11 | Integridade | Valores monetários armazenados em **centavos (inteiros)**; cálculos com aritmética exata (brick/math); arredondamento definido e testado. |
| RNF-12 | Integridade | Concorrência de estoque: reserva de peças no checkout feita em transação com bloqueio de linha — a última peça nunca é vendida duas vezes. |
| RNF-13 | Integridade | Registro de atividades imutável (bloqueio de UPDATE/DELETE no banco). |
| RNF-14 | Integridade | Pedidos guardam "fotografia" dos dados no momento da compra (nome do produto, variação, preço, dados do cliente). |
| RNF-15 | Confiabilidade | Tarefas agendadas (Data X, lembretes, expiração, conferência de pagamentos) executadas a cada minuto pelo cron; idempotentes (rodar duas vezes não duplica efeitos). |
| RNF-16 | Confiabilidade | E-mails enviados por fila com novas tentativas automáticas; falhas registradas e visíveis no pedido. |
| RNF-17 | Backup | Backup diário do banco e dos arquivos enviados (mesmo esquema do SocorrePay) + backup da Hostinger. |
| RNF-18 | LGPD | Coleta mínima (nome, e-mail, WhatsApp, curso, período); Política de privacidade publicada; consentimento separado para WhatsApp; anonimização a pedido. |
| RNF-19 | LGPD | Estatísticas de acesso sem cookies (Cloudflare Web Analytics) — sem banner de cookies. |
| RNF-20 | Fuso horário | Todas as datas e horários em America/Sao_Paulo. |
| RNF-21 | Compatibilidade | Últimas 2 versões de Chrome, Safari (iOS), Edge, Firefox e Samsung Internet. |
| RNF-22 | Manutenibilidade | Código em Laravel seguindo o padrão dos projetos gestao-clinica/SocorrePay; integração de pagamento isolada em camada própria. |
| RNF-23 | Testes | Testes automatizados (Pest) obrigatórios para: cálculo de preços/descontos/juros, regras de cupom, máquina de status, estoque concorrente, fechamento de campanha, webhook. |
| RNF-24 | Custo | Infraestrutura no plano Hostinger já existente; e-mail no plano gratuito do Brevo enquanto o volume permitir; domínio ~R$ 40/ano. |
| RNF-25 | Portabilidade | Documento de migração da hospedagem (caso a loja saia do plano pessoal do desenvolvedor). |
