# DuckStore — Publicação na Hostinger, backup e checklist

Roteiro para colocar a loja no ar no plano da Hostinger que já existe, como **site separado** com o domínio
**duckstore.com.br**. Faça na ordem. Itens marcados com 🔐 envolvem segredos: **só você** os digita e guarda.

---

## 1. Antes de começar: onde guardar os segredos

Crie no gerenciador de senhas da atlética um item "DuckStore" com:

| Segredo | Para quê | Se perder… |
|---|---|---|
| 🔐 `APP_KEY` | Criptografa as credenciais do Mercado Pago, do Brevo e do Turnstile no banco, e as sessões | as credenciais ficam ilegíveis e precisam ser cadastradas de novo no painel |
| 🔐 `BACKUP_ARCHIVE_PASSWORD` | Senha dos arquivos de backup | **os backups não abrem** |
| 🔐 Senha do banco (Hostinger) | Conexão com o MySQL | redefinível no hPanel |
| 🔐 Senha do primeiro admin | Entrar no painel | "Esqueci minha senha" (depois do Brevo configurado) |

> A `APP_KEY` e a senha do backup **não ficam dentro do backup**. Guarde as duas fora do servidor.

---

## 2. Domínio e hospedagem

1. **Domínio:** registre `duckstore.com.br` no Registro.br (cerca de R$ 40/ano). Em "DNS", aponte para os
   servidores de DNS da Hostinger (o hPanel mostra quais) ou crie os registros que o hPanel indicar.
2. **hPanel → Sites → Adicionar site:** crie o site `duckstore.com.br` no plano existente.
3. **SSL:** hPanel → Segurança → SSL → instale o certificado gratuito e ative "Forçar HTTPS".
4. **PHP:** hPanel → Avançado → Configuração do PHP → **8.3 ou mais novo**. Extensões: `pdo_mysql`, `mbstring`,
   `openssl`, `bcmath`, `dom`, `fileinfo`, `zip`, `gd` (com WebP), `curl` e, se houver, `intl`.
5. **Banco:** hPanel → Bancos de dados → MySQL → crie o banco e o usuário (anote em 🔐).
   Crie também um **segundo banco vazio** (ex.: `..._restauracao`) para o teste do backup (seção 5.3).
6. **SSH:** hPanel → Avançado → Acesso SSH → ative e anote host, porta e usuário.

> Na conta em que o site principal usa PHP mais antigo, o PHP do SSH pode não ser o 8.3. Antes dos comandos
> desta página, rode `alias php=/opt/alt/php83/usr/bin/php` (como no SocorrePay).

### 2.1 Homologação em subdomínio (antes de ter duckstore.com.br)

A homologação acontece em **`duckstore.vibeimports.store`**, subdomínio de um domínio que já é seu:

1. hPanel → Domínios → **Subdomínios** (do site `vibeimports.store`) → crie `duckstore`. Anote a pasta que o
   hPanel mostrar para o subdomínio: é nela que o Git vai implantar (no lugar de `public_html` nos comandos abaixo).
2. SSL: instale o certificado gratuito também para o subdomínio.
3. No `.env`: `APP_URL=https://duckstore.vibeimports.store`.
4. Turnstile e webhook do Mercado Pago: use `duckstore.vibeimports.store`.

Quando `duckstore.com.br` estiver registrado e apontado: troque `APP_URL` (e `php artisan config:cache`), adicione o
domínio novo no widget do Turnstile e no Brevo, cadastre o webhook com o domínio novo e redirecione o subdomínio.

---

## 3. Enviar o código (Git do hPanel, raiz em `public_html`)

1. hPanel → Avançado → **Git** → conecte o repositório privado `alanfelipeVB/duckstore`, branch `main`,
   pasta `public_html` do site.
2. O `.htaccess` da raiz do projeto encaminha tudo para a pasta `public`. Assim `.env`, código, logs e backups
   nunca ficam acessíveis pelo navegador. **Não apague esse arquivo.**
3. As telas geradas (`public/build`) precisam estar no repositório, porque a hospedagem não tem Node.
   Sempre que mudar CSS/JS: `npm run build` e commit da pasta `public/build` antes de implantar.
4. A implantação **não** cria o `.env` nem roda as migrações. Depois da primeira implantação, pelo SSH:

```bash
cd ~/domains/duckstore.com.br/public_html
composer install --no-dev --optimize-autoloader
cp .env.producao.example .env
php artisan key:generate            # copie a APP_KEY para o gerenciador de senhas 🔐
nano .env                           # banco, senha do backup (seção 5)
php artisan migrate --force
php artisan storage:link
php artisan duckstore:verificar-ambiente
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan duckstore:criar-admin
```

O `duckstore:verificar-ambiente` precisa terminar com **"Ambiente OK para a DuckStore"**. Se aparecer
"Gatilhos não permitidos", a loja funciona; a proteção do histórico fica só na camada do Laravel.

**A cada nova implantação:**

```bash
php artisan migrate --force && php artisan config:cache && php artisan route:cache && php artisan view:cache
```

---

## 4. Agendamento (cron)

hPanel → Avançado → **Cron Jobs** → "Personalizado", **a cada minuto**:

```
/opt/alt/php83/usr/bin/php /home/SEU_USUARIO/domains/duckstore.com.br/public_html/artisan schedule:run >> /dev/null 2>&1
```

O agendamento roda: expiração das reservas de 30 min, prazos das campanhas (Data X e Data Y), lembretes,
conferência de pagamentos no Mercado Pago (a cada 5 min), fila de e-mails e estornos, limpeza de backups
(02:00), backup (02:30) e verificação dos backups (08:00).

Confira no dia seguinte: `php artisan backup:list` deve mostrar o backup da madrugada.

---

## 5. Backup

Todo dia às 02:30 o sistema gera um `.zip` **criptografado (AES-256)** com o banco de dados, as imagens da
loja e os comprovantes. O banco é exportado em PHP puro (a Hostinger bloqueia o `mysqldump`). Fica em
`storage/app/backups` (pasta privada, fora do site). Se o backup falhar ou ficar velho, **todos os admins ativos
recebem um e-mail** (pelo Brevo).

### 5.1 Configurar no `.env` do servidor

```dotenv
BACKUP_ARCHIVE_PASSWORD=uma-senha-longa-e-aleatoria   # 🔐 guarde no gerenciador de senhas
BACKUP_DESTINOS=backups
```

Depois: `php artisan config:cache`.

### 5.2 Cópia fora do servidor (manual)

- **Toda semana**, no painel → **Backups** → **Baixar** o mais recente e guarde no computador, num pendrive
  ou numa nuvem da atlética. Sem a senha do backup, o arquivo não abre. Cada download fica no Registro de atividades.
- Mantenha também os **backups automáticos da Hostinger** ativos (hPanel → Arquivos → Backups).

### 5.3 Primeiro backup e teste de restauração

```bash
php artisan backup:run
php artisan backup:list
php artisan duckstore:testar-backup --banco=NOME_COMPLETO_DO_BANCO_DE_RESTAURACAO
```

O teste restaura o backup mais recente no banco separado e confere as tabelas, se todo pedido pago tem
pagamento, se as imagens e os comprovantes vieram e se os gatilhos de proteção existem. Tem que terminar com
**"Backup restaurado e conferido com sucesso"**. **Repita uma vez por mês.**

Para testar um arquivo baixado, envie-o para `storage/app/backups/duckstore/` e use
`--arquivo=duckstore/NOME_DO_ARQUIVO.zip`.

### 5.4 Retenção

Todos os backups dos últimos 7 dias, um por semana nas últimas 8 semanas, um por mês por 12 meses, até 5 GB.
O limpador apaga os mais antigos sozinho (02:00).

### 5.5 Recuperação em caso de desastre

1. Publique de novo (seção 3) com a **mesma `APP_KEY`** e envie o backup baixado para `storage/app/backups/duckstore/`.
2. `php artisan duckstore:testar-backup --banco=NOME_DO_BANCO_NOVO --manter`
3. No `.env`, troque `DB_DATABASE` para o banco novo → `php artisan config:cache`.
4. Imagens e comprovantes: descompacte as pastas `public` e `private` do zip (com a senha) em `storage/app/`.

---

## 6. Configurar no painel

Entre com o admin criado e configure, nesta ordem:

1. **E-mails (Brevo):** crie a conta no Brevo, adicione o domínio `duckstore.com.br` como remetente e
   **crie no DNS os registros que o Brevo mostrar (SPF, DKIM e DMARC)**. Sem eles os e-mails caem no spam.
   Depois cole no painel o remetente, o usuário SMTP e a chave SMTP 🔐 e use "Enviar teste".
2. **Mercado Pago (ambiente de teste primeiro):** no painel de desenvolvedores do Mercado Pago, copie a
   Public Key e o Access Token **de teste** 🔐 para **Pagamentos**. Cadastre o webhook com a URL
   `https://duckstore.com.br/webhooks/mercado-pago` (eventos de pagamentos) e cole a assinatura secreta 🔐.
3. **Parcelamento na conta do Mercado Pago:** configure para **o vendedor absorver o custo** das parcelas
   (RN-55). Sem isso, o cliente paga juros duas vezes.
4. **Segurança e estatísticas:** no painel da Cloudflare (conta gratuita), crie um widget **Turnstile** do tipo
   **Invisível** para `duckstore.com.br` e cole a Site Key e a Secret Key 🔐. Em **Web Analytics**, adicione o site
   e cole o token.
5. **Aparência e contatos, Banners, Páginas, Equipe, Parcelamento:** conteúdo da loja.

---

## 7. Homologação e virada para produção

1. Com o Mercado Pago **em teste** (a loja mostra a faixa "MODO TESTE"), a atlética faz o roteiro completo:
   compra de pronta entrega com PIX e cartão de teste, campanha com reserva, Data X, cobrança, pagamento,
   não pago, venda manual, retirada, troca, estorno, cancelamento de campanha e relatórios
   (marcando "Incluir pedidos de teste").
2. Aprovada a homologação: em **Pagamentos**, cole as credenciais **de produção** 🔐, troque o ambiente para
   "Mercado Pago — produção" e cadastre o webhook de produção.
3. Faça **uma compra real de valor baixo** com PIX e uma com cartão parcelado. Confira o valor recebido, os juros
   e a taxa na tela do pedido e no relatório Financeiro, e o e-mail de confirmação. Estorne pelo painel.
4. Os pedidos feitos na homologação continuam marcados como teste e ficam fora dos relatórios.

---

## 8. Checklist de implantação

- [ ] Domínio `duckstore.com.br` registrado e apontado; SSL ativo; o site abre só em `https://`
- [ ] PHP 8.3+, extensões e `duckstore:verificar-ambiente` → "Ambiente OK para a DuckStore"
- [ ] `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://duckstore.com.br`,
      `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`
- [ ] `APP_KEY` e `BACKUP_ARCHIVE_PASSWORD` no gerenciador de senhas
- [ ] Cron a cada minuto configurado (conferido no dia seguinte com `backup:list`)
- [ ] Brevo: remetente, SPF, DKIM e DMARC no DNS; e-mail de teste chegando na caixa de entrada
- [ ] Mercado Pago de teste: credenciais e webhook; homologação aprovada pela atlética
- [ ] Parcelamento da conta do Mercado Pago com custo absorvido pelo vendedor
- [ ] Turnstile (Site Key e Secret Key) e Web Analytics cadastrados
- [ ] Primeiro backup e `duckstore:testar-backup` com sucesso; lembrete semanal para baixar o backup
- [ ] Admin inicial criado; demais admins convidados pelo painel
- [ ] Mercado Pago de produção: credenciais e webhook; teste com valor real baixo (PIX e cartão) e estorno
- [ ] Backups automáticos da Hostinger ativos
