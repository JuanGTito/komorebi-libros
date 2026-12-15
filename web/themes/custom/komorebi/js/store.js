(() => {
  'use strict';
  const $ = (s, root = document) => root.querySelector(s);
  const $$ = (s, root = document) => [...root.querySelectorAll(s)];
  const money = n => '$' + new Intl.NumberFormat('es-CO', { maximumFractionDigits: 0 }).format(n);
  let tokenPromise;
  async function api(url, data) {
    const options = { credentials: 'same-origin', headers: { Accept: 'application/json' } };
    if (data !== undefined) {
      tokenPromise ||= fetch('/api/komorebi/sesion', { credentials: 'same-origin', cache: 'no-store' }).then(async r => { if (!r.ok) throw Error('No se pudo iniciar la sesión.'); return (await r.json()).token; });
      options.method = 'POST';
      options.headers['Content-Type'] = 'application/json';
      options.headers['X-CSRF-Token'] = await tokenPromise;
      options.body = JSON.stringify(data);
    }
    const response = await fetch(url, options);
    const result = await response.json();
    if (!response.ok) throw Error(result.error || result.reply || 'No pudimos completar la solicitud. Inténtalo de nuevo.');
    return result;
  }
  let toastTimer;
  function toast(message, cart = false) {
    const box = $('.toast');
    box.replaceChildren(document.createTextNode(message));
    if (cart) { const a = document.createElement('a'); a.href = '/mi-carrito'; a.textContent = 'Ver carrito →'; box.append(a); }
    box.hidden = false; clearTimeout(toastTimer); toastTimer = setTimeout(() => box.hidden = true, 4500);
  }
  function updateCount(data) { $$('[data-cart-count]').forEach(el => el.textContent = data.count || 0); }
  let favorites = [];
  try { favorites = JSON.parse(localStorage.getItem('komorebi-favorites') || '[]'); if (!Array.isArray(favorites)) favorites = []; } catch { favorites = []; }
  function refreshFavorites() { $$('[data-favorite]').forEach(b => b.setAttribute('aria-pressed', String(favorites.includes(Number(b.dataset.favorite))))); }
  function openDialog(title, text) { const content = $('.dialog-content'); content.replaceChildren(); const h = document.createElement('h2'); h.textContent = title; content.append(h); if (text) { const p = document.createElement('p'); p.textContent = text; content.append(p); } $('#info-dialog').showModal(); return content; }
  async function showWishlist() {
    const content = openDialog('Tus historias guardadas.', favorites.length ? 'Tu próxima lectura puede estar aquí.' : 'Pulsa el corazón de cualquier libro para guardarlo aquí.');
    if (!favorites.length) return;
    try {
      const { products } = await api('/api/komorebi/catalogo');
      const matches = products.filter(b => favorites.includes(b.id));
      if (!matches.length) { const p = document.createElement('p'); p.textContent = 'Tus libros guardados ya no están disponibles en el catálogo.'; content.append(p); }
      matches.forEach(book => { const a = document.createElement('a'); a.className = 'wishlist-item'; a.href = book.url; const img = document.createElement('img'); img.src = book.cover_url; img.alt = ''; const name = document.createElement('span'); name.textContent = book.title; const author = document.createElement('small'); author.textContent = book.author + ' · ' + money(book.price); name.append(author); a.append(img, name); content.append(a); });
    } catch (e) { toast(e.message); }
  }
  async function mutateCart(button, data, reload = false) {
    button.disabled = true;
    try { const result = await api('/api/komorebi/carrito', data); updateCount(result); if (reload) location.reload(); else toast('Una nueva historia en tu carrito.', true); }
    catch (e) { toast(e.message); }
    finally { button.disabled = false; }
  }
  function initCatalog() {
    const section = $('[data-catalog]'); if (!section) return;
    const params = new URLSearchParams(location.search);
    const normalize = s => s.toLocaleLowerCase('es').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    const query = normalize(section.dataset.initialQuery || '');
    let category = section.dataset.initialCategory || '';
    let collection = params.get('coleccion') || 'todos';
    const cards = $$('[data-book]', section);
    const home = section.dataset.catalog !== 'true';
    const categoryFilter = $('#category-filter');
    if (categoryFilter) categoryFilter.value = category;
    if (query && $('#book-search')) $('#book-search').value = section.dataset.initialQuery;
    function filter() {
      let count = 0;
      cards.forEach(card => {
        let visible = (!query || normalize(card.dataset.title + ' ' + card.dataset.author + ' ' + card.dataset.category).includes(query)) && (!category || card.dataset.category === category);
        if (collection === 'ofertas') visible &&= card.dataset.badge.includes('%');
        if (collection === 'novedades') visible &&= card.dataset.badge === 'Nuevo';
        if (collection === 'vendidos') visible &&= ['Más vendido', 'Favorito'].includes(card.dataset.badge);
        if (visible) count++;
        card.hidden = !visible || (home && count > 6);
      });
      const counter = $('.results-count'); if (counter) counter.textContent = count + (count === 1 ? ' libro encontrado' : ' libros encontrados');
      $('.empty-results', section).hidden = count !== 0;
      $$('[data-collection]', section).forEach(b => b.classList.toggle('active', b.dataset.collection === collection));
    }
    $$('[data-collection]', section).forEach(button => button.addEventListener('click', () => { collection = button.dataset.collection; filter(); }));
    categoryFilter?.addEventListener('change', () => { category = categoryFilter.value; filter(); });
    $('#clear-filters')?.addEventListener('click', () => location.href = '/catalogo');
    $('#book-sort')?.addEventListener('change', e => {
      const sorted = [...cards].sort((a, b) => e.target.value === 'price-asc' ? Number(a.dataset.price) - Number(b.dataset.price) : e.target.value === 'price-desc' ? Number(b.dataset.price) - Number(a.dataset.price) : e.target.value === 'title' ? a.dataset.title.localeCompare(b.dataset.title, 'es') : Number(a.dataset.id) - Number(b.dataset.id));
      sorted.forEach(card => $('.book-grid', section).append(card));
    });
    filter();
  }
  function chatMessage(text, user = false) { const p = document.createElement('p'); p.className = 'chat-bubble' + (user ? ' user' : ''); p.textContent = text; $('.chat-messages').append(p); p.scrollIntoView({ block: 'nearest' }); return p; }
  function init() {
    refreshFavorites(); initCatalog();
    api('/api/komorebi/carrito').then(updateCount).catch(() => {});
    document.addEventListener('click', e => {
      const add = e.target.closest('[data-add]'); if (add) { const qty = Number($('#quantity')?.value || 1); mutateCart(add, { variation_id: Number(add.dataset.add), quantity: qty }); }
      const remove = e.target.closest('[data-remove]'); if (remove) mutateCart(remove, { item_id: Number(remove.dataset.remove), quantity: 0 }, true);
      const fav = e.target.closest('[data-favorite]'); if (fav) { const id = Number(fav.dataset.favorite); favorites = favorites.includes(id) ? favorites.filter(n => n !== id) : [...favorites, id]; try { localStorage.setItem('komorebi-favorites', JSON.stringify(favorites)); } catch { toast('Tu navegador no permite guardar favoritos.'); } refreshFavorites(); }
      if (e.target.closest('[data-show-wishlist]')) showWishlist();
      if (e.target.closest('[data-open-chat]')) { $('#chat-panel').hidden = false; $('#chat-input').focus(); }
      if (e.target.closest('[data-close-chat]')) { $('#chat-panel').hidden = true; $('.chat-launcher').focus(); }
      if (e.target.closest('[data-close-dialog]')) $('#info-dialog').close();
      if (e.target.closest('[data-open-help]')) openDialog('Cuidamos cada historia.', 'Komorebi está en modo de demostración. La política de entregas, tarifas, plazos y devoluciones se publicará antes de habilitar compras reales. Por ahora puedes explorar el catálogo, guardar favoritos y preparar tu carrito.');
    });
    $$('[data-cart-quantity]').forEach(select => select.addEventListener('change', () => mutateCart(select, { item_id: Number(select.dataset.cartQuantity), quantity: Number(select.value) }, true)));
    $('.chat-form')?.addEventListener('submit', async e => {
      e.preventDefault(); const input = $('#chat-input'); const message = input.value.trim(); if (!message) return;
      chatMessage(message, true); input.value = ''; const button = $('button', e.target); button.disabled = true; const pending = chatMessage('Buscando entre nuestras páginas…');
      try { const response = await api('/api/komorebi/chat', { message }); pending.textContent = response.reply; if (response.mode === 'n8n') $('.chat-note').textContent = 'Asistente conectado a n8n'; (response.products || []).forEach(book => { const a = document.createElement('a'); a.className = 'chat-product'; a.href = book.url; a.textContent = book.title + ' · ' + book.author + ' · ' + money(book.price) + ' →'; $('.chat-messages').append(a); a.scrollIntoView({ block: 'nearest' }); }); }
      catch (error) { pending.textContent = error.message; }
      finally { button.disabled = false; input.focus(); }
    });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') $('#chat-panel').hidden = true; });
    if (location.pathname === '/user/login') {
      const form = $('.user-login-form'); if (form) { const links = document.createElement('div'); links.className = 'user-page-links'; [['/user/register', 'Crear una cuenta'], ['/user/password', 'Recuperar contraseña']].forEach(([url, text]) => { const a = document.createElement('a'); a.href = url; a.textContent = text; links.append(a); }); form.append(links); }
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();

