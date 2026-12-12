<?php
declare(strict_types=1);

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
$scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
$panelSuffix = '/panel/company/index.php';
$basePath = str_ends_with($scriptName, $panelSuffix)
    ? substr($scriptName, 0, -strlen($panelSuffix))
    : '';
$basePath = rtrim($basePath, '/');
$basePathHtml = htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#171714">
  <meta name="robots" content="noindex,nofollow">
  <meta name="referrer" content="no-referrer">
  <title>Acesso da equipe — AD LANCHES</title>
  <link rel="icon" type="image/png" sizes="512x512" href="<?= $basePathHtml ?>/assets/favicon-512.png?v=brand-intro-v2">
  <link rel="apple-touch-icon" sizes="180x180" href="<?= $basePathHtml ?>/assets/apple-touch-icon.png?v=brand-intro-v2">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800;900&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link rel="stylesheet" href="<?= $basePathHtml ?>/assets/css/styles.css?v=editorial-front-v1">
  <link rel="stylesheet" href="<?= $basePathHtml ?>/assets/css/catalog-admin.css?v=panel-refresh-2026-11">
  <link rel="stylesheet" href="<?= $basePathHtml ?>/assets/css/panel-login.css?v=responsive-login-v2">
  <link rel="stylesheet" href="<?= $basePathHtml ?>/assets/css/site-footer.css?v=professional-footer-v3">
</head>
<body class="panel-login-body" data-base-path="<?= $basePathHtml ?>">
  <main class="panel-login-page">
    <section class="panel-welcome">
      <a class="panel-home-link" href="<?= $basePathHtml ?>/"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Início</a>
      <div class="panel-welcome-copy">
        <p class="section-label">ACESSO DA EQUIPE</p>
        <h1>Painel da loja</h1>
        <p>Entre para consultar pedidos, atualizar o cardápio e organizar as entregas.</p>
      </div>
      <div class="panel-welcome-note"><span aria-hidden="true">01</span><span>Acesso individual para funcionários autorizados.</span></div>
    </section>

    <section class="panel-login-side" aria-labelledby="panel-login-title">
      <div class="panel-login-card">
        <a class="panel-brand panel-login-logo" href="<?= $basePathHtml ?>/" aria-label="AD LANCHES — início">
          <img class="panel-brand-logo" src="<?= $basePathHtml ?>/assets/logo-ad-lanches.webp" alt="AD LANCHES" decoding="async">
        </a>
        <p class="section-label">ACESSO PARA LOJISTAS</p>
        <h2 id="panel-login-title">Entrar no painel</h2>
        <p class="panel-login-intro" id="panel-login-status" role="status">Use seus dados de acesso cadastrados.</p>

        <form id="company-login-form" class="company-login-form">
          <label class="company-field" for="company-identifier">E-mail ou nome de usuário
            <span class="company-input-wrap"><input id="company-identifier" name="identifier" type="text" autocomplete="username" maxlength="254" placeholder="voce@exemplo.com ou usuario" required><i class="fa-solid fa-at company-field-icon" aria-hidden="true"></i></span>
          </label>
          <label class="company-field" for="company-password">Senha
            <span class="company-input-wrap"><input id="company-password" name="password" type="password" autocomplete="current-password" minlength="12" placeholder="Sua senha" required><i class="fa-solid fa-lock company-field-icon" aria-hidden="true"></i><button class="password-toggle" type="button" data-password-toggle="company-password" aria-label="Mostrar senha" aria-pressed="false">Mostrar</button></span>
          </label>
          <label class="company-field" id="company-mfa-field" for="company-mfa-code" hidden>Código de verificação
            <span class="company-input-wrap"><input id="company-mfa-code" name="mfa_code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" placeholder="000000"><i class="fa-solid fa-shield-halved company-field-icon" aria-hidden="true"></i></span>
          </label>
          <p class="company-login-error" id="company-login-error" role="alert"></p>
          <button class="company-submit" id="company-login-submit" type="submit">Entrar <span aria-hidden="true">→</span></button>
        </form>
        <form id="company-first-admin-form" class="company-login-form" hidden>
          <label class="company-field" for="first-admin-name">Nome completo
            <span class="company-input-wrap"><input id="first-admin-name" name="name" type="text" autocomplete="name" maxlength="80" required><i class="fa-solid fa-user company-field-icon" aria-hidden="true"></i></span>
          </label>
          <label class="company-field" for="first-admin-email">E-mail
            <span class="company-input-wrap"><input id="first-admin-email" name="email" type="email" autocomplete="email" maxlength="254" required><i class="fa-solid fa-at company-field-icon" aria-hidden="true"></i></span>
          </label>
          <label class="company-field" for="first-admin-username">Nome de usuário
            <span class="company-input-wrap"><input id="first-admin-username" name="username" type="text" autocomplete="username" minlength="3" maxlength="30" pattern="[A-Za-z0-9._\-]{3,30}" required><i class="fa-solid fa-at company-field-icon" aria-hidden="true"></i></span>
          </label>
          <label class="company-field" for="first-admin-setup-token">Código de configuração
            <span class="company-input-wrap"><input id="first-admin-setup-token" name="setup_token" type="password" autocomplete="off" minlength="32" maxlength="512" required><i class="fa-solid fa-key company-field-icon" aria-hidden="true"></i></span>
          </label>
          <label class="company-field" for="first-admin-password">Senha (mínimo 12 caracteres)
            <span class="company-input-wrap"><input id="first-admin-password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="256" required><i class="fa-solid fa-lock company-field-icon" aria-hidden="true"></i></span>
          </label>
          <label class="company-field" for="first-admin-password-confirmation">Confirmar senha
            <span class="company-input-wrap"><input id="first-admin-password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="256" required><i class="fa-solid fa-lock company-field-icon" aria-hidden="true"></i></span>
          </label>
          <p class="company-recovery">Este código deve ser configurado como <code>ALANCHES_ADMIN_SETUP_TOKEN</code> no Vercel. O cadastro principal só pode ser concluído uma vez.</p>
          <p class="company-login-error" id="company-first-admin-error" role="alert"></p>
          <button class="company-submit" id="company-first-admin-submit" type="submit">Criar administrador principal <span aria-hidden="true">→</span></button>
        </form>
        <button class="company-mode-link" id="company-forgot-open" type="button" hidden>Esqueci minha senha</button>
        <form id="company-recovery-form" class="company-login-form" hidden>
          <label class="company-field" for="company-recovery-email">E-mail da conta
            <span class="company-input-wrap"><input id="company-recovery-email" name="email" type="email" autocomplete="email" maxlength="254" required><i class="fa-solid fa-at company-field-icon" aria-hidden="true"></i></span>
          </label>
          <p class="company-login-error" id="company-recovery-error" role="alert"></p>
          <button class="company-submit" id="company-recovery-submit" type="submit">Enviar link de recuperação <span aria-hidden="true">→</span></button>
          <button class="company-mode-link" id="company-recovery-cancel" type="button">Voltar ao login</button>
        </form>
        <form id="company-reset-form" class="company-login-form" hidden>
          <label class="company-field" for="company-reset-password">Nova senha
            <span class="company-input-wrap"><input id="company-reset-password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="256" required><i class="fa-solid fa-lock company-field-icon" aria-hidden="true"></i></span>
          </label>
          <label class="company-field" for="company-reset-confirmation">Confirmar senha
            <span class="company-input-wrap"><input id="company-reset-confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="256" required><i class="fa-solid fa-lock company-field-icon" aria-hidden="true"></i></span>
          </label>
          <p class="company-login-error" id="company-reset-error" role="alert"></p>
          <button class="company-submit" id="company-reset-submit" type="submit">Redefinir senha <span aria-hidden="true">→</span></button>
          <button class="company-mode-link" id="company-reset-cancel" type="button">Voltar ao login</button>
        </form>
        <form id="company-invite-form" class="company-login-form" hidden>
          <label class="company-field" for="request-name">Nome
            <span class="company-input-wrap"><input id="request-name" name="name" type="text" autocomplete="name" maxlength="80" required><i class="fa-solid fa-user company-field-icon" aria-hidden="true"></i></span>
          </label>
          <label class="company-field" for="request-username">Nome de usuário
            <span class="company-input-wrap"><input id="request-username" name="username" type="text" autocomplete="username" minlength="3" maxlength="30" pattern="[A-Za-z0-9._\-]{3,30}" required><i class="fa-solid fa-at company-field-icon" aria-hidden="true"></i></span>
          </label>
          <p class="company-recovery" id="company-invite-email"></p>
          <label class="company-field" for="request-password">Senha (mínimo 12 caracteres)
            <span class="company-input-wrap"><input id="request-password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="256" required><i class="fa-solid fa-lock company-field-icon" aria-hidden="true"></i></span>
          </label>
          <label class="company-field" for="request-password-confirmation">Confirmar senha
            <span class="company-input-wrap"><input id="request-password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="256" required><i class="fa-solid fa-lock company-field-icon" aria-hidden="true"></i></span>
          </label>
          <p class="company-login-error" id="company-invite-error" role="alert"></p>
          <button class="company-submit" id="company-invite-submit" type="submit">Criar conta <span aria-hidden="true">→</span></button>
        </form>
        <form id="company-access-request-form" class="company-login-form" hidden>
          <label class="company-field" for="request-email">E-mail
            <span class="company-input-wrap"><input id="request-email" name="email" type="email" autocomplete="email" maxlength="254" required><i class="fa-solid fa-at company-field-icon" aria-hidden="true"></i></span>
          </label>
          <label class="company-field" for="access-request-name">Nome
            <span class="company-input-wrap"><input id="access-request-name" name="name" type="text" autocomplete="name" maxlength="80" required><i class="fa-solid fa-user company-field-icon" aria-hidden="true"></i></span>
          </label>
          <label class="company-field" for="access-request-username">Nome de usuário
            <span class="company-input-wrap"><input id="access-request-username" name="username" type="text" autocomplete="username" minlength="3" maxlength="30" pattern="[A-Za-z0-9._\-]{3,30}" required><i class="fa-solid fa-at company-field-icon" aria-hidden="true"></i></span>
          </label>
          <label class="company-field" for="access-request-password">Senha (mínimo 12 caracteres)
            <span class="company-input-wrap"><input id="access-request-password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="256" required><i class="fa-solid fa-lock company-field-icon" aria-hidden="true"></i></span>
          </label>
          <label class="company-field" for="access-request-password-confirmation">Confirmar senha
            <span class="company-input-wrap"><input id="access-request-password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="256" required><i class="fa-solid fa-lock company-field-icon" aria-hidden="true"></i></span>
          </label>
          <p class="company-login-error" id="company-request-error" role="alert"></p>
          <button class="company-submit" id="company-request-submit" type="submit">Criar conta <span aria-hidden="true">→</span></button>
        </form>
        <button class="company-mode-link" id="company-request-access-open" type="button" hidden>Criar acesso da equipe</button>
        <button class="company-mode-link" id="company-invite-cancel" type="button" hidden>Voltar ao login</button>
        <button class="company-mode-link" id="company-request-access-cancel" type="button" hidden>Já tenho uma conta</button>
        <p class="company-recovery" id="company-invite-note" hidden>Este convite é de uso único e válido por 24 horas. Sua conta será vinculada ao e-mail autorizado pela loja e começará sem permissões de módulo.</p>
        <p class="company-recovery" id="company-request-note" hidden>A conta será criada sem acesso aos módulos. O administrador principal libera somente as funções necessárias para o seu trabalho.</p>
        <p class="company-recovery" id="company-recovery" hidden>Recuperação por e-mail usa um link de uso único, válido por 60 minutos.</p>
        <nav class="company-alternate-access" aria-label="Outros acessos">
          <a href="<?= $basePathHtml ?>/account/"><i class="fa-solid fa-user" aria-hidden="true"></i><span>Sou cliente</span></a>
          <a href="<?= $basePathHtml ?>/delivery/"><i class="fa-solid fa-motorcycle" aria-hidden="true"></i><span>Sou entregador</span></a>
        </nav>
        <a class="company-back-link" href="<?= $basePathHtml ?>/acesso/">Voltar às opções de acesso</a>
      </div>
      <p class="panel-login-legal">Acesso restrito à equipe autorizada. As senhas são armazenadas como hashes seguros.</p>
    </section>
  </main>
  <?php include __DIR__ . '/../../partials/site-footer.php'; ?>
  <script src="<?= $basePathHtml ?>/assets/js/panel-login.js" defer></script>
</body>
</html>
