<?php
$footerBasePathHtml = htmlspecialchars(rtrim((string)($basePath ?? ''), '/'), ENT_QUOTES, 'UTF-8');
$footerDynamicBranding = isset($footerDynamicBranding) && $footerDynamicBranding === true;
?>
<footer class="site-footer">
  <div class="site-footer-main">
    <div class="site-footer-about">
      <a class="brand footer-brand site-footer-brand" href="<?= $footerBasePathHtml ?>/" aria-label="AD LANCHES, início">
        <?php if ($footerDynamicBranding): ?>
          <span class="brand-mark"><span id="brand-fallback-bottom">A</span><img id="store-logo-bottom" class="store-logo" alt="" hidden></span>
        <?php else: ?>
          <span class="site-footer-logo-frame"><img src="<?= $footerBasePathHtml ?>/assets/logo-ad-lanches.webp" alt="AD LANCHES" decoding="async"></span>
        <?php endif; ?>
        <span class="brand-name"><span<?= $footerDynamicBranding ? ' id="store-name-bottom"' : '' ?>>AD LANCHES</span><small<?= $footerDynamicBranding ? ' id="store-tagline-bottom"' : '' ?>>SABOR QUE CONQUISTA</small></span>
      </a>
      <p class="site-footer-description">Comida boa, conversa boa, noite boa.</p>
    </div>

    <nav class="site-footer-group" aria-label="Navegação do rodapé">
      <h2>NAVEGUE</h2>
      <a href="<?= $footerBasePathHtml ?>/#cardapio">Cardápio</a>
      <a href="<?= $footerBasePathHtml ?>/acesso/">Central de acessos</a>
    </nav>

    <nav class="site-footer-group" aria-label="Áreas do site">
      <h2>ÁREAS</h2>
      <a href="<?= $footerBasePathHtml ?>/account/">Minha conta</a>
      <a href="<?= $footerBasePathHtml ?>/delivery/">Entregas</a>
      <a href="<?= $footerBasePathHtml ?>/panel/company/">Equipe da loja</a>
    </nav>

    <div class="site-footer-hours">
      <h2>ATENDIMENTO</h2>
      <p<?= $footerDynamicBranding ? ' id="store-hours-legal"' : '' ?>>Terça a domingo · 18h30 às 23h30</p>
      <a href="<?= $footerBasePathHtml ?>/#cardapio">Peça pelo cardápio <span aria-hidden="true">→</span></a>
    </div>
  </div>

  <div class="site-footer-bottom<?= $footerDynamicBranding ? ' site-footer-bottom-storefront' : '' ?>">
    <p>© <?= date('Y') ?> <span<?= $footerDynamicBranding ? ' id="store-name-legal"' : '' ?>>AD LANCHES</span>. Todos os direitos reservados. Desenvolvido por <strong>Herbert Vieira</strong>.</p>
    <a href="<?= $footerBasePathHtml ?>/">Voltar ao início <span aria-hidden="true">↑</span></a>
  </div>
</footer>
