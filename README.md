# A Lanches — Cardápio Digital

Catálogo responsivo em HTML, CSS e JavaScript, com backend PHP 8/PDO. O SQLite atende ao desenvolvimento local; MySQL 8+/MariaDB é suportado para hospedagem PHP com dados persistentes. Catálogo, configurações, contas administrativas, pedidos, pagamentos e auditoria ficam no banco. Arquivos de imagem continuam em disco; tokens e credenciais ficam em variáveis de ambiente ou no `.env` privado.

## Executar

Com PHP 8.2+, PDO SQLite e mbstring:

```bash
php -S 0.0.0.0:3000 -t public
```

Para o modo local, inicie o servidor com `ALANCHES_LOCAL_HTTP=1` (no PowerShell: `$env:ALANCHES_LOCAL_HTTP='1'` antes do comando). A primeira chamada à API cria `database/alanches.sqlite` e inclui os 14 produtos iniciais se o catálogo estiver vazio. A pasta `database/` precisa permitir escrita pelo PHP. Abra `/` para o cardápio e `/panel/company/` para o acesso da equipe.

O código do backend fica em `app/`, fora da raiz pública; `public/api.php` é apenas o ponto de entrada HTTP. Configure a hospedagem para servir exclusivamente a pasta `public/`.

## Mercado Pago

Copie `.env.example` para `.env` e configure `MERCADO_PAGO_ACCESS_TOKEN` e `PUBLIC_BASE_URL` (URL pública fixa do site, sem barra final). Use um token `TEST-` e uma URL HTTPS de teste para validar. Para produção, configure o token real, `MERCADO_PAGO_WEBHOOK_SECRET` e uma URL HTTPS. URLs de retorno do pagamento usam `PUBLIC_BASE_URL`; o servidor não confia em Host ou X-Forwarded-Proto enviados pelo visitante.

Integração recomendada: [SDK oficial Mercado Pago PHP](https://github.com/mercadopago/sdk-php). Nesta versão inicial os dados de cartão não são coletados pelo site: o checkout do Mercado Pago é usado por redirecionamento. Pagamentos iniciados pelo Mercado Pago são atualizados pelo webhook server-side.

## PIX por chave

Em Painel → Loja e operação, habilite PIX e cadastre a chave, o nome e a cidade correspondentes à conta recebedora. No checkout, o cliente recebe um QR Code PIX estático, sem valor preenchido, além da chave e do código copia e cola. O cliente informa o total exibido no pedido. Esse pagamento não é verificado automaticamente: mantenha-o como aguardando até conferir o crédito no banco e confirmar manualmente no painel. O PIX do Mercado Pago continua usando o checkout do provedor quando não há chave direta configurada.

## Segurança administrativa

O login separado em `/panel/company/` aceita e-mail ou nome de usuário, com senhas Argon2id, sessão HTTP-only, CSRF, limite de tentativas, timeout, MFA TOTP opcional e auditoria. O primeiro administrador principal pode ser criado nessa página com um código de uso único guardado na variável `ALANCHES_ADMIN_SETUP_TOKEN` do servidor (mínimo de 32 caracteres); o banco fecha o cadastro inicial após o uso. Depois, funcionários podem criar uma conta diretamente, que começa ativa sem permissões de módulo. O administrador principal pode liberar Pedidos, Cardápio/estoque e Entregas individualmente em Segurança; configurações da loja, gestão de equipe e credenciais de pagamento permanecem exclusivas dele. Administradores também podem gerar convites únicos vinculados a um e-mail e válidos por 24 horas; contas criadas por convite também começam sem permissões de módulo.

Entregadores usam `/delivery/` e contas separadas. A loja atribui pedidos ativos; cada entregador vê somente os próprios pedidos e pode iniciar a entrega e marcá-la como entregue. A redefinição de senha da equipe e dos entregadores envia um link de uso único de 60 minutos por Gmail SMTP, configurado com Secrets no ambiente de hospedagem.

Clientes podem criar uma conta opcional em `/account/`, atualizar nome e telefone e consultar até 50 pedidos feitos pelo checkout do site após o cadastro. Pedidos de visitantes, pedidos antigos e pedidos enviados diretamente pelo WhatsApp não são associados automaticamente. Cadastro e login usam hashes Argon2id, CSRF, limite de tentativas e sessões com expiração; pedidos de visitantes continuam disponíveis e separados. A recuperação de senha de cliente depende do suporte da loja e não é automatizada pelo site. A retenção configurada também remove e-mail, hash de senha e invalida sessões expiradas.

## Recursos

O catálogo tem 11 hambúrgueres e 3 macarrões, com filtros por categoria, carrinho, entrega/retirada e acompanhamento por código. A equipe pode gerenciar pedidos, atribuir entregas, produtos, operação, contas e segurança. Em MySQL, contas da equipe ficam na tabela `admin_users`, entregadores em `delivery_users` e clientes em `customers`; nunca se grava senha em texto puro.

As configurações da loja incluem nome, slogan, telefone, horário, aberta/fechada, entrega e retirada, taxa de entrega, pedido mínimo e habilitação de PIX por chave, cartão, dinheiro ou pagamento na entrega. As opções alteram o catálogo e o checkout. O servidor valida novamente disponibilidade, preço, mínimo e taxa, e grava valores em centavos. Pausar um produto conserva seu histórico nos pedidos antigos.

## Hospedagem e dados

O projeto está preparado para hospedagem PHP tradicional com banco persistente. Configure a pasta `public/` como document root e use MySQL 8+/MariaDB em produção; SQLite deve ficar no desenvolvimento ou em uma hospedagem com disco persistente e backups. Consulte [DEPLOYMENT.md](./DEPLOYMENT.md) para configuração, migração de dados e checklist de segurança.

O deploy para Vercel usa o Container Runtime (beta) com o `Dockerfile` da raiz e mantém a aplicação PHP. Configure MySQL/MariaDB persistente, Redis compartilhado para sessões e Vercel Blob para logos; o filesystem do container não é armazenamento persistente. Veja a seção Vercel em [DEPLOYMENT.md](./DEPLOYMENT.md) antes de conectar o projeto.

O Mercado Pago está integrado por checkout hospedado e requer credenciais próprias para cobrança real. Use credenciais de teste até validar webhooks, retornos e pedidos. PIX direto por chave é confirmado manualmente; somente pagamentos processados pelo Mercado Pago recebem atualização automática do webhook. Nunca use dados de cartão reais nos testes do catálogo.

## WhatsApp open-source

O painel aceita webhooks da Evolution API e WAHA. Para pedidos do WhatsApp serem impressos, o número precisa estar conectado a um desses serviços e o serviço precisa permanecer online. O link `wa.me` do catálogo apenas abre uma mensagem pré-preenchida; o site só recebe a mensagem depois que o WhatsApp conectado envia o evento `MESSAGES_UPSERT`.

### Evolution API no computador da loja

A Evolution API Community é gratuita e auto-hospedada. Ela não roda no Vercel: exige um computador/servidor ligado e conectado à internet durante o atendimento. Esta configuração usa a imagem oficial `evoapicloud/evolution-api:v2.3.8`, mantém os dados de pareamento em um volume Docker, expõe a API somente em `localhost:8080` e não grava segredos no Git.

1. Use um host com Docker Compose v2. No Windows, configure WSL2 e um runtime de containers compatível; não aceite uma licença paga se a empresa não for elegível para o nível gratuito do Docker Desktop.
2. Em `whatsapp-evolution/`, copie `.env.example` para `.env`. Defina `EVOLUTION_API_KEY` como uma chave longa aleatória e `WHATSAPP_WEBHOOK_TOKEN` como um segredo aleatório de pelo menos 32 caracteres. Configure esse mesmo token como variável secreta `WHATSAPP_WEBHOOK_TOKEN` no Vercel (Production) antes de testar. Não envie esses valores por chat nem os adicione ao Git.
3. Configure `SITE_URL` para o domínio HTTPS de produção e, se necessário, ajuste `INSTANCE_NAME`. Inicie o serviço dentro de `whatsapp-evolution/` com `docker compose up -d`.
4. Crie a instância com `POST /instance/create` usando o header `apikey` e o nome configurado, com integração `WHATSAPP-BAILEYS` e `qrcode: true`. Consulte `GET /instance/connect/{INSTANCE_NAME}` e escaneie o QR Code pelo WhatsApp do número comercial.
5. Execute `.\configure-webhook.ps1` no PowerShell para registrar o evento de mensagens recebidas e o header `X-Webhook-Token` na instância. O script não exibe nem envia o segredo para outro destino além da Evolution local.
6. No painel, habilite a impressão automática em **Loja e operação → Impressora de pedidos**. Mantenha o painel autenticado e aberto no computador da impressora; para não exibir diálogo, configure Chrome/Chromium em modo quiosque (`--kiosk-printing`).

A conexão gratuita `WHATSAPP-BAILEYS` usa o protocolo do WhatsApp Web e não é a API oficial da Meta; a Meta pode limitar ou restringir o número. Para uso oficial, escolha a WhatsApp Cloud API e siga os requisitos e eventuais cobranças da Meta. Mensagens recebidas são gravadas no banco, exibidas na fila administrativa e impressas quando a impressão automática está habilitada. A impressora física continua sendo selecionada no navegador ou no sistema operacional.

Os códigos novos de pedidos têm 48 bits aleatórios (formato `AL-1A2B3C4D5E6F`). Códigos antigos continuam válidos; consultas públicas são limitadas por endereço de rede. A lista de itens, valores e dados do cancelamento só é retornada com o token de posse armazenado no dispositivo usado para pedir; esse token é enviado em header, nunca na URL.

## Git e segredos

O `.gitignore` exclui `.env`, arquivos SQLite e logos carregados. Nunca publique banco de clientes, credenciais, tokens ou backups no GitHub. Publique somente o código e os assets destinados ao site.

- Revogue contas desativadas; alterações de senha encerram as sessões antigas.
- A retenção LGPD é aplicada automaticamente a cada chamada da API quando o prazo expira.
- Configure backups com o provedor do banco e teste a restauração antes de receber pedidos reais.
