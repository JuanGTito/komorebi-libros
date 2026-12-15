<?php

namespace Drupal\komorebi_mercadopago\Plugin\Commerce\PaymentGateway;

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_payment\Exception\PaymentGatewayException;
use Drupal\commerce_payment\Plugin\Commerce\PaymentGateway\OffsitePaymentGatewayBase;
use Drupal\commerce_price\Price;
use Drupal\commerce\Response\NeedsRedirectException;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\komorebi_mercadopago\MercadoPagoClient;
use Drupal\komorebi_mercadopago\PaymentVerifier;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Checkout Pro offsite gateway for the Colombia bookstore.
 *
 * @CommercePaymentGateway(
 *   id = "komorebi_mercadopago",
 *   label = @Translation("Komorebi · Mercado Pago Checkout Pro"),
 *   display_label = @Translation("Mercado Pago"),
 *   modes = {"test" = @Translation("Pruebas"), "live" = @Translation("Producción")},
 *   forms = {"offsite-payment" = "Drupal\komorebi_mercadopago\PluginForm\CheckoutProForm"},
 *   payment_method_types = {},
 *   requires_billing_information = TRUE
 * )
 */
final class MercadoPago extends OffsitePaymentGatewayBase {
  protected MercadoPagoClient $client;

  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->client = $container->get('komorebi_mercadopago.client');
    return $instance;
  }

  public function defaultConfiguration(): array { return ['public_base_url' => ''] + parent::defaultConfiguration(); }
  public function getDisplayLabel() { return parent::getDisplayLabel() . ($this->getMode() === 'test' ? ' · Pruebas' : ''); }
  public function isConfigured(): bool { return $this->client->ready($this->getMode(), $this->configuration['public_base_url']); }

  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildConfigurationForm($form, $form_state);
    $form['public_base_url'] = ['#type' => 'url', '#title' => $this->t('Origen público HTTPS de la tienda'),
      '#default_value' => $this->configuration['public_base_url'],
      '#description' => $this->t('Ejemplo: https://libros.ejemplo.com, sin rutas. Mercado Pago no puede notificar a localhost. Se puede guardar vacío mientras preparas la conexión.')];
    $mode = $this->getMode();
    $form['credentials_status'] = ['#type' => 'item', '#title' => $this->t('Credenciales del modo guardado'),
      '#plain_text' => ($mode === 'live' ? 'Producción' : 'Pruebas') . ' · Access Token: ' . ($this->client->secret($mode, 'access_token') !== '' ? 'configurado' : 'pendiente') . ' · Firma webhook: ' . ($this->client->secret($mode, 'webhook_secret') !== '' ? 'configurada' : 'pendiente')];
    $form['private_help'] = ['#type' => 'item', '#plain_text' => 'Las claves se configuran en private/mercadopago.local.php o en variables MERCADOPAGO_TEST_ACCESS_TOKEN / MERCADOPAGO_TEST_WEBHOOK_SECRET (LIVE para producción). Nunca se exportan con la configuración Drupal. El modo prueba usa sandbox_init_point.'];
    $form['notify_help'] = ['#type' => 'item', '#title' => $this->t('Webhook de pagos'),
      '#plain_text' => rtrim($this->configuration['public_base_url'] ?: 'https://TU-DOMINIO', '/') . '/payment/notify/' . ($this->parentEntity?->id() ?: 'mercadopago')];
    return $form;
  }

  public function validateConfigurationForm(array &$form, FormStateInterface $form_state): void {
    parent::validateConfigurationForm($form, $form_state);
    $values = $form_state->getValue($form['#parents']);
    $origin = rtrim(trim((string) ($values['public_base_url'] ?? '')), '/');
    if ($origin !== '' && !MercadoPagoClient::validOrigin($origin)) {
      $form_state->setError($form['public_base_url'], $this->t('Usa un origen HTTPS público, sin credenciales, ruta, consulta ni fragmento.'));
    }
    $mode = $values['mode'] ?? 'test';
    if ($mode === 'live' && !$this->client->ready('live', $origin)) {
      $form_state->setError($form['mode'], $this->t('Para producción debes configurar primero la URL HTTPS, el Access Token LIVE y la firma webhook LIVE.'));
    }
  }

  public function submitConfigurationForm(array &$form, FormStateInterface $form_state): void {
    $values = $form_state->getValue($form['#parents']);
    parent::submitConfigurationForm($form, $form_state);
    $this->configuration['public_base_url'] = rtrim(trim((string) ($values['public_base_url'] ?? '')), '/');
  }

  private function publicUrl(string $url): string {
    $parts = parse_url($url);
    return rtrim($this->configuration['public_base_url'], '/') . ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
  }

  /** Creates/reuses a preference for the server-calculated order total. */
  public function checkoutUrl(OrderInterface $order, string $return_url, string $cancel_url): string {
    if (!$this->parentEntity->status() || !$this->isConfigured()) { throw new PaymentGatewayException('Mercado Pago está pendiente de configuración.'); }
    $amount = $order->getTotalPrice();
    if (!$amount || $amount->getCurrencyCode() !== 'COP' || !$amount->isPositive() || !$order->hasItems()
      || !$order->getBalance()->equals($amount) || $order->getState()->getId() !== 'draft') {
      throw new PaymentGatewayException('El pedido no está disponible para pagar en Mercado Pago.');
    }
    $snapshot = $order->getData('komorebi_mp', []);
    $fingerprint = hash('sha256', $amount->getNumber() . '|COP|' . $this->getMode() . '|' . $this->configuration['public_base_url']);
    if (($snapshot['fingerprint'] ?? '') !== $fingerprint || ($snapshot['expires'] ?? 0) < time()) {
      $snapshot = ['fingerprint' => $fingerprint, 'attempt' => \Drupal::service('uuid')->generate(),
        'amount' => $amount->getNumber(), 'currency' => 'COP', 'mode' => $this->getMode(), 'expires' => time() + 21600];
    }
    if (!empty($snapshot['checkout_url'])) { return $snapshot['checkout_url']; }
    // Persist the same attempt before calling the provider, including on retry.
    $order->setData('komorebi_mp', $snapshot)->save();
    $payload = [
      'external_reference' => $order->uuid(),
      'items' => [['id' => $order->uuid(), 'title' => 'Libros · Komorebi pedido ' . $order->id(), 'quantity' => 1,
        'description' => mb_substr(implode(', ', array_map(fn($item) => $item->getTitle(), $order->getItems())), 0, 256),
        'currency_id' => 'COP', 'unit_price' => (float) $amount->getNumber()]],
      'payer' => ['email' => $order->getEmail()],
      'back_urls' => ['success' => $this->publicUrl($return_url), 'pending' => $this->publicUrl($return_url), 'failure' => $this->publicUrl($cancel_url)],
      'auto_return' => 'approved', 'binary_mode' => FALSE,
      'notification_url' => $this->publicUrl($this->getNotifyUrl()->toString()),
      'metadata' => ['komorebi_attempt' => $snapshot['attempt'], 'komorebi_gateway' => $this->parentEntity->id()],
      'expires' => TRUE, 'expiration_date_from' => gmdate('Y-m-d\TH:i:s\Z'), 'expiration_date_to' => gmdate('Y-m-d\TH:i:s\Z', $snapshot['expires']),
    ];
    $response = $this->client->request('POST', '/checkout/preferences', $this->getMode(), $payload, $snapshot['attempt']);
    $redirect = (string) ($response[$this->getMode() === 'test' ? 'sandbox_init_point' : 'init_point'] ?? '');
    $host = strtolower((string) parse_url($redirect, PHP_URL_HOST));
    if (parse_url($redirect, PHP_URL_SCHEME) !== 'https' || !in_array($host, ['www.mercadopago.com.co', 'sandbox.mercadopago.com.co', 'www.mercadopago.com', 'sandbox.mercadopago.com'], TRUE)
      || empty($response['id']) || empty($response['collector_id'])) {
      throw new PaymentGatewayException('Mercado Pago no devolvió un checkout válido para el entorno seleccionado.');
    }
    $snapshot += ['preference_id' => (string) $response['id'], 'collector_id' => (string) $response['collector_id'], 'checkout_url' => $redirect];
    $order->setData('komorebi_mp', $snapshot)->save();
    return $redirect;
  }

  /** Runs while the caller holds the Commerce order lock. */
  private function recordPayment(array $remote, OrderInterface $order): string {
    $snapshot = $order->getData('komorebi_mp', []);
    $total = $order->getTotalPrice();
    if (empty($snapshot['preference_id']) || !$total || $order->get('payment_gateway')->target_id !== $this->parentEntity->id()
      || !$total->equals(new Price($snapshot['amount'], $snapshot['currency'])) || ($snapshot['mode'] ?? '') !== $this->getMode()) {
      throw new PaymentGatewayException('La sesión de pago no coincide con el pedido actual. Revisión manual requerida.');
    }
    try {
      PaymentVerifier::verify($remote, ['reference' => $order->uuid(), 'attempt' => $snapshot['attempt'],
        'gateway' => $this->parentEntity->id(), 'collector_id' => $snapshot['collector_id'], 'live' => $this->getMode() === 'live',
        'amount' => $snapshot['amount'], 'currency' => $snapshot['currency']]);
    }
    catch (\InvalidArgumentException $exception) { throw new PaymentGatewayException($exception->getMessage()); }
    $status = (string) ($remote['status'] ?? '');
    if (!in_array($status, ['approved', 'pending', 'in_process', 'authorized', 'in_mediation', 'rejected', 'cancelled', 'refunded', 'charged_back'], TRUE)) {
      throw new PaymentGatewayException('Estado de pago no reconocido.');
    }
    $storage = $this->entityTypeManager->getStorage('commerce_payment');
    $payments = $storage->loadByProperties(['payment_gateway' => $this->parentEntity->id(), 'remote_id' => (string) $remote['id']]);
    $payment = reset($payments);
    if ($payment && (string) $payment->getOrderId() !== (string) $order->id()) { throw new PaymentGatewayException('Este pago pertenece a otro pedido.'); }
    if (!$payment) {
      $payment = $storage->create(['state' => 'new', 'amount' => new Price($snapshot['amount'], $snapshot['currency']),
        'payment_gateway' => $this->parentEntity->id(), 'payment_gateway_mode' => $this->getMode(),
        'order_id' => $order->id(), 'remote_id' => (string) $remote['id']]);
    }
    $payment->setRemoteState($status);
    if ($status === 'approved' || $status === 'refunded' || $status === 'charged_back') {
      $refunded = (string) ($remote['transaction_amount_refunded'] ?? '0');
      if ($status === 'refunded' || $status === 'charged_back') { $refunded = $snapshot['amount']; }
      if (!preg_match('/^[0-9]+(?:\.[0-9]+)?$/D', $refunded) || bccomp($refunded, $snapshot['amount'], 8) > 0) {
        throw new PaymentGatewayException('Importe de devolución inválido.');
      }
      $payment->setRefundedAmount(new Price($refunded, $snapshot['currency']));
      $payment->setState(bccomp($refunded, $snapshot['amount'], 8) === 0 ? 'refunded' : (bccomp($refunded, '0', 8) > 0 ? 'partially_refunded' : 'completed'));
    }
    // Pending/rejected notifications never turn an already verified receipt into unpaid.
    $payment->save();
    \Drupal::service('commerce_payment.order_updater')->updateOrder($order, TRUE);
    return $status;
  }

  public function onReturn(OrderInterface $order, Request $request): void {
    $id = (string) $request->query->get('payment_id', '');
    if (!preg_match('/^[0-9]{1,30}$/D', $id)) { throw new PaymentGatewayException('Falta un identificador de pago válido.'); }
    $remote = $this->client->request('GET', '/v1/payments/' . $id, $this->getMode());
    if ((string) ($remote['id'] ?? '') !== $id) { throw new PaymentGatewayException('Identificador de pago inesperado.'); }
    $status = $this->recordPayment($remote, $order);
    if ($status !== 'approved' || !$order->isPaid()) {
      throw new NeedsRedirectException(Url::fromRoute('komorebi_mercadopago.status', ['commerce_order' => $order->id()])->toString());
    }
  }

  public function onNotify(Request $request): JsonResponse {
    if (!$request->isMethod('POST')) { return new JsonResponse(['error' => 'method_not_allowed'], 405, ['Allow' => 'POST']); }
    $secret = $this->client->secret($this->getMode(), 'webhook_secret');
    if ($secret === '' || $this->client->secret($this->getMode(), 'access_token') === '') { return new JsonResponse(['error' => 'not_configured'], 503); }
    if (strlen($request->getContent()) > 65536) { return new JsonResponse(['error' => 'payload_too_large'], 413); }
    $body = json_decode($request->getContent(), TRUE);
    if (!is_array($body)) { return new JsonResponse(['error' => 'invalid_json'], 400); }
    $id = '';
    foreach (explode('&', (string) $request->server->get('QUERY_STRING', '')) as $pair) {
      $parts = explode('=', $pair, 2);
      if (urldecode($parts[0]) === 'data.id') { if ($id !== '') { return new JsonResponse(['error' => 'ambiguous_id'], 400); } $id = urldecode($parts[1] ?? ''); }
    }
    if ((string) ($body['data']['id'] ?? '') !== $id || !PaymentVerifier::signature($id, $request->headers->get('x-request-id', ''), $request->headers->get('x-signature', ''), $secret)) {
      return new JsonResponse(['error' => 'invalid_signature'], 401);
    }
    if (($body['type'] ?? '') !== 'payment') { return new JsonResponse(['received' => TRUE, 'ignored' => TRUE]); }
    $order_storage = $this->entityTypeManager->getStorage('commerce_order');
    $order_id = NULL;
    try {
      $remote = $this->client->request('GET', '/v1/payments/' . $id, $this->getMode());
      $orders = $order_storage->loadByProperties(['uuid' => $remote['external_reference'] ?? '']);
      $found = reset($orders);
      if (!$found) { return new JsonResponse(['error' => 'order_not_found'], 422); }
      $order_id = $found->id();
      $order = $order_storage->loadForUpdate($order_id);
      // Fetch current state after acquiring the lock to avoid stale event races.
      $remote = $this->client->request('GET', '/v1/payments/' . $id, $this->getMode());
      if ((string) ($remote['id'] ?? '') !== $id) { throw new PaymentGatewayException('Identificador de pago inesperado.'); }
      $this->recordPayment($remote, $order);
      return new JsonResponse(['received' => TRUE]);
    }
    catch (PaymentGatewayException $exception) {
      \Drupal::logger('komorebi_mercadopago')->warning('Notificación de pago no conciliada. Requiere reintento o revisión en Mercado Pago.');
      return new JsonResponse(['error' => 'verification_failed'], 503);
    }
    catch (\Throwable $exception) {
      \Drupal::logger('komorebi_mercadopago')->error('No se pudo procesar una notificación de pago.');
      return new JsonResponse(['error' => 'retry_later'], 503);
    }
    finally { if ($order_id) { $order_storage->releaseLock($order_id); } }
  }
}
