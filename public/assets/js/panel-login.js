(() => {
  'use strict';
  const app = document.body;
  const basePath = app.dataset.basePath || '';
  const loginForm = document.querySelector('#company-login-form');
  const loginStatus = document.querySelector('#panel-login-status');
  const loginError = document.querySelector('#company-login-error');
  const loginSubmit = document.querySelector('#company-login-submit');
  const firstAdminForm = document.querySelector('#company-first-admin-form');
  const firstAdminError = document.querySelector('#company-first-admin-error');
  const firstAdminSubmit = document.querySelector('#company-first-admin-submit');
  const inviteForm = document.querySelector('#company-invite-form');
  const inviteCancel = document.querySelector('#company-invite-cancel');
  const inviteNote = document.querySelector('#company-invite-note');
  const inviteError = document.querySelector('#company-invite-error');
  const inviteSubmit = document.querySelector('#company-invite-submit');
  const accessRequestForm = document.querySelector('#company-access-request-form');
  const accessRequestOpen = document.querySelector('#company-request-access-open');
  const accessRequestCancel = document.querySelector('#company-request-access-cancel');
  const accessRequestNote = document.querySelector('#company-request-note');
  const accessRequestError = document.querySelector('#company-request-error');
  const accessRequestSubmit = document.querySelector('#company-request-submit');
  const recoveryForm = document.querySelector('#company-recovery-form');
  const recoveryError = document.querySelector('#company-recovery-error');
  const recoverySubmit = document.querySelector('#company-recovery-submit');
  const resetForm = document.querySelector('#company-reset-form');
  const resetError = document.querySelector('#company-reset-error');
  const resetSubmit = document.querySelector('#company-reset-submit');
  const forgotOpen = document.querySelector('#company-forgot-open');
  const recoveryNote = document.querySelector('#company-recovery');
  const mfaField = document.querySelector('#company-mfa-field');
  let csrfToken = '';
  let pendingMfa = false;
  let inviteToken = '';
  let resetToken = '';
  let inviteInfo = null;
  let recoveryAvailable = false;
  let accessRequestAvailable = false;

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

  function showMessage(element, message) {
    element.textContent = message;
  }

  function showMode(mode) {
    loginForm.hidden = mode !== 'login';
    firstAdminForm.hidden = mode !== 'first-admin';
    inviteForm.hidden = mode !== 'invite';
    accessRequestForm.hidden = mode !== 'access-request';
    recoveryForm.hidden = mode !== 'recovery';
    resetForm.hidden = mode !== 'reset';
    inviteCancel.hidden = mode !== 'invite';
    inviteNote.hidden = mode !== 'invite';
    accessRequestOpen.hidden = mode !== 'login' || !accessRequestAvailable;
    accessRequestCancel.hidden = mode !== 'access-request';
    accessRequestNote.hidden = mode !== 'access-request';
    recoveryNote.hidden = mode !== 'login' || !recoveryAvailable;
    forgotOpen.hidden = recoveryNote.hidden;
  }

  function goToPanel() {
    window.location.assign(`${basePath}/?admin`);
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

      const state = await request('auth-me');
      csrfToken = state.csrf_token || '';
      if (state.authenticated) {
        goToPanel();
        return;
      }
      if (state.setup_available) {
        showMessage(loginStatus, 'Crie o administrador principal. O código de configuração está guardado nas variáveis do Vercel.');
      } else if (state.setup_required && state.setup_locked) {
        showMessage(loginStatus, 'A configuração inicial já foi concluída, mas não há administrador principal ativo. Fale com o suporte da loja.');
      } else if (!state.configured || state.setup_required) {
        showMessage(loginStatus, 'Primeiro acesso: configure ALANCHES_ADMIN_SETUP_TOKEN nas variáveis do Vercel para liberar o cadastro protegido nesta página.');
      } else {
        recoveryAvailable = true;
        accessRequestAvailable = true;
        showMessage(loginStatus, 'Entre com seu e-mail ou nome de usuário. Se ainda não tem conta, crie seu acesso da equipe.');
      }

      if (inviteToken) {
        inviteInfo = await request('account-invite-info', {query:{token:inviteToken}});
        if (inviteInfo.account_type !== 'admin') throw new Error('Este convite não é para uma conta da equipe.');
        document.querySelector('#company-invite-email').textContent = `Convite autorizado para ${inviteInfo.email}`;
        showMode('invite');
        showMessage(loginStatus, 'Complete o cadastro do convite. O administrador principal liberará os módulos necessários para o seu trabalho.');
        document.querySelector('#request-name').focus();
      } else if (resetToken) {
        showMode('reset');
        showMessage(loginStatus, 'Escolha uma nova senha para sua conta da equipe.');
        document.querySelector('#company-reset-password').focus();
      } else if (state.setup_available) {
        showMode('first-admin');
        document.querySelector('#first-admin-name').focus();
      } else {
        showMode('login');
      }
    } catch (error) {
      showMode('login');
      showMessage(loginStatus, error.message || 'Não foi possível conectar ao servidor. Verifique a hospedagem e o banco de dados.');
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
    loginSubmit.innerHTML = pendingMfa ? 'Verificando…' : 'Entrando…';
    try {
      if (pendingMfa) {
        await request('mfa-login', {method:'POST', body:{code:loginForm.elements.mfa_code.value}});
      } else {
        const result = await request('login', {
          method:'POST',
          body:{identifier:loginForm.elements.identifier.value, password:loginForm.elements.password.value}
        });
        if (result.mfa_required) {
          pendingMfa = true;
          mfaField.hidden = false;
          loginForm.elements.identifier.readOnly = true;
          loginForm.elements.password.disabled = true;
          loginForm.elements.mfa_code.required = true;
          loginForm.elements.mfa_code.focus();
          loginSubmit.disabled = false;
          loginSubmit.innerHTML = 'Confirmar código <span aria-hidden="true">→</span>';
          return;
        }
      }
      goToPanel();
    } catch (error) {
      showMessage(loginError, error.message);
    } finally {
      loginSubmit.disabled = false;
      loginSubmit.innerHTML = pendingMfa ? 'Confirmar código <span aria-hidden="true">→</span>' : 'Entrar <span aria-hidden="true">→</span>';
    }
  });
  firstAdminForm.addEventListener('submit', async event => {
    event.preventDefault();
    firstAdminError.textContent = '';
    firstAdminSubmit.disabled = true;
    firstAdminSubmit.textContent = 'Criando administrador…';
    try {
      const result = await request('setup-first-admin', {
        method:'POST',
        body:{
          name:firstAdminForm.elements.name.value,
          email:firstAdminForm.elements.email.value,
          username:firstAdminForm.elements.username.value,
          setup_token:firstAdminForm.elements.setup_token.value,
          password:firstAdminForm.elements.password.value,
          password_confirmation:firstAdminForm.elements.password_confirmation.value
        }
      });
      firstAdminForm.reset();
      recoveryAvailable = true;
      accessRequestAvailable = true;
      showMode('login');
      showMessage(loginStatus, result.message || 'Administrador principal criado. Entre na sua conta e ative o MFA.');
      loginForm.elements.identifier.focus();
    } catch (error) {
      showMessage(firstAdminError, error.message);
    } finally {
      firstAdminSubmit.disabled = false;
      firstAdminSubmit.innerHTML = 'Criar administrador principal <span aria-hidden="true">→</span>';
    }
  });

  forgotOpen.addEventListener('click', () => {
    showMode('recovery');
    showMessage(loginStatus, 'Informe o e-mail vinculado à sua conta.');
    document.querySelector('#company-recovery-email').focus();
  });
  accessRequestOpen.addEventListener('click', () => {
    showMode('access-request');
    showMessage(loginStatus, 'Crie sua conta. O administrador principal liberará apenas os módulos necessários para o seu trabalho.');
    accessRequestForm.elements.email.focus();
  });
  accessRequestCancel.addEventListener('click', () => {
    accessRequestForm.reset();
    accessRequestError.textContent = '';
    showMode('login');
    showMessage(loginStatus, 'Entre com seu e-mail ou nome de usuário.');
  });
  accessRequestForm.addEventListener('submit', async event => {
    event.preventDefault();
    accessRequestError.textContent = '';
    accessRequestSubmit.disabled = true;
    accessRequestSubmit.textContent = 'Enviando…';
    try {
      const result = await request('register-admin-account', {
        method:'POST',
        body:{
          email:accessRequestForm.elements.email.value,
          name:accessRequestForm.elements.name.value,
          username:accessRequestForm.elements.username.value,
          password:accessRequestForm.elements.password.value,
          password_confirmation:accessRequestForm.elements.password_confirmation.value
        }
      });
      accessRequestForm.reset();
      showMode('login');
      showMessage(loginStatus, result.message || 'Conta criada sem permissões de módulo. Peça ao administrador principal para liberar seu acesso.');
    } catch (error) {
      showMessage(accessRequestError, error.message);
    } finally {
      accessRequestSubmit.disabled = false;
      accessRequestSubmit.innerHTML = 'Criar conta <span aria-hidden="true">→</span>';
    }
  });
  document.querySelector('#company-recovery-cancel').addEventListener('click', () => {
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
      const result = await request('password-reset-request', {
        method:'POST',
        body:{account_type:'admin',email:recoveryForm.elements.email.value}
      });
      showMessage(loginStatus, result.message || 'Se houver uma conta com esse e-mail, enviaremos um link.');
      recoveryForm.reset();
    } catch (error) {
      showMessage(recoveryError, error.message);
    } finally {
      recoverySubmit.disabled = false;
      recoverySubmit.innerHTML = 'Enviar link de recuperação <span aria-hidden="true">→</span>';
    }
  });

  document.querySelector('#company-reset-cancel').addEventListener('click', () => {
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
      const result = await request('password-reset-complete', {
        method:'POST',
        body:{
          account_type:'admin',
          token:resetToken,
          password:resetForm.elements.password.value,
          password_confirmation:resetForm.elements.password_confirmation.value
        }
      });
      resetForm.reset();
      resetToken = '';
      showMode('login');
      showMessage(loginStatus, result.message || 'Senha redefinida. Entre com sua nova senha.');
    } catch (error) {
      showMessage(resetError, error.message);
    } finally {
      resetSubmit.disabled = false;
      resetSubmit.innerHTML = 'Redefinir senha <span aria-hidden="true">→</span>';
    }
  });

  inviteCancel.addEventListener('click', () => {
    inviteForm.reset();
    inviteError.textContent = '';
    inviteToken = '';
    inviteInfo = null;
    showMode('login');
    showMessage(loginStatus, 'Entre com seu e-mail ou nome de usuário.');
  });
  inviteForm.addEventListener('submit', async event => {
    event.preventDefault();
    inviteError.textContent = '';
    inviteSubmit.disabled = true;
    inviteSubmit.textContent = 'Criando conta…';
    try {
      const result = await request('redeem-account-invite', {
        method:'POST',
        body:{
          account_type:'admin',
          token:inviteToken,
          name:inviteForm.elements.name.value,
          username:inviteForm.elements.username.value,
          password:inviteForm.elements.password.value,
          password_confirmation:inviteForm.elements.password_confirmation.value
        }
      });
      if (result.account_type !== 'admin') throw new Error('O convite não corresponde a esta página.');
      goToPanel();
    } catch (error) {
      showMessage(inviteError, error.message);
    } finally {
      inviteSubmit.disabled = false;
      inviteSubmit.innerHTML = 'Criar conta <span aria-hidden="true">→</span>';
    }
  });

  initialize();
})();
