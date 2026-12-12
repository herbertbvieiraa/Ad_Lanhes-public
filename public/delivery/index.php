<?php
declare(strict_types=1);

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
$scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
$panelSuffix = '/delivery/index.php';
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
  <title>Entregadores — AD LANCHES</title>
  <link rel="icon" type="image/png" sizes="512x512" href="<?= $basePathHtml ?>/assets/favicon-512.png?v=brand-intro-v2">
  <link rel="apple-touch-icon" sizes="180x180" href="<?= $basePathHtml ?>/assets/apple-touch-icon.png?v=brand-intro-v2">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800;900&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link rel="stylesheet" href="<?= $basePathHtml ?>/assets/css/styles.css?v=editorial-front-v1">
  <link rel="stylesheet" href="<?= $basePathHtml ?>/assets/css/panel-login.css?v=responsive-login-v2">
  <link rel="stylesheet" href="<?= $basePathHtml ?>/assets/css/delivery.css?v=brand-avatar-2026-11">
  <link rel="stylesheet" href="<?= $basePathHtml ?>/assets/css/site-footer.css?v=professional-footer-v3">
</head>
<body class="panel-login-body delivery-body" data-base-path="<?= $basePathHtml ?>">
  <main class="panel-login-page">
    <section class="panel-welcome">
      <a class="panel-home-link" href="<?= $basePathHtml ?>/"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Cardápio</a>
      <a class="panel-brand" href="<?= $basePathHtml ?>/" aria-label="AD LANCHES — início">
        <img class="panel-brand-logo" src="<?= $basePathHtml ?>/assets/logo-ad-lanches.webp" alt="AD LANCHES" decoding="async">
      </a>
      <div class="panel-welcome-copy">
        <p class="section-label">ACESSO DO ENTREGADOR</p>
        <h1>Área de entregas</h1>
        <p>Consulte seus pedidos atribuídos e atualize cada etapa da entrega.</p>
      </div>
      <div class="panel-welcome-note"><span aria-hidden="true">02</span><span>Você verá apenas pedidos vinculados à sua conta.</span></div>
    </section>

    <section class="panel-login-side" aria-labelledby="delivery-title">
      <div class="panel-login-card delivery-card">
        <p class="section-label">AD LANCHES · ENTREGAS</p>
        <h2 id="delivery-title">Entrar para entregas</h2>
        <p class="panel-login-intro" id="delivery-status" role="status">Verificando seu acesso…</p>

        <form id="delivery-login-form" class="company-login-form">
          <label class="company-field">E-mail ou nome de usuário
            <span class="company-input-wrap"><input name="identifier" type="text" autocomplete="username" maxlength="254" placeholder="Seu e-mail ou usuário" required><i class="fa-solid fa-at company-field-icon" aria-hidden="true"></i></span>
          </label>
          <label class="company-field">Senha
            <span class="company-input-wrap"><input id="delivery-password" name="password" type="password" autocomplete="current-password" maxlength="256" placeholder="Sua senha" required><i class="fa-solid fa-lock company-field-icon" aria-hidden="true"></i><button class="password-toggle" type="button" data-password-toggle="delivery-password" aria-label="Mostrar senha" aria-pressed="false">Mostrar</button></span>
          </label>
          <p class="company-login-error" id="delivery-login-error" role="alert"></p>
          <button class="company-submit" id="delivery-login-submit" type="submit">Entrar <span aria-hidden="true">→</span></button>
        </form>

        <button class="company-mode-link" id="delivery-forgot-open" type="button">Esqueci minha senha</button>
        <form id="delivery-recovery-form" class="company-login-form" hidden>
          <label class="company-field">E-mail da conta
            <span class="company-input-wrap"><input name="email" type="email" autocomplete="email" maxlength="254" required><i class="fa-solid fa-at company-field-icon" aria-hidden="true"></i></span>
          </label>
          <p class="company-login-error" id="delivery-recovery-error" role="alert"></p>
          <button class="company-submit" id="delivery-recovery-submit" type="submit">Enviar link de recuperação <span aria-hidden="true">→</span></button>
          <button class="company-mode-link" id="delivery-recovery-cancel" type="button">Voltar ao login</button>
        </form>

        <form id="delivery-reset-form" class="company-login-form" hidden>
          <label class="company-field">Nova senha
            <span class="company-input-wrap"><input name="password" type="password" autocomplete="new-password" minlength="12" maxlength="256" required><i class="fa-solid fa-lock company-field-icon" aria-hidden="true"></i></span>
          </label>
          <label class="company-field">Confirmar senha
            <span class="company-input-wrap"><input name="password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="256" required><i class="fa-solid fa-lock company-field-icon" aria-hidden="true"></i></span>
          </label>
          <p class="company-login-error" id="delivery-reset-error" role="alert"></p>
          <button class="company-submit" id="delivery-reset-submit" type="submit">Redefinir senha <span aria-hidden="true">→</span></button>
          <button class="company-mode-link" id="delivery-reset-cancel" type="button">Voltar ao login</button>
        </form>

        <form id="delivery-invite-form" class="company-login-form" hidden>
          <label class="company-field">Nome
            <span class="company-input-wrap"><input name="name" autocomplete="name" maxlength="80" required><i class="fa-solid fa-user company-field-icon" aria-hidden="true"></i></span>
          </label>
          <label class="company-field">Nome de usuário
            <span class="company-input-wrap"><input name="username" autocomplete="username" minlength="3" maxlength="30" pattern="[A-Za-z0-9._\-]{3,30}" required><i class="fa-solid fa-at company-field-icon" aria-hidden="true"></i></span>
          </label>
          <p class="company-recovery" id="delivery-invite-email"></p>
          <label class="company-field">Senha (mínimo 12 caracteres)
            <span class="company-input-wrap"><input name="password" type="password" autocomplete="new-password" minlength="12" maxlength="256" required><i class="fa-solid fa-lock company-field-icon" aria-hidden="true"></i></span>
          </label>
          <label class="company-field">Confirmar senha
            <span class="company-input-wrap"><input name="password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="256" required><i class="fa-solid fa-lock company-field-icon" aria-hidden="true"></i></span>
          </label>
          <p class="company-login-error" id="delivery-invite-error" role="alert"></p>
          <button class="company-submit" id="delivery-invite-submit" type="submit">Criar conta <span aria-hidden="true">→</span></button>
          <p class="company-recovery">Convite de uso único, válido por 24 horas. Você verá apenas pedidos atribuídos à sua conta.</p>
        </form>

        <section id="delivery-dashboard" class="delivery-dashboard" hidden aria-labelledby="delivery-orders-title">
          <div class="delivery-dashboard-head"><div><p class="section-label">ENTREGAS ATRIBUÍDAS</p><h3 id="delivery-orders-title">Meus pedidos</h3></div><div class="delivery-dashboard-user" id="delivery-dashboard-user" hidden><span class="delivery-avatar-fallback" id="delivery-avatar-fallback"></span><img id="delivery-user-avatar" alt="" hidden><span id="delivery-user-name"></span></div><div class="delivery-actions"><button class="button-quiet" id="delivery-refresh" type="button">Atualizar</button><button class="button-quiet" id="delivery-logout" type="button">Sair</button></div></div>
          <div id="delivery-orders" class="delivery-orders"><p class="company-recovery">Carregando pedidos…</p></div>
        </section>

        <nav class="company-alternate-access" aria-label="Outros acessos">
          <a href="<?= $basePathHtml ?>/panel/company/"><i class="fa-solid fa-store" aria-hidden="true"></i><span>Equipe da loja</span></a>
          <a href="<?= $basePathHtml ?>/account/"><i class="fa-solid fa-user" aria-hidden="true"></i><span>Sou cliente</span></a>
        </nav>
        <a class="company-back-link" href="<?= $basePathHtml ?>/">Voltar ao cardápio</a>
      </div>
      <p class="panel-login-legal">A área mostra apenas entregas atribuídas à conta conectada.</p>
    </section>
  </main>
  <?php include __DIR__ . '/../partials/site-footer.php'; ?>
  <script src="<?= $basePathHtml ?>/assets/js/delivery-login.js?v=brand-avatar-2026-11" defer></script>
</body>
</html>
