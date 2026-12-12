(() => {
  'use strict';
  const basePath = document.body.dataset.basePath || '';
  const loginForm = document.querySelector('#delivery-login-form');
  const loginStatus = document.querySelector('#delivery-status');
  const loginError = document.querySelector('#delivery-login-error');
  const loginSubmit = document.querySelector('#delivery-login-submit');
  const recoveryForm = document.querySelector('#delivery-recovery-form');
  const recoveryError = document.querySelector('#delivery-recovery-error');
  const recoverySubmit = document.querySelector('#delivery-recovery-submit');
  const resetForm = document.querySelector('#delivery-reset-form');
  const resetError = document.querySelector('#delivery-reset-error');
  const resetSubmit = document.querySelector('#delivery-reset-submit');
  const inviteForm = document.querySelector('#delivery-invite-form');
  const inviteError = document.querySelector('#delivery-invite-error');
  const inviteSubmit = document.querySelector('#delivery-invite-submit');
  const dashboard = document.querySelector('#delivery-dashboard');
  const ordersWrap = document.querySelector('#delivery-orders');
  let csrfToken = '';
  let inviteToken = '';
  let resetToken = '';

  async function request(action, options = {}) {
    const url = new URL(`${basePath}/api.php`, window.location.origin);
    url.searchParams.set('action', action);
    Object.entries(options.query || {}).forEach(([key, value]) => url.searchParams.set(key, value));
    const response = await fetch(url, {
      method: options.method || 'GET',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: {
        ...(options.body ? {'Content-Type':'application/json'} : {}),
        ...(csrfToken ? {'X-CSRF-Token':csrfToken} : {})
      },
      body: options.body ? JSON.stringify(options.body) : undefined
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.error || 'Não foi possível concluir o acesso. Tente novamente.');
    return data;
  }

  function showMessage(message) {
    loginStatus.textContent = message;
  }

  function showMode(mode) {
    loginForm.hidden = mode !== 'login';
    recoveryForm.hidden = mode !== 'recovery';
    resetForm.hidden = mode !== 'reset';
    inviteForm.hidden = mode !== 'invite';
    document.querySelector('#delivery-forgot-open').hidden = mode !== 'login';
    dashboard.hidden = mode !== 'dashboard';
  }

  function renderDashboardUser(user) {
    const profile = document.querySelector('#delivery-dashboard-user');
    profile.hidden = !user;
    if (!user) return;
    document.querySelector('#delivery-user-name').textContent = user.name || 'Entregador';
    const avatar = document.querySelector('#delivery-user-avatar');
    const fallback = document.querySelector('#delivery-avatar-fallback');
    avatar.hidden = !user.avatar_data;
    fallback.hidden = Boolean(user.avatar_data);
    fallback.textContent = String(user.name || 'E').trim().split(/\s+/).slice(0, 2).map(part => part.charAt(0)).join('').toLocaleUpperCase('pt-BR') || 'E';
    if (user.avatar_data) avatar.src = user.avatar_data;
    else avatar.removeAttribute('src');
  }

  function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, character => ({
      '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'
    }[character]));
  }

  async function loadOrders() {
    ordersWrap.innerHTML = '<p class="company-recovery">Atualizando as entregas…</p>';
    try {
      const data = await request('delivery-orders');
      if (!data.orders.length) {
        ordersWrap.innerHTML = '<div class="delivery-empty">Nenhum pedido foi atribuído a você no momento.</div>';
        return;
      }
      ordersWrap.innerHTML = data.orders.map(order => {
        const action = order.status === 'Preparando'
          ? `<button class="delivery-order-action" type="button" data-delivery-status="Saiu para entrega" data-code="${escapeHtml(order.code)}">Iniciar entrega</button>`
          : order.status === 'Saiu para entrega'
            ? `<button class="delivery-order-action" type="button" data-delivery-status="Entregue" data-code="${escapeHtml(order.code)}">Marcar como entregue</button>`
            : '';
        const items = (order.items || []).map(item => `${Number(item.quantity)}× ${escapeHtml(item.product_name)}`).join(' · ');
        return `<article class="delivery-order">
          <div class="delivery-order-top"><strong class="delivery-order-code">Pedido ${escapeHtml(order.code)}</strong><span class="delivery-order-status">${escapeHtml(order.status)}</span></div>
          <p><b>${escapeHtml(order.customer_name)}</b> · <a href="tel:${escapeHtml(order.phone)}">${escapeHtml(order.phone)}</a><br>${escapeHtml(order.address)}</p>
          ${order.notes?`<p><b>Observação:</b> ${escapeHtml(order.notes)}</p>`:''}
          <p class="delivery-order-items">${items}</p>${action}
        </article>`;
      }).join('');
    } catch (error) {
      ordersWrap.innerHTML = `<p class="company-login-error">${escapeHtml(error.message)}</p>`;
    }
  }

  async function showDashboard(user) {
    renderDashboardUser(user);
    showMode('dashboard');
    await loadOrders();
  }

  async function initialize() {
    try {
      const params = new URLSearchParams(window.location.search);
      inviteToken = params.get('invite') || '';
      resetToken = params.get('reset') || '';
      if (inviteToken || resetToken) {
        params.delete('invite');
        params.delete('reset');
        const query = params.toString();
        window.history.replaceState({}, '', `${window.location.pathname}${query ? `?${query}` : ''}${window.location.hash}`);
      }
      const state = await request('delivery-auth-me');
      csrfToken = state.csrf_token || '';
      if (state.authenticated) {
        await showDashboard(state.user);
        return;
      }
      if (inviteToken) {
        const info = await request('account-invite-info', {query:{token:inviteToken}});
        if (info.account_type !== 'delivery') throw new Error('Este convite não é para uma conta de entregador.');
        document.querySelector('#delivery-invite-email').textContent = `Convite autorizado para ${info.email}`;
        showMode('invite');
        showMessage('Complete o cadastro do convite para acessar suas entregas.');
      } else if (resetToken) {
        showMode('reset');
        showMessage('Escolha uma nova senha para sua conta de entregador.');
      } else {
        showMode('login');
        showMessage('Entre com seu e-mail ou nome de usuário.');
      }
    } catch (error) {
      showMode('login');
      showMessage(error.message || 'Não foi possível conectar ao servidor.');
    }
  }

  document.querySelectorAll('[data-password-toggle]').forEach(button => {
    button.addEventListener('click', () => {
      const input = document.getElementById(button.dataset.passwordToggle);
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      button.textContent = show ? 'Ocultar' : 'Mostrar';
      button.setAttribute('aria-label', show ? 'Ocultar senha' : 'Mostrar senha');
      button.setAttribute('aria-pressed', String(show));
    });
  });

  loginForm.addEventListener('submit', async event => {
    event.preventDefault();
    loginError.textContent = '';
    loginSubmit.disabled = true;
    loginSubmit.textContent = 'Entrando…';
    try {
      const result = await request('delivery-login', {method:'POST',body:{
        identifier:loginForm.elements.identifier.value,
        password:loginForm.elements.password.value
      }});
      csrfToken = result.csrf_token || csrfToken;
      await showDashboard(result.user);
    } catch (error) {
      loginError.textContent = error.message;
    } finally {
      loginSubmit.disabled = false;
      loginSubmit.innerHTML = 'Entrar <span aria-hidden="true">→</span>';
    }
  });

  document.querySelector('#delivery-forgot-open').addEventListener('click', () => {
    showMode('recovery');
    showMessage('Informe o e-mail vinculado à sua conta de entregador.');
  });
  document.querySelector('#delivery-recovery-cancel').addEventListener('click', () => {
    recoveryForm.reset();
    recoveryError.textContent = '';
    showMode('login');
  });
  recoveryForm.addEventListener('submit', async event => {
    event.preventDefault();
    recoveryError.textContent = '';
    recoverySubmit.disabled = true;
    recoverySubmit.textContent = 'Enviando…';
    try {
      const result = await request('password-reset-request', {method:'POST',body:{
        account_type:'delivery',email:recoveryForm.elements.email.value
      }});
      showMessage(result.message || 'Se houver uma conta com esse e-mail, enviaremos um link.');
      recoveryForm.reset();
    } catch (error) {
      recoveryError.textContent = error.message;
    } finally {
      recoverySubmit.disabled = false;
      recoverySubmit.innerHTML = 'Enviar link de recuperação <span aria-hidden="true">→</span>';
    }
  });

  document.querySelector('#delivery-reset-cancel').addEventListener('click', () => {
    resetForm.reset();
    resetError.textContent = '';
    resetToken = '';
    showMode('login');
  });
  resetForm.addEventListener('submit', async event => {
    event.preventDefault();
    resetError.textContent = '';
    resetSubmit.disabled = true;
    resetSubmit.textContent = 'Salvando…';
    try {
      const result = await request('password-reset-complete', {method:'POST',body:{
        account_type:'delivery',
        token:resetToken,
        password:resetForm.elements.password.value,
        password_confirmation:resetForm.elements.password_confirmation.value
      }});
      resetForm.reset();
      resetToken = '';
      showMode('login');
      showMessage(result.message || 'Senha redefinida. Entre com sua nova senha.');
    } catch (error) {
      resetError.textContent = error.message;
    } finally {
      resetSubmit.disabled = false;
      resetSubmit.innerHTML = 'Redefinir senha <span aria-hidden="true">→</span>';
    }
  });

  inviteForm.addEventListener('submit', async event => {
    event.preventDefault();
    inviteError.textContent = '';
    inviteSubmit.disabled = true;
    inviteSubmit.textContent = 'Criando conta…';
    try {
      const result = await request('redeem-account-invite', {method:'POST',body:{
        account_type:'delivery',
        token:inviteToken,
        name:inviteForm.elements.name.value,
        username:inviteForm.elements.username.value,
        password:inviteForm.elements.password.value,
        password_confirmation:inviteForm.elements.password_confirmation.value
      }});
      if (result.account_type !== 'delivery') throw new Error('O convite não corresponde a esta página.');
      csrfToken = result.csrf_token || csrfToken;
      const state = await request('delivery-auth-me');
      csrfToken = state.csrf_token || csrfToken;
      await showDashboard(state.user);
    } catch (error) {
      inviteError.textContent = error.message;
    } finally {
      inviteSubmit.disabled = false;
      inviteSubmit.innerHTML = 'Criar conta <span aria-hidden="true">→</span>';
    }
  });

  ordersWrap.addEventListener('click', async event => {
    const button = event.target.closest('[data-delivery-status]');
    if (!button) return;
    button.disabled = true;
    try {
      await request('delivery-update-order-status', {method:'POST',body:{
        code:button.dataset.code,status:button.dataset.deliveryStatus
      }});
      await loadOrders();
    } catch (error) {
      button.disabled = false;
      showMessage(error.message);
    }
  });
  document.querySelector('#delivery-refresh').addEventListener('click', loadOrders);
  document.querySelector('#delivery-logout').addEventListener('click', async () => {
    try {
      const result = await request('delivery-logout', {method:'POST',body:{}});
      csrfToken = result.csrf_token || csrfToken;
      showMode('login');
      showMessage('Você saiu da área de entregas.');
    } catch (error) {
      showMessage(error.message);
    }
  });

  initialize();
})();
