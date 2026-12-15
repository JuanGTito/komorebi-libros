<?php

namespace Drupal\komorebi_mercadopago;

/** Validation shared by returns, webhooks and regression tests. */
final class PaymentVerifier {
  public static function signature(string $id, string $request_id, string $signature, string $secret, ?int $now = NULL): bool {
    if ($secret === '' || !preg_match('/^[0-9]{1,30}$/D', $id) || !preg_match('/^[a-zA-Z0-9-]{1,128}$/D', $request_id)) { return FALSE; }
    $parts = [];
    foreach (explode(',', $signature) as $part) {
      $pair = explode('=', trim($part), 2);
      if (count($pair) !== 2 || isset($parts[$pair[0]])) { return FALSE; }
      $parts[$pair[0]] = $pair[1];
    }
    $timestamp = $parts['ts'] ?? '';
    if (!preg_match('/^[0-9]{10,13}$/D', $timestamp) || !preg_match('/^[a-f0-9]{64}$/Di', $parts['v1'] ?? '')) { return FALSE; }
    $seconds = strlen($timestamp) > 10 ? (int) floor((int) $timestamp / 1000) : (int) $timestamp;
    if (abs(($now ?? time()) - $seconds) > 900) { return FALSE; }
    return hash_equals(hash_hmac('sha256', 'id:' . $id . ';request-id:' . $request_id . ';ts:' . $timestamp . ';', $secret), strtolower($parts['v1']));
  }

  public static function verify(array $remote, array $expected): void {
    $metadata = $remote['metadata'] ?? [];
    if (!is_array($metadata) || ($remote['external_reference'] ?? '') !== $expected['reference']
      || ($metadata['komorebi_attempt'] ?? '') !== $expected['attempt']
      || ($metadata['komorebi_gateway'] ?? '') !== $expected['gateway']
      || (string) ($remote['collector_id'] ?? '') !== (string) $expected['collector_id']
      || !isset($remote['live_mode']) || !is_bool($remote['live_mode']) || $remote['live_mode'] !== $expected['live']
      || ($remote['currency_id'] ?? '') !== $expected['currency']) {
      throw new \InvalidArgumentException('El pago no corresponde al pedido, vendedor o entorno esperado.');
    }
    $amount = (string) ($remote['transaction_amount'] ?? '');
    if (!preg_match('/^[0-9]+(?:\.[0-9]+)?$/D', $amount) || bccomp($amount, (string) $expected['amount'], 8) !== 0 || bccomp($amount, '0', 8) <= 0) {
      throw new \InvalidArgumentException('El importe del pago no coincide con el pedido.');
    }
    if (!preg_match('/^[0-9]{1,30}$/D', (string) ($remote['id'] ?? ''))) { throw new \InvalidArgumentException('Identificador de pago inválido.'); }
  }
}
