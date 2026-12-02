# 7. Plano de desenvolvimento

Mesmo fluxo dos outros projetos: cada etapa passa por **Planejamento → Implementação → Teste → Commit**, com commits pequenos com prefixo (`feat`, `fix`, `chore`, `docs`, `test`) e relatório ao final (o que foi feito, arquivos, como testar, commit, próxima etapa). Nenhuma biblioteca nova sem explicação prévia. Cada etapa só começa depois da aprovação da anterior.

| Etapa | Entrega | Principais itens | Depende de |
|---|---|---|---|
| **M0** | Base do projeto | Laravel 13, Tailwind, Livewire, Pest, repositório privado, configuração de fuso/idioma, estrutura de módulos | — |
| **M1** | Acesso e auditoria | Login de admins, recuperação de senha, gestão de admins, registro de atividades imutável, layout do painel (mobile) | M0 |
| **M2** | Protótipo visual | Identidade da loja: paleta vinho, tipografia, elementos do Patão; protótipo navegável da página inicial e da página de produto **para aprovação** antes de construir a loja | M0 |
| **M3** | Conteúdo da loja | Logo, cores com alerta de contraste, contatos, banners com agendamento, páginas institucionais, Equipe (diretorias e integrantes) | M1, M2 |
| **M4** | Catálogo | Categorias, produtos (estoque/encomenda), variações, imagens por cor (WebP), tabelas de medidas, personalização, kits | M1 |
| **M5** | Estoque | Movimentações, disponível × reservado, alertas de estoque baixo, histórico | M4 |
| **M6** | Loja pública | Página inicial, catálogo, página de produto, carrinho (sem pagamento), Equipe, páginas institucionais, estados do Patão | M2, M3, M4 |
| **M7** | Motor de preços, cupons e juros | Cálculo RN-53, cupons com todas as regras, tabela de juros, parcelamento — com testes extensivos | M4 |
| **M8** | Checkout de estoque + Mercado Pago | Checkout, reserva de 30 min com concorrência, PIX e cartão (sandbox), webhook, conferência periódica, expiração, estornos, configurações de pagamento | M5, M6, M7 |
| **M9** | Campanhas e reservas | CRUD de campanhas, checkout de reserva, fechamento na Data X, cobranças unificadas, página de pagamento, prorrogação, não pago | M8 |
| **M10** | E-mails | Brevo, fila, 17 modelos (textos aprovados antes), registro e reenvio, lembretes | M9 |
| **M11** | Operação | Lista de produção + exportação, status em lote, tela de retirada, Cobrar no WhatsApp | M9 |
| **M12** | Manuais e exceções | Vendas manuais, pagamentos manuais, trocas, cancelamento de campanha, reembolsos pendentes, anonimização LGPD | M9, M10 |
| **M13** | Painel inicial, relatórios e financeiro | Indicadores, alertas, relatórios, financeiro bruto/taxas/líquido, exportação Excel/CSV | M12 |
| **M14** | Segurança final e publicação | Turnstile, rate limits, analytics, revisão de segurança, backup, domínio, Hostinger, DNS do e-mail, checklist de implantação, homologação com o Mercado Pago de teste, virada para produção | Todas |

## Marcos de aprovação

- **Após M2:** aprovação da identidade visual.
- **Antes de M10:** aprovação dos textos dos 17 e-mails.
- **Após M9:** primeira campanha de teste ponta a ponta (sandbox).
- **Antes da virada para produção (M14):** homologação completa pela atlética.

## Riscos

| Risco | Mitigação |
|---|---|
| Parcelamento da conta MP não configurado → juros em dobro | Item obrigatório do checklist; teste com valor real baixo antes do lançamento |
| Pico de e-mails na Data X acima do plano gratuito do Brevo | Fila espaça os envios; upgrade para plano pago se necessário |
| Webhook não chega | Conferência periódica a cada 5 minutos |
| Dinheiro em CPF pessoal | Fora do sistema; recomendação de conversar com contador se o volume crescer |
| Loja no plano pessoal do desenvolvedor | Documento de migração (RNF-25) |
