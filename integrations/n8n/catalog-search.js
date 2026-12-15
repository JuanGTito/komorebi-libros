// n8n Code node: run once for all items. Input comes from the authenticated webhook.
const body = $input.first().json.body || {};
const normalize = value => String(value || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
const tokens = normalize(body.message).split(/\s+/).filter(word => word.length > 3);
const products = Array.isArray(body.products) ? body.products : [];
const matches = products.map(product => ({
  product,
  score: tokens.reduce((score, word) => score + Number(normalize(product.title + ' ' + product.author + ' ' + product.category).includes(word)), 0),
})).filter(item => item.score > 0).sort((a, b) => b.score - a.score).slice(0, 3).map(item => item.product);
const reply = matches.length
  ? 'Encontré estas historias para ti: ' + matches.map(book => `${book.title}, de ${book.author} ($${Number(book.price).toLocaleString('es-CO')} COP)`).join('; ') + '.'
  : 'Estoy conectado al catálogo de Komorebi. Busca por título, autor o categoría; por ejemplo, Murakami, ficción o infantil.';
return [{ json: { reply, product_ids: matches.map(book => book.id) } }];
