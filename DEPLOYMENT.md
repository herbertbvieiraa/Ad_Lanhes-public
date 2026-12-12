# Preparação para hospedagem

## Plataforma recomendada

Use uma hospedagem PHP tradicional com PHP 8.2+, MySQL 8+ ou MariaDB compatível e PDO MySQL. O projeto também exige `mbstring`, `fileinfo` e `curl` para os recursos de imagem e integração de pagamento. Não requer Composer.

Configure o document root para `public/`. O backend (`app/`), o banco local e as configurações (`database/` e `.env`) devem ficar fora da raiz pública. Em Apache, os arquivos `.htaccess` também desativam listagem de diretórios e bloqueiam acesso direto a dados privados; em Nginx, aplique regras equivalentes no servidor.

O deploy por Container Runtime do Vercel está descrito abaixo. A aplicação requer runtime PHP e banco persistente externo; SQLite em armazenamento efêmero pode perder pedidos e configurações após reinicializações.

## Vercel Container Runtime (beta)

O `Dockerfile` da raiz executa o backend PHP 8.3 com Apache no Container Runtime do Vercel. O filesystem do container não deve ser usado para dados persistentes: pedidos e configurações ficam no MySQL remoto, sessões usam Redis compartilhado e logos são enviados para um Vercel Blob público. Os containers podem escalar e ser encerrados; não habilite o modo local nem use SQLite no Vercel.

1. Importe o repositório GitHub no Vercel e deixe o Root Directory na raiz. Se a detecção não selecionar o preset **Container**, selecione-o nas configurações do projeto.
2. Crie ou conecte uma instância MySQL 8+/MariaDB com acesso externo e TLS. Configure `ALANCHES_DATABASE_DSN` (`mysql:host=...;port=...;dbname=...;charset=utf8mb4`), `ALANCHES_DATABASE_USER`, `ALANCHES_DATABASE_PASSWORD` e `ALANCHES_DATABASE_SSL_CA=/etc/ssl/certs/ca-certificates.crt`. Se o provedor exigir uma CA própria, inclua o certificado público na imagem e use o caminho correspondente.
3. Crie um Redis compatível com TLS (por exemplo, uma instância Upstash Redis) e configure `ALANCHES_REDIS_URL=rediss://usuario:senha@host:porta/0` e `ALANCHES_REQUIRE_SHARED_SESSIONS=1`. O container falha com erro explícito se o Redis não estiver configurado; assim as sessões administrativas e de clientes não ficam isoladas no filesystem temporário.
4. Crie um Vercel Blob Store público e conecte-o ao projeto. Ao conectar, habilite a variável `BLOB_READ_WRITE_TOKEN`; configure também `ALANCHES_UPLOAD_DRIVER=vercel_blob`. Como o backend PHP chama a API do Blob diretamente, use esse token estático e armazene-o apenas nas variáveis secretas do Vercel (não use o token OIDC de execução, que expira). `BLOB_STORE_ID` é opcional quando o token começa com `vercel_blob_rw_`, pois o código obtém o ID dele. O logo é validado no servidor antes do envio; uploads não são gravados no container.
5. Configure `ALANCHES_LOCAL_HTTP=0` e `PUBLIC_BASE_URL` com a URL HTTPS pública do projeto. Comece sem credenciais do Mercado Pago e não habilite cobranças reais durante a validação. No Vercel, configure `MERCADO_PAGO_ACCESS_TOKEN`, `MERCADO_PAGO_PUBLIC_KEY` e `MERCADO_PAGO_WEBHOOK_SECRET` como variáveis secretas do projeto; não as grave pelo painel da loja, pois o filesystem do container é temporário.
6. Para recuperação de senha da equipe e de entregadores, ative a verificação em duas etapas da conta Google, crie uma Senha de App e configure `ALANCHES_GMAIL_USERNAME`, `ALANCHES_GMAIL_APP_PASSWORD` e `ALANCHES_MAIL_FROM` como Secrets. Remova os espaços exibidos entre os grupos da Senha de App. Use como remetente a conta Gmail ou um alias autorizado. Nunca use a senha normal do Google nem envie a Senha de App pelo chat.
7. Configure as variáveis nos ambientes **Preview** e **Production** conforme necessário e faça um deploy de Preview. A primeira chamada à API cria o esquema MySQL. Para criar o primeiro administrador pela página, configure `ALANCHES_ADMIN_SETUP_TOKEN` como descrito em “Primeiro acesso e segredos”, abra `/panel/company/` e use o código uma única vez; não é necessário executar o PHP CLI nesse fluxo.

O Vercel Container Runtime está em beta e os serviços MySQL/Redis podem ter custos e limites próprios. Não compartilhe os valores das variáveis de ambiente em conversas, capturas de tela ou no Git. Use um token de Blob dedicado a esse projeto e revogue-o se houver suspeita de exposição.

Para desenvolver com `vercel dev` e testar o container localmente, instale Docker Desktop e o Vercel CLI. A publicação conectada ao GitHub pode construir o Dockerfile sem Docker instalado na máquina local. Consulte [Container Runtime](https://vercel.com/docs/functions/runtimes/container) para limites, beta e comportamento de escala.

## Configuração do banco

Crie um banco vazio e um usuário MySQL dedicado, com acesso somente a esse banco. Configure no painel da hospedagem ou em um arquivo `.env` privado, fora de `public/`:

```text
ALANCHES_LOCAL_HTTP=0
ALANCHES_DATABASE_DSN=mysql:host=HOST_DO_BANCO;dbname=NOME_DO_BANCO;charset=utf8mb4
ALANCHES_DATABASE_USER=USUARIO_DO_BANCO
ALANCHES_DATABASE_PASSWORD=SENHA_DO_BANCO
ALANCHES_DATABASE_SSL_CA=/caminho/privado/ca-do-provedor.pem
```

Use `ALANCHES_DATABASE_SSL_CA` com o certificado do provedor quando o MySQL estiver em outro servidor; conexões remotas sem TLS validado são recusadas. O código recusa iniciar sem um DSN quando não está em modo local; assim não cria acidentalmente um SQLite local em produção. Na primeira chamada, cria as tabelas MySQL e inclui os 14 produtos iniciais apenas se o catálogo estiver vazio. As colunas e tabelas de estoque e combos também são criadas pelas migrações incrementais, sem apagar produtos existentes; produtos antigos começam sem controle de estoque até que a equipe informe a quantidade no painel.

Se estiver usando o banco SQLite local existente, faça backup e migre durante uma janela sem pedidos novos. Configure as variáveis de ambiente de origem/destino e execute pela linha de comando, nunca pelo navegador:

No PowerShell, substitua os valores e execute na raiz do projeto:

```powershell
$env:ALANCHES_DATABASE_DSN = 'mysql:host=HOST_DO_BANCO;dbname=NOME_DO_BANCO;charset=utf8mb4'
$env:ALANCHES_DATABASE_USER = 'USUARIO_DO_BANCO'
$env:ALANCHES_DATABASE_PASSWORD = 'SENHA_DO_BANCO'
$env:ALANCHES_DATABASE_SSL_CA = 'C:\caminho\privado\ca-do-provedor.pem'
$env:ALANCHES_SOURCE_DATABASE_DSN = 'sqlite:C:\caminho\privado\alanches.sqlite'
php database\migrate-sqlite-to-mysql.php
```

`ALANCHES_SOURCE_DATABASE_DSN` pode ser omitido para usar `database/alanches.sqlite`. O destino precisa estar vazio; o utilitário preserva os IDs, produtos, composições de combos, baixas de estoque, contas, pedidos e demais registros disponíveis. Ele informa somente contagens por tabela. Copie também os arquivos carregados em `public/assets/uploads/` e verifique imagens e configurações no painel. Tokens de pagamento e WhatsApp não fazem parte do banco SQLite e devem ser configurados separadamente.

## Primeiro acesso e segredos

1. Configure HTTPS no provedor e mantenha `ALANCHES_LOCAL_HTTP=0`.
2. No Vercel, configure `ALANCHES_ADMIN_SETUP_TOKEN` com um segredo aleatório de pelo menos 32 caracteres. Não o envie por chat nem o salve no repositório. Publique/republique o site e acesse `/panel/company/`; quando não houver administrador principal, a página exibirá o formulário de configuração inicial. Preencha o código secreto e os dados da conta. O banco permite esse cadastro uma única vez. Depois de confirmar que o login funciona, remova `ALANCHES_ADMIN_SETUP_TOKEN` do Vercel e publique novamente. O script `php database/create-first-admin.php` continua disponível como alternativa de configuração se ainda não houver administrador principal.
3. Entre na conta principal e ative MFA. Funcionários podem criar uma conta diretamente; ela fica ativa, mas sem acesso a Pedidos, Cardápio/estoque ou Entregas até que o administrador principal libere os módulos necessários em Segurança → Equipe autorizada. O administrador também pode gerar convites únicos vinculados ao e-mail de um funcionário e válidos por 24 horas; contas criadas por convite também começam sem permissões de módulo.
4. Em Segurança, desative prontamente as contas de funcionários ou entregadores que não trabalham mais na loja. Somente o administrador principal pode gerenciar a equipe, as configurações e as credenciais de pagamento. Em hospedagem tradicional, credenciais inseridas no painel são guardadas em `.env`; no Vercel, configure e remova essas credenciais diretamente nas variáveis secretas do projeto. Entregadores usam `/delivery/`, veem somente pedidos atribuídos a eles e podem iniciar/confirmar a entrega.

Convites e pedidos de redefinição armazenam somente hashes dos tokens; senhas usam Argon2id. Os links de redefinição expiram em 60 minutos e invalidam sessões da conta. A recuperação da equipe/entregadores depende das Secrets do Gmail SMTP acima. Clientes continuam podendo se cadastrar opcionalmente em `/account/`; a recuperação de senha de cliente continua sendo tratada pelo suporte da loja. Credenciais do banco, Gmail, Mercado Pago e WhatsApp devem ficar nas variáveis do provedor ou em `.env` fora do document root, nunca no GitHub.

As configurações de loja, produtos, contas, pedidos, pagamentos e auditoria persistem no banco. Imagens são arquivos do site; mantenha a pasta de uploads gravável pelo PHP e impeça a execução de scripts nela. Não coloque dados pessoais, banco local, `.env`, tokens ou backups no repositório.

## Verificação antes de receber pedidos

- Confirme `/`, `/panel/company/`, catálogo e login com conta de teste autorizada.
- Teste pedidos de acesso: a conta fica bloqueada enquanto aguarda, pode ser aprovada ou removida por reprovação; confirme também que convites são vinculados ao e-mail, de uso único e expiram em 24 horas.
- Teste a redefinição via Gmail: link único, expiração, troca de senha e encerramento de sessões anteriores. Verifique spam e domínio/remetente autorizados.
- Atribua pedidos de teste a dois entregadores e confirme que cada um só vê os próprios pedidos e não consegue atualizar os pedidos do outro.
- Teste `/account/`: cadastro, login, atualização do perfil, pedidos próprios e checkout como visitante; confirme que pedidos anteriores ao cadastro não são associados.
- Verifique se a conta inicial não pode ser criada novamente depois de desligar o provisionamento.
- Teste criação e edição de produto, configurações e upload de logo.
- Use credenciais de teste do Mercado Pago e valide o webhook em HTTPS antes de aceitar cobranças reais.
- Configure e teste backups e restauração do MySQL; não use dados reais de cartão.
- Configure o token do webhook do WhatsApp e mantenha o cabeçalho secreto fora de URLs e logs.
- Confirme que `.env`, `app/`, `database/` e arquivos SQLite não podem ser baixados pela web.
- Faça a migração de dados somente após backup e validação das contagens; não execute a ferramenta de migração em um banco de destino que já contenha dados.
