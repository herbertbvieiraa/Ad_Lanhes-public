<?php
declare(strict_types=1);

$scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
$accessSuffix = '/acesso/index.php';
$basePath = str_ends_with($scriptName, $accessSuffix)
    ? substr($scriptName, 0, -strlen($accessSuffix))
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
  <title>Acessos — AD LANCHES</title>
  <link rel="icon" type="image/png" sizes="512x512" href="<?= $basePathHtml ?>/assets/favicon-512.png?v=brand-intro-v2">
  <link rel="apple-touch-icon" sizes="180x180" href="<?= $basePathHtml ?>/assets/apple-touch-icon.png?v=brand-intro-v2">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800;900&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link rel="stylesheet" href="<?= $basePathHtml ?>/assets/css/styles.css?v=editorial-front-v1">
  <link rel="stylesheet" href="<?= $basePathHtml ?>/assets/css/access.css?v=access-compact-v1">
  <link rel="stylesheet" href="<?= $basePathHtml ?>/assets/css/site-footer.css?v=professional-footer-v3">
</head>
<body class="access-page">
  <header class="access-header">
    <a class="brand" href="<?= $basePathHtml ?>/" aria-label="AD LANCHES, início">
      <span class="brand-mark"><img src="<?= $basePathHtml ?>/assets/logo-ad-lanches.webp" alt="AD LANCHES" decoding="async"></span>
    </a>
    <a class="access-home-link" href="<?= $basePathHtml ?>/">Voltar ao cardápio</a>
  </header>
  <main class="access-main">
    <section class="access-intro" aria-labelledby="access-title">
      <p class="section-label">AD LANCHES · ÁREA DE ACESSO</p>
      <div class="access-intro-row">
        <h1 id="access-title">Escolha seu acesso<span>.</span></h1>
        <p>Escolha uma opção para continuar.</p>
      </div>
    </section>
    <div class="access-options">
      <article class="access-card access-card-customer">
        <p class="access-card-label">ÁREA DO CLIENTE</p>
        <h2>Minha conta</h2>
        <p>Acompanhe seus pedidos e mantenha seus dados à mão para a próxima vez.</p>
        <a class="access-button" href="<?= $basePathHtml ?>/account/">
          <span class="access-button-content">
            <i class="fa-solid fa-user access-button-icon" aria-hidden="true"></i>
            <span>Entrar ou criar conta</span>
          </span>
          <i class="fa-solid fa-arrow-right access-button-arrow" aria-hidden="true"></i>
        </a>
        <p class="access-note">Ainda não tem conta? Você pode criar uma na próxima tela.</p>
      </article>
      <article class="access-card access-card-team">
        <p class="access-card-label">ACESSO RESTRITO</p>
        <h2>Painel da loja</h2>
        <p>Acompanhe os pedidos e cuide do cardápio. Acesso somente para a equipe autorizada.</p>
        <a class="access-button access-button-team" href="<?= $basePathHtml ?>/panel/company/">
          <span class="access-button-content">
            <i class="fa-solid fa-store access-button-icon" aria-hidden="true"></i>
            <span>Entrar no painel</span>
          </span>
          <i class="fa-solid fa-arrow-right access-button-arrow" aria-hidden="true"></i>
        </a>
        <p class="access-note">Novas contas entram por convite de uso único criado pelo administrador.</p>
      </article>
      <article class="access-card access-card-delivery">
        <p class="access-card-label">ÁREA DE ENTREGAS</p>
        <h2>Sou entregador</h2>
        <p>Consulte os pedidos atribuídos à sua conta e atualize o andamento da entrega.</p>
        <a class="access-button access-button-delivery" href="<?= $basePathHtml ?>/delivery/">
          <span class="access-button-content">
            <i class="fa-solid fa-motorcycle access-button-icon" aria-hidden="true"></i>
            <span>Entrar nas entregas</span>
          </span>
          <i class="fa-solid fa-arrow-right access-button-arrow" aria-hidden="true"></i>
        </a>
        <p class="access-note">O cadastro é feito por convite da loja.</p>
      </article>
    </div>
  </main>
  <?php include __DIR__ . '/../partials/site-footer.php'; ?>
</body>
</html>
