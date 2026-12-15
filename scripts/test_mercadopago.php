<?php

/** Regression test with real Commerce entities and mocked HTTP; no real payments. */
use Drupal\commerce_order\Entity\Order;
use Drupal\commerce_order\Entity\OrderItem;
use Drupal\commerce_payment\Entity\PaymentGateway;
use Drupal\commerce_product\Entity\ProductVariation;
use Drupal\Core\Site\Settings;
use Drupal\komorebi_mercadopago\MercadoPagoClient;
use Drupal\komorebi_mercadopago\PaymentVerifier;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Symfony\Component\HttpFoundation\Request;

$checks = 0;
$check = function ($condition, string $message) use (&$checks): void {
  if (!$condition) { throw new \RuntimeException('FAIL: ' . $message); }
  $checks++;
};
$rejected = function (callable $operation, string $message) use ($check): void {
  try { $operation(); } catch (\InvalidArgumentException|\Drupal\commerce_payment\Exception\PaymentGatewayException $error) { $check(TRUE, $message); return; }
  $check(FALSE, $message);
};
$now = time();
$sign = fn($id, $timestamp = NULL) => 'ts=' . ($timestamp ?? $now) . ',v1=' . hash_hmac('sha256', 'id:' . $id . ';request-id:request-123;ts:' . ($timestamp ?? $now) . ';', 'test-webhook-secret');
$check(PaymentVerifier::signature('98765', 'request-123', $sign('98765'), 'test-webhook-secret', $now), 'valid signature');
$check(!PaymentVerifier::signature('99999', 'request-123', $sign('98765'), 'test-webhook-secret', $now), 'tampered ID rejected');
$check(!PaymentVerifier::signature('98765', 'other-request', $sign('98765'), 'test-webhook-secret', $now), 'tampered request rejected');
$check(!PaymentVerifier::signature('98765', 'request-123', $sign('98765', $now - 1800), 'test-webhook-secret', $now), 'expired signature rejected');
foreach (['http://example.com', 'https://localhost', 'https://127.0.0.1', 'https://user@example.com', 'https://example.com/path', 'https://example.com?x=1'] as $origin) {
  $check(!MercadoPagoClient::validOrigin($origin), 'reject unsafe origin ' . $origin);
}
$check(MercadoPagoClient::validOrigin('https://books.example.com'), 'valid public origin');
$settings = Settings::getAll();
new Settings(array_replace($settings, ['komorebi_mercadopago' => ['test' => ['access_token' => 'FAKE-NOT-A-REAL-TOKEN', 'webhook_secret' => 'test-webhook-secret']]]));
// Use a transaction so all fixture products, orders, payments and config roll back.
$transaction = \Drupal::database()->startTransaction();
$history = [];
$handler = new MockHandler();
$stack = HandlerStack::create($handler);
$stack->push(Middleware::history($history));
$client = new MercadoPagoClient(new Client(['handler' => $stack]));
\Drupal::getContainer()->set('komorebi_mercadopago.client', $client);
$order_storage = \Drupal::entityTypeManager()->getStorage('commerce_order');
try {
  \Drupal\commerce_order\Entity\OrderType::load('default')->setSendReceipt(FALSE)->save();
  $gateway = PaymentGateway::create(['id' => 'komorebi_mp_regression', 'label' => 'Test fixture only', 'status' => TRUE,
    'plugin' => 'komorebi_mercadopago', 'configuration' => ['display_label' => 'Mercado Pago', 'mode' => 'test',
      'public_base_url' => 'https://books.example.com', 'payment_method_types' => [], 'collect_billing_information' => TRUE]]);
  $gateway->save();
  $plugin = $gateway->getPlugin();
  $check($plugin->isConfigured(), 'gateway ready with private test credentials');
  $item = \Drupal::entityTypeManager()->getStorage('commerce_order_item')->createFromPurchasableEntity(ProductVariation::load(1), ['quantity' => '2']);
  $item->save();
  $order = Order::create(['type' => 'default', 'store_id' => 1, 'uid' => 0, 'mail' => 'reader@example.invalid',
    'state' => 'draft', 'cart' => TRUE, 'order_items' => [$item], 'payment_gateway' => $gateway->id(), 'checkout_flow' => 'default', 'checkout_step' => 'payment']);
  $order->save();
  $check($order->getTotalPrice()->getNumber() == 138000, 'Commerce calculates amount');
  $handler->append(new Response(201, [], json_encode(['id' => 'pref-fixture', 'collector_id' => 1234,
    'init_point' => 'https://www.mercadopago.com.co/checkout/live', 'sandbox_init_point' => 'https://sandbox.mercadopago.com.co/checkout/test'])));
  $url = $plugin->checkoutUrl($order, 'http://localhost:8000/return?token=abc', 'http://localhost:8000/cancel?token=abc');
  $check($url === 'https://sandbox.mercadopago.com.co/checkout/test', 'test mode uses only sandbox redirect');
  $payload = json_decode((string) $history[0]['request']->getBody(), TRUE);
  $check($payload['items'][0]['unit_price'] == 138000 && $payload['items'][0]['quantity'] === 1, 'provider total matches server total');
  $check($payload['back_urls']['success'] === 'https://books.example.com/return?token=abc', 'public return preserves Commerce token');
  $check($payload['notification_url'] === 'https://books.example.com/payment/notify/komorebi_mp_regression', 'public webhook URL');
  $check($history[0]['request']->hasHeader('X-Idempotency-Key'), 'preference has idempotency key');
  $plugin->checkoutUrl($order, 'http://localhost:8000/return?token=abc', 'http://localhost:8000/cancel?token=abc');
  $check(count($history) === 1, 'reload reuses preference');
  $snapshot = $order->getData('komorebi_mp');
  $remote = ['id' => 98765, 'external_reference' => $order->uuid(), 'collector_id' => 1234, 'live_mode' => FALSE,
    'currency_id' => 'COP', 'transaction_amount' => 138000, 'transaction_amount_refunded' => 0,
    'metadata' => ['komorebi_attempt' => $snapshot['attempt'], 'komorebi_gateway' => $gateway->id()], 'status' => 'approved'];
  $expected = ['reference' => $order->uuid(), 'attempt' => $snapshot['attempt'], 'gateway' => $gateway->id(),
    'collector_id' => 1234, 'live' => FALSE, 'currency' => 'COP', 'amount' => '138000'];
  PaymentVerifier::verify($remote, $expected);
  $check(TRUE, 'valid payment verified');
  foreach (['external_reference' => 'other-order', 'collector_id' => 9999, 'live_mode' => TRUE, 'currency_id' => 'USD', 'transaction_amount' => 1] as $key => $value) {
    $rejected(fn() => PaymentVerifier::verify(array_replace($remote, [$key => $value]), $expected), 'reject mismatch ' . $key);
  }
  $request = Request::create('/return?payment_id=98765&status=approved');
  $handler->append(new Response(200, [], json_encode(array_replace($remote, ['status' => 'pending']))));
  try { $plugin->onReturn($order, $request); $check(FALSE, 'pending return must not complete checkout'); }
  catch (\Drupal\commerce\Response\NeedsRedirectException $exception) { $check(TRUE, 'pending redirects to status page'); }
  $check(!$order->isPaid(), 'pending is not paid');
  $handler->append(new Response(200, [], json_encode(array_replace($remote, ['transaction_amount' => 1]))));
  $rejected(fn() => $plugin->onReturn($order, $request), 'underpayment cannot complete checkout');
  $handler->append(new Response(200, [], json_encode($remote)));
  $plugin->onReturn($order, $request);
  $check($order->isPaid(), 'verified approval updates paid total');
  $check($order->getState()->getId() !== 'draft', 'verified payment places order');
  $payment_storage = \Drupal::entityTypeManager()->getStorage('commerce_payment');
  $before = count($payment_storage->loadByProperties(['order_id' => $order->id()]));
  $handler->append(new Response(200, [], json_encode($remote)));
  $plugin->onReturn($order, $request);
  $check(count($payment_storage->loadByProperties(['order_id' => $order->id()])) === $before, 'repeated return is idempotent');
  $makeWebhook = function (string $signature, string $bodyId = '98765') use ($sign): Request {
    return Request::create('/payment/notify/komorebi_mp_regression?data.id=98765&type=payment', 'POST', [], [], [],
      ['CONTENT_TYPE' => 'application/json', 'HTTP_X_REQUEST_ID' => 'request-123', 'HTTP_X_SIGNATURE' => $signature],
      json_encode(['type' => 'payment', 'data' => ['id' => $bodyId]]));
  };
  $check($plugin->onNotify($makeWebhook('ts=1,v1=bad'))->getStatusCode() === 401, 'unsigned webhook rejected');
  $check($plugin->onNotify($makeWebhook($sign('98765'), '88888'))->getStatusCode() === 401, 'query/body mismatch rejected');
  $handler->append(new Response(200, [], json_encode($remote)), new Response(200, [], json_encode($remote)));
  $check($plugin->onNotify($makeWebhook($sign('98765')))->getStatusCode() === 200, 'signed webhook accepted');
  $check(count($payment_storage->loadByProperties(['order_id' => $order->id()])) === $before, 'webhook and return share receipt');
  $partial = array_replace($remote, ['transaction_amount_refunded' => 10000]);
  $handler->append(new Response(200, [], json_encode($partial)), new Response(200, [], json_encode($partial)));
  $check($plugin->onNotify($makeWebhook($sign('98765')))->getStatusCode() === 200, 'partial refund notification accepted');
  $payment_storage->resetCache();
  $partialReceipts = $payment_storage->loadByProperties(['order_id' => $order->id()]);
  $check(reset($partialReceipts)->getState()->getId() === 'partially_refunded', 'partial refund reconciled');
  $refund = array_replace($remote, ['status' => 'refunded', 'transaction_amount_refunded' => 138000]);
  $handler->append(new Response(200, [], json_encode($refund)), new Response(200, [], json_encode($refund)));
  $check($plugin->onNotify($makeWebhook($sign('98765')))->getStatusCode() === 200, 'refund webhook accepted');
  $payment_storage->resetCache();
  $receipts = $payment_storage->loadByProperties(['order_id' => $order->id()]);
  $check(reset($receipts)->getState()->getId() === 'refunded', 'refund reconciled');
  echo "OK: $checks Mercado Pago checks; all HTTP mocked, no real payments.\n";
}
finally {
  \Drupal::service('commerce_payment.order_updater')->updateOrders();
  $transaction->rollBack();
  new Settings($settings);
}
