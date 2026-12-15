<?php

namespace Drupal\komorebi_store\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Access\CsrfRequestHeaderAccessCheck;
use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\commerce_product\Entity\ProductVariation;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class StoreController extends ControllerBase {

  private static function metadata(ProductInterface $product): array {
    $meta = ['description' => $product->get('body')->value ?? ''];
    foreach (['author', 'category', 'cover', 'rating', 'reviews', 'badge', 'old_price', 'publisher', 'pages', 'format'] as $key) {
      $meta[$key] = $product->hasField('field_' . $key) ? ($product->get('field_' . $key)->value ?? '') : '';
    }
    $image = $product->hasField('field_cover_image') ? $product->get('field_cover_image')->entity : NULL;
    $meta['cover_url'] = $image ? \Drupal::service('file_url_generator')->generateString($image->getFileUri()) : '/themes/custom/komorebi/images/' . ($meta['cover'] ?: 'biblioteca.svg');
    return $meta;
  }

  public static function books(): array {
    $products = \Drupal::entityTypeManager()->getStorage('commerce_product')->loadByProperties(['status' => 1]);
    $books = [];
    foreach ($products as $product) {
      $variation = $product->getDefaultVariation();
      if (!$variation || !$variation->isPublished() || !$variation->getPrice()) { continue; }
      $meta = self::metadata($product);
      $books[] = [
        'id' => (int) $product->id(), 'variation_id' => (int) $variation->id(),
        'title' => $product->label(), 'price' => (float) $variation->getPrice()->getNumber(),
        'currency' => $variation->getPrice()->getCurrencyCode(),
        'url' => '/libro/' . $product->id(),
      ] + $meta;
    }
    return $books;
  }

  public function home(): array {
    return ['#theme' => 'komorebi_catalog', '#books' => self::books(), '#catalog' => FALSE,
      '#cache' => ['tags' => ['commerce_product_list'], 'contexts' => ['user.roles']]];
  }

  public function catalog(Request $request): array {
    return ['#theme' => 'komorebi_catalog', '#books' => self::books(), '#catalog' => TRUE,
      '#query' => mb_substr((string) $request->query->get('q', ''), 0, 120),
      '#category' => mb_substr((string) $request->query->get('categoria', ''), 0, 80),
      '#cache' => ['tags' => ['commerce_product_list'], 'contexts' => ['url.query_args']]];
  }

  public function book(ProductInterface $commerce_product): array {
    foreach (self::books() as $book) {
      if ($book['id'] === (int) $commerce_product->id()) {
        return ['#theme' => 'komorebi_book', '#book' => $book,
          '#related' => array_slice(array_values(array_filter(self::books(), fn($b) => $b['id'] !== $book['id'])), 0, 4),
          '#cache' => ['tags' => $commerce_product->getCacheTags()]];
      }
    }
    throw new NotFoundHttpException();
  }

  private function cartData(): array {
    $items = []; $total = 0; $order_id = NULL;
    foreach (\Drupal::service('commerce_cart.cart_provider')->getCarts() as $cart) {
      $order_id = $cart->id();
      foreach ($cart->getItems() as $item) {
        $variation = $item->getPurchasedEntity();
        if (!$variation) { continue; }
        $product = $variation->getProduct();
        $meta = $product ? self::metadata($product) : [];
        $line_total = (float) $item->getTotalPrice()->getNumber();
        $total += $line_total;
        $items[] = ['id' => (int) $item->id(), 'title' => $item->getTitle(),
          'quantity' => (int) $item->getQuantity(), 'total' => $line_total,
          'price' => (float) $item->getUnitPrice()->getNumber(),
          'url' => '/libro/' . $product?->id()] + $meta;
      }
    }
    return ['items' => $items, 'total' => $total, 'order_id' => $order_id,
      'count' => array_sum(array_column($items, 'quantity'))];
  }

  public function cart(): array {
    $data = $this->cartData();
    $gateway = $this->entityTypeManager()->getStorage('commerce_payment_gateway')->load('mercadopago');
    $mp = NULL;
    if ($gateway && $gateway->getPluginId() === 'komorebi_mercadopago') {
      $plugin = $gateway->getPlugin();
      $mp = ['ready' => $gateway->status() && $plugin->isConfigured(), 'test' => $plugin->getMode() === 'test'];
    }
    return ['#theme' => 'komorebi_cart', '#items' => $data['items'], '#total' => $data['total'],
      '#order_id' => $data['order_id'], '#mercadopago' => $mp, '#cache' => ['max-age' => 0]];
  }

  public function account(): array {
    $user = $this->currentUser();
    $storage = $this->entityTypeManager()->getStorage('commerce_order');
    $ids = $storage->getQuery()->accessCheck(TRUE)->condition('uid', $user->id())
      ->condition('state', 'draft', '<>')->sort('created', 'DESC')->range(0, 20)->execute();
    $orders = [];
    foreach ($storage->loadMultiple($ids) as $order) {
      $orders[] = ['number' => $order->getOrderNumber() ?: $order->id(),
        'date' => date('d/m/Y', $order->getCreatedTime()), 'state' => $order->getState()->getLabel(),
        'total' => $order->getTotalPrice() ? (float) $order->getTotalPrice()->getNumber() : 0];
    }
    return ['#theme' => 'komorebi_account', '#name' => $user->getDisplayName(), '#uid' => $user->id(), '#orders' => $orders,
      '#can_manage' => $user->hasPermission('administer commerce_product'), '#cache' => ['max-age' => 0]];
  }

  public function apiCatalog(Request $request): JsonResponse {
    $books = self::books();
    $q = mb_strtolower(mb_substr((string) $request->query->get('q', ''), 0, 120));
    if ($q !== '') {
      $books = array_values(array_filter($books, fn($b) => str_contains(mb_strtolower($b['title'] . ' ' . ($b['author'] ?? '') . ' ' . ($b['category'] ?? '')), $q)));
    }
    return new JsonResponse(['store' => 'Komorebi Libros', 'currency' => 'COP', 'count' => count($books), 'products' => $books]);
  }

  private function validToken(Request $request): bool {
    return \Drupal::csrfToken()->validate($request->headers->get('X-CSRF-Token', ''), CsrfRequestHeaderAccessCheck::TOKEN_KEY);
  }

  public function session(Request $request): JsonResponse {
    // Persist a session for anonymous shoppers before issuing a bound token.
    $request->getSession()->set('komorebi_shopper', TRUE);
    return new JsonResponse(['token' => \Drupal::csrfToken()->get(CsrfRequestHeaderAccessCheck::TOKEN_KEY)], 200,
      ['Cache-Control' => 'private, no-store']);
  }

  public function apiCart(Request $request): JsonResponse {
    if ($request->isMethod('GET')) {
      return new JsonResponse($this->cartData(), 200, ['Cache-Control' => 'private, no-store']);
    }
    if (!$this->validToken($request)) { return new JsonResponse(['error' => 'Actualiza la página e inténtalo de nuevo.'], 403); }
    $data = json_decode($request->getContent(), TRUE) ?: [];
    $manager = \Drupal::service('commerce_cart.cart_manager');
    $provider = \Drupal::service('commerce_cart.cart_provider');
    // Only items belonging to this visitor's carts can be changed.
    if (isset($data['item_id'])) {
      foreach ($provider->getCarts() as $cart) {
        foreach ($cart->getItems() as $item) {
          if ((int) $item->id() === (int) $data['item_id']) {
            $quantity = max(0, min(20, (int) ($data['quantity'] ?? 0)));
            if ($quantity === 0) { $manager->removeOrderItem($cart, $item); }
            else { $item->setQuantity($quantity); $manager->updateOrderItem($cart, $item); }
            return new JsonResponse($this->cartData(), 200, ['Cache-Control' => 'no-store']);
          }
        }
      }
      return new JsonResponse(['error' => 'El artículo no está en tu carrito.'], 404);
    }
    $variation = ProductVariation::load((int) ($data['variation_id'] ?? 0));
    if (!$variation || !$variation->isPublished() || !$variation->getProduct()?->isPublished()) {
      return new JsonResponse(['error' => 'Este libro no está disponible.'], 404);
    }
    $store = $variation->getProduct()->getStores()[0] ?? NULL;
    if (!$store) { return new JsonResponse(['error' => 'Tienda no disponible.'], 503); }
    $cart = $provider->getCart('default', $store) ?: $provider->createCart('default', $store);
    $quantity = max(1, min(20, (int) ($data['quantity'] ?? 1)));
    foreach ($cart->getItems() as $item) {
      if ((int) $item->getPurchasedEntityId() === (int) $variation->id() && (int) $item->getQuantity() + $quantity > 20) {
        return new JsonResponse(['error' => 'Máximo 20 unidades por libro.'], 422);
      }
    }
    $manager->addEntity($cart, $variation, $quantity);
    \Drupal::messenger()->deleteByType('status');
    return new JsonResponse($this->cartData(), 200, ['Cache-Control' => 'private, no-store']);
  }

  public function chat(Request $request): JsonResponse {
    if (!$this->validToken($request)) { return new JsonResponse(['error' => 'Actualiza la página para continuar.'], 403); }
    $flood = \Drupal::flood();
    $identifier = $request->getClientIp();
    if (!$flood->isAllowed('komorebi_chat', 20, 60, $identifier)) {
      return new JsonResponse(['error' => 'Espera un momento antes de enviar otro mensaje.'], 429);
    }
    $flood->register('komorebi_chat', 60, $identifier);
    $data = json_decode($request->getContent(), TRUE) ?: [];
    $message = mb_substr(trim((string) ($data['message'] ?? '')), 0, 1000);
    if ($message === '') { return new JsonResponse(['error' => 'Escribe tu consulta.'], 400); }
    $webhook = $this->config('komorebi_store.settings')->get('webhook_url');
    if ($webhook) {
      try {
        $response = \Drupal::httpClient()->post($webhook, [
          'json' => ['message' => $message, 'session_id' => hash('sha256', $request->getSession()->getId()),
            'store' => 'Komorebi Libros', 'products' => self::books()],
          'headers' => ['X-Komorebi-Secret' => (string) \Drupal::service('settings')->get('komorebi_n8n_secret', '')],
          'timeout' => 20, 'connect_timeout' => 5, 'allow_redirects' => FALSE,
        ]);
        $reply = json_decode((string) $response->getBody(), TRUE);
        if (!is_array($reply) || !is_string($reply['reply'] ?? NULL)) { throw new \UnexpectedValueException('Invalid webhook response'); }
        $ids = array_map('intval', is_array($reply['product_ids'] ?? NULL) ? $reply['product_ids'] : []);
        $products = array_slice(array_values(array_filter(self::books(), fn($b) => in_array($b['id'], $ids, TRUE))), 0, 5);
        return new JsonResponse(['reply' => mb_substr($reply['reply'], 0, 5000), 'products' => $products, 'mode' => 'n8n']);
      }
      catch (\Throwable $e) {
        \Drupal::logger('komorebi')->warning('No se pudo consultar el asistente n8n.');
        return new JsonResponse(['reply' => 'El asistente no está disponible ahora. Puedes explorar el catálogo o intentarlo de nuevo en unos minutos.', 'mode' => 'unavailable'], 503);
      }
    }
    $tokens = preg_split('/\s+/u', mb_strtolower($message));
    $scored = [];
    foreach (self::books() as $book) {
      $haystack = mb_strtolower($book['title'] . ' ' . $book['author'] . ' ' . $book['category']);
      $score = 0;
      foreach ($tokens as $token) { if (mb_strlen($token) > 3 && str_contains($haystack, $token)) { $score++; } }
      if ($score > 0) { $scored[] = ['score' => $score, 'book' => $book]; }
    }
    usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
    $matches = array_slice(array_column($scored, 'book'), 0, 3);
    $reply = $matches ? 'Encontré estas historias para ti:' : 'Soy el buscador local de Komorebi. Dime un título, autor o categoría (por ejemplo, Murakami, ficción o desarrollo personal). La conversación con IA estará disponible al conectar n8n.';
    return new JsonResponse(['reply' => $reply, 'products' => $matches, 'mode' => 'local']);
  }
}
