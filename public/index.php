<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#171714">
  <meta id="site-description" name="description" content="Cardápio digital da AD LANCHES. Escolha seu lanche, peça pelo site e acompanhe a entrega.">
  <link rel="canonical" href="https://ad-lanhes.vercel.app/">
  <meta property="og:type" content="website">
  <meta property="og:locale" content="pt_BR">
  <meta id="og-site-name" property="og:site_name" content="AD LANCHES">
  <meta id="og-title" property="og:title" content="AD LANCHES — Sabor que conquista">
  <meta property="og:description" content="Hambúrguer bem servido e macarrão feito na hora. Peça pelo site e acompanhe cada etapa.">
  <meta property="og:url" content="https://ad-lanhes.vercel.app/">
  <meta property="og:image" content="https://ad-lanhes.vercel.app/assets/burger-photo.webp">
  <meta property="og:image:alt" content="Hambúrguer com queijo, salada e batatas fritas">
  <meta name="twitter:card" content="summary_large_image">
  <meta id="twitter-title" name="twitter:title" content="AD LANCHES — Sabor que conquista">
  <meta name="twitter:description" content="Hambúrguer bem servido e macarrão feito na hora. Peça pelo site e acompanhe cada etapa.">
  <meta name="twitter:image" content="https://ad-lanhes.vercel.app/assets/burger-photo.webp">
  <link rel="icon" type="image/png" sizes="512x512" href="assets/favicon-512.png?v=brand-intro-v2">
  <link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=brand-intro-v2">
  <link rel="manifest" href="site.webmanifest?v=brand-intro-v2">
  <title id="site-title">AD LANCHES — Sabor que conquista</title>
  <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
  <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800;900&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/styles.css?v=editorial-front-v1">
  <link rel="stylesheet" href="assets/css/catalog-admin.css?v=admin-fullscreen-v1">
  <link rel="stylesheet" href="assets/css/header-alignment.css?v=cart-sidebar-responsive-v1">
  <link rel="stylesheet" href="assets/css/site-footer.css?v=professional-footer-v3">
</head>
<body>
  <div class="site-doodle-layer" aria-hidden="true">
    <i class="fa-solid fa-burger site-doodle site-doodle-burger"></i>
    <i class="fa-solid fa-pizza-slice site-doodle site-doodle-pizza"></i>
    <i class="fa-solid fa-hotdog site-doodle site-doodle-hotdog"></i>
    <i class="fa-solid fa-bottle-water site-doodle site-doodle-soda"></i>
    <i class="fa-solid fa-glass-water site-doodle site-doodle-drink"></i>
    <i class="fa-solid fa-cheese site-doodle site-doodle-cheese"></i>
    <i class="fa-solid fa-cookie-bite site-doodle site-doodle-cookie"></i>
    <i class="fa-solid fa-mug-hot site-doodle site-doodle-coffee"></i>
    <i class="fa-solid fa-pepper-hot site-doodle site-doodle-pepper"></i>
    <i class="fa-solid fa-ice-cream site-doodle site-doodle-icecream"></i>
  </div>
  <div class="top-strip"><span>Feito na hora, do nosso jeito.</span><span class="top-hours"><i class="status-dot"></i><span id="store-public-hours">Terça a domingo · 18h30 às 23h30</span></span></div>
  <header class="site-header">
    <a class="brand" href="#inicio" aria-label="AD LANCHES, início"><span class="brand-mark"><span id="brand-fallback-top">A</span><img id="store-logo-top" class="store-logo" alt="" hidden></span><span class="brand-name"><span id="store-name-top">AD LANCHES</span><small id="store-tagline-top">SABOR QUE CONQUISTA</small></span></a>
    <nav class="main-nav" aria-label="Navegação principal"><a href="#cardapio">Cardápio</a><a href="#acompanhar">Acompanhar pedido</a></nav>
    <div class="header-access-links"><a class="header-access" href="/acesso/" aria-label="Escolher acesso de cliente ou da equipe"><i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i><span>Acessar</span></a></div>
    <button class="cart-header" id="open-cart" type="button"><span class="cart-icon-wrap"><i class="fa-solid fa-basket-shopping cart-symbol" aria-hidden="true"></i><b id="cart-count">0</b></span><span class="cart-label">Meu pedido</span></button>
  </header>

  <main id="inicio">
    <section class="hero container-fluid">
      <div class="hero-copy">
        <h1>Escolhe o seu.<br><em>A gente capricha.</em></h1>
        <p class="hero-intro" id="hero-intro">Hambúrguer bem servido e macarrão feito na hora. Pede por aqui e acompanhe cada etapa.</p>
        <a class="button-red" href="#cardapio">Ver o cardápio <span aria-hidden="true">↘</span></a>
        <p class="hero-proof"><i class="fa-solid fa-circle-plus proof-star" aria-hidden="true"></i> Sabor de verdade, desde a primeira mordida.</p>
      </div>
      <div class="hero-art">
        <div class="art-sun" aria-hidden="true"></div>
        <img class="hero-photo" src="assets/burger-photo.webp" alt="Fotografia de um hambúrguer com queijo, salada e batatas fritas" fetchpriority="high">
        <span class="art-burst burst-one" aria-hidden="true"><i class="fa-solid fa-fire"></i><br>BATEU<br>A FOME?</span>
        <span class="art-burst burst-two" aria-hidden="true"><i class="fa-solid fa-clock"></i><br>FEITO<br>NA HORA</span>
        <span class="art-scribble" aria-hidden="true">de verdade!</span>
      </div>
      <div class="hero-bottomline"><span>LANCHES • MACARRÃO • DELIVERY</span><span id="store-phone-hero">33 99804-5336</span></div>
      <div class="store-state-banner" id="store-availability" hidden>LOJA FECHADA</div>
    </section>

    <section class="order-ribbon container" aria-label="Como pedir"><div><span class="ribbon-number">01</span> Escolha seu lanche</div><span class="ribbon-arrow">→</span><div><span class="ribbon-number">02</span> Escolha como pagar</div><span class="ribbon-arrow">→</span><div><span class="ribbon-number">03</span> Acompanhe a entrega</div></section>

    <section class="menu-section container" id="cardapio">
      <div class="menu-food-doodles" aria-hidden="true">
        <i class="fa-solid fa-burger menu-doodle-burger"></i>
        <i class="fa-solid fa-pizza-slice menu-doodle-pizza"></i>
        <i class="fa-solid fa-hotdog menu-doodle-hotdog"></i>
        <i class="fa-solid fa-bottle-water menu-doodle-soda"></i>
        <i class="fa-solid fa-glass-water menu-doodle-juice"></i>
        <i class="fa-solid fa-cheese menu-doodle-cheese"></i>
        <i class="fa-solid fa-cookie-bite menu-doodle-cookie"></i>
        <i class="fa-solid fa-lemon menu-doodle-lemon"></i>
        <i class="fa-solid fa-mug-hot menu-doodle-coffee"></i>
        <i class="fa-solid fa-pepper-hot menu-doodle-pepper"></i>
      </div>
      <div class="section-heading"><div><p class="section-label">O CARDÁPIO</p><h2>Tem gosto de <span>quero mais.</span></h2></div><div class="catalog-controls"><label class="catalog-search"><span class="visually-hidden">Pesquisar produtos</span><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input id="product-search" type="search" placeholder="Pesquisar produto..." autocomplete="off"></label><div class="category-tabs" id="category-tabs" role="tablist" aria-label="Filtrar cardápio"><button class="category-tab active" data-category="todos" type="button">Tudo <small>14</small></button></div></div></div>
      <div class="menu-and-cart">
        <div class="product-grid" id="product-grid" aria-live="polite"><div class="loading-state">Acendendo a chapa…</div></div>
        <aside class="cart-panel" id="cart-panel" aria-label="Resumo do pedido"><div class="cart-panel-heading"><div><p class="section-label">SEU PEDIDO</p><h3>Na sacola <span id="cart-panel-count">(0)</span></h3></div><span class="bag-illustration">▱</span></div><div class="cart-lines" id="cart-lines"><div class="empty-cart"><span>＋</span><p>Seu pedido começa<br>com uma boa escolha.</p></div></div><div class="cart-total-row"><span>Total do pedido</span><strong id="cart-total">R$ 0,00</strong></div><button class="button-red checkout-trigger" type="button" disabled>Continuar pedido <span>→</span></button><button class="whatsapp-trigger" type="button" id="whatsapp-order" disabled>Montar pedido no WhatsApp</button><p class="cart-footnote" id="cart-footnote">Entrega e pagamento na próxima etapa.</p></aside>
      </div>
    </section>

    <section class="track-section" id="acompanhar"><div class="container track-inner"><div><p class="section-label">PEDIDO NA CHAPA?</p><h2>Veja onde ele está.</h2><p>Digite o código que apareceu quando você fez o pedido.</p></div><form id="track-form" class="track-form"><label class="visually-hidden" for="track-code">Código do pedido</label><input id="track-code" name="code" placeholder="Ex.: AL-1A2B3C4D5E6F" required><button type="submit" class="button-yellow">Acompanhar <span>→</span></button></form></div><div id="track-result" class="container track-result" aria-live="polite"></div></section>

    <section class="closing-note container"><span class="closing-star" aria-hidden="true"></span><p>Sem complicação: <strong>pedido bom começa por aqui.</strong></p><span class="closing-hours">HORÁRIO<br><b id="store-public-hours-bottom">18h30 — 23h30</b></span></section>
  </main>
  <?php $footerDynamicBranding = true; include __DIR__ . '/partials/site-footer.php'; unset($footerDynamicBranding); ?>

  <div class="cart-backdrop" id="cart-backdrop"></div>
  <div class="mobile-cart-bar" id="mobile-cart-bar"><span><b id="mobile-cart-count">0</b> itens <strong id="mobile-cart-total">R$ 0,00</strong></span><button type="button" id="mobile-cart-open">Ver pedido →</button></div>
  <a class="floating-whatsapp" id="floating-whatsapp" href="https://wa.me/5533998045336?text=Ol%C3%A1!%20Gostaria%20de%20falar%20com%20a%20equipe%20da%20AD%20LANCHES." target="_blank" rel="noopener noreferrer" aria-label="Fale com a AD LANCHES pelo WhatsApp" title="Fale com a gente no WhatsApp"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i></a>
  <button class="back-to-top" id="back-to-top" type="button" aria-label="Voltar ao topo" title="Voltar ao topo" hidden><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></button>

  <div class="modal fade" id="checkout-modal" tabindex="-1" aria-labelledby="checkout-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content checkout-modal-content">
      <div class="modal-header"><div><p class="section-label" id="checkout-kicker">SÓ MAIS UM PASSO</p><h2 class="modal-title" id="checkout-title">Pra quem vai essa delícia?</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button></div>
      <form id="checkout-form"><div class="modal-body"><div id="checkout-alert" class="inline-alert" role="alert"></div>
        <div class="form-row"><label class="field-label">Seu nome<input name="customer_name" autocomplete="name" placeholder="Como podemos te chamar?" maxlength="80" required></label><label class="field-label">Telefone / WhatsApp<input name="phone" autocomplete="tel" placeholder="(33) 99999-9999" maxlength="20" required></label></div>
        <p id="checkout-account-notice" class="checkout-account-notice" hidden>Usando os dados da sua conta. Para alterá-los, acesse Minha conta.</p>
        <fieldset class="choice-group" id="fulfillment-group"><legend>Vai querer como?</legend><div class="choice-row"><label class="choice-card" data-fulfillment-option="delivery"><input type="radio" name="fulfillment" value="delivery" checked><span class="choice-icon">⌂</span><span><b>Entrega</b><small>Receba em casa</small></span></label><label class="choice-card" data-fulfillment-option="pickup"><input type="radio" name="fulfillment" value="pickup"><span class="choice-icon">↗</span><span><b>Retirada</b><small>Você vem buscar</small></span></label></div></fieldset>
        <div class="delivery-address" id="address-field">
          <div class="form-row">
            <label class="field-label">CEP
              <div class="cep-field"><input name="cep" inputmode="numeric" autocomplete="postal-code" placeholder="00000-000" maxlength="9" pattern="[0-9]{5}-?[0-9]{3}"><button type="button" id="lookup-cep" aria-label="Buscar endereço pelo CEP"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></button></div>
            </label>
            <label class="field-label">Número<input name="address_number" inputmode="numeric" autocomplete="address-line2" placeholder="Número" maxlength="20"></label>
          </div>
          <div class="form-row">
            <label class="field-label">Rua<input name="street" autocomplete="address-line1" placeholder="Rua" maxlength="120"></label>
            <label class="field-label">Bairro<input name="neighborhood" autocomplete="address-level3" placeholder="Bairro" maxlength="80"></label>
          </div>
          <div class="form-row address-city-row">
            <label class="field-label">Cidade<input name="city" autocomplete="address-level2" placeholder="Cidade" maxlength="80"></label>
            <label class="field-label">Estado<input name="state" autocomplete="address-level1" placeholder="UF" maxlength="2"></label>
          </div>
          <label class="field-label">Complemento <span class="optional">(opcional)</span><input name="address_complement" placeholder="Apartamento, bloco, referência" maxlength="120"></label>
          <input type="hidden" name="address">
        </div>
        <fieldset class="choice-group" id="payment-group"><legend>Como prefere pagar?</legend><div class="payment-options"><label class="payment-choice" data-payment-option="pix"><input type="radio" name="payment_method" value="pix"><span class="payment-symbol"><i class="fa-solid fa-qrcode" aria-hidden="true"></i></span><b>PIX</b></label><label class="payment-choice" data-payment-option="cartao"><input type="radio" name="payment_method" value="cartao"><span class="payment-symbol"><i class="fa-solid fa-credit-card" aria-hidden="true"></i></span><b>Cartão</b></label><label class="payment-choice" data-payment-option="dinheiro"><input type="radio" name="payment_method" value="dinheiro"><span class="payment-symbol"><i class="fa-solid fa-money-bill-wave" aria-hidden="true"></i></span><b>Dinheiro</b></label></div></fieldset>
        <label class="pay-later-row" id="pay-later-option"><input type="checkbox" name="pay_on_delivery"><span><b>Prefiro pagar na entrega</b><small>Sem cobrança agora. Combinamos no recebimento.</small></span></label>
        <label class="field-label">Observação <span class="optional">(opcional)</span><textarea name="notes" rows="2" maxlength="240" placeholder="Ex.: tirar cebola, interfone quebrado…"></textarea></label>
        <label class="lgpd-consent-row"><input type="checkbox" name="data_consent" required><span>Autorizo o uso dos meus dados para processar este pedido e entrar em contato sobre ele. <button type="button" class="privacy-link" id="privacy-policy-open">Política de privacidade</button></span></label>
        <div class="checkout-total"><span>Total do pedido <small id="checkout-fee-label"></small></span><b id="checkout-total">R$ 0,00</b></div>
      </div><div class="modal-footer"><button type="button" class="button-quiet" data-bs-dismiss="modal">Voltar ao cardápio</button><button type="button" class="whatsapp-trigger" id="checkout-whatsapp">Continuar no WhatsApp</button><button type="submit" class="button-red" id="place-order">Fazer meu pedido <span>→</span></button></div></form>
      <section class="pix-payment-panel" id="pix-payment-panel" hidden aria-labelledby="pix-payment-heading">
        <div class="modal-body">
          <div class="pix-payment-intro"><p class="section-label">PIX · CONFIRMAÇÃO MANUAL</p><h2 id="pix-payment-heading">Finalize no aplicativo do seu banco</h2><p>Pedido <strong id="pix-payment-order-code"></strong> · total <strong id="pix-payment-total"></strong></p><p>Recebedor: <strong id="pix-payment-recipient"></strong></p></div>
          <div class="pix-payment-grid">
            <div class="pix-qr-card"><div id="pix-payment-qrcode" role="img" aria-label="QR Code PIX do pedido, sem valor preenchido"></div><p id="pix-payment-qr-status" role="status" aria-live="polite"></p></div>
            <div class="pix-payment-details"><p class="pix-payment-instruction">Escaneie o QR Code ou copie a chave. O QR não inclui o valor: confira o total acima e informe-o no banco.</p><div class="pix-key-card"><span>Chave PIX</span><code id="pix-payment-key"></code><button class="button-quiet pix-copy-button" type="button" data-copy-pix="key">Copiar chave</button></div><label class="field-label pix-copy-code-label">PIX copia e cola<textarea id="pix-copy-paste" rows="4" readonly></textarea></label><button class="button-quiet pix-copy-button" id="pix-copy-paste-button" type="button" data-copy-pix="payload" disabled>Copiar código PIX</button></div>
          </div>
          <p class="pix-payment-manual-note">O pagamento não é confirmado automaticamente. A equipe vai conferir o crédito e atualizar o status do pedido.</p>
        </div>
        <div class="modal-footer"><button class="button-red" id="pix-payment-close" type="button">Fechar e acompanhar pedido <span>→</span></button></div>
      </section>
    </div></div>
  </div>

  <section class="admin-view" id="admin-view" hidden>
    <div class="container admin-container">
      <div id="admin-login" class="admin-login" hidden><a class="admin-login-brand" href="/" aria-label="AD LANCHES, início"><img src="assets/logo-ad-lanches.webp" alt="AD LANCHES" decoding="async"></a><button class="admin-login-back" id="admin-login-back" type="button"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Voltar ao cardápio</button><p class="section-label">ACESSO DA EQUIPE</p><h2 id="admin-login-title">Entrar no painel</h2><p id="admin-auth-message">Use seu e-mail ou nome de usuário e senha cadastrados.</p>
        <form id="admin-login-form" class="admin-login-form"><label class="field-label">E-mail ou nome de usuário<input name="identifier" type="text" autocomplete="username" maxlength="254" required></label><label class="field-label">Senha<input name="password" type="password" autocomplete="current-password" minlength="12" required></label><label class="field-label" id="admin-mfa-field" hidden>Código MFA<input name="mfa_code" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="000000"></label><p id="admin-login-error" class="admin-login-error" role="alert"></p><button class="button-red" id="admin-login-submit" type="submit">Entrar <span>→</span></button></form>
      </div><div id="admin-content" hidden><div class="admin-top"><div class="admin-top-copy"><img class="admin-top-logo" src="assets/logo-ad-lanches.webp" alt="AD LANCHES" decoding="async"><div><p class="section-label">AD LANCHES · OPERAÇÃO</p><h1>Painel da casa<span>.</span></h1><p>Pedidos, cardápio, entregas e equipe em um só lugar.</p></div></div><div class="admin-top-actions"><div class="admin-user-profile" id="admin-user-profile" hidden><span class="admin-user-avatar-fallback" id="admin-user-avatar-fallback"></span><img id="admin-user-avatar" alt="" hidden><span id="admin-user-name"></span></div><button id="admin-logout" class="button-quiet" type="button"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i> Sair</button><button id="admin-close" class="button-quiet" type="button"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Voltar ao catálogo</button></div></div>
      <button id="admin-nav-toggle" class="admin-nav-toggle button-quiet" type="button" aria-controls="admin-navigation" aria-expanded="false"><i class="fa-solid fa-bars" aria-hidden="true"></i>Seções</button>
      <nav id="admin-navigation" class="admin-navigation" aria-label="Seções administrativas">
        <button class="admin-navigation-tab active" data-admin-section="orders" type="button"><i class="fa-solid fa-clipboard-list admin-navigation-icon" aria-hidden="true"></i><span class="admin-navigation-label">Pedidos</span></button>
        <button class="admin-navigation-tab" data-admin-section="deliveries" type="button"><i class="fa-solid fa-motorcycle admin-navigation-icon" aria-hidden="true"></i><span class="admin-navigation-label">Entregas</span></button>
        <button class="admin-navigation-tab" data-admin-section="products" type="button"><i class="fa-solid fa-burger admin-navigation-icon" aria-hidden="true"></i><span class="admin-navigation-label">Cardápio e estoque</span></button>
        <button class="admin-navigation-tab" data-admin-section="settings" type="button"><i class="fa-solid fa-store admin-navigation-icon" aria-hidden="true"></i><span class="admin-navigation-label">Loja e operação</span></button>
        <button class="admin-navigation-tab" data-admin-section="security" type="button"><i class="fa-solid fa-users-gear admin-navigation-icon" aria-hidden="true"></i><span class="admin-navigation-label">Funcionários</span></button>
      </nav>
      <p class="empty-admin" id="admin-no-permissions" hidden>Sua conta está ativa, mas ainda não tem módulos liberados. Você pode atualizar sua senha e configurar a autenticação em duas etapas; peça ao administrador principal para liberar Pedidos, Cardápio/estoque ou Entregas conforme sua função.</p>

      <section class="admin-section" id="admin-section-orders"><div class="admin-toolbar"><div class="admin-tabs"><button class="admin-tab active" data-admin-filter="ativos" type="button">Em andamento <b id="active-orders-count">0</b></button><button class="admin-tab" data-admin-filter="todos" type="button">Todos os pedidos</button><button class="admin-tab" data-admin-filter="arquivados" type="button">Arquivados</button></div><button class="refresh-button" id="refresh-orders" type="button"><svg class="admin-action-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20 7v5h-5M4 17v-5h5"></path><path d="M5.5 9a7 7 0 0 1 11.6-2L20 12M4 12l2.9 5a7 7 0 0 0 11.6-2"></path></svg>Atualizar fila</button></div><div class="admin-orders" id="admin-orders"><div class="empty-admin">Aguardando o primeiro pedido.</div></div></section>
      <section class="admin-section" id="admin-section-deliveries" hidden>
        <div class="admin-section-heading"><div><p class="section-label">PEDIDOS DE ENTREGA</p><h2>Quem está com cada pedido?</h2><p>Atribua pedidos ativos a entregadores cadastrados. Eles só podem ver os pedidos ligados às próprias contas.</p></div><button id="refresh-deliveries" class="button-quiet" type="button"><svg class="admin-action-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20 7v5h-5M4 17v-5h5"></path><path d="M5.5 9a7 7 0 0 1 11.6-2L20 12M4 12l2.9 5a7 7 0 0 0 11.6-2"></path></svg>Atualizar</button></div>
        <div id="delivery-assignment-list" class="delivery-assignment-list"><div class="empty-admin">Carregando pedidos de entrega…</div></div>
      </section>

      <section class="admin-section" id="admin-section-products" hidden>
        <div class="admin-section-heading"><div><p class="section-label">MENU PUBLICADO NO SITE</p><h2>Cardápio e estoque</h2><p>Produtos pausados ficam fora do catálogo. Produtos usados em pedidos ficam protegidos do apagamento para manter o histórico.</p></div><button id="add-product" class="button-red" type="button"><svg class="admin-action-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 5v14M5 12h14"></path></svg>Novo produto</button></div>
        <p class="inventory-help">O estoque é contado por produto pronto. Combos dão baixa nos produtos que os compõem. Pedidos do site reservam as unidades ao chegar; pedidos cancelados devolvem o estoque. Use “Registrar venda WhatsApp” para baixar vendas feitas fora do site; essa opção exige estoque controlado e registra a movimentação. Produtos antigos ficam sem controle até você informar a quantidade física.</p>
        <form id="product-editor" class="product-editor" hidden><div class="product-editor-top"><div><p class="section-label">EDIÇÃO DO CARDÁPIO</p><h3 id="product-editor-title">Novo produto</h3></div><button id="cancel-product-edit" class="button-quiet" type="button">Cancelar</button></div><input type="hidden" name="id"><div class="admin-form-grid"><label class="field-label">Nome<input name="name" maxlength="80" required></label><label class="field-label">Categoria<input name="category" list="product-categories" placeholder="Ex.: Hambúrgueres" maxlength="60" required><datalist id="product-categories"></datalist></label><label class="field-label">Preço (R$)<input name="price" type="number" min="0" step="0.01" required></label><label class="field-label">Ordem no cardápio<input name="sort_order" type="number" min="0" step="1" value="0"></label><label class="field-label">Tipo de item<select name="is_combo"><option value="0">Produto</option><option value="1">Combo</option></select></label><div id="product-stock-fields" class="field-span"><label class="admin-check"><input name="stock_managed" type="checkbox" checked><span>Controlar estoque deste produto</span></label><label class="field-label" id="product-stock-quantity-wrap">Unidades disponíveis<input name="stock_quantity" type="number" min="0" max="1000000" step="1" value="0"><small>Quando chegar a zero, o cardápio mostrará “Esgotado”.</small></label><label class="field-label" id="product-stock-threshold-wrap">Alertar com este estoque ou menos<input name="stock_alert_threshold" type="number" min="0" max="1000000" step="1" value="5"><small>O limite inicial é 5 unidades; use 0 para desativar o alerta.</small></label><label class="field-label field-span" id="product-stock-reason-wrap">Motivo da movimentação (opcional)<input name="stock_reason" maxlength="120" placeholder="Ex.: compra, perda ou acerto de inventário"></label></div><div id="combo-component-editor" class="field-span" hidden><p class="field-label">Produtos e quantidades que formam este combo</p><div id="combo-component-rows"></div><button id="add-combo-component" class="button-quiet" type="button">+ Adicionar produto ao combo</button><small>Os produtos escolhidos precisam ter controle de estoque ativado.</small></div><label class="field-label field-span">Ingredientes / descrição<textarea name="description" rows="2" maxlength="500"></textarea></label><label class="field-label field-span">Foto — URL HTTPS ou caminho do catálogo<input name="image_url" type="text" placeholder="https://… ou /assets/products/nome.webp" maxlength="500"></label><label class="admin-check field-span"><input name="active" type="checkbox" checked><span>Disponível para pedir no catálogo</span></label></div><div class="product-editor-actions"><button id="clear-product-editor" class="button-quiet" type="button">Limpar</button><button class="button-red" type="submit">Salvar produto</button></div></form>
        <div class="inventory-toolbar"><div class="inventory-alerts"><p id="inventory-low-stock-alert" class="inventory-help" role="status" hidden></p><p id="inventory-duplicate-alert" class="inventory-help" role="status" hidden></p></div><button id="toggle-stock-history" class="button-quiet" type="button" aria-controls="stock-history" aria-expanded="false">Ver histórico de estoque</button></div>
        <section id="stock-history" class="stock-history" aria-label="Histórico de movimentações de estoque" hidden><h3>Últimas 100 movimentações</h3><div id="stock-movement-list" class="admin-product-list"><div class="empty-admin">Abra o histórico para carregar.</div></div></section>
        <div class="admin-product-list" id="admin-products"><div class="empty-admin">Carregando produtos…</div></div>
      </section>

      <section class="admin-section" id="admin-section-settings" hidden>
        <div class="admin-section-heading"><div><p class="section-label">CONFIGURAÇÕES DO CARDÁPIO ONLINE</p><h2>Como a loja funciona</h2><p>As alterações são aplicadas ao catálogo e validadas também no servidor.</p></div></div>
        <form id="settings-form" class="settings-form">
          <fieldset class="settings-block"><legend>Identidade e contato</legend><div class="admin-form-grid"><label class="field-label">Nome da loja<input name="store_name" maxlength="80" required></label><label class="field-label">Slogan<input name="tagline" maxlength="120"></label><label class="field-label">Telefone público<input name="phone" maxlength="30"></label><label class="field-label">WhatsApp comercial<input name="whatsapp_phone" maxlength="30" placeholder="+55 33 99804-5336"></label><div class="field-label field-span"><label for="store-logo-file">Logo da loja (PNG, JPG ou WebP, até 3 MB)</label><input id="store-logo-file" name="logo" type="file" accept="image/png,image/jpeg,image/webp"><div class="logo-upload-row"><img id="store-logo-preview" alt="Prévia do logo" hidden><button class="button-quiet" id="upload-store-logo" type="button">Enviar logo</button><span id="logo-upload-status" aria-live="polite"></span></div></div></div></fieldset>
          <fieldset class="settings-block"><legend>Horário de funcionamento</legend><p class="security-description">O site aceita pedidos automaticamente somente nos dias e horários abaixo. Os horários seguem Brasília (America/Sao_Paulo).</p><div class="opening-schedule-grid">
            <div class="opening-schedule-row" data-opening-day="mon"><label class="opening-day-toggle"><input name="schedule_mon_enabled" type="checkbox"><span>Segunda-feira</span></label><input name="schedule_mon_open" type="time" aria-label="Abertura na segunda-feira"><span class="opening-time-separator">até</span><input name="schedule_mon_close" type="time" aria-label="Fechamento na segunda-feira"></div>
            <div class="opening-schedule-row" data-opening-day="tue"><label class="opening-day-toggle"><input name="schedule_tue_enabled" type="checkbox"><span>Terça-feira</span></label><input name="schedule_tue_open" type="time" aria-label="Abertura na terça-feira"><span class="opening-time-separator">até</span><input name="schedule_tue_close" type="time" aria-label="Fechamento na terça-feira"></div>
            <div class="opening-schedule-row" data-opening-day="wed"><label class="opening-day-toggle"><input name="schedule_wed_enabled" type="checkbox"><span>Quarta-feira</span></label><input name="schedule_wed_open" type="time" aria-label="Abertura na quarta-feira"><span class="opening-time-separator">até</span><input name="schedule_wed_close" type="time" aria-label="Fechamento na quarta-feira"></div>
            <div class="opening-schedule-row" data-opening-day="thu"><label class="opening-day-toggle"><input name="schedule_thu_enabled" type="checkbox"><span>Quinta-feira</span></label><input name="schedule_thu_open" type="time" aria-label="Abertura na quinta-feira"><span class="opening-time-separator">até</span><input name="schedule_thu_close" type="time" aria-label="Fechamento na quinta-feira"></div>
            <div class="opening-schedule-row" data-opening-day="fri"><label class="opening-day-toggle"><input name="schedule_fri_enabled" type="checkbox"><span>Sexta-feira</span></label><input name="schedule_fri_open" type="time" aria-label="Abertura na sexta-feira"><span class="opening-time-separator">até</span><input name="schedule_fri_close" type="time" aria-label="Fechamento na sexta-feira"></div>
            <div class="opening-schedule-row" data-opening-day="sat"><label class="opening-day-toggle"><input name="schedule_sat_enabled" type="checkbox"><span>Sábado</span></label><input name="schedule_sat_open" type="time" aria-label="Abertura no sábado"><span class="opening-time-separator">até</span><input name="schedule_sat_close" type="time" aria-label="Fechamento no sábado"></div>
            <div class="opening-schedule-row" data-opening-day="sun"><label class="opening-day-toggle"><input name="schedule_sun_enabled" type="checkbox"><span>Domingo</span></label><input name="schedule_sun_open" type="time" aria-label="Abertura no domingo"><span class="opening-time-separator">até</span><input name="schedule_sun_close" type="time" aria-label="Fechamento no domingo"></div>
          </div></fieldset>
          <fieldset class="settings-block"><legend>Atendimento e valores</legend><div class="settings-toggle-grid"><label class="admin-check"><input name="is_open" type="checkbox"><span>Habilitar pedidos dentro do horário programado</span></label><label class="admin-check"><input name="delivery_enabled" type="checkbox"><span>Aceitar entrega</span></label><label class="admin-check"><input name="pickup_enabled" type="checkbox"><span>Aceitar retirada</span></label></div><div class="admin-form-grid compact-grid"><label class="field-label">Taxa de entrega (R$)<input name="delivery_fee" type="number" min="0" step="0.01" required></label><label class="field-label">Pedido mínimo (R$)<input name="minimum_order" type="number" min="0" step="0.01" required></label></div></fieldset>
          <fieldset class="settings-block"><legend>Dados pessoais e retenção LGPD</legend><div class="admin-form-grid compact-grid"><label class="field-label">Retenção de dados do pedido (dias)<input name="customer_data_retention_days" type="number" min="30" max="3650" step="1" required></label></div><p class="security-description">Pedidos cancelados permanecem no histórico. Dados pessoais devem ser anonimizados após o prazo definido, preservando total, status e motivo para auditoria.</p><button type="button" class="button-quiet" id="apply-data-retention"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Executar retenção agora</button></fieldset>
          <fieldset class="settings-block"><legend>Meios de pagamento aceitos</legend><div class="settings-toggle-grid"><label class="admin-check"><input name="pix_enabled" type="checkbox"><span><i class="fa-solid fa-qrcode" aria-hidden="true"></i> PIX</span></label><label class="admin-check"><input name="card_enabled" type="checkbox"><span><i class="fa-solid fa-credit-card" aria-hidden="true"></i> Cartão</span></label><label class="admin-check"><input name="cash_enabled" type="checkbox"><span><i class="fa-solid fa-money-bill-wave" aria-hidden="true"></i> Dinheiro</span></label><label class="admin-check"><input name="pay_on_delivery_enabled" type="checkbox"><span><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i> Pagar na entrega</span></label></div><div class="admin-form-grid compact-grid"><label class="field-label">Chave PIX para recebimento<input name="pix_key" type="text" autocomplete="off" maxlength="77" placeholder="CPF, telefone, e-mail ou chave aleatória"></label><label class="field-label">Nome do recebedor<input name="pix_receiver_name" type="text" maxlength="25" placeholder="Como aparece na conta"></label><label class="field-label">Cidade do recebedor<input name="pix_merchant_city" type="text" maxlength="15" placeholder="Ex.: BRASIL"></label></div><p class="security-description">A chave será exibida aos clientes quando o PIX estiver habilitado. Digite-a exatamente como cadastrada no banco, sem espaços. O QR Code não inclui o valor; confira o total e confirme o crédito antes de marcar o pagamento como recebido. Nome e cidade devem corresponder à conta.</p></fieldset>
          <fieldset class="settings-block"><legend>Impressora de pedidos</legend><p class="security-description">Escolha o formato do comprovante e se pedidos do catálogo e mensagens recebidas no WhatsApp serão impressos automaticamente. Mantenha o painel aberto e autenticado no computador conectado à impressora; a fila é verificada a cada 10 segundos.</p><div class="settings-toggle-grid"><label class="admin-check"><input name="printer_auto_print" type="checkbox"><span>Imprimir automaticamente pedidos novos do catálogo e mensagens recebidas no WhatsApp (via integração)</span></label></div><div class="admin-form-grid compact-grid"><label class="field-label">Largura do papel<select name="printer_paper_width_mm"><option value="80">80 mm — impressora térmica</option><option value="58">58 mm — impressora térmica</option></select></label><div class="field-label"><span>Teste</span><button class="button-quiet" id="printer-test-button" type="button">Imprimir página de teste</button><span id="printer-test-status" aria-live="polite"></span></div></div><p class="security-description">Para imprimir pedidos do WhatsApp, configure o webhook da Evolution API ou WAHA conforme o README. O link wa.me sozinho não confirma que a mensagem foi enviada. A impressão sem diálogo exige configurar o Chrome/Chromium em modo quiosque (--kiosk-printing).</p></fieldset>
          <fieldset class="settings-block"><legend>Checkout Mercado Pago</legend><div class="settings-toggle-grid"><label class="admin-check"><input name="payment_provider_enabled" type="checkbox"><span><i class="fa-solid fa-bag-shopping" aria-hidden="true"></i> Usar Mercado Pago no checkout online</span></label><label class="admin-check"><input name="payment_sandbox" type="checkbox"><span><i class="fa-solid fa-flask" aria-hidden="true"></i> Ambiente de teste</span></label></div><div class="admin-form-grid"><label class="field-label">Access Token<input name="mercado_pago_access_token" type="password" autocomplete="off" placeholder="TEST-… ou APP_USR-…"></label><label class="field-label">Chave pública<input name="mercado_pago_public_key" type="password" autocomplete="off" placeholder="TEST-… ou APP_USR-…"></label><label class="field-label field-span">Webhook secret<input name="mercado_pago_webhook_secret" type="password" autocomplete="off" placeholder="Deixe em branco para manter o valor atual"></label><label class="admin-check field-span"><input name="clear_mercado_pago_credentials" type="checkbox"><span>Remover as credenciais salvas no arquivo .env e desativar o checkout online</span></label></div><p class="security-description" id="payment-config-status">Em hospedagem com variáveis secretas (como Vercel), configure as credenciais no painel do provedor. Campos vazios mantêm os valores atuais.</p></fieldset>
          <div class="settings-save-row"><span id="settings-save-status" aria-live="polite"></span><button class="button-red" type="submit">Salvar configurações</button></div>
        </form>
      </section>
      <section class="admin-section" id="admin-section-security" hidden>
         <div class="admin-section-heading"><div><p class="section-label">CONTAS E AUTENTICAÇÃO</p><h2>Funcionários e acessos</h2><p>Atualize sua senha e autenticação em duas etapas. O administrador principal gerencia funcionários, entregadores e permissões.</p></div></div>
         <div class="security-grid">
           <form id="password-change-form" class="settings-form security-card">
             <fieldset class="settings-block"><legend>Trocar minha senha</legend><div class="admin-form-grid"><label class="field-label">Senha atual<input name="current_password" type="password" minlength="12" autocomplete="current-password" required></label><label class="field-label">Nova senha<input name="new_password" type="password" minlength="12" autocomplete="new-password" required></label></div></fieldset>
             <div class="settings-save-row"><span id="password-change-status"></span><button class="button-red" type="submit">Atualizar senha</button></div>
           </form>
           <section class="settings-form security-card" aria-labelledby="mfa-title"><fieldset class="settings-block"><legend id="mfa-title">Autenticação em duas etapas</legend><p class="security-description" id="mfa-status-text">Verificando estado…</p><div id="mfa-setup" hidden><div id="mfa-qrcode"></div><code id="mfa-secret"></code><label class="field-label">Código do aplicativo<input id="mfa-code" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="000000"></label></div><div class="security-actions"><button class="button-quiet" id="mfa-setup-button" type="button">Configurar MFA</button><button class="button-red" id="mfa-enable-button" type="button" hidden>Ativar MFA</button><button class="button-quiet" id="mfa-disable-button" type="button" hidden>Desativar MFA</button></div></fieldset></section>
         </div>
         <section class="security-admins" data-owner-only>
           <div class="admin-section-heading">
             <div><p class="section-label">CONTAS DA LOJA</p><h2>Equipe autorizada</h2><p>Crie contas e atribua funções de administrador, gerente, atendente ou estoque. Entregadores usam convite e painel próprios. As configurações críticas continuam exclusivas do administrador principal.</p></div>
             <button class="button-red" id="add-admin-user" type="button">+ Nova conta</button>
           </div>
           <form id="admin-user-editor" class="product-editor" hidden>
             <input type="hidden" name="id">
             <div class="admin-form-grid">
               <label class="field-label">Nome<input name="name" maxlength="80" required></label>
               <label class="field-label">E-mail<input name="email" type="email" maxlength="254" required></label>
               <label class="field-label">Nome de usuário<input name="username" minlength="3" maxlength="30" pattern="[A-Za-z0-9._\-]{3,30}" required></label>
               <label class="field-label field-span" id="admin-password-field">Senha inicial<input name="password" type="password" minlength="12" autocomplete="new-password"></label>
               <label class="field-label field-span">Foto do perfil <span class="optional">(opcional)</span><input name="avatar_file" type="file" accept="image/jpeg,image/png,image/webp"><span class="avatar-editor-preview"><img id="admin-user-avatar-preview" alt="Prévia da foto do perfil" hidden><button class="button-quiet" id="clear-admin-user-avatar" type="button" hidden>Remover foto</button></span><small class="avatar-field-hint">Imagem quadrada recortada automaticamente; até 5 MB.</small></label>
               <input type="hidden" name="avatar_data" value="">
               <label class="admin-check field-span"><input name="active" type="checkbox" checked><span>Conta ativa</span></label>
               <label class="field-label field-span">Função<select name="role"><option value="administrator">Administrador operacional (todos os módulos)</option><option value="manager">Gerente (pedidos e cardápio)</option><option value="attendant">Atendente (pedidos)</option><option value="inventory">Estoque (cardápio e estoque)</option><option value="delivery_ops">Operação de entregas (pedidos e entregas)</option><option value="custom">Personalizada</option><option value="owner" disabled>Administrador principal</option></select></label>
               <fieldset class="settings-block field-span" id="admin-permissions-field"><legend>Módulos liberados</legend><label class="admin-check"><input name="permissions" type="checkbox" value="orders"><span>Pedidos</span></label><label class="admin-check"><input name="permissions" type="checkbox" value="products"><span>Cardápio e estoque</span></label><label class="admin-check"><input name="permissions" type="checkbox" value="delivery"><span>Entregas</span></label><p class="security-description">Configurações, gestão de equipe e credenciais de pagamento continuam exclusivas do administrador principal.</p></fieldset>
             </div>
             <div class="product-editor-actions">
               <button class="button-quiet" id="cancel-admin-user" type="button">Cancelar</button>
               <button class="button-red" type="submit">Salvar conta</button>
             </div>
           </form>
           <div id="admin-user-list" class="admin-product-list"></div>
         </section>
         <section class="security-admins" data-owner-only>
           <div class="admin-section-heading">           <div><p class="section-label">NOVOS ACESSOS</p><h2>Gerar convite</h2><p>O convite é vinculado ao e-mail informado, pode ser usado uma vez e expira em 24 horas. Contas da equipe começam sem permissões; libere os módulos depois que a pessoa concluir o cadastro.</p></div></div>
           <form id="account-invite-form" class="settings-form">
             <div class="admin-form-grid compact-grid">
               <label class="field-label">Tipo de acesso<select name="account_type" required><option value="admin">Equipe da loja</option><option value="delivery">Entregador</option></select></label>
               <label class="field-label">E-mail do funcionário<input name="email" type="email" maxlength="254" autocomplete="email" required></label>
             </div>
             <div class="settings-save-row"><span id="account-invite-status" aria-live="polite"></span><button class="button-red" type="submit">Gerar convite</button></div>
             <div class="admin-form-grid" id="account-invite-result" hidden><label class="field-label field-span">Link de uso único<input id="account-invite-url" type="text" readonly></label><button class="button-quiet" id="copy-account-invite" type="button">Copiar link</button></div>
           </form>
         </section>
         <section class="security-admins" data-owner-only>
           <div class="admin-section-heading"><div><p class="section-label">ACESSO ÀS ENTREGAS</p><h2>Entregadores cadastrados</h2><p>Bloquear uma conta encerra as sessões existentes. Contas com entregas anteriores não podem ser excluídas, para manter o histórico.</p></div></div>
           <form id="delivery-user-editor" class="product-editor" hidden>
             <input type="hidden" name="id">
             <div class="admin-form-grid">
               <label class="field-label">Nome<input name="name" maxlength="80" required></label>
               <label class="field-label">E-mail<input name="email" type="email" maxlength="254" required></label>
               <label class="field-label">Nome de usuário<input name="username" minlength="3" maxlength="30" pattern="[A-Za-z0-9._\-]{3,30}" required></label>
               <label class="field-label field-span">Foto do perfil <span class="optional">(opcional)</span><input name="avatar_file" type="file" accept="image/jpeg,image/png,image/webp"><span class="avatar-editor-preview"><img id="delivery-user-avatar-preview" alt="Prévia da foto do perfil" hidden><button class="button-quiet" id="clear-delivery-user-avatar" type="button" hidden>Remover foto</button></span><small class="avatar-field-hint">Imagem quadrada recortada automaticamente; até 5 MB.</small></label>
               <input type="hidden" name="avatar_data" value="">
               <label class="admin-check field-span"><input name="active" type="checkbox"><span>Conta ativa</span></label>
             </div>
             <div class="product-editor-actions"><button class="button-quiet" id="cancel-delivery-user" type="button">Cancelar</button><button class="button-red" type="submit">Salvar entregador</button></div>
           </form>
           <div id="delivery-user-list" class="admin-product-list"></div>
         </section>
         <section class="security-audit" data-owner-only><div class="admin-section-heading"><div><p class="section-label">REGISTRO DE EVENTOS</p><h2>Auditoria</h2></div></div><div id="admin-audit-list" class="audit-list"></div></section>
      </section>
      <p class="admin-demo-note">Acesso restrito à equipe autorizada. Entre pelo <a href="panel/company/">acesso da equipe</a> ou consulte <a href="delivery/">a área de entregas</a>.</p>
    </div></div>
    <?php include __DIR__ . '/partials/site-footer.php'; ?>
  </section>

  <dialog class="privacy-dialog" id="privacy-dialog" aria-labelledby="privacy-title">
    <div class="privacy-dialog-header"><div><p class="section-label">LGPD</p><h2 id="privacy-title">Uso dos meus dados</h2></div><button type="button" class="privacy-close" id="privacy-policy-close" aria-label="Fechar"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></div>
    <div class="privacy-dialog-body">
      <p>Usamos nome, telefone e endereço para registrar, preparar, entregar e acompanhar o pedido. Ao criar uma conta opcional, guardamos também seu e-mail e uma senha protegida por hash, e associamos à conta os pedidos feitos depois do cadastro. Dados de cartão não são armazenados por este site.</p>
      <p>O histórico pode ser mantido conforme prazo fiscal, financeiro e operacional definido pela loja. Você pode solicitar consulta, correção ou exclusão pelos canais oficiais da loja.</p>
      <p>Convites de equipe e entregadores são vinculados ao e-mail autorizado, podem ser usados uma vez e expiram após 24 horas. Senhas são protegidas por hash; o responsável pode desativar contas e encerrar suas sessões.</p>
      <p>Não vendemos dados pessoais nem usamos seu contato para publicidade sem uma autorização específica.</p>
    </div>
  </dialog>
  <dialog class="cancel-dialog" id="cancel-order-dialog" aria-labelledby="cancel-order-title">
    <form id="cancel-order-form">
      <input type="hidden" name="code">
      <div class="privacy-dialog-header"><div><p class="section-label">CONFIRMAR CANCELAMENTO</p><h2 id="cancel-order-title">Por que quer cancelar?</h2></div><button type="button" class="privacy-close" id="cancel-dialog-close" aria-label="Fechar"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></div>
      <div class="cancel-dialog-body">
        <label class="cancel-reason"><input type="radio" name="reason" value="mudanca_plano" required><span><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i><b>Mudei de plano</b></span></label>
        <label class="cancel-reason"><input type="radio" name="reason" value="pedido_errado"><span><i class="fa-solid fa-burger" aria-hidden="true"></i><b>Pedido ou item errado</b></span></label>
        <label class="cancel-reason"><input type="radio" name="reason" value="demora"><span><i class="fa-solid fa-clock" aria-hidden="true"></i><b>Tempo de preparo</b></span></label>
        <label class="cancel-reason"><input type="radio" name="reason" value="pagamento"><span><i class="fa-solid fa-credit-card" aria-hidden="true"></i><b>Problema no pagamento</b></span></label>
        <label class="cancel-reason"><input type="radio" name="reason" value="outro"><span><i class="fa-solid fa-comment-dots" aria-hidden="true"></i><b>Outro motivo</b></span></label>
        <label class="field-label">Detalhes <span class="optional">(opcional)</span><textarea name="details" rows="2" maxlength="240" placeholder="Conte o que aconteceu"></textarea></label>
      </div>
      <div class="cancel-dialog-actions"><button type="button" class="button-quiet" id="cancel-dialog-back">Voltar</button><button type="submit" class="button-red"><i class="fa-solid fa-ban" aria-hidden="true"></i> Cancelar pedido</button></div>
    </form>
  </dialog>
  <div class="toast-holder" id="toast-holder" aria-live="polite"></div>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
  <script src="assets/js/app.js?v=admin-sidebar-v1" defer></script>
</body>
</html>
