(() => {
  'use strict';
  const API = 'api.php?action=';
  const CATALOG_CACHE_KEY='alanches-public-catalog-v1';
  const PUBLIC_STORE_SETTING_KEYS=['store_name','tagline','logo_url','phone','whatsapp_phone','opening_hours','opening_schedule','orders_enabled','is_open','delivery_enabled','pickup_enabled','delivery_fee_cents','minimum_order_cents','pix_enabled','pix_key','pix_receiver_name','pix_merchant_city','card_enabled','cash_enabled','pay_on_delivery_enabled'];
  const SCHEDULE_DAYS=['mon','tue','wed','thu','fri','sat','sun'];
  const DEFAULT_OPENING_SCHEDULE={
    mon:{enabled:false,open:'18:30',close:'23:30'},
    tue:{enabled:true,open:'18:30',close:'23:30'},
    wed:{enabled:true,open:'18:30',close:'23:30'},
    thu:{enabled:true,open:'18:30',close:'23:30'},
    fri:{enabled:true,open:'18:30',close:'23:30'},
    sat:{enabled:true,open:'18:30',close:'23:30'},
    sun:{enabled:true,open:'18:30',close:'23:30'}
  };
  const API_STARTUP_TIMEOUT_MS=45000;
  const isAdminMode=new URLSearchParams(location.search).has('admin');
  let qrCodeLibraryPromise=null;
  function loadQrCodeLibrary(){
    if(window.QRCode)return Promise.resolve(window.QRCode);
    if(qrCodeLibraryPromise)return qrCodeLibraryPromise;
    qrCodeLibraryPromise=new Promise((resolve,reject)=>{
      const script=document.createElement('script');
      script.src='https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js';
      script.async=true;
      script.onload=()=>window.QRCode?resolve(window.QRCode):reject(new Error('A biblioteca de QR Code não carregou.'));
      script.onerror=()=>reject(new Error('Não foi possível carregar a biblioteca de QR Code.'));
      document.head.append(script);
    }).catch(error=>{
      qrCodeLibraryPromise=null;
      throw error;
    });
    return qrCodeLibraryPromise;
  }
  const money = cents => new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'}).format((Number(cents)||0)/100);
  const $ = (selector, scope=document) => scope.querySelector(selector);
  const $$ = (selector, scope=document) => [...scope.querySelectorAll(selector)];
  const centsFromInput = value => Math.max(0, Math.round((Number(value) || 0) * 100));
  function storeIsOpenNow(){
    const ordersEnabled=store.orders_enabled===undefined?Boolean(store.is_open):Boolean(store.orders_enabled);
    if(!ordersEnabled)return false;
    const schedule=store.opening_schedule&&typeof store.opening_schedule==='object'
      ?store.opening_schedule
      :DEFAULT_OPENING_SCHEDULE;
    const parts=new Intl.DateTimeFormat('en-US',{
      timeZone:'America/Sao_Paulo',
      weekday:'short',
      hour:'2-digit',
      minute:'2-digit',
      hourCycle:'h23'
    }).formatToParts(new Date());
    const values=Object.fromEntries(parts.map(part=>[part.type,part.value]));
    const dayKey={Mon:'mon',Tue:'tue',Wed:'wed',Thu:'thu',Fri:'fri',Sat:'sat',Sun:'sun'}[values.weekday];
    const day=schedule[dayKey];
    if(!day||!day.enabled)return false;
    const openTime=String(day.open||'');
    const closeTime=String(day.close||'');
    if(!/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/.test(openTime)
      ||!/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/.test(closeTime))return false;
    const current=Number(values.hour)*60+Number(values.minute);
    const open=Number(openTime.slice(0,2))*60+Number(openTime.slice(3,5));
    const close=Number(closeTime.slice(0,2))*60+Number(closeTime.slice(3,5));
    return Number.isFinite(open)&&Number.isFinite(close)&&current>=open&&current<close;
  }
  function updateOpeningScheduleRows(form){
    SCHEDULE_DAYS.forEach(day=>{
      const row=form.querySelector(`[data-opening-day="${day}"]`);
      const enabled=row.querySelector(`input[name="schedule_${day}_enabled"]`).checked;
      row.querySelectorAll('input[type="time"]').forEach(input=>{input.disabled=!enabled;});
    });
  }
  function fillOpeningSchedule(form,schedule){
    SCHEDULE_DAYS.forEach(day=>{
      const entry=schedule?.[day]||DEFAULT_OPENING_SCHEDULE[day];
      form.elements[`schedule_${day}_enabled`].checked=Boolean(entry.enabled);
      form.elements[`schedule_${day}_open`].value=entry.open||DEFAULT_OPENING_SCHEDULE[day].open;
      form.elements[`schedule_${day}_close`].value=entry.close||DEFAULT_OPENING_SCHEDULE[day].close;
    });
    updateOpeningScheduleRows(form);
  }
  function readOpeningSchedule(form){
    return Object.fromEntries(SCHEDULE_DAYS.map(day=>[day,{
      enabled:form.elements[`schedule_${day}_enabled`].checked,
      open:form.elements[`schedule_${day}_open`].value,
      close:form.elements[`schedule_${day}_close`].value
    }]));
  }
  let products = [];
  let catalogProducts = [];
  let adminProducts = [];
  let store = {};
  let categoryFilter='todos';
  let cart = [];
  try {
    const storedCart=JSON.parse(localStorage.getItem('alanches-cart') || '[]');
    cart=Array.isArray(storedCart)?storedCart.filter(item=>Number.isInteger(Number(item.id))&&Number(item.quantity)>0&&Number(item.quantity)<=20):[];
  } catch {
    localStorage.removeItem('alanches-cart');
  }
  let adminFilter = 'ativos';
  let adminSection = 'orders';
  let ordersLoading = false;
  let printerQueueError = '';
  let printerSettings={paperWidthMm:80,autoPrint:true};
  let catalogLoaded=false;
  let authState = {authenticated:false,configured:false,user:null};
  let customerAuthState = {authenticated:false,user:null};
  let pendingAdminMfa=false;
  let adminAuthCheckPending=false;
  const modalElement = $('#checkout-modal');
  const checkoutModal = window.bootstrap?.Modal ? new window.bootstrap.Modal(modalElement) : null;

  async function request(action, options={}) {
    const formData=options.body instanceof FormData;
    const headers=options.body&&!formData ? {'Content-Type':'application/json'} : {};
    Object.assign(headers,options.headers||{});
    if(authState.csrf_token && options.method && options.method !== 'GET') headers['X-CSRF-Token']=authState.csrf_token;
    const controller=options.timeoutMs?new AbortController():null;
    const timeout=controller?setTimeout(()=>controller.abort(),options.timeoutMs):null;
    let response;
    let data;
    try {
      response=await fetch(API + action + (options.query || ''), {
        method: options.method || 'GET',
        headers,
        body: formData?options.body:(options.body?JSON.stringify(options.body):undefined),
        ...(controller?{signal:controller.signal}:{})
      });
      data=await response.json().catch(error=>{
        if(controller&&controller.signal.aborted)throw error;
        return {};
      });
    } catch(error) {
      if(controller&&controller.signal.aborted)throw new Error('O servidor demorou para responder. Tente atualizar novamente.');
      throw error;
    } finally {
      if(timeout!==null)clearTimeout(timeout);
    }
    if (!response.ok) throw new Error(data.error || 'Ops, não deu certo. Tenta de novo.');
    return data;
  }
  function escapeHtml(value){return String(value ?? '').replace(/[&<>"']/g,ch=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));}
  function toast(message){const item=document.createElement('div');item.className='toast-message';item.textContent=message;$('#toast-holder').append(item);setTimeout(()=>item.remove(),2800);}
  async function avatarDataFromFile(file){
    if(!['image/jpeg','image/png','image/webp'].includes(file.type))throw new Error('Escolha uma foto JPG, PNG ou WebP.');
    if(file.size>5*1024*1024)throw new Error('A foto deve ter até 5 MB.');
    const bitmap=await createImageBitmap(file);
    try{
      const size=256,scale=Math.max(size/bitmap.width,size/bitmap.height);
      const width=bitmap.width*scale,height=bitmap.height*scale;
      const canvas=document.createElement('canvas');
      canvas.width=size;canvas.height=size;
      const context=canvas.getContext('2d');
      if(!context)throw new Error('Não foi possível preparar a foto neste navegador.');
      context.fillStyle='#fff';context.fillRect(0,0,size,size);
      context.drawImage(bitmap,(size-width)/2,(size-height)/2,width,height);
      let avatar=canvas.toDataURL('image/jpeg',.82);
      if(avatar.length>88000)avatar=canvas.toDataURL('image/jpeg',.58);
      if(avatar.length>88000)throw new Error('A foto não pôde ser reduzida o suficiente. Escolha outra imagem.');
      return avatar;
    }finally{bitmap.close();}
  }
  function setAvatarEditor(form,value=''){
    const preview=form.querySelector('img[id$="-preview"]');
    const clearButton=form.querySelector('button[id^="clear-"]');
    form.elements.avatar_data.value=value||'';
    form.elements.avatar_file.value='';
    if(value)preview.src=value;else preview.removeAttribute('src');
    preview.hidden=!value;
    clearButton.hidden=!value;
  }
  function bindAvatarEditor(form){
    form.elements.avatar_file.addEventListener('change',async()=>{
      const file=form.elements.avatar_file.files[0];
      if(!file)return;
      try{setAvatarEditor(form,await avatarDataFromFile(file));}
      catch(error){form.elements.avatar_file.value='';toast(error.message);}
    });
    form.querySelector('button[id^="clear-"]').addEventListener('click',()=>setAvatarEditor(form));
  }
  function userInitials(name){
    return String(name||'').trim().split(/\s+/).slice(0,2).map(part=>part.charAt(0)).join('').toLocaleUpperCase('pt-BR')||'?';
  }
  function resetPixPaymentPanel(){
    $('#pix-payment-panel').hidden=true;
    $('#checkout-form').hidden=false;
    $('#checkout-kicker').textContent='SÓ MAIS UM PASSO';
    $('#checkout-title').textContent='Pra quem vai essa delícia?';
    $('#pix-payment-qrcode').innerHTML='';
    $('#pix-copy-paste').value='';
    $('#pix-copy-paste-button').disabled=true;
    $('#pix-payment-order-code').textContent='';
    $('#pix-payment-total').textContent='';
    $('#pix-payment-recipient').textContent='';
    $('#pix-payment-key').textContent='';
    $('#pix-payment-qr-status').textContent='';
  }
  function showCheckout(){
    resetPixPaymentPanel();
    if(checkoutModal){checkoutModal.show();return;}
    modalElement.classList.add('fallback-visible');modalElement.setAttribute('aria-hidden','false');modalElement.setAttribute('aria-modal','true');document.body.classList.add('modal-open');
    setTimeout(()=>$('input[name="customer_name"]',modalElement)?.focus(),50);
  }
  function hideCheckout(){
    if(checkoutModal){checkoutModal.hide();return;}
    resetPixPaymentPanel();
    modalElement.classList.remove('fallback-visible');modalElement.setAttribute('aria-hidden','true');modalElement.removeAttribute('aria-modal');document.body.classList.remove('modal-open');
  }
  function showError(message){const box=$('#checkout-alert');box.textContent=message;box.classList.add('show');}
  function persistCart(){
    localStorage.setItem('alanches-cart',JSON.stringify(cart));
    renderCart();
    const cartButton=$('#open-cart');
    cartButton.classList.remove('bump');
    void cartButton.offsetWidth;
    cartButton.classList.add('bump');
  }
  function cancelTokens(){
    try{
      const value=JSON.parse(localStorage.getItem('alanches-cancel-tokens')||'{}');
      return value&&typeof value==='object'?value:{};
    }catch{
      localStorage.removeItem('alanches-cancel-tokens');
      return {};
    }
  }
  function rememberCancelToken(code,token){
    if(!code||!token)return;
    const tokens=cancelTokens();tokens[code]=token;
    localStorage.setItem('alanches-cancel-tokens',JSON.stringify(tokens));
  }
  function productById(id){return products.find(product=>Number(product.id)===Number(id));}
  function normalizeText(value){return String(value??'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').trim().toLocaleLowerCase('pt-BR');}
  function imageSource(value){
    const url=String(value||'').trim();
    if(/^\/(assets|manus-storage)\/(?!.*\.\.)[\w./%?&=+#-]+$/i.test(url))return url;
    try{if(new URL(url).protocol==='https:')return url;}catch{}
    return '';
  }
  function uniqueCatalogProducts(items){
    const unique=new Map();
    items.forEach(product=>{
      const isCombo=Boolean(Number(product.is_combo));
      const components=Array.isArray(product.components)
        ?product.components.map(item=>[Number(item.product_id),Number(item.quantity)]).sort((a,b)=>a[0]-b[0])
        :null;
      const stock=product.stock_quantity==null?null:Number(product.stock_quantity);
      const stockManaged=product.stock_managed!==false;
      const canMerge=!stockManaged&&stock===null&&(!isCombo||components!==null);
      const identity=JSON.stringify([
        product.name,product.category,product.description,Number(product.price_cents),String(product.image_url||''),
        Number(product.is_combo)||0,stock,stockManaged,product.in_stock!==false,
        isCombo?components:null
      ]);
      const key=canMerge?identity:`${identity}:id=${Number(product.id)}`;
      const existing=unique.get(key);
      if(existing){existing.sales_count+=Number(product.sales_count)||0;return;}
      unique.set(key,{...product,sales_count:Number(product.sales_count)||0});
    });
    return [...unique.values()];
  }
  function categoryLabel(raw){const key=String(raw||'').toLowerCase();return ({hamburguer:'Hambúrgueres',hamburgueres:'Hambúrgueres',macarrao:'Macarrão',bebidas:'Bebidas'})[key]||raw;}
  function formatStore(){
    const storeName=store.store_name||'AD LANCHES';
    const tagline=store.tagline||'Sabor que conquista';
    const hours=store.opening_hours||'Consulte o horário';
    const phone=store.phone||'';
    store.is_open=storeIsOpenNow();
    const pageTitle=`${storeName} — ${tagline}`;
    document.title=pageTitle;
    $('#og-site-name')?.setAttribute('content',storeName);
    $('#og-title')?.setAttribute('content',pageTitle);
    $('#twitter-title')?.setAttribute('content',pageTitle);
    $('#site-description')?.setAttribute('content',`Cardápio digital da ${storeName}. Escolha seu lanche, peça pelo site e acompanhe a entrega.`);
    $('#store-name-top').textContent=storeName.toLocaleUpperCase('pt-BR');
    $('#store-name-bottom').textContent=storeName.toLocaleUpperCase('pt-BR');
    $('#store-name-legal').textContent=storeName;
    $('#store-tagline-top').textContent=tagline.toLocaleUpperCase('pt-BR');
    $('#store-tagline-bottom').textContent=tagline.toLocaleUpperCase('pt-BR');
    $('#store-public-hours').textContent=hours;
    $('#store-public-hours-bottom').textContent=hours;
    $('#store-hours-legal').textContent=hours;
    $('#store-phone-hero').textContent=phone;
    document.querySelector('.site-header .brand')?.setAttribute('aria-label',`${storeName}, início`);
    document.querySelector('.footer-brand')?.setAttribute('aria-label',`${storeName}, início`);
    const whatsappPhone=String(store.whatsapp_phone||store.phone||'33998045336').replace(/\D/g,'');
    const floatingWhatsapp=$('#floating-whatsapp');
    floatingWhatsapp.hidden=whatsappPhone.length<10;
    floatingWhatsapp.setAttribute('aria-label',`Fale com a ${storeName} pelo WhatsApp`);
    floatingWhatsapp.href=`https://wa.me/${whatsappPhone}?text=${encodeURIComponent(`Olá! Gostaria de falar com a equipe da ${storeName}.`)}`;
    const logo=imageSource(store.logo_url)||'assets/logo-ad-lanches.webp';
    [['store-logo-top','brand-fallback-top'],['store-logo-bottom','brand-fallback-bottom']].forEach(([imageId,fallbackId])=>{
      const image=$(`#${imageId}`),fallback=$(`#${fallbackId}`);
      image.hidden=!logo;
      fallback.hidden=Boolean(logo);
      if(logo)image.src=logo;else image.removeAttribute('src');
    });
    const isOpen=Boolean(store.is_open);
    $('.status-dot')?.classList.toggle('is-closed',!isOpen);
    const banner=$('#store-availability');
    banner.hidden=isOpen;
    banner.textContent=isOpen?'':`LOJA FECHADA · Horário: ${hours}.`;
    document.body.classList.toggle('store-closed',!isOpen);
    $$('.add-button').forEach(button=>{button.disabled=!isOpen||button.dataset.inStock==='0';button.setAttribute('aria-disabled',String(button.disabled));});
    const min=Number(store.minimum_order_cents)||0;
    const fee=Number(store.delivery_fee_cents)||0;
    const details=[];
    if(min>0)details.push(`Pedido mínimo ${money(min)}`);
    if(store.delivery_enabled&&fee>0)details.push(`Entrega ${money(fee)}`);
    $('#cart-footnote').textContent=details.length?details.join(' · '):'Entrega e pagamento na próxima etapa.';
    renderCart();
  }
  function publicStoreSettings(settings){
    const publicSettings={};
    PUBLIC_STORE_SETTING_KEYS.forEach(key=>{publicSettings[key]=settings[key];});
    if(!settings.pix_enabled){
      delete publicSettings.pix_key;
      delete publicSettings.pix_receiver_name;
      delete publicSettings.pix_merchant_city;
    }
    publicSettings.online_payment_available=settings.payment_provider==='mercado_pago'&&Boolean(settings.mercado_pago_access_token_configured);
    return publicSettings;
  }
  function applyStoreSettings(settings){
    store={...settings,online_payment_available:settings.payment_provider==='mercado_pago'&&Boolean(settings.mercado_pago_access_token_configured)};
    formatStore();
    configureCheckout();
  }
  function setCategoryTabs(){
    const holder=$('#category-tabs');
    const categories=[...new Map(catalogProducts.map(product=>[normalizeText(product.category),String(product.category||'').trim()]).filter(([key,label])=>key&&label)).entries()];
    const hasBestSellers=catalogProducts.some(product=>Number(product.sales_count)>0);
    if(categoryFilter!=='todos'&&categoryFilter!=='mais-vendidos'&&!categories.some(([key])=>key===categoryFilter))categoryFilter='todos';
    if(categoryFilter==='mais-vendidos'&&!hasBestSellers)categoryFilter='todos';
    holder.innerHTML=`<button class="category-tab${categoryFilter==='todos'?' active':''}" data-category="todos" type="button">Tudo <small>${catalogProducts.length}</small></button>`+
      (hasBestSellers?`<button class="category-tab${categoryFilter==='mais-vendidos'?' active':''}" data-category="mais-vendidos" type="button">Mais pedidos <small>${catalogProducts.filter(product=>Number(product.sales_count)>0).length}</small></button>`:'')+
      categories.map(([key,label])=>`<button class="category-tab${categoryFilter===key?' active':''}" data-category="${escapeHtml(key)}" type="button">${escapeHtml(categoryLabel(label))}<small>${catalogProducts.filter(product=>normalizeText(product.category)===key).length}</small></button>`).join('');
    applyCatalogFilters();
  }
  function applyCatalogFilters(){
    if(!catalogProducts.length)return;
    const query=normalizeText($('#product-search')?.value);
    let visibleCount=0;
    $$('.product-card').forEach(card=>{
      const product=catalogProducts.find(item=>Number(item.id)===Number(card.dataset.productId));
      const categoryMatches=categoryFilter==='todos'||(categoryFilter==='mais-vendidos'?Number(product?.sales_count)>0:card.dataset.category===categoryFilter);
      const searchText=normalizeText(`${product?.name||''} ${product?.description||''} ${product?.category||''}`);
      const visible=categoryMatches&&(!query||searchText.includes(query));
      card.classList.toggle('hidden',!visible);
      if(visible)visibleCount++;
    });
    let empty=$('#catalog-no-results');
    if(!empty){
      empty=document.createElement('p');
      empty.id='catalog-no-results';
      empty.className='loading-state';
      empty.textContent='Nenhum produto encontrado com esses filtros.';
      $('#product-grid').append(empty);
    }
    empty.hidden=visibleCount>0;
    $$('.category-tab',$('#category-tabs')).forEach(tab=>tab.classList.toggle('active',tab.dataset.category===categoryFilter));
  }
  function renderProducts(){
    const grid=$('#product-grid');
    catalogProducts=uniqueCatalogProducts(products);
    if(!catalogProducts.length){grid.innerHTML='<div class="loading-state">Nenhum produto disponível no momento.</div>';setCategoryTabs();return;}
    grid.innerHTML='';
    catalogProducts.forEach((product,index)=>{
      const isCombo=Boolean(Number(product.is_combo));
      const isPasta=['macarrao','macarrão'].includes(String(product.category).toLowerCase());
      const inStock=product.in_stock!==false;
      const featured=product.name==='X Tonelada';
      const card=document.createElement('article');
      card.className=`product-card reveal${featured?' featured':''}`;
      card.style.setProperty('--reveal-delay',`${Math.min(index,12)*35}ms`);
      card.dataset.category=normalizeText(product.category);
      card.dataset.productId=String(product.id);
      const url=imageSource(product.image_url);
      const visual=url?`<img class="product-photo" src="${escapeHtml(url)}" alt="${escapeHtml(product.name)} — ${escapeHtml(product.description)}" loading="lazy" decoding="async">`:'<span class="photo-unavailable">Foto em atualização</span>';
      const salesCount=Number(product.sales_count)||0;
      card.innerHTML=`<div class="product-visual">${visual}<span class="product-type-overlay"><i class="fa-solid ${isCombo?'fa-box-open':isPasta?'fa-bowl-food':'fa-fire-burner'}" aria-hidden="true"></i> ${isCombo?'COMBO':isPasta?'DA PANELA':'DA CHAPA'}</span>${featured?'<span class="featured-ribbon"><i class="fa-solid fa-crown" aria-hidden="true"></i> Campeão da casa</span>':''}</div><div class="product-content"><span class="product-type">${isCombo?'Combo':isPasta?'Da panela':'Da chapa'}${featured?' · Tamanho grande':''}</span>${salesCount?`<span class="product-sales">${salesCount} ${salesCount===1?'vendido':'vendidos'}</span>`:''}<h3>${escapeHtml(product.name)}</h3><p>${escapeHtml(product.description)}</p><div class="product-bottom"><div><span class="price-caption">${inStock?'Por apenas':'Esgotado'}</span><strong class="product-price">${money(product.price_cents)}</strong></div><button class="add-button" type="button" aria-label="${inStock?`Adicionar ${escapeHtml(product.name)} ao pedido`:`${escapeHtml(product.name)} esgotado`}" data-add="${Number(product.id)}" data-in-stock="${inStock?'1':'0'}" ${inStock?'':'disabled'}><i class="fa-solid ${inStock?'fa-plus':'fa-ban'}" aria-hidden="true"></i></button></div></div>`;
      if(index===10||featured)card.classList.add('featured');
      grid.append(card);
    });
    setCategoryTabs();
    formatStore();
  }
  function fulfillment(){return $('input[name="fulfillment"]:checked')?.value||'delivery';}
  function cartSubtotal(){return cart.reduce((sum,item)=>{const product=productById(item.id);return sum+(product?Number(product.price_cents)*item.quantity:0);},0);}
  function checkoutTotal(){const fee=fulfillment()==='delivery'?(Number(store.delivery_fee_cents)||0):0;return cartSubtotal()+fee;}
  function renderCart(){
    const lines=$('#cart-lines');
    const totalCount=cart.reduce((sum,item)=>sum+item.quantity,0);
    const subtotal=cartSubtotal();
    $('#cart-count').textContent=totalCount;
    $('#cart-panel-count').textContent=`(${totalCount})`;
    $('#mobile-cart-count').textContent=totalCount;
    if(!cart.length)lines.innerHTML='<div class="empty-cart"><span>＋</span><p>Seu pedido começa<br>com uma boa escolha.</p></div>';
    else lines.innerHTML=cart.map(item=>{
      const product=productById(item.id);if(!product)return '';
      const lineTotal=Number(product.price_cents)*item.quantity;
      return `<div class="cart-line"><div><div class="cart-line-title">${escapeHtml(product.name)}</div><div class="cart-line-controls"><button class="qty-button" data-qty="${Number(item.id)}" data-delta="-1" aria-label="Diminuir">−</button><small>${item.quantity}</small><button class="qty-button" data-qty="${Number(item.id)}" data-delta="1" aria-label="Aumentar">+</button><button class="remove-line" data-remove="${Number(item.id)}" aria-label="Remover">×</button></div></div><strong class="cart-line-price">${money(lineTotal)}</strong></div>`;
    }).join('');
    $('#cart-total').textContent=money(subtotal);
    $('#mobile-cart-total').textContent=money(subtotal);
    $('#checkout-total').textContent=money(checkoutTotal());
    const fee=fulfillment()==='delivery'?(Number(store.delivery_fee_cents)||0):0;
    $('#checkout-fee-label').textContent=fee?`+ ${money(fee)} de entrega`:'';
    const minimum=Number(store.minimum_order_cents)||0;
    const meetsMinimum=subtotal>=minimum;
    const stockAvailable=cart.every(item=>productById(item.id)?.in_stock!==false);
    $$('.checkout-trigger').forEach(button=>button.disabled=!cart.length||!store.is_open||!meetsMinimum||!stockAvailable);
    $('#mobile-cart-bar').classList.toggle('visible',totalCount>0);
    $('#whatsapp-order').disabled=!cart.length||!store.is_open||cartSubtotal()<(Number(store.minimum_order_cents)||0)||!String(store.whatsapp_phone||'').replace(/\D/g,'')||!stockAvailable;
    $('#checkout-whatsapp').disabled=!cart.length||!store.is_open||!stockAvailable;
    if(cart.length&&minimum>subtotal){$('.checkout-trigger').title=`Pedido mínimo ${money(minimum)}`;}
  }
  function whatsappUrl(){
    if(!cart.length)return ''; const phone=String(store.whatsapp_phone||'').replace(/\D/g,''); if(phone.length<10)return '';
    const lines=cart.map(item=>{const p=productById(item.id);return p?`${item.quantity}× ${p.name} — ${money(Number(p.price_cents)*item.quantity)}`:''}).filter(Boolean);
    const subtotal=cartSubtotal(), fee=fulfillment()==='delivery'?(Number(store.delivery_fee_cents)||0):0;
    const text=[`Olá! Quero pedir na ${store.store_name||'AD LANCHES'}:`,...lines,`Subtotal: ${money(subtotal)}`,`Modalidade: ${fulfillment()==='delivery'?'Entrega':'Retirada'}`,...(fee?[`Taxa de entrega: ${money(fee)}`]:[]),`Total: ${money(subtotal+fee)}`,'Vou confirmar os dados e o pedido por aqui.'].join('\n');
    return `https://wa.me/${phone}?text=${encodeURIComponent(text)}`;
  }
  function setPrinterSettings(settings={}){
    const width=Number(settings.printer_paper_width_mm);
    printerSettings={
      paperWidthMm:width===58?58:80,
      autoPrint:settings.printer_auto_print===undefined?true:Boolean(Number(settings.printer_auto_print))
    };
  }
  function printPageStyles(paperWidthMm){
    const width=Number(paperWidthMm)===58?58:80;
    const margin=width===58?3:4;
    const contentWidth=width-margin*2;
    return `@page{size:${width}mm auto;margin:${margin}mm}body{font-family:Arial,sans-serif;width:${contentWidth}mm;margin:0;color:#000;font-size:12px}.store{text-align:center;font-size:18px;font-weight:bold}.code{text-align:center;font-size:20px;font-weight:bold;margin:8px 0}.line{border-top:1px dashed #000;margin:7px 0}.item{display:flex;justify-content:space-between;gap:8px;margin:5px 0}.item span:first-child{max-width:${contentWidth-24}mm}.total{font-size:16px;font-weight:bold}.muted{font-size:10px}.message{white-space:pre-wrap;font-size:13px}`;
  }
  function printDocument(title,content,paperWidthMm=printerSettings.paperWidthMm){
    const iframe=document.createElement('iframe');
    iframe.title=title;
    iframe.style.position='fixed';
    iframe.style.width='0';
    iframe.style.height='0';
    iframe.style.border='0';
    document.body.append(iframe);
    const frame=iframe.contentWindow;
    if(!frame){iframe.remove();throw new Error('Não foi possível preparar a impressão.');}
    frame.document.open();
    frame.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>${escapeHtml(title)}</title><style>${printPageStyles(paperWidthMm)}</style></head><body>${content}</body></html>`);
    frame.document.close();
    setTimeout(()=>{
      frame.focus();
      frame.print();
      setTimeout(()=>iframe.remove(),1000);
    },300);
  }
  function printPrinterTest(){
    const form=$('#settings-form');
    const storeName=form.elements.store_name.value.trim()||'AD LANCHES';
    const paperWidth=Number(form.elements.printer_paper_width_mm.value);
    const content=`<div class="store">${escapeHtml(storeName)}</div><div class="code">TESTE DE IMPRESSÃO</div><div class="line"></div><div>AD LANCHES · Painel administrativo</div><div class="line"></div><div class="item"><span>Papel selecionado</span><strong>${paperWidth} mm</strong></div><div class="item"><span>Data</span><span>${escapeHtml(new Date().toLocaleString('pt-BR'))}</span></div><div class="line"></div><div class="muted">Se este comprovante estiver legível, a configuração está pronta.</div>`;
    printDocument('Teste da impressora',content,paperWidth);
    $('#printer-test-status').textContent='Janela de impressão aberta. Escolha a impressora e confirme.';
  }
  function startWhatsApp(){
    const url=whatsappUrl();
    if(!url){toast('Adicione itens ao pedido ou confira o WhatsApp da loja.');return;}
    window.open(url,'_blank','noopener,noreferrer');
  }
  $('#whatsapp-order').addEventListener('click',startWhatsApp);$('#checkout-whatsapp').addEventListener('click',startWhatsApp);
  function addToCart(id){
    if(!store.is_open){toast('A loja está fechada no momento.');return;}
    const product=productById(id);if(!product)return;
    if(product.in_stock===false){toast('Este produto está esgotado no momento.');return;}
    const found=cart.find(item=>Number(item.id)===Number(id));
    if(found)found.quantity++;else cart.push({id:Number(id),quantity:1});
    persistCart();toast(`${product.name} entrou no pedido.`);
  }
  function changeQty(id,delta){const item=cart.find(line=>Number(line.id)===Number(id));if(!item)return;item.quantity+=delta;cart=cart.filter(line=>line.quantity>0);persistCart();}
  function openCart(){if(innerWidth<600){$('#cart-panel').classList.add('mobile-open');$('#cart-backdrop').classList.add('visible');document.body.classList.add('cart-lock');}else $('#cart-panel').scrollIntoView({behavior:'smooth',block:'nearest'});}
  function closeCart(){$('#cart-panel').classList.remove('mobile-open');$('#cart-backdrop').classList.remove('visible');document.body.classList.remove('cart-lock');}
  function formatCep(value){
    const digits=String(value||'').replace(/\D/g,'').slice(0,8);
    return digits.length>5?digits.slice(0,5)+'-'+digits.slice(5):digits;
  }
  async function lookupCep(){
    const form=$('#checkout-form');
    const cepInput=form.elements.cep;
    const cep=cepInput.value.replace(/\D/g,'');
    if(cep.length!==8){showError('Informe um CEP válido com 8 dígitos.');cepInput.focus();return;}
    const button=$('#lookup-cep');
    button.disabled=true;
    try{
      const response=await fetch(`https://viacep.com.br/ws/${cep}/json/`);
      const data=await response.json();
      if(!response.ok||data.erro){showError('CEP não encontrado. Confira os dados e tente novamente.');return;}
      form.elements.street.value=data.logradouro||form.elements.street.value;
      form.elements.neighborhood.value=data.bairro||form.elements.neighborhood.value;
      form.elements.city.value=data.localidade||form.elements.city.value;
      form.elements.state.value=data.uf||form.elements.state.value;
      $('#checkout-alert').classList.remove('show');
      form.elements.address_number.focus();
    }catch(error){showError('Não foi possível buscar o CEP agora. Informe o endereço manualmente.');}
    finally{button.disabled=false;}
  }
  function buildAddress(form){
    const street=form.elements.street.value.trim();
    const number=form.elements.address_number.value.trim();
    const neighborhood=form.elements.neighborhood.value.trim();
    const city=form.elements.city.value.trim();
    const state=form.elements.state.value.trim();
    const complement=form.elements.address_complement.value.trim();
    const cep=form.elements.cep.value.trim();
    const parts=[
      [street,number].filter(Boolean).join(', '),
      neighborhood,
      city&&state?`${city}/${state}`:city||state,
      cep?`CEP ${cep}`:'',
      complement?`Complemento: ${complement}`:''
    ].filter(Boolean);
    form.elements.address.value=parts.join(' - ');
  }
  function configureCheckout(){
    const delivery=Boolean(store.delivery_enabled),pickup=Boolean(store.pickup_enabled);
    $('[data-fulfillment-option="delivery"]').hidden=!delivery;
    $('[data-fulfillment-option="pickup"]').hidden=!pickup;
    const deliveryRadio=$('input[name="fulfillment"][value="delivery"]');
    const pickupRadio=$('input[name="fulfillment"][value="pickup"]');
    deliveryRadio.disabled=!delivery;pickupRadio.disabled=!pickup;
    if(!delivery&&pickup)pickupRadio.checked=true;
    if(delivery&&!pickup)deliveryRadio.checked=true;
    const onlineConfigured=Boolean(store.online_payment_available);
    const pixDirectAvailable=Boolean(store.pix_key);
    const methods=[
      ['pix',Boolean(store.pix_enabled)&&(pixDirectAvailable||onlineConfigured)],
      ['cartao',Boolean(store.card_enabled)&&onlineConfigured],
      ['dinheiro',Boolean(store.cash_enabled)]
    ];
    methods.forEach(([method,enabled])=>{
      const label=$(`[data-payment-option="${method}"]`);
      const input=$(`input[name="payment_method"][value="${method}"]`);
      label.hidden=!enabled;input.disabled=!enabled;
    });
    if(!methods.some(([method,enabled])=>enabled&&$(`input[name="payment_method"][value="${method}"]`).checked)){
      const first=methods.find(([,enabled])=>enabled);
      if(first)$(`input[name="payment_method"][value="${first[0]}"]`).checked=true;
    }
    const hasMethods=methods.some(([,enabled])=>enabled);
    const unavailableOnlineMethods=(!onlineConfigured&&store.card_enabled)||(!onlineConfigured&&store.pix_enabled&&!pixDirectAvailable);
    if(unavailableOnlineMethods){
      $('#checkout-alert').textContent='Um meio de pagamento online ainda não está configurado. Escolha outra opção disponível ou fale com a loja.';
      if(modalElement.classList.contains('show')||modalElement.classList.contains('fallback-visible'))$('#checkout-alert').classList.add('show');
    }else{
      $('#checkout-alert').textContent='';
    }
    $('#pay-later-option').hidden=!store.pay_on_delivery_enabled;
    const payLaterLabel=$('#pay-later-option b');
    if(payLaterLabel)payLaterLabel.textContent=fulfillment()==='pickup'?'Prefiro pagar na retirada':'Prefiro pagar na entrega';
    const payLaterSmall=$('#pay-later-option small');
    if(payLaterSmall)payLaterSmall.textContent=fulfillment()==='pickup'?'Sem cobrança agora. Pague no balcão.':'Sem cobrança agora. Combinamos no recebimento.';
    $('#address-field').hidden=fulfillment()==='pickup';
    ['cep','address_number','street','neighborhood','city','state'].forEach(name=>{
      const input=$(`input[name="${name}"]`,modalElement);
      if(input)input.required=fulfillment()==='delivery';
    });
    $('#payment-group').hidden=$('input[name="pay_on_delivery"]').checked||!hasMethods;
    renderCart();
  }
  function openCheckout(){
    closeCart();
    if(!cart.length)return;
    if(!store.is_open){toast('A loja está fechada no momento.');return;}
    if(!store.delivery_enabled&&!store.pickup_enabled){toast('A loja não está aceitando pedidos agora.');return;}
    const hasPaymentMethod=Boolean(store.pay_on_delivery_enabled)||Boolean(store.cash_enabled)
      ||Boolean(store.pix_enabled&&(store.pix_key||store.online_payment_available))
      ||Boolean(store.card_enabled&&store.online_payment_available);
    if(!hasPaymentMethod){toast('Ainda não há meios de pagamento habilitados.');return;}
    $('#checkout-alert').classList.remove('show');
    configureCheckout();
    if($('#checkout-alert').textContent)$('#checkout-alert').classList.add('show');
    showCheckout();
  }
  function paymentName(value){return ({pix:'PIX',cartao:'Cartão',dinheiro:'Dinheiro'})[value]||value;}
  function pixTlv(tag,value){
    const text=String(value);
    if(text.length>99)throw new Error('Um dos campos do PIX excede o tamanho permitido.');
    return `${tag}${String(text.length).padStart(2,'0')}${text}`;
  }
  function pixMerchantText(value,maxLength){
    return String(value||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/[^A-Za-z0-9 .,&'()+\/-]/g,' ').replace(/\s+/g,' ').trim().toUpperCase().slice(0,maxLength);
  }
  function pixCrc16(text){
    let crc=0xFFFF;
    for(let index=0;index<text.length;index++){
      crc^=text.charCodeAt(index)<<8;
      for(let bit=0;bit<8;bit++)crc=crc&0x8000?(crc<<1)^0x1021:crc<<1;
    }
    return (crc&0xFFFF).toString(16).padStart(4,'0').toUpperCase();
  }
  function buildPixPayload(key,receiverName,merchantCity){
    const pixKey=String(key||'').trim();
    if(!pixKey||pixKey.length>77||/[^\x21-\x7E]/.test(pixKey))throw new Error('A chave PIX cadastrada está inválida.');
    const name=pixMerchantText(receiverName,25);
    const city=pixMerchantText(merchantCity,15);
    if(!name||!city)throw new Error('Confira o nome e a cidade do recebedor nas configurações do PIX.');
    const merchantAccount=pixTlv('00','BR.GOV.BCB.PIX')+pixTlv('01',pixKey);
    const payload=[
      pixTlv('00','01'),
      pixTlv('01','11'),
      pixTlv('26',merchantAccount),
      pixTlv('52','0000'),
      pixTlv('53','986'),
      pixTlv('58','BR'),
      pixTlv('59',name),
      pixTlv('60',city),
      pixTlv('62',pixTlv('05','***'))
    ].join('')+'6304';
    return payload+pixCrc16(payload);
  }
  async function copyPaymentText(value){
    const text=String(value||'');
    if(!text)throw new Error('O conteúdo para copiar está vazio.');
    if(navigator.clipboard?.writeText){
      await navigator.clipboard.writeText(text);
      return;
    }
    const field=document.createElement('textarea');
    field.value=text;
    field.setAttribute('readonly','');
    field.style.position='fixed';
    field.style.opacity='0';
    document.body.append(field);
    field.select();
    const copied=document.execCommand('copy');
    field.remove();
    if(!copied)throw new Error('Não foi possível copiar. Selecione o conteúdo e copie manualmente.');
  }
  async function renderPixPayment(result){
    $('#pix-payment-order-code').textContent=result.code;
    $('#pix-payment-total').textContent=money(result.total_cents);
    $('#pix-payment-recipient').textContent=`${result.pix_receiver_name||'AD LANCHES'} · ${result.pix_merchant_city||'BRASIL'}`;
    $('#pix-payment-key').textContent=result.pix_key;
    const qr=$('#pix-payment-qrcode');
    const status=$('#pix-payment-qr-status');
    const copyPaste=$('#pix-copy-paste');
    const copyPasteButton=$('#pix-copy-paste-button');
    qr.innerHTML='';
    copyPaste.value='';
    copyPasteButton.disabled=true;
    try{
      const payload=buildPixPayload(result.pix_key,result.pix_receiver_name,result.pix_merchant_city);
      copyPaste.value=payload;
      copyPasteButton.disabled=false;
      const QRCode=await loadQrCodeLibrary();
      new QRCode(qr,{text:payload,width:220,height:220,colorDark:'#171714',colorLight:'#fffdf8',correctLevel:QRCode.CorrectLevel.M});
      status.textContent='QR Code sem valor preenchido. Confira o total antes de pagar.';
    }catch(error){
      console.error('Não foi possível gerar o QR Code PIX.',error);
      status.textContent=copyPaste.value?'QR Code indisponível. Copie a chave ou o código PIX abaixo.':'Não foi possível montar o QR Code. Copie a chave PIX e informe o total manualmente.';
    }
  }
  function dateLabel(raw){const date=new Date(String(raw).replace(' ','T')+'Z');return isNaN(date)?'Agora mesmo':date.toLocaleString('pt-BR',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'});}
  async function trackOrder(code){
    const resultBox=$('#track-result');
    resultBox.innerHTML='<p class="track-error">Procurando seu pedido…</p>';
    try{
      const token=cancelTokens()[code]||'';
      const data=await request('track',{query:`&code=${encodeURIComponent(code)}`,headers:token?{'X-Order-Token':token}:{}});
      const order=data.order;
      const states=['Recebido','Preparando',order.fulfillment==='pickup'?'Pronto para retirada':'Saiu para entrega','Entregue'];
      const actual=order.status;const stepIndex=actual==='Cancelado'?-1:states.indexOf(actual);
      const fee=Number(order.delivery_fee_cents)||0;
      const canCancel=Boolean(order.can_cancel);
      const detailSummary=order.details_available
        ?`<p>${order.items.map(item=>`${item.quantity}× ${escapeHtml(item.product_name)}`).join(' · ')}${fee?` · entrega ${money(fee)}`:''} · ${money(order.total_cents)}</p><p>${order.pay_on_delivery?'Pagamento na entrega':`Pagamento: ${escapeHtml(paymentName(order.method))}`} · ${escapeHtml(order.payment_status)}</p>`
        :'<p>O status está disponível pelo código. Os detalhes completos ficam no dispositivo usado para fazer o pedido.</p>';
      const reasonLabels={mudanca_plano:'Mudança de plano',pedido_errado:'Pedido ou item errado',demora:'Tempo de preparo',pagamento:'Problema no pagamento',outro:'Outro motivo',administracao:'Cancelamento da loja',sistema:'Cancelamento automático'};
      const cancellation=actual==='Cancelado'&&order.details_available?`<p class="cancellation-record"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Cancelado em ${escapeHtml(order.canceled_at?dateLabel(order.canceled_at):'data não registrada')} · ${escapeHtml(reasonLabels[order.cancellation_reason]||'Motivo não informado')} · ${escapeHtml(order.cancelled_by==='customer'?'Cancelado pelo cliente':order.cancelled_by==='store'?'Cancelado pela loja':'Cancelado pelo sistema')}</p>`:'';
      resultBox.innerHTML=`<div class="track-card"><div><h3>Pedido ${escapeHtml(order.code)}</h3>${detailSummary}${cancellation}</div><div class="track-status">${escapeHtml(actual)}${actual==='Saiu para entrega'?' · tá chegando':''}${canCancel?' <button type="button" class="cancel-order-button" data-cancel-order="'+escapeHtml(order.code)+'"><i class="fa-solid fa-ban" aria-hidden="true"></i> Cancelar pedido</button>':''}</div></div><div class="track-steps">${states.map((state,index)=>`<span class="track-step${stepIndex>=index?' done':''}">${escapeHtml(state)}</span>`).join('')}</div>`;
    }catch(error){resultBox.innerHTML=`<p class="track-error">${escapeHtml(error.message)}</p>`;}
  }
  const orderStatuses=['Recebido','Preparando','Saiu para entrega','Pronto para retirada','Entregue','Cancelado'];
  function printOrder(order){
    const payment=order.pay_on_delivery?'Pagar na entrega':paymentName(order.method);
    const subtotal=Number(order.total_cents||0)-Number(order.delivery_fee_cents||0);
    const content=`<div class="store">${escapeHtml(store.store_name||'AD LANCHES')}</div><div class="code">${escapeHtml(order.code)}</div><div>${escapeHtml(dateLabel(order.created_at))}</div><div><strong>${escapeHtml(order.customer_name)}</strong><br>${escapeHtml(order.phone)}</div><div>${order.fulfillment==='delivery'?`Entrega: ${escapeHtml(order.address||'')}`:'RETIRADA NO BALCÃO'}</div><div class="line"></div>${order.items.map(item=>`<div class="item"><span>${item.quantity}× ${escapeHtml(item.product_name)}</span><span>${money(Number(item.unit_price_cents)*Number(item.quantity))}</span></div>`).join('')}<div class="line"></div><div class="item"><span>Subtotal</span><span>${money(subtotal)}</span></div>${Number(order.delivery_fee_cents)>0?`<div class="item"><span>Entrega</span><span>${money(order.delivery_fee_cents)}</span></div>`:''}<div class="item total"><span>TOTAL</span><span>${money(order.total_cents)}</span></div><div class="line"></div><div>Pagamento: ${escapeHtml(payment)}</div>${order.notes?`<div>Obs.: ${escapeHtml(order.notes)}</div>`:''}<div class="line"></div><div class="muted">Pedido registrado pelo sistema</div>`;
    printDocument(`Pedido ${order.code}`,content);
  }
  function printWhatsappEvent(event){
    const content=`<div class="store">${escapeHtml(store.store_name||'AD LANCHES')}</div><div><strong>PEDIDO VIA WHATSAPP</strong></div><div>${escapeHtml(dateLabel(event.created_at))}</div><div>${escapeHtml(event.sender_name||'Cliente')}<br>${escapeHtml(event.sender_phone)}</div><div class="line"></div><div class="message">${escapeHtml(event.message_text||'(mensagem sem texto)')}</div><div class="line"></div><div class="muted">Recebido por ${escapeHtml(event.provider)}</div>`;
    printDocument(`WhatsApp ${event.sender_phone}`,content);
  }
  async function loadOrders({render=true}={}){
    if(ordersLoading)return;
    ordersLoading=true;
    const wrap=$('#admin-orders');
    if(render)wrap.innerHTML='<div class="empty-admin">Atualizando a fila…</div>';
    try{
      const data=await request('orders',{timeoutMs:15000,query:render&&adminFilter==='arquivados'?'&archived=1':''});const orders=data.orders;
      setPrinterSettings(data.printer_settings);
      const whatsappData=await request('whatsapp-events',{timeoutMs:15000});
      const whatsappEvents=whatsappData.events||[];
      if(printerSettings.autoPrint){
        const ordersToPrint=render&&adminFilter==='arquivados'
          ?(await request('orders',{timeoutMs:15000})).orders
          :orders;
        for(const event of whatsappEvents){
          if(event.status==='pending'){
            printWhatsappEvent(event);
            await request('mark-whatsapp-printed',{method:'POST',body:{id:event.id},timeoutMs:15000});
          }
        }
        for(const order of ordersToPrint){
          if(['Recebido','Preparando'].includes(order.status)&&!order.printed_at){
            printOrder(order);
            await request('mark-printed',{method:'POST',body:{code:order.code},timeoutMs:15000});
          }
        }
      }
      printerQueueError='';
      if(render){
        const active=orders.filter(order=>!order.archived_at&&!['Entregue','Cancelado'].includes(order.status));
        if(adminFilter!=='arquivados')$('#active-orders-count').textContent=active.length;
        const visible=adminFilter==='ativos'?active:orders;
        const whatsappHtml=whatsappEvents.length?`<div class="whatsapp-events"><p class="section-label">PEDIDOS RECEBIDOS NO WHATSAPP</p>${whatsappEvents.map(event=>`<article class="admin-order whatsapp-event"><div><div class="order-code">${escapeHtml(event.sender_name||event.sender_phone)}</div><div class="order-time">${escapeHtml(dateLabel(event.created_at))} · ${escapeHtml(event.provider)}</div></div><div><div class="order-address">${escapeHtml(event.message_text||'(mensagem sem texto)')}</div></div><div><small>${event.status==='printed'?'Impresso':'Pendente'}</small></div><div class="order-actions"><button class="admin-pay-button" data-print-whatsapp="${Number(event.id)}" type="button"><i class="fa-solid fa-print"></i> Imprimir</button><button class="admin-delete-button" data-delete-whatsapp="${Number(event.id)}" type="button"><i class="fa-solid fa-trash"></i> Excluir</button></div></article>`).join('')}</div>`:'';
        if(!visible.length){wrap.innerHTML=whatsappHtml+'<div class="empty-admin">Nenhum pedido por aqui. A chapa está tranquila.</div>';return;}
        wrap.innerHTML=whatsappHtml+visible.map(order=>{
        const archived=Boolean(order.archived_at);
        const statusOptions=orderStatuses.map(status=>`<option value="${status}"${order.status===status?' selected':''}>${status}</option>`).join('');
        const payStatusOptions=['Aguardando','Confirmado','Pagar na entrega','Estornado','Cancelado'].map(status=>`<option value="${status}"${order.payment_status===status?' selected':''}>${status}</option>`).join('');
        const fee=Number(order.delivery_fee_cents)||0;
        const reasonLabels={mudanca_plano:'Mudança de plano',pedido_errado:'Pedido ou item errado',demora:'Tempo de preparo',pagamento:'Problema no pagamento',outro:'Outro motivo',administracao:'Cancelamento da loja',sistema:'Cancelamento automático'};
        const cancellation=order.status==='Cancelado'?`<div class="order-cancellation"><i class="fa-solid fa-ban" aria-hidden="true"></i> <b>Cancelado</b> · ${escapeHtml(order.canceled_at?dateLabel(order.canceled_at):'data não registrada')} · ${escapeHtml(reasonLabels[order.cancellation_reason]||'Motivo não informado')} · ${escapeHtml(order.cancelled_by==='customer'?'Cliente':order.cancelled_by==='store'?'Loja':'Sistema')}</div>`:'';
        const orderControls=archived
          ?'<small>Pedido arquivado</small>'
          :`<select class="admin-select" data-status-code="${escapeHtml(order.code)}" aria-label="Status do pedido ${escapeHtml(order.code)}">${statusOptions}</select>`;
        const paymentControls=archived
          ?''
          :`<select class="admin-select" data-payment-code="${escapeHtml(order.code)}" aria-label="Pagamento ${escapeHtml(order.code)}">${payStatusOptions}</select><button class="admin-pay-button" data-mark-paid="${escapeHtml(order.code)}" type="button">Marcar como confirmado</button>`;
        const archiveAction=archived
          ?`<button class="admin-pay-button" data-restore-order="${escapeHtml(order.code)}" type="button"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Restaurar</button>`
          :order.status==='Cancelado'?`<button class="admin-delete-button" data-delete-order="${escapeHtml(order.code)}" type="button"><i class="fa-solid fa-box-archive" aria-hidden="true"></i> Arquivar</button>`:'';
        return `<article class="admin-order${order.status==='Cancelado'?' cancelled':''}${archived?' archived':''}"><div><div class="order-code">${escapeHtml(order.code)}</div><div class="order-time">${dateLabel(order.created_at)} · ${order.fulfillment==='delivery'?'Entrega':'Retirada'}</div><div class="order-total">${money(order.total_cents)}</div>${fee?`<small>Inclui entrega ${money(fee)}</small>`:''}${cancellation}</div><div><div class="order-customer">${escapeHtml(order.customer_name)} · ${escapeHtml(order.phone)}</div><div class="order-address">${escapeHtml(order.address||'Retirada no balcão')}${order.notes?`<br><b>Obs:</b> ${escapeHtml(order.notes)}`:''}</div><div class="order-items-text">${order.items.map(item=>`${item.quantity}× ${escapeHtml(item.product_name)} (${money(item.unit_price_cents)})`).join(' · ')}</div></div><div>${archived?'':`<div class="payment-meta">${order.pay_on_delivery?'Na entrega':paymentName(order.method)}<small>Pagamento: ${escapeHtml(order.payment_status)}</small></div>`}${orderControls}</div><div>${paymentControls}<div class="order-actions"><button class="admin-pay-button" data-print-order="${escapeHtml(order.code)}" type="button"><i class="fa-solid fa-print" aria-hidden="true"></i> Imprimir</button>${archiveAction}</div></div></article>`;
        }).join('');
      }
    }catch(error){
      if(render){
        $('#inventory-low-stock-alert').hidden=true;
        $('#inventory-duplicate-alert').hidden=true;
        wrap.innerHTML=`<div class="empty-admin">${escapeHtml(error.message)}</div>`;
      }else if(printerQueueError!==error.message){
        toast(`Fila da impressora: ${error.message}`);
        printerQueueError=error.message;
      }
    }
    finally{ordersLoading=false;}
  }
  function canAccessAdminSection(section){
    const user=authState.user||{};
    if(user.role==='owner'||section==='security')return true;
    const permission={orders:'orders',deliveries:'delivery',products:'products'}[section];
    return Boolean(permission&&user.permissions&&user.permissions[permission]);
  }
  function updateAdminNavigation(){
    const user=authState.user||{};
    const owner=user.role==='owner';
    const hasModule=['orders','products','delivery'].some(permission=>Boolean(user.permissions&&user.permissions[permission]));
    $$('.admin-navigation-tab').forEach(button=>{
      button.hidden=!canAccessAdminSection(button.dataset.adminSection);
      if(button.dataset.adminSection==='security'){
        const label=button.querySelector('.admin-navigation-label');
        if(label)label.textContent=owner?'Funcionários':'Minha conta';
      }
    });
    $$('[data-owner-only]').forEach(element=>{element.hidden=!owner;});
    $('#admin-no-permissions').hidden=!authState.authenticated||hasModule;
  }
  function setAdminSection(section){
    if(!canAccessAdminSection(section)){
      const available=$$('.admin-navigation-tab').find(button=>canAccessAdminSection(button.dataset.adminSection));
      section=available?available.dataset.adminSection:'security';
    }
    adminSection=section;
    $$('.admin-navigation-tab').forEach(button=>button.classList.toggle('active',button.dataset.adminSection===section));
    ['orders','deliveries','products','settings','security'].forEach(name=>$('#admin-section-'+name).hidden=name!==section);
    if(section==='orders')loadOrders();
    if(section==='deliveries')loadAdminDeliveries();
    if(section==='products')loadAdminProducts();
    if(section==='settings')loadSettingsForm();
    if(section==='security')loadSecurity();
  }
  function comboComponentRowMarkup(productId='',quantity=1){
    const form=$('#product-editor');
    const editingId=Number(form.elements.id.value)||0;
    const eligible=adminProducts.filter(product=>!Number(product.is_combo)&&Number(product.id)!==editingId&&product.stock_quantity!==null);
    const options=eligible.map(product=>`<option value="${Number(product.id)}" ${Number(product.id)===Number(productId)?'selected':''}>${escapeHtml(product.name)} · ${Number(product.stock_quantity)} un.</option>`).join('');
    return `<div class="combo-component-row"><label class="field-label">Produto<select name="component_id" required ${eligible.length?'':'disabled'}><option value="">Escolha um produto</option>${options}</select></label><label class="field-label">Quantidade<input name="component_quantity" type="number" min="1" max="99" step="1" value="${Number(quantity)||1}" required></label><button class="button-quiet" data-remove-combo-component type="button" aria-label="Remover produto do combo">Remover</button></div>`;
  }
  function renderComboComponentRows(components=[]){
    const wrap=$('#combo-component-rows');
    if(!adminProducts.some(product=>!Number(product.is_combo)&&product.stock_quantity!==null)){
      wrap.innerHTML='<p class="combo-component-empty">Cadastre produtos e ative o controle de estoque antes de montar um combo.</p>';
      $('#add-combo-component').disabled=true;
      return;
    }
    $('#add-combo-component').disabled=false;
    wrap.innerHTML=components.length?components.map(component=>comboComponentRowMarkup(component.product_id,component.quantity)).join(''):comboComponentRowMarkup();
  }
  function updateProductEditorType(){
    const form=$('#product-editor');
    const isCombo=form.elements.is_combo.value==='1';
    $('#product-stock-fields').hidden=isCombo;
    $('#combo-component-editor').hidden=!isCombo;
    $('#product-stock-quantity-wrap').hidden=!form.elements.stock_managed.checked;
    $('#product-stock-threshold-wrap').hidden=!form.elements.stock_managed.checked;
    $('#product-stock-reason-wrap').hidden=!form.elements.stock_managed.checked;
  }
  function readComboComponents(){
    return $$('.combo-component-row',$('#combo-component-rows')).map(row=>({
      product_id:row.querySelector('[name="component_id"]').value,
      quantity:Number(row.querySelector('[name="component_quantity"]').value)
    })).filter(component=>component.product_id);
  }
  async function loadAdminProducts(){
    const wrap=$('#admin-products');wrap.innerHTML='<div class="empty-admin">Carregando produtos…</div>';
    try{
      const data=await request('admin-products');
      adminProducts=data.products;
      const categories=[...new Set(adminProducts.map(product=>product.category).filter(Boolean))];
      $('#product-categories').innerHTML=categories.map(category=>`<option value="${escapeHtml(category)}">`).join('');
      const lowStock=adminProducts.filter(product=>!Number(product.is_combo)&&product.stock_quantity!==null
        &&Number(product.stock_alert_threshold)>0&&Number(product.stock_quantity)<=Number(product.stock_alert_threshold));
      const alert=$('#inventory-low-stock-alert');
      alert.hidden=!lowStock.length;
      alert.textContent=lowStock.length
        ?`Estoque baixo (${lowStock.length}): ${lowStock.map(product=>`${product.name} — ${Number(product.stock_quantity)} un.`).join(', ')}.`
        :'';
      const duplicateGroups=new Map();
      adminProducts.filter(product=>Number(product.active)===1).forEach(product=>{
        const components=Number(product.is_combo)
          ?(product.components||[]).map(component=>[Number(component.product_id),Number(component.quantity)]).sort((a,b)=>a[0]-b[0])
          :null;
        const identity=JSON.stringify([
          normalizeText(product.name),normalizeText(product.category),normalizeText(product.description),
          Number(product.price_cents),String(product.image_url||''),Number(product.is_combo),components
        ]);
        if(!duplicateGroups.has(identity))duplicateGroups.set(identity,[]);
        duplicateGroups.get(identity).push(product);
      });
      const duplicates=[...duplicateGroups.values()].filter(group=>group.length>1);
      const duplicateAlert=$('#inventory-duplicate-alert');
      duplicateAlert.hidden=!duplicates.length;
      duplicateAlert.textContent=duplicates.length
        ?`Possíveis cadastros duplicados (revise manualmente; nada será excluído): ${duplicates.slice(0,5).map(group=>`${group[0].name} — IDs ${group.map(product=>Number(product.id)).join(', ')}`).join('; ')}${duplicates.length>5?`; mais ${duplicates.length-5} grupo(s)`:''}.`
        :'';
      if(!adminProducts.length){wrap.innerHTML='<div class="empty-admin">Nenhum produto cadastrado.</div>';return;}
      wrap.innerHTML=adminProducts.map(product=>{
        const photo=imageSource(product.image_url);
        const quantity=product.stock_quantity===null?null:Number(product.stock_quantity);
        const threshold=Number(product.stock_alert_threshold??5);
        const isLowStock=!Number(product.is_combo)&&quantity!==null&&threshold>0&&quantity<=threshold;
        const stockLabel=Number(product.is_combo)?`Combo · ${product.components.map(component=>`${component.quantity}× ${component.name}`).join(', ')}`:quantity===null?'Estoque não controlado':quantity===0?'Esgotado':isLowStock?`Estoque baixo · ${quantity} unidades`: `${quantity} unidades`;
        const saleStockAvailable=Number(product.is_combo)
          ?product.components.length>0&&product.components.every(component=>component.stock_quantity!==null&&Number(component.stock_quantity)>=Number(component.quantity))
          :quantity!==null&&quantity>0;
        const saleTitle=Number(product.is_combo)||quantity!==null?'Registrar venda feita pelo WhatsApp':'Ative o controle de estoque antes de registrar uma venda';
        return `<article class="admin-product${Number(product.active)?'':' inactive'}${isLowStock?' low-stock':''}"><div class="admin-product-photo">${photo?`<img src="${escapeHtml(photo)}" alt="" loading="lazy">`:'<span>Sem foto</span>'}</div><div class="admin-product-copy"><div class="admin-product-meta">${escapeHtml(categoryLabel(product.category))} · ${Number(product.active)?'Publicado':'Pausado'} · ${Number(product.is_combo)?'Combo':'Produto'}</div><h3>${escapeHtml(product.name)}</h3><p>${escapeHtml(product.description||'Sem descrição')}</p><small class="admin-stock-status">${escapeHtml(stockLabel)}</small></div><strong>${money(product.price_cents)}</strong><div class="admin-product-actions"><button type="button" class="button-quiet" data-whatsapp-sale="${Number(product.id)}" title="${escapeHtml(saleTitle)}"${saleStockAvailable?'':' disabled'}>Registrar venda WhatsApp</button><button type="button" class="button-quiet" data-duplicate-product="${Number(product.id)}">Duplicar</button><button type="button" class="button-quiet" data-edit-product="${Number(product.id)}">Editar</button><button type="button" class="button-quiet" data-toggle-product="${Number(product.id)}" data-active="${Number(product.active)?'1':'0'}">${Number(product.active)?'Pausar':'Publicar'}</button><button type="button" class="button-quiet admin-product-delete" data-delete-product="${Number(product.id)}">Excluir</button></div></article>`;
      }).join('');
    }catch(error){wrap.innerHTML=`<div class="empty-admin">${escapeHtml(error.message)}</div>`;}
  }
  async function loadStockMovements(){
    const wrap=$('#stock-movement-list');
    wrap.innerHTML='<div class="empty-admin">Carregando movimentações…</div>';
    try{
      const data=await request('stock-movements');
      if(!data.movements.length){wrap.innerHTML='<div class="empty-admin">Ainda não há movimentações de estoque.</div>';return;}
      const labels={initial:'Estoque inicial',manual:'Ajuste manual',control_enabled:'Controle ativado',control_disabled:'Controle desativado',order_reserved:'Pedido reservado',order_released:'Pedido cancelado'};
      wrap.innerHTML=data.movements.map(movement=>{
        const before=movement.quantity_before===null?'Sem controle':`${Number(movement.quantity_before)} un.`;
        const after=movement.quantity_after===null?'Sem controle':`${Number(movement.quantity_after)} un.`;
        const delta=movement.quantity_delta===null?'—':`${Number(movement.quantity_delta)>0?'+':''}${Number(movement.quantity_delta)} un.`;
        const order=movement.order_code?` · Pedido ${movement.order_code}`:'';
        const actor=movement.actor_name?` · ${movement.actor_name}`:'';
        return `<article class="admin-product stock-movement"><div class="admin-product-copy"><div class="admin-product-meta">${escapeHtml(labels[movement.movement_type]||movement.movement_type)} · ${escapeHtml(movement.created_at)}${escapeHtml(order)}${escapeHtml(actor)}</div><h3>${escapeHtml(movement.product_name)}</h3><p>${escapeHtml(movement.reason)} · ${escapeHtml(before)} → ${escapeHtml(after)}</p></div><strong>${escapeHtml(delta)}</strong></article>`;
      }).join('');
    }catch(error){wrap.innerHTML=`<div class="empty-admin">${escapeHtml(error.message)}</div>`;}
  }
  function editProduct(product,{duplicate=false}={}){
    const form=$('#product-editor');
    form.reset();form.hidden=false;
    form.elements.id.value=duplicate?'':product?.id||'';
    form.elements.name.value=product?`${duplicate?Array.from(String(product.name)).slice(0,72).join(''):product.name}${duplicate?' (cópia)':''}`:'';
    form.elements.category.value=product?.category||'';
    form.elements.price.value=product?(Number(product.price_cents)/100).toFixed(2):'';
    form.elements.sort_order.value=product?Math.min(10000,Number(product.sort_order||0)+(duplicate?1:0)):products.length;
    form.elements.description.value=product?.description||'';
    form.elements.image_url.value=product?.image_url||'';
    form.elements.active.checked=duplicate?false:product?Boolean(Number(product.active)):true;
    form.elements.is_combo.value=product&&Number(product.is_combo)?'1':'0';
    form.elements.stock_managed.checked=product?product.stock_quantity!==null:true;
    form.elements.stock_quantity.value=product&&product.stock_quantity!==null&&!duplicate?Number(product.stock_quantity):0;
    form.elements.stock_alert_threshold.value=product?Number(product.stock_alert_threshold??5):5;
    form.elements.stock_reason.value='';
    renderComboComponentRows(product?.components||[]);
    updateProductEditorType();
    $('#product-editor-title').textContent=duplicate?'Duplicar produto':product?'Editar produto':'Novo produto';
    form.scrollIntoView({behavior:'smooth',block:'start'});
  }
  async function refreshCatalog({fresh=false}={}){
    try{
      const data=await request('products',{timeoutMs:API_STARTUP_TIMEOUT_MS,query:fresh?`&fresh=${Date.now()}`:''});
      applyCatalogData(data);
      saveCatalogCache(data);
    }catch(error){
      setCatalogStatus(
        catalogLoaded
          ? 'Não foi possível atualizar o cardápio. Exibindo o cardápio já carregado; preço e estoque serão confirmados ao finalizar.'
          : `Não foi possível carregar o cardápio. ${error.message}`,
        true
      );
      throw error;
    }
  }
  function applyCatalogData(data){
    if(!Array.isArray(data.products)||!data.settings||typeof data.settings!=='object'||Array.isArray(data.settings)){
      throw new Error('O servidor retornou dados inválidos para o cardápio.');
    }
    products=data.products;store=data.settings;
    cart=cart.filter(item=>productById(item.id));
    persistCart();renderProducts();configureCheckout();
    catalogLoaded=true;
    $('#catalog-status')?.remove();
  }
  function readCatalogCache(){
    let serialized;
    try{
      serialized=localStorage.getItem(CATALOG_CACHE_KEY);
    }catch(error){
      console.warn('Não foi possível acessar a cópia salva do cardápio.',error);
      return null;
    }
    if(!serialized)return null;
    try{
      const cache=JSON.parse(serialized);
      if(cache?.format!=='alanches-public-catalog'||cache.version!==1||!Array.isArray(cache.products)
        ||!cache.products.every(product=>product&&Number.isInteger(Number(product.id))&&Number(product.id)>0)
        ||!cache.settings||typeof cache.settings!=='object'||Array.isArray(cache.settings)){
        console.warn('A cópia salva do cardápio está inválida e será ignorada.');
        return null;
      }
      return cache;
    }catch(error){
      console.warn('Não foi possível interpretar a cópia salva do cardápio.',error);
      return null;
    }
  }
  function saveCatalogCache(data){
    try{
      localStorage.setItem(CATALOG_CACHE_KEY,JSON.stringify({
        format:'alanches-public-catalog',
        version:1,
        products:data.products,
        settings:data.settings,
        savedAt:Date.now()
      }));
    }catch(error){
      console.warn('Não foi possível salvar uma cópia local do cardápio.',error);
    }
  }
  function setCatalogStatus(message,retry=false){
    const grid=$('#product-grid');
    let status=$('#catalog-status');
    if(!status){
      status=document.createElement('div');
      status.id='catalog-status';
      status.className='loading-state';
      status.setAttribute('role','status');
      if(!catalogLoaded)grid.replaceChildren();
      grid.prepend(status);
    }
    status.textContent=message;
    if(retry){
      const button=document.createElement('button');
      button.className='button-red';
      button.type='button';
      button.textContent='Tentar novamente';
      button.addEventListener('click',async()=>{
        button.disabled=true;
        button.textContent='Conectando…';
        try{await refreshCatalog({fresh:true});}catch(error){toast(error.message);}
      });
      status.append(document.createElement('br'),button);
    }
  }
  function initializeCatalog(){
    const cachedCatalog=readCatalogCache();
    if(cachedCatalog){
      applyCatalogData(cachedCatalog);
      setCatalogStatus('Exibindo o cardápio salvo enquanto verificamos a versão atual.');
    }else{
      setCatalogStatus('Conectando ao servidor para carregar o cardápio…');
    }
    refreshCatalog().catch(error=>console.error('Falha ao atualizar o cardápio.',error));
  }

  function setupScrollMotion(){
    if(window.matchMedia('(prefers-reduced-motion: reduce)').matches)return;
    const targets=$$('.order-ribbon, .section-heading, .track-inner, .closing-note');
    targets.forEach(target=>target.classList.add('reveal-on-scroll'));
    if(!('IntersectionObserver' in window)){
      targets.forEach(target=>target.classList.add('is-visible'));
      return;
    }
    const observer=new IntersectionObserver(entries=>{
      entries.forEach(entry=>{
        if(entry.isIntersecting){
          entry.target.classList.add('is-visible');
          observer.unobserve(entry.target);
        }
      });
    },{threshold:.18});
    targets.forEach(target=>observer.observe(target));
  }
  async function loadSettingsForm(){
    try{
      const data=await request('admin-settings');const form=$('#settings-form');const config=data.settings;
      if(!config||typeof config!=='object'||Array.isArray(config))throw new Error('O servidor retornou configurações inválidas.');
      applyStoreSettings(config);
      if(catalogLoaded)saveCatalogCache({products,settings:publicStoreSettings(store)});
      const logoPreview=$('#store-logo-preview');
      logoPreview.hidden=!config.logo_url;
      if(config.logo_url)logoPreview.src=imageSource(config.logo_url);
      for(const key of ['store_name','tagline','phone','whatsapp_phone'])form.elements[key].value=config[key]||'';
      for(const key of ['pix_key','pix_receiver_name','pix_merchant_city'])form.elements[key].value=config[key]||'';
      fillOpeningSchedule(form,config.opening_schedule);
      setPrinterSettings(config);
      form.elements.printer_paper_width_mm.value=String(printerSettings.paperWidthMm);
      form.elements.printer_auto_print.checked=printerSettings.autoPrint;
      $('#printer-test-status').textContent='';
      form.elements.is_open.checked=Boolean(config.manual_open_enabled??config.is_open);
      for(const key of ['delivery_enabled','pickup_enabled','pix_enabled','card_enabled','cash_enabled','pay_on_delivery_enabled'])form.elements[key].checked=Boolean(config[key]);
      form.elements.payment_provider_enabled.checked=config.payment_provider==='mercado_pago';
      form.elements.payment_sandbox.checked=Boolean(config.payment_sandbox);
      const paymentParts=[];
      if(config.mercado_pago_access_token_configured)paymentParts.push('Access Token configurado');
      if(config.mercado_pago_public_key_configured)paymentParts.push('Chave pública configurada');
      if(config.mercado_pago_webhook_secret_configured)paymentParts.push('Webhook protegido');
      $('#payment-config-status').textContent=paymentParts.length?paymentParts.join(' · '):'Nenhuma credencial configurada.';
      form.elements.delivery_fee.value=(Number(config.delivery_fee_cents||0)/100).toFixed(2);
      form.elements.minimum_order.value=(Number(config.minimum_order_cents||0)/100).toFixed(2);
      form.elements.customer_data_retention_days.value=Number(config.customer_data_retention_days||365);
      $('#settings-save-status').textContent='';
    }catch(error){toast(error.message);}
  }

  async function loadSecurity(){
    const tasks=[loadMfaStatus()];
    if(authState.user?.role==='owner')tasks.push(loadAdminUsers(),loadDeliveryUsers(),loadAdminAudit());
    await Promise.all(tasks);
  }
  async function loadMfaStatus(){
    try{
      const data=await request('mfa-status');
      $('#mfa-status-text').textContent=data.enabled?'MFA ativo: a conta exige código em cada login.':'MFA desativado.';
      $('#mfa-disable-button').hidden=!data.enabled;
      $('#mfa-setup-button').hidden=data.enabled;
      $('#mfa-enable-button').hidden=true;
      $('#mfa-setup').hidden=true;
    }catch(error){toast(error.message);}
  }
  async function loadAdminUsers(){
    try{
      const data=await request('admin-users');
      const roleLabels={owner:'Administrador principal',administrator:'Administrador operacional',manager:'Gerente',attendant:'Atendente',inventory:'Estoque',delivery_ops:'Operação de entregas',custom:'Personalizada'};
      $('#admin-user-list').innerHTML=data.users.map(user=>`
        <article class="admin-product${Number(user.active)?'':' inactive'}">
          <div class="admin-product-photo">${user.avatar_data?`<img class="admin-user-avatar" src="${escapeHtml(user.avatar_data)}" alt="">`:'<i class="fa-solid fa-user-shield" aria-hidden="true"></i>'}</div>
          <div class="admin-product-copy"><div class="admin-product-meta">${escapeHtml(user.email)}${user.username?` · @${escapeHtml(user.username)}`:''}</div><h3>${escapeHtml(user.name)}</h3><p>${escapeHtml(roleLabels[user.role]||'Personalizada')} · ${Number(user.active)?'Conta ativa':'Bloqueada'} · ${user.role==='owner'?'Acesso completo':[
            Number(user.can_manage_orders)?'Pedidos':'',
            Number(user.can_manage_products)?'Cardápio/estoque':'',
            Number(user.can_manage_delivery)?'Entregas':''
          ].filter(Boolean).join(' · ')||'Sem módulos liberados'} · ${Number(user.totp_enabled)?'MFA ativo':'MFA inativo'}</p></div>
          <strong>${escapeHtml(user.totp_enabled?'2FA':'Senha')}</strong>
          <div class="admin-product-actions"><button type="button" class="button-quiet" data-edit-admin="${Number(user.id)}">Editar</button><button type="button" class="button-quiet" data-toggle-admin="${Number(user.id)}" data-active="${Number(user.active)?'1':'0'}">${Number(user.active)?'Bloquear':'Desbloquear'}</button>${user.role==='owner'?'':`<button type="button" class="button-quiet admin-product-delete" data-delete-admin="${Number(user.id)}">Excluir</button>`}</div>
        </article>`).join('');
    }catch(error){toast(error.message);}
  }
  async function loadDeliveryUsers(){
    try{
      const data=await request('delivery-users');
      $('#delivery-user-list').innerHTML=data.users.length?data.users.map(user=>`
        <article class="admin-product${Number(user.active)?'':' inactive'}">
          <div class="admin-product-photo">${user.avatar_data?`<img class="admin-user-avatar" src="${escapeHtml(user.avatar_data)}" alt="">`:'<i class="fa-solid fa-motorcycle" aria-hidden="true"></i>'}</div>
          <div class="admin-product-copy"><div class="admin-product-meta">${escapeHtml(user.email)} · @${escapeHtml(user.username)}</div><h3>${escapeHtml(user.name)}</h3><p>${Number(user.active)?'Conta ativa':'Conta bloqueada'}</p></div>
          <strong>Entrega</strong>
          <div class="admin-product-actions"><button type="button" class="button-quiet" data-edit-delivery-user="${Number(user.id)}">Editar</button><button type="button" class="button-quiet" data-toggle-delivery-user="${Number(user.id)}" data-active="${Number(user.active)?'1':'0'}">${Number(user.active)?'Bloquear':'Desbloquear'}</button><button type="button" class="button-quiet admin-product-delete" data-delete-delivery-user="${Number(user.id)}">Excluir</button></div>
        </article>`).join(''):'<div class="empty-admin">Nenhum entregador cadastrado. Gere um convite para começar.</div>';
    }catch(error){toast(error.message);}
  }
  async function loadAdminDeliveries(){
    const wrap=$('#delivery-assignment-list');
    wrap.innerHTML='<div class="empty-admin">Carregando pedidos de entrega…</div>';
    try{
      const data=await request('admin-deliveries');
      if(!data.orders.length){wrap.innerHTML='<div class="empty-admin">Não há pedidos de entrega ativos.</div>';return;}
      const activeDrivers=data.drivers.filter(driver=>Number(driver.active));
      wrap.innerHTML=data.orders.map(order=>{
        const assignedId=Number(order.delivery_user_id)||0;
        const options='<option value="">Não atribuído</option>'+data.drivers.map(driver=>
          `<option value="${Number(driver.id)}"${Number(driver.id)===assignedId?' selected':''}${Number(driver.active)?'':' disabled'}>${escapeHtml(driver.name)}${Number(driver.active)?'':' (desativado)'}</option>`
        ).join('');
        return `<article class="delivery-assignment-card">
          <div><h3>Pedido ${escapeHtml(order.code)} · ${escapeHtml(order.status)}</h3><p><b>${escapeHtml(order.customer_name)}</b> · ${escapeHtml(order.phone)}</p><p>${escapeHtml(order.address||'Endereço não informado')}</p><p>${order.delivery_name?`Entregador atual: ${escapeHtml(order.delivery_name)}`:'Ainda sem entregador'}</p></div>
          <div class="delivery-assignment-controls"><label for="assign-${escapeHtml(order.code)}">Atribuir entregador</label><select id="assign-${escapeHtml(order.code)}" data-assign-delivery="${escapeHtml(order.code)}" aria-label="Entregador do pedido ${escapeHtml(order.code)}">${options}</select><span class="delivery-assignment-status">${activeDrivers.length?'A alteração é salva imediatamente.':'Cadastre e ative um entregador em Segurança.'}</span></div>
        </article>`;
      }).join('');
    }catch(error){wrap.innerHTML=`<div class="empty-admin">${escapeHtml(error.message)}</div>`;}
  }
  async function loadAdminAudit(){
    try{
      const data=await request('admin-audit');
      $('#admin-audit-list').innerHTML=data.events.length?data.events.map(event=>`
        <article class="audit-event"><div><strong>${escapeHtml(event.action)}</strong><span>${escapeHtml(event.name||event.email||'Sistema')}</span></div><time>${escapeHtml(dateLabel(event.created_at))}</time><p>${escapeHtml(event.details||'')} · IP ${escapeHtml(event.ip_address||'')}</p></article>`).join(''):'<div class="empty-admin">Nenhum evento registrado.</div>';
    }catch(error){toast(error.message);}
  }

  $('#product-grid').addEventListener('click',event=>{const button=event.target.closest('[data-add]');if(button)addToCart(button.dataset.add);});
  $('#category-tabs').addEventListener('click',event=>{
    const tab=event.target.closest('[data-category]');
    if(!tab)return;
    categoryFilter=normalizeText(tab.dataset.category)==='todos'?'todos':normalizeText(tab.dataset.category);
    applyCatalogFilters();
  });
  $('#product-search').addEventListener('input',applyCatalogFilters);
  const backToTop=$('#back-to-top');
  const updateBackToTop=()=>{backToTop.hidden=window.scrollY<420;};
  window.addEventListener('scroll',updateBackToTop,{passive:true});
  backToTop.addEventListener('click',()=>window.scrollTo({
    top:0,
    behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'
  }));
  updateBackToTop();
  $('#cart-lines').addEventListener('click',event=>{
    const qty=event.target.closest('[data-qty]');const remove=event.target.closest('[data-remove]');
    if(qty)changeQty(qty.dataset.qty,Number(qty.dataset.delta));
    if(remove){cart=cart.filter(item=>Number(item.id)!==Number(remove.dataset.remove));persistCart();}
  });
  $('#open-cart').addEventListener('click',openCart);$('#mobile-cart-open').addEventListener('click',openCart);$('#cart-backdrop').addEventListener('click',closeCart);
  $$('.checkout-trigger').forEach(button=>button.addEventListener('click',openCheckout));
  if(!checkoutModal){
    modalElement.addEventListener('click',event=>{if(event.target===modalElement||event.target.closest('[data-bs-dismiss="modal"]'))hideCheckout();});
    document.addEventListener('keydown',event=>{if(event.key==='Escape'&&modalElement.classList.contains('fallback-visible'))hideCheckout();});
  }else modalElement.addEventListener('hidden.bs.modal',resetPixPaymentPanel);
  $('#pix-payment-panel').addEventListener('click',async event=>{
    const button=event.target.closest('[data-copy-pix]');
    if(!button)return;
    const value=button.dataset.copyPix==='key'?$('#pix-payment-key').textContent:$('#pix-copy-paste').value;
    try{
      await copyPaymentText(value);
      const label=button.textContent;
      button.textContent='Copiado';
      setTimeout(()=>{button.textContent=label;},1400);
    }catch(error){toast(error.message);}
  });
  $('#pix-payment-close').addEventListener('click',()=>{
    hideCheckout();
    document.querySelector('#acompanhar').scrollIntoView({behavior:'smooth'});
  });
  $$('input[name="fulfillment"]').forEach(input=>input.addEventListener('change',()=>{configureCheckout();}));
  $('input[name="pay_on_delivery"]').addEventListener('change',()=>{$('#payment-group').hidden=$('input[name="pay_on_delivery"]').checked;});
  $('input[name="cep"]').addEventListener('input',event=>{event.target.value=formatCep(event.target.value);});
  $('#lookup-cep').addEventListener('click',lookupCep);
  $('input[name="cep"]').addEventListener('keydown',event=>{if(event.key==='Enter'){event.preventDefault();lookupCep();}});
  $('#checkout-form').addEventListener('submit',async event=>{
    event.preventDefault();$('#checkout-alert').classList.remove('show');
    const form=new FormData(event.currentTarget);const payload=Object.fromEntries(form.entries());
    if(payload.fulfillment==='delivery'){
      buildAddress(event.currentTarget);
      payload.address=$('input[name="address"]',event.currentTarget).value;
    }
    payload.pay_on_delivery=form.has('pay_on_delivery');payload.items=cart.map(item=>({id:item.id,quantity:item.quantity}));
    payload.data_consent=form.has('data_consent');
    payload.account_session_required=Boolean(customerAuthState.authenticated);
    const submit=$('#place-order');submit.disabled=true;submit.textContent='Enviando pedido…';
    try{
      const result=await request('create',{method:'POST',body:payload});
      if(result.checkout_url){
        rememberCancelToken(result.code,result.cancel_token);
        window.location.assign(result.checkout_url);
        return;
      }
      rememberCancelToken(result.code,result.cancel_token);
      if(result.manual_pix){
        cart=[];persistCart();event.currentTarget.reset();
        $('#checkout-form').hidden=true;
        $('#pix-payment-panel').hidden=false;
        $('#checkout-kicker').textContent='PIX · CONFIRMAÇÃO MANUAL';
        $('#checkout-title').textContent='Pedido recebido';
        await renderPixPayment(result);
        $('#track-code').value=result.code;$('#track-result').innerHTML='';
        void trackOrder(result.code);
        toast('Pedido recebido. Envie o PIX e aguarde a conferência da loja.');
        if(!$('#admin-view').hidden&&adminSection==='orders')loadOrders();
        return;
      }
      cart=[];persistCart();hideCheckout();event.currentTarget.reset();
      $('#address-field').hidden=false;$('#address-field input').required=true;
      $('#track-code').value=result.code;$('#track-result').innerHTML='';toast('Pedido recebido! A cozinha já foi avisada.');
      document.querySelector('#acompanhar').scrollIntoView({behavior:'smooth'});setTimeout(()=>trackOrder(result.code),250);
      if(!$('#admin-view').hidden&&adminSection==='orders')loadOrders();
    }catch(error){
      showError(error.message);
      if(/estoque|esgotado|combo/i.test(error.message)){
        try{await refreshCatalog({fresh:true});}catch(refreshError){toast(refreshError.message);}
      }
    }
    finally{submit.disabled=false;submit.innerHTML='Fazer meu pedido <span>→</span>';}
  });
  $('#track-form').addEventListener('submit',event=>{event.preventDefault();trackOrder($('#track-code').value.trim().toUpperCase());});
  $('#track-result').addEventListener('click',async event=>{
    const button=event.target.closest('[data-cancel-order]');
    if(!button)return;
    const dialog=$('#cancel-order-dialog');
    const form=$('#cancel-order-form');
    form.dataset.admin='';
    form.elements.code.value=button.dataset.cancelOrder;
    dialog.showModal?dialog.showModal():dialog.setAttribute('open','');
  });
  $('#cancel-dialog-close').addEventListener('click',()=>$('#cancel-order-dialog').close());
  $('#cancel-dialog-back').addEventListener('click',()=>$('#cancel-order-dialog').close());
  $('#cancel-order-form').addEventListener('submit',async event=>{
    event.preventDefault();
    const form=event.currentTarget;
    const submit=$('button[type="submit"]',form);
    submit.disabled=true;
    try{
      const code=form.elements.code.value;
      let paymentActionRequired=false;
      if(form.dataset.admin==='1'){
        const result=await request('update-status',{method:'POST',body:{code,status:'Cancelado',reason:form.elements.reason.value,details:form.elements.details.value}});
        paymentActionRequired=Boolean(result.payment_action_required);
        form.dataset.admin='';
      }else{
        const result=await request('cancel-order',{method:'POST',body:{code,cancel_token:cancelTokens()[code]||'',reason:form.elements.reason.value,details:form.elements.details.value}});
        paymentActionRequired=Boolean(result.payment_action_required);
      }
      $('#cancel-order-dialog').close();
      form.reset();
      toast(paymentActionRequired?'Pedido cancelado. A loja precisa verificar o pagamento ou eventual estorno.':'Pedido cancelado e registrado.');
      await trackOrder(code);
    }catch(error){toast(error.message);}
    finally{submit.disabled=false;}
  });
  $('#privacy-policy-open').addEventListener('click',event=>{
    event.preventDefault();
    const dialog=$('#privacy-dialog');
    dialog.showModal?dialog.showModal():dialog.setAttribute('open','');
  });
  $('#privacy-policy-close').addEventListener('click',()=>$('#privacy-dialog').close());

  function closeAdminView(){
    const url=new URL(window.location.href);
    url.searchParams.delete('admin');
    window.history.replaceState(null,'',`${url.pathname}${url.search}${url.hash}`);
    $('#admin-view').hidden=true;
    document.body.style.overflow='';
    window.scrollTo({top:0,behavior:'smooth'});
    if(!catalogLoaded){
      initializeCatalog();
      checkCustomerSession();
    }
  }

  async function checkAdmin(){
    let authCheckFailed=false;
    try{authState=await request('auth-me',{timeoutMs:API_STARTUP_TIMEOUT_MS});}
    catch{authCheckFailed=true;authState={authenticated:false,configured:false};}
    renderAdminProfile(authState.authenticated?authState.user:null);
    const content=$('#admin-content'),login=$('#admin-login');
    content.hidden=!authState.authenticated;
    login.hidden=authState.authenticated;
    updateAdminNavigation();
    const loginAvailable=Boolean(authState.configured&&!authState.setup_required);
    $('#admin-login-form').hidden=false;
    $('#admin-login-title').textContent='Entrar no painel';
    $('#admin-auth-message').textContent=authCheckFailed
      ?'Não foi possível verificar o acesso agora. Tente novamente ou procure o suporte.'
      :loginAvailable
        ?'Use seu e-mail ou nome de usuário e senha.'
        :'A primeira conta administrativa deve ser criada no terminal do servidor.';
    $('#admin-logout').hidden=!authState.authenticated;
  }
  function renderAdminProfile(user){
    const profile=$('#admin-user-profile');
    profile.hidden=!user;
    if(!user)return;
    $('#admin-user-name').textContent=user.name||'Equipe';
    const avatar=$('#admin-user-avatar');
    const fallback=$('#admin-user-avatar-fallback');
    avatar.hidden=!user.avatar_data;
    fallback.hidden=Boolean(user.avatar_data);
    fallback.textContent=userInitials(user.name);
    if(user.avatar_data)avatar.src=user.avatar_data;else avatar.removeAttribute('src');
  }
  async function checkCustomerSession(){
    const nameInput=$('input[name="customer_name"]');
    const phoneInput=$('input[name="phone"]');
    const notice=$('#checkout-account-notice');
    try{
      customerAuthState=await request('customer-auth-me',{timeoutMs:API_STARTUP_TIMEOUT_MS});
      if(customerAuthState.csrf_token)authState.csrf_token=customerAuthState.csrf_token;
      if(customerAuthState.authenticated&&customerAuthState.user){
        nameInput.value=customerAuthState.user.name;
        phoneInput.value=customerAuthState.user.phone;
        nameInput.readOnly=true;
        phoneInput.readOnly=true;
        notice.hidden=false;
      }else{
        nameInput.readOnly=false;
        phoneInput.readOnly=false;
        notice.hidden=true;
      }
    }catch{
      customerAuthState={authenticated:false,user:null};
      nameInput.readOnly=false;
      phoneInput.readOnly=false;
      notice.hidden=true;
    }
  }
  $('#admin-login-form').addEventListener('submit',async event=>{
    event.preventDefault();
    if(adminAuthCheckPending)return;
    const form=event.currentTarget;
    const submit=$('#admin-login-submit');
    const error=$('#admin-login-error');
    error.textContent='';
    submit.disabled=true;
    submit.textContent='Entrando…';
    try{
      const data=new FormData(form);
      if(pendingAdminMfa){
        await request('mfa-login',{method:'POST',body:{code:data.get('mfa_code')}});
      }else{
        const result=await request('login',{method:'POST',body:{identifier:data.get('identifier'),password:data.get('password')}});
        if(result.mfa_required){
          pendingAdminMfa=true;
          $('#admin-mfa-field').hidden=false;
          form.elements.identifier.readOnly=true;
          form.elements.password.disabled=true;
          form.elements.mfa_code.required=true;
          form.elements.mfa_code.focus();
          submit.disabled=false;
          submit.innerHTML='Confirmar MFA <span>→</span>';
          return;
        }
      }
      pendingAdminMfa=false;
      $('#admin-mfa-field').hidden=true;
      form.elements.identifier.readOnly=false;
      form.elements.password.disabled=false;
      form.elements.mfa_code.required=false;
      form.reset();
      await checkAdmin();
      if(authState.authenticated)setAdminSection('orders');
    }catch(loginError){
      error.textContent=loginError.message;
    }finally{
      submit.disabled=false;
      submit.innerHTML=pendingAdminMfa?'Confirmar MFA <span>→</span>':'Entrar <span>→</span>';
    }
  });
  $('#admin-logout').addEventListener('click',async()=>{
    try{
      await request('logout',{method:'POST',body:{}});
      authState={authenticated:false,configured:authState.configured,user:null};
      closeAdminView();
    }catch(error){toast(error.message);}
  });
  $('#admin-close').addEventListener('click',closeAdminView);
  $('#admin-login-back').addEventListener('click',closeAdminView);
  const adminNavigation=$('#admin-navigation');
  const adminNavigationToggle=$('#admin-nav-toggle');
  adminNavigationToggle.addEventListener('click',()=>{
    const isOpen=adminNavigationToggle.getAttribute('aria-expanded')==='true';
    adminNavigationToggle.setAttribute('aria-expanded',String(!isOpen));
    adminNavigation.classList.toggle('is-open',!isOpen);
  });
  $$('.admin-navigation-tab').forEach(button=>button.addEventListener('click',()=>{
    setAdminSection(button.dataset.adminSection);
    adminNavigationToggle.setAttribute('aria-expanded','false');
    adminNavigation.classList.remove('is-open');
  }));
  $('#refresh-orders').addEventListener('click',loadOrders);
  $$('.admin-tab').forEach(tab=>tab.addEventListener('click',()=>{adminFilter=tab.dataset.adminFilter;$$('.admin-tab').forEach(other=>other.classList.toggle('active',other===tab));loadOrders();}));
  $('#admin-orders').addEventListener('change',async event=>{
    const select=event.target;
    if(select.dataset.statusCode){
      if(select.value==='Cancelado'){
        const dialog=$('#cancel-order-dialog');
        const form=$('#cancel-order-form');
        form.dataset.admin='1';
        form.elements.code.value=select.dataset.statusCode;
        dialog.showModal?dialog.showModal():dialog.setAttribute('open','');
        select.value='Recebido';
      }else{
        try{await request('update-status',{method:'POST',body:{code:select.dataset.statusCode,status:select.value}});toast(`Pedido ${select.dataset.statusCode} atualizado.`);loadOrders();}catch(error){toast(error.message);loadOrders();}
      }
    }
    if(select.dataset.paymentCode){try{await request('update-payment',{method:'POST',body:{code:select.dataset.paymentCode,status:select.value}});toast('Pagamento atualizado.');loadOrders();}catch(error){toast(error.message);}}
  });
  $('#admin-orders').addEventListener('click',async event=>{
    const printWhatsapp=event.target.closest('[data-print-whatsapp]');
    if(printWhatsapp){
      try{
        const data=await request('whatsapp-events');
        const item=(data.events||[]).find(event=>Number(event.id)===Number(printWhatsapp.dataset.printWhatsapp));
        if(item){printWhatsappEvent(item);await request('mark-whatsapp-printed',{method:'POST',body:{id:item.id}});loadOrders();}
      }catch(error){toast(error.message);}
      return;
    }
    const deleteWhatsapp=event.target.closest('[data-delete-whatsapp]');
    if(deleteWhatsapp){
      if(!window.confirm('Excluir esta mensagem recebida pelo WhatsApp?'))return;
      try{await request('delete-whatsapp-event',{method:'POST',body:{id:Number(deleteWhatsapp.dataset.deleteWhatsapp)}});toast('Mensagem do WhatsApp excluída.');loadOrders();}catch(error){toast(error.message);}
      return;
    }
    const paid=event.target.closest('[data-mark-paid]');
    if(paid){
      try{await request('update-payment',{method:'POST',body:{code:paid.dataset.markPaid,status:'Confirmado'}});toast('Pagamento marcado como confirmado.');loadOrders();}catch(error){toast(error.message);}
      return;
    }
    const print=event.target.closest('[data-print-order]');
    if(print){
      try{
        const archived=print.closest('.admin-order').classList.contains('archived');
        const data=await request('orders',{query:archived?'&archived=1':''});
        const order=data.orders.find(item=>item.code===print.dataset.printOrder);
        if(order){printOrder(order);await request('mark-printed',{method:'POST',body:{code:order.code}});loadOrders();}
      }catch(error){toast(error.message);}
      return;
    }
    const remove=event.target.closest('[data-delete-order]');
    if(remove){
      if(!window.confirm(`Arquivar o pedido cancelado ${remove.dataset.deleteOrder}? Ele sairá da fila principal, mas o histórico será mantido para consulta e retenção LGPD.`))return;
      try{await request('delete-order',{method:'POST',body:{code:remove.dataset.deleteOrder}});toast('Pedido arquivado; histórico preservado.');loadOrders();}catch(error){toast(error.message);}
      return;
    }
    const restore=event.target.closest('[data-restore-order]');
    if(restore){
      try{await request('restore-order',{method:'POST',body:{code:restore.dataset.restoreOrder}});toast('Pedido restaurado.');loadOrders();}catch(error){toast(error.message);}
    }
  });

  $('#add-product').addEventListener('click',()=>editProduct());
  $('#toggle-stock-history').addEventListener('click',async event=>{
    const history=$('#stock-history');
    history.hidden=!history.hidden;
    event.currentTarget.textContent=history.hidden?'Ver histórico de estoque':'Fechar histórico';
    event.currentTarget.setAttribute('aria-expanded',String(!history.hidden));
    if(!history.hidden)await loadStockMovements();
  });
  $('#cancel-product-edit').addEventListener('click',()=>{$('#product-editor').hidden=true;});
  $('#product-editor').elements.is_combo.addEventListener('change',()=>{
    const form=$('#product-editor');
    if(form.elements.is_combo.value==='1'&&!form.elements.category.value.trim())form.elements.category.value='Combos';
    updateProductEditorType();
  });
  $('#product-editor').elements.stock_managed.addEventListener('change',updateProductEditorType);
  $('#clear-product-editor').addEventListener('click',()=>{
    const form=$('#product-editor');
    form.reset();
    form.elements.id.value='';
    form.elements.sort_order.value=products.length;
    form.elements.active.checked=true;
    form.elements.stock_managed.checked=true;
    form.elements.stock_quantity.value=0;
    updateProductEditorType();
    renderComboComponentRows();
  });
  $('#add-combo-component').addEventListener('click',()=>{
    const current=readComboComponents();
    current.push({product_id:'',quantity:1});
    renderComboComponentRows(current);
  });
  $('#combo-component-rows').addEventListener('click',event=>{
    const remove=event.target.closest('[data-remove-combo-component]');
    if(!remove)return;
    remove.closest('.combo-component-row').remove();
    if(!$$('.combo-component-row',$('#combo-component-rows')).length)renderComboComponentRows();
  });
  $('#product-editor').addEventListener('submit',async event=>{
    event.preventDefault();const form=event.currentTarget;
    try{
      const price=centsFromInput(form.elements.price.value);
      const isCombo=form.elements.is_combo.value==='1';
      await request('save-product',{method:'POST',body:{id:form.elements.id.value||null,name:form.elements.name.value.trim(),category:form.elements.category.value.trim(),description:form.elements.description.value.trim(),price_cents:price,image_url:form.elements.image_url.value.trim(),sort_order:Number(form.elements.sort_order.value)||0,active:form.elements.active.checked,is_combo:isCombo,stock_managed:!isCombo&&form.elements.stock_managed.checked,stock_quantity:form.elements.stock_managed.checked?Number(form.elements.stock_quantity.value):null,stock_alert_threshold:Number(form.elements.stock_alert_threshold.value),stock_reason:form.elements.stock_reason.value.trim(),components:isCombo?readComboComponents():[]}});
      form.hidden=true;toast('Produto salvo no cardápio.');await refreshCatalog({fresh:true});await loadAdminProducts();
    }catch(error){toast(error.message);}
  });
  $('#admin-products').addEventListener('click',async event=>{
    const sale=event.target.closest('[data-whatsapp-sale]');const duplicate=event.target.closest('[data-duplicate-product]');const edit=event.target.closest('[data-edit-product]');const toggle=event.target.closest('[data-toggle-product]');const remove=event.target.closest('[data-delete-product]');
    if(sale){
      const product=adminProducts.find(item=>Number(item.id)===Number(sale.dataset.whatsappSale));
      if(!product)return;
      const input=window.prompt(`Quantas unidades de ${product.name} foram vendidas pelo WhatsApp?`,'1');
      if(input===null)return;
      const quantity=Number(input.trim());
      if(!Number.isSafeInteger(quantity)||quantity<1||quantity>1000){toast('Informe uma quantidade inteira entre 1 e 1.000.');return;}
      sale.disabled=true;
      try{
        await request('whatsapp-sale',{method:'POST',body:{product_id:product.id,quantity}});
        toast(`Venda de ${quantity}× ${product.name} registrada e estoque atualizado.`);
        await refreshCatalog({fresh:true});
        await loadAdminProducts();
      }catch(error){toast(error.message);}
      finally{if(sale.isConnected)sale.disabled=false;}
      return;
    }
    if(duplicate){const product=adminProducts.find(item=>Number(item.id)===Number(duplicate.dataset.duplicateProduct));if(product)editProduct(product,{duplicate:true});return;}
    if(edit){const product=adminProducts.find(item=>Number(item.id)===Number(edit.dataset.editProduct));if(product)editProduct(product);return;}
    if(remove){
      const product=adminProducts.find(item=>Number(item.id)===Number(remove.dataset.deleteProduct));
      if(!product||!window.confirm(`Excluir ${product.name}? Produtos usados em pedidos ou combos não podem ser apagados.`))return;
      try{await request('delete-product',{method:'POST',body:{id:product.id}});toast('Produto excluído.');await refreshCatalog({fresh:true});await loadAdminProducts();}catch(error){toast(error.message);}
      return;
    }
    if(toggle){
      try{
        const product=adminProducts.find(item=>Number(item.id)===Number(toggle.dataset.toggleProduct));if(!product)return;
        await request('save-product',{method:'POST',body:{id:product.id,name:product.name,category:product.category,description:product.description,price_cents:Number(product.price_cents),image_url:product.image_url,sort_order:Number(product.sort_order),active:!Number(product.active),is_combo:Boolean(Number(product.is_combo)),stock_managed:product.stock_quantity!==null,stock_quantity:product.stock_quantity,stock_alert_threshold:Number(product.stock_alert_threshold??5),components:product.components}});
        toast(Number(product.active)?'Produto pausado.':'Produto publicado.');await refreshCatalog({fresh:true});await loadAdminProducts();
      }catch(error){toast(error.message);}
    }
  });
  $('#settings-form').addEventListener('submit',async event=>{
    event.preventDefault();const form=event.currentTarget;const status=$('#settings-save-status');status.textContent='Salvando…';
    const payload={};
    for(const key of ['store_name','tagline','phone','whatsapp_phone'])payload[key]=form.elements[key].value.trim();
    for(const key of ['pix_key','pix_receiver_name','pix_merchant_city'])payload[key]=form.elements[key].value.trim();
    payload.opening_schedule=readOpeningSchedule(form);
    payload.printer_paper_width_mm=Number(form.elements.printer_paper_width_mm.value);
    payload.printer_auto_print=form.elements.printer_auto_print.checked;
    for(const key of ['is_open','delivery_enabled','pickup_enabled','pix_enabled','card_enabled','cash_enabled','pay_on_delivery_enabled'])payload[key]=form.elements[key].checked;
    payload.payment_provider=form.elements.payment_provider_enabled.checked?'mercado_pago':'none';
    payload.payment_sandbox=form.elements.payment_sandbox.checked;
    for(const key of ['mercado_pago_access_token','mercado_pago_public_key','mercado_pago_webhook_secret']){
      if(form.elements[key].value.trim())payload[key]=form.elements[key].value.trim();
    }
    payload.clear_mercado_pago_credentials=form.elements.clear_mercado_pago_credentials.checked;
    payload.delivery_fee_cents=centsFromInput(form.elements.delivery_fee.value);
    payload.minimum_order_cents=centsFromInput(form.elements.minimum_order.value);
    payload.customer_data_retention_days=Number(form.elements.customer_data_retention_days.value)||365;
    try{
      const data=await request('save-settings',{method:'POST',body:payload});
      applyStoreSettings(data.settings);
      setPrinterSettings(data.settings);
      form.elements.printer_paper_width_mm.value=String(printerSettings.paperWidthMm);
      form.elements.printer_auto_print.checked=printerSettings.autoPrint;
      if(catalogLoaded)saveCatalogCache({products,settings:publicStoreSettings(store)});
      for(const key of ['mercado_pago_access_token','mercado_pago_public_key','mercado_pago_webhook_secret'])form.elements[key].value='';
      form.elements.clear_mercado_pago_credentials.checked=false;
      status.textContent='Dados salvos. Sincronizando o catálogo…';
      try{
        await refreshCatalog({fresh:true});
        status.textContent='Configurações salvas e aplicadas ao site.';
        toast('Configurações da loja atualizadas.');
      }catch(refreshError){
        status.textContent=`Dados salvos, mas não foi possível sincronizar o catálogo: ${refreshError.message}`;
        toast(refreshError.message);
      }
    }catch(error){status.textContent=error.message;toast(error.message);}
  });
  $('#store-logo-file').addEventListener('change',event=>{
    const file=event.target.files?.[0];
    if(!file)return;
    const preview=$('#store-logo-preview');
    preview.src=URL.createObjectURL(file);
    preview.hidden=false;
    $('#logo-upload-status').textContent='Prévia local; envie para publicar.';
  });
  $('#upload-store-logo').addEventListener('click',async()=>{
    const input=$('#store-logo-file');
    const file=input.files?.[0];
    if(!file){toast('Selecione uma imagem para o logo.');return;}
    const upload=new FormData();
    upload.append('logo',file);
    const status=$('#logo-upload-status');
    status.textContent='Enviando…';
    try{
      const data=await request('upload-logo',{method:'POST',body:upload});
      applyStoreSettings(data.settings);
      if(catalogLoaded)saveCatalogCache({products,settings:publicStoreSettings(store)});
      const preview=$('#store-logo-preview');
      preview.src=imageSource(data.logo_url);
      preview.hidden=false;
      input.value='';
      status.textContent='Logo enviado e publicado.';
      toast('Logo da loja atualizado.');
    }catch(error){
      status.textContent=error.message;
      toast(error.message);
    }
  });
  $('#printer-test-button').addEventListener('click',printPrinterTest);

  $('#apply-data-retention').addEventListener('click',async()=>{
    if(!window.confirm('Anonimizar os dados pessoais cuja retenção já venceu? Pedidos e cancelamentos serão preservados.'))return;
    try{
      const data=await request('apply-data-retention',{method:'POST',body:{}});
      toast(`${data.customers_anonymized} cadastro(s) anonimizado(s).`);
      await loadOrders();
    }catch(error){toast(error.message);}
  });

  $('#password-change-form').addEventListener('submit',async event=>{
    event.preventDefault();
    const form=event.currentTarget;
    const status=$('#password-change-status');
    try{
      await request('change-password',{method:'POST',body:{current_password:form.elements.current_password.value,password:form.elements.new_password.value,new_password:form.elements.new_password.value}});
      form.reset();
      status.textContent='Senha atualizada.';
      toast('Senha atualizada com sucesso.');
    }catch(error){status.textContent=error.message;toast(error.message);}
  });

  $('#mfa-setup-button').addEventListener('click',async()=>{
    try{
      const data=await request('mfa-setup',{method:'POST',body:{}});
      $('#mfa-setup').hidden=false;
      $('#mfa-secret').textContent=data.secret;
      $('#mfa-qrcode').innerHTML='';
      const QRCode=await loadQrCodeLibrary();
      new QRCode($('#mfa-qrcode'),{text:data.uri,width:180,height:180,colorDark:'#171714',colorLight:'#fffdf8',correctLevel:QRCode.CorrectLevel.M});
      $('#mfa-enable-button').hidden=false;
    }catch(error){toast(error.message);}
  });
  $('#mfa-enable-button').addEventListener('click',async()=>{
    try{
      await request('mfa-enable',{method:'POST',body:{code:$('#mfa-code').value.trim()}});
      toast('MFA ativado.');
      await loadMfaStatus();
    }catch(error){toast(error.message);}
  });
  $('#mfa-disable-button').addEventListener('click',async()=>{
    try{await request('mfa-disable',{method:'POST',body:{}});toast('MFA desativado.');await loadMfaStatus();}catch(error){toast(error.message);}
  });

  $('#add-admin-user').addEventListener('click',()=>{
    const form=$('#admin-user-editor');form.reset();form.hidden=false;form.elements.id.value='';
    setAvatarEditor(form);
    form.elements.username.required=true;
    form.elements.role.disabled=false;
    form.elements.role.value='attendant';
    $('#admin-permissions-field').hidden=false;
    $('#admin-password-field').hidden=false;
    $('#admin-password-field').innerHTML='Senha inicial<input name="password" type="password" minlength="12" autocomplete="new-password" required>';
    setAdminRolePermissions(form);
  });
  function setAdminRolePermissions(form){
    const role=form.elements.role.value;
    const presets={
      administrator:['orders','products','delivery'],
      manager:['orders','products'],
      attendant:['orders'],
      inventory:['products'],
      delivery_ops:['orders','delivery']
    };
    const permissions=form.querySelectorAll('input[name="permissions"]');
    permissions.forEach(input=>{
      if(presets[role])input.checked=presets[role].includes(input.value);
      input.disabled=Boolean(presets[role])||role==='owner';
    });
  }
  $('#admin-user-editor').elements.role.addEventListener('change',event=>{
    setAdminRolePermissions(event.currentTarget.form);
  });
  bindAvatarEditor($('#admin-user-editor'));
  bindAvatarEditor($('#delivery-user-editor'));
  $('#cancel-admin-user').addEventListener('click',()=>{$('#admin-user-editor').hidden=true;});
  $('#admin-user-editor').addEventListener('submit',async event=>{
    event.preventDefault();const form=event.currentTarget;
    try{
      await request('admin-users',{method:'POST',body:{id:form.elements.id.value||null,name:form.elements.name.value.trim(),email:form.elements.email.value.trim(),username:form.elements.username.value.trim(),password:form.elements.password.value,avatar_data:form.elements.avatar_data.value,active:form.elements.active.checked,role:form.elements.role.value,permissions:Array.from(form.querySelectorAll('input[name="permissions"]:checked')).map(input=>input.value)}});
      if(Number(form.elements.id.value)===Number(authState.user?.id)){
        authState.user={...authState.user,name:form.elements.name.value.trim(),avatar_data:form.elements.avatar_data.value};
        renderAdminProfile(authState.user);
      }
      form.hidden=true;toast('Conta administrativa salva.');await loadAdminUsers();await loadAdminAudit();
    }catch(error){toast(error.message);}
  });
  $('#admin-user-list').addEventListener('click',async event=>{
    const edit=event.target.closest('[data-edit-admin]');
    const toggle=event.target.closest('[data-toggle-admin]');
    const remove=event.target.closest('[data-delete-admin]');
    if(edit){
      try{
        const data=await request('admin-users');
        const user=data.users.find(item=>Number(item.id)===(Number(edit.dataset.editAdmin)));
        if(!user)return;
        const form=$('#admin-user-editor');form.hidden=false;form.elements.id.value=user.id;form.elements.name.value=user.name;form.elements.email.value=user.email;form.elements.username.value=user.username||'';form.elements.username.required=!user.username;form.elements.password.value='';form.elements.active.checked=Boolean(Number(user.active));
        setAvatarEditor(form,user.avatar_data||'');
        form.elements.role.value=user.role||'custom';
        form.elements.role.disabled=user.role==='owner';
        $('#admin-permissions-field').hidden=user.role==='owner';
        form.querySelectorAll('input[name="permissions"]').forEach(input=>{input.checked=Boolean(Number(user['can_manage_'+input.value]));});
        setAdminRolePermissions(form);
        $('#admin-password-field').hidden=false;
        $('#admin-password-field').innerHTML='Nova senha <span class="optional">(deixe em branco para manter)</span><input name="password" type="password" minlength="12" autocomplete="new-password">';
      }catch(error){toast(error.message);}
    }
    if(toggle){
      try{
        const data=await request('admin-users');
        const user=data.users.find(item=>Number(item.id)===(Number(toggle.dataset.toggleAdmin)));
        if(!user)return;
        const permissions=['orders','products','delivery'].filter(permission=>Boolean(Number(user['can_manage_'+permission])));
        await request('admin-users',{method:'POST',body:{id:user.id,name:user.name,email:user.email,username:user.username||'',password:'',active:!Number(user.active),role:user.role,permissions}});
        toast(Number(user.active)?'Conta bloqueada.':'Conta desbloqueada.');
        await loadAdminUsers();await loadAdminAudit();
      }catch(error){toast(error.message);}
    }
    if(remove){
      try{
        const data=await request('admin-users');
        const user=data.users.find(item=>Number(item.id)===Number(remove.dataset.deleteAdmin));
        if(!user||!window.confirm(`Excluir permanentemente a conta de ${user.name}? Se houver histórico de convites ou entregas, será necessário apenas bloqueá-la.`))return;
        await request('delete-admin-user',{method:'POST',body:{id:user.id}});
        toast('Conta excluída.');
        await loadAdminUsers();await loadAdminAudit();
      }catch(error){toast(error.message);}
    }
  });
  $('#account-invite-form').addEventListener('submit',async event=>{
    event.preventDefault();
    const form=event.currentTarget;
    const status=$('#account-invite-status');
    status.textContent='Gerando convite…';
    $('#account-invite-result').hidden=true;
    try{
      const result=await request('create-account-invite',{method:'POST',body:{
        account_type:form.elements.account_type.value,
        email:form.elements.email.value.trim()
      }});
      $('#account-invite-url').value=result.invite_url;
      $('#account-invite-result').hidden=false;
      status.textContent=`Convite válido até ${new Date(result.expires_at*1000).toLocaleString('pt-BR')}. Envie o link somente à pessoa autorizada.`;
      form.elements.email.value='';
      await loadAdminAudit();
    }catch(error){status.textContent=error.message;}
  });
  $('#copy-account-invite').addEventListener('click',async()=>{
    const input=$('#account-invite-url');
    try{
      if(!navigator.clipboard)throw new Error('Selecione o link e copie manualmente.');
      await navigator.clipboard.writeText(input.value);
      toast('Link do convite copiado.');
    }catch(error){input.focus();input.select();toast(error.message);}
  });
  $('#cancel-delivery-user').addEventListener('click',()=>{$('#delivery-user-editor').hidden=true;});
  $('#delivery-user-editor').addEventListener('submit',async event=>{
    event.preventDefault();
    const form=event.currentTarget;
    try{
      await request('delivery-users',{method:'POST',body:{
        id:Number(form.elements.id.value),
        name:form.elements.name.value.trim(),
        email:form.elements.email.value.trim(),
        username:form.elements.username.value.trim(),
        avatar_data:form.elements.avatar_data.value,
        active:form.elements.active.checked
      }});
      form.hidden=true;
      toast('Dados do entregador atualizados.');
      await Promise.all([loadDeliveryUsers(),loadAdminDeliveries(),loadAdminAudit()]);
    }catch(error){toast(error.message);}
  });
  $('#delivery-user-list').addEventListener('click',async event=>{
    const edit=event.target.closest('[data-edit-delivery-user]');
    const button=event.target.closest('[data-toggle-delivery-user]');
    const remove=event.target.closest('[data-delete-delivery-user]');
    if(edit){
      try{
        const data=await request('delivery-users');
        const user=data.users.find(item=>Number(item.id)===Number(edit.dataset.editDeliveryUser));
        if(!user)return;
        const form=$('#delivery-user-editor');
        form.hidden=false;form.elements.id.value=user.id;form.elements.name.value=user.name;
        form.elements.email.value=user.email;form.elements.username.value=user.username;
        form.elements.active.checked=Boolean(Number(user.active));
        setAvatarEditor(form,user.avatar_data||'');
        form.scrollIntoView({behavior:'smooth',block:'start'});
      }catch(error){toast(error.message);}
      return;
    }
    if(remove){
      if(!window.confirm('Excluir permanentemente esta conta de entregador? Contas com entregas no histórico só podem ser bloqueadas.'))return;
      try{
        await request('delivery-users',{method:'POST',body:{id:Number(remove.dataset.deleteDeliveryUser),operation:'delete'}});
        toast('Conta de entregador excluída.');
        await Promise.all([loadDeliveryUsers(),loadAdminDeliveries(),loadAdminAudit()]);
      }catch(error){toast(error.message);}
      return;
    }
    if(!button)return;
    button.disabled=true;
    try{
      await request('delivery-users',{method:'POST',body:{id:Number(button.dataset.toggleDeliveryUser),active:button.dataset.active!=='1'}});
      toast(button.dataset.active==='1'?'Acesso do entregador bloqueado.':'Acesso do entregador desbloqueado.');
      await Promise.all([loadDeliveryUsers(),loadAdminDeliveries(),loadAdminAudit()]);
    }catch(error){toast(error.message);button.disabled=false;}
  });
  $('#delivery-assignment-list').addEventListener('change',async event=>{
    const select=event.target.closest('[data-assign-delivery]');
    if(!select)return;
    select.disabled=true;
    try{
      await request('assign-delivery',{method:'POST',body:{
        code:select.dataset.assignDelivery,
        delivery_user_id:select.value||null
      }});
      toast(select.value?'Pedido atribuído.':'Atribuição removida.');
      await loadAdminDeliveries();
    }catch(error){toast(error.message);select.disabled=false;}
  });
  $('#refresh-deliveries').addEventListener('click',loadAdminDeliveries);
  $$('[data-opening-day]').forEach(row=>{
    row.querySelector('input[type="checkbox"]').addEventListener('change',()=>updateOpeningScheduleRows($('#settings-form')));
  });

  async function init(){
    if(!isAdminMode){
      initializeCatalog();
      setupScrollMotion();
      try{authState=await request('auth-me',{timeoutMs:API_STARTUP_TIMEOUT_MS});}
      catch{authState={authenticated:false,configured:false};}
      await checkCustomerSession();
    }
    const params=new URLSearchParams(location.search);
    if(params.get('payment')==='return'){
      const code=params.get('code');
      if(code){$('#track-code').value=code;document.querySelector('#acompanhar')?.scrollIntoView({behavior:'smooth'});setTimeout(()=>trackOrder(code),350);}
      toast(params.get('status')==='failure'?'Pagamento não concluído.':'Retorno do pagamento recebido.');
    }
  }
  if(isAdminMode){document.addEventListener('DOMContentLoaded',async()=>{
    $('#admin-view').hidden=false;
    document.body.style.overflow='hidden';
    $('#admin-login').hidden=false;
    $('#admin-login-form').hidden=false;
    $('#admin-login-form').setAttribute('aria-busy','true');
    $('#admin-login-submit').disabled=true;
    $('#admin-auth-message').textContent='Verificando seu acesso…';
    adminAuthCheckPending=true;
    try{await checkAdmin();}
    finally{
      adminAuthCheckPending=false;
      $('#admin-login-form').removeAttribute('aria-busy');
      $('#admin-login-submit').disabled=false;
    }
    if(authState.authenticated)setAdminSection('orders');
  });}
  setInterval(()=>{
    if(authState.authenticated&&!$('#admin-view').hidden)loadOrders({render:false});
  },10000);
  setInterval(()=>{
    if(isAdminMode||!catalogLoaded)return;
    const wasOpen=Boolean(store.is_open);
    const isOpen=storeIsOpenNow();
    if(wasOpen===isOpen)return;
    store.is_open=isOpen;
    formatStore();
    configureCheckout();
  },30000);
  init();
})();
