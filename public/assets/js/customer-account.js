(() => {
  'use strict';
  const API='../api.php?action=';
  const $=selector=>document.querySelector(selector);
  let csrfToken='';
  async function request(action,options={}){
    const method=options.method||'GET';
    const headers=options.body?{'Content-Type':'application/json'}:{};
    if(method!=='GET'&&csrfToken)headers['X-CSRF-Token']=csrfToken;
    const response=await fetch(API+action,{method,headers,body:options.body?JSON.stringify(options.body):undefined});
    const data=await response.json().catch(()=>({}));
    if(!response.ok)throw new Error(data.error||'Não foi possível concluir agora. Tente novamente.');
    if(data.csrf_token)csrfToken=data.csrf_token;
    return data;
  }
  function escapeHtml(value){return String(value??'').replace(/[&<>"']/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));}
  function money(cents){return new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'}).format((Number(cents)||0)/100);}
  function showMessage(message,type='error'){
    const box=$('#account-message');
    box.textContent=message;
    box.className='customer-account-message show'+(type==='success'?' success':'');
  }
  function clearMessage(){const box=$('#account-message');box.textContent='';box.className='customer-account-message';}
  function showMode(mode){
    const login=mode==='login';
    $('#customer-login-form').hidden=!login;
    $('#customer-register-form').hidden=login;
    document.querySelectorAll('[data-account-mode]').forEach(button=>{
      const active=button.dataset.accountMode===mode;
      button.classList.toggle('active',active);
      button.setAttribute('aria-selected',String(active));
    });
    clearMessage();
  }
  function renderAccount(user){
    const authenticated=Boolean(user);
    $('#customer-auth-forms').hidden=authenticated;
    $('#customer-dashboard').hidden=!authenticated;
    if(!authenticated)return;
    $('#customer-account-name').textContent=user.name;
    $('#customer-account-email').textContent=user.email;
    const form=$('#customer-profile-form');
    form.elements.name.value=user.name;
    form.elements.phone.value=user.phone;
    loadOrders();
  }
  function formatDate(value){
    const date=new Date(String(value||'').replace(' ','T')+'Z');
    return Number.isNaN(date.getTime())?'':new Intl.DateTimeFormat('pt-BR',{dateStyle:'short',timeStyle:'short'}).format(date);
  }
  async function loadOrders(){
    const list=$('#customer-orders');
    list.innerHTML='<p class="customer-muted">Carregando pedidos…</p>';
    try{
      const data=await request('customer-orders');
      if(!data.orders.length){list.innerHTML='<p class="customer-order-empty">Ainda não há pedidos vinculados a esta conta. Seus próximos pedidos aparecerão aqui.</p>';return;}
      list.innerHTML=data.orders.map(order=>{
        const items=(order.items||[]).map(item=>`${escapeHtml(item.quantity)} × ${escapeHtml(item.product_name)}`).join('<br>');
        const fulfillment=order.fulfillment==='delivery'?'Entrega':'Retirada';
        return `<article class="customer-order-card"><div class="customer-order-card-head"><strong class="customer-order-code">${escapeHtml(order.code)}</strong><span class="customer-order-status">${escapeHtml(order.status)}</span></div><div class="customer-order-meta">${escapeHtml(formatDate(order.created_at))} · ${fulfillment} · Pagamento: ${escapeHtml(order.payment_status)}</div><div class="customer-order-items">${items}</div><div class="customer-order-total">${money(order.total_cents)}</div></article>`;
      }).join('');
    }catch(error){list.innerHTML=`<p class="customer-order-empty">${escapeHtml(error.message)}</p>`;}
  }
  async function loadSupportContact(){
    try{
      const data=await request('products');
      const digits=String(data.settings?.whatsapp_phone||'').replace(/\D/g,'');
      if(digits.length<10)return;
      const link=$('#customer-support-link');
      link.href=`https://wa.me/${digits}`;
      link.hidden=false;
    }catch(error){
      $('#customer-support-copy').textContent='Converse com a equipe da loja para receber orientação. Não existe redefinição automática pelo site.';
    }
  }

  document.querySelectorAll('[data-account-mode]').forEach(button=>button.addEventListener('click',()=>showMode(button.dataset.accountMode)));
  $('#customer-login-form').addEventListener('submit',async event=>{
    event.preventDefault();clearMessage();
    const form=event.currentTarget;
    const submit=form.querySelector('button[type="submit"]');
    submit.disabled=true;
    try{
      const data=new FormData(form);
      const result=await request('customer-login',{method:'POST',body:{email:data.get('email'),password:data.get('password')}});
      form.reset();renderAccount(result.user);showMessage('Você entrou na sua conta.','success');
    }catch(error){showMessage(error.message);}
    finally{submit.disabled=false;}
  });
  $('#customer-register-form').addEventListener('submit',async event=>{
    event.preventDefault();clearMessage();
    const form=event.currentTarget;
    const submit=form.querySelector('button[type="submit"]');
    submit.disabled=true;
    try{
      const data=new FormData(form);
      const email=String(data.get('email')||'');
      const result=await request('customer-register',{method:'POST',body:{name:data.get('name'),email,phone:data.get('phone'),password:data.get('password'),password_confirmation:data.get('password_confirmation'),data_consent:form.elements.data_consent.checked}});
      form.reset();
      $('#customer-login-form').elements.email.value=email;
      showMode('login');
      showMessage(result.message,'success');
    }catch(error){showMessage(error.message);}
    finally{submit.disabled=false;}
  });
  $('#customer-profile-form').addEventListener('submit',async event=>{
    event.preventDefault();clearMessage();
    const form=event.currentTarget;
    const submit=form.querySelector('button[type="submit"]');
    submit.disabled=true;
    try{
      const data=new FormData(form);
      const result=await request('customer-update-profile',{method:'POST',body:{name:data.get('name'),phone:data.get('phone')}});
      renderAccount(result.user);showMessage('Dados atualizados.','success');
    }catch(error){showMessage(error.message);}
    finally{submit.disabled=false;}
  });
  $('#customer-logout').addEventListener('click',async()=>{
    clearMessage();
    try{await request('customer-logout',{method:'POST',body:{}});renderAccount(null);showMode('login');showMessage('Você saiu da sua conta.','success');}
    catch(error){showMessage(error.message);}
  });
  $('#customer-refresh-orders').addEventListener('click',loadOrders);

  async function init(){
    try{
      const result=await request('customer-auth-me');
      renderAccount(result.authenticated?result.user:null);
    }catch(error){showMessage(error.message);}
    await loadSupportContact();
  }
  init();
})();
