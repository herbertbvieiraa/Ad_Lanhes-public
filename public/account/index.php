<?php
declare(strict_types=1);

$scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
$accountSuffix = '/account/index.php';
$basePath = str_ends_with($scriptName, $accountSuffix)
    ? substr($scriptName, 0, -strlen($accountSuffix))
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
  <title>Minha conta — AD LANCHES</title>
  <link rel="icon" type="image/png" sizes="512x512" href="../assets/favicon-512.png?v=brand-intro-v2">
  <link rel="apple-touch-icon" sizes="180x180" href="../assets/apple-touch-icon.png?v=brand-intro-v2">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800;900&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link rel="stylesheet" href="../assets/css/styles.css?v=editorial-front-v1">
  <link rel="stylesheet" href="../assets/css/customer-account.css?v=responsive-login-v2">
  <link rel="stylesheet" href="../assets/css/panel-login.css?v=responsive-login-v2">
  <link rel="stylesheet" href="<?= $basePathHtml ?>/assets/css/site-footer.css?v=professional-footer-v3">
  <script src="../assets/js/customer-account.js" defer></script>
</head>
<body class="customer-account-page panel-login-body">
  <main class="customer-account-page-layout panel-login-page">
    <section class="customer-account-welcome panel-welcome" aria-labelledby="customer-welcome-title">
      <a class="panel-home-link" href="../"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Início</a>
      <div class="panel-welcome-copy">
        <p class="section-label">ÁREA DO CLIENTE</p>
        <h1 id="customer-welcome-title">Minha conta</h1>
        <p>Acompanhe seus pedidos, consulte seu histórico e mantenha seus dados atualizados.</p>
      </div>
      <div class="panel-welcome-note"><span aria-hidden="true">01</span><span>Seu espaço para acompanhar os pedidos feitos pelo site.</span></div>
    </section>
    <section class="customer-account-side panel-login-side" aria-labelledby="account-title">
      <div class="customer-account-card panel-login-card">
        <a class="panel-brand panel-login-logo" href="../" aria-label="AD LANCHES, voltar ao cardápio">
          <img class="panel-brand-logo" src="../assets/logo-ad-lanches.webp" alt="AD LANCHES" decoding="async">
        </a>
        <div class="customer-account-heading">
          <p class="section-label">ACESSO DO CLIENTE</p>
          <h2 id="account-title">Entre na sua conta<span>.</span></h2>
          <p>Entre para acompanhar seus pedidos ou crie sua conta.</p>
        </div>
      <p class="customer-account-message" id="account-message" role="status" aria-live="polite"></p>
      <div id="customer-auth-forms">
        <div class="customer-account-switch" role="tablist" aria-label="Acesso à conta">
          <button type="button" class="active" data-account-mode="login" role="tab" aria-selected="true">Entrar</button>
          <button type="button" data-account-mode="register" role="tab" aria-selected="false">Criar conta</button>
        </div>
        <form id="customer-login-form" class="customer-account-form">
          <label class="field-label">E-mail<input name="email" type="email" autocomplete="username" maxlength="254" required></label>
          <label class="field-label">Senha<input name="password" type="password" autocomplete="current-password" maxlength="256" required></label>
          <button class="button-red" type="submit">Entrar <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
        </form>
        <form id="customer-register-form" class="customer-account-form" hidden>
          <label class="field-label">Seu nome<input name="name" autocomplete="name" maxlength="80" required></label>
          <label class="field-label">E-mail<input name="email" type="email" autocomplete="email" maxlength="254" required></label>
          <label class="field-label">Telefone / WhatsApp<input name="phone" type="tel" autocomplete="tel" maxlength="20" required></label>
          <label class="field-label">Senha <span class="customer-field-hint">(mínimo de 12 caracteres)</span><input name="password" type="password" autocomplete="new-password" minlength="12" maxlength="256" required></label>
          <label class="field-label">Confirmar senha<input name="password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="256" required></label>
          <label class="customer-consent"><input name="data_consent" type="checkbox" required><span>Autorizo o uso dos meus dados para criar a conta, salvar meu perfil e associar a ela os pedidos feitos depois do cadastro.</span></label>
          <button class="button-red" type="submit">Criar minha conta <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
        </form>
        <p class="customer-support-note">Esqueceu a senha? <span id="customer-support-copy">Converse com a equipe da loja para receber orientação. Não existe redefinição automática pelo site.</span> <a id="customer-support-link" href="#" target="_blank" rel="noopener noreferrer" hidden>Falar com a loja</a></p>
        <p class="customer-account-footnote">Criar conta é opcional. Você continua podendo pedir pelo cardápio sem se cadastrar. Pedidos antigos e pedidos enviados diretamente pelo WhatsApp não são vinculados automaticamente.</p>
      </div>
      <div id="customer-dashboard" hidden>
        <div class="customer-dashboard-top"><div><p class="customer-muted">Conta conectada</p><h2 id="customer-account-name"></h2><p id="customer-account-email" class="customer-muted"></p></div><button id="customer-logout" class="button-quiet" type="button">Sair</button></div>
        <form id="customer-profile-form" class="customer-profile-form">
          <h3>Meus dados</h3>
          <div class="customer-profile-fields"><label class="field-label">Nome<input name="name" autocomplete="name" maxlength="80" required></label><label class="field-label">Telefone / WhatsApp<input name="phone" type="tel" autocomplete="tel" maxlength="20" required></label></div>
          <button class="button-quiet" type="submit">Salvar dados</button>
        </form>
        <section class="customer-order-history" aria-labelledby="customer-orders-title">
          <div class="customer-orders-heading"><div><p class="section-label">SEU HISTÓRICO</p><h3 id="customer-orders-title">Pedidos recentes</h3></div><button id="customer-refresh-orders" class="button-quiet" type="button">Atualizar</button></div>
          <div id="customer-orders" class="customer-orders-list"><p class="customer-muted">Carregando pedidos…</p></div>
          <p class="customer-account-footnote">Aqui aparecem até 50 pedidos feitos pelo checkout do site depois de criar sua conta. Pedidos antigos e pedidos enviados diretamente pelo WhatsApp não são vinculados automaticamente.</p>
        </section>
      </div>
      <a class="customer-back-link" href="../acesso/"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Voltar às opções de acesso</a>
      </div>
      <p class="panel-login-legal">© 2026 AD LANCHES · Acompanhe seus pedidos com segurança.</p>
    </section>
  </main>
  <?php include __DIR__ . '/../partials/site-footer.php'; ?>
</body>
</html>
