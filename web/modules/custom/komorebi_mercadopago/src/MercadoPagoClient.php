<?php

namespace Drupal\komorebi_mercadopago;

use Drupal\commerce_payment\Exception\PaymentGatewayException;
use Drupal\Core\Site\Settings;
use GuzzleHttp\ClientInterface;

/** API client with server-only credentials and fixed endpoints. */
final class MercadoPagoClient {
  public function __construct(private ClientInterface $http) {}

  public function secret(string $mode, string $name): string {
    if (!in_array($mode, ['test', 'live'], TRUE) || !in_array($name, ['access_token', 'webhook_secret'], TRUE)) { return ''; }
    $private = Settings::get('komorebi_mercadopago', []);
    return trim((string) (getenv('MERCADOPAGO_' . strtoupper($mode . '_' . $name)) ?: ($private[$mode][$name] ?? '')));
  }

  public static function validOrigin(string $url): bool {
    if (!filter_var($url, FILTER_VALIDATE_URL)) { return FALSE; }
    $parts = parse_url($url);
    $host = strtolower($parts['host'] ?? '');
    return ($parts['scheme'] ?? '') === 'https' && !isset($parts['user']) && !isset($parts['pass'])
      && !isset($parts['query']) && !isset($parts['fragment']) && empty(trim($parts['path'] ?? '', '/'))
      && $host !== 'localhost' && !str_ends_with($host, '.localhost')
      && !filter_var($host, FILTER_VALIDATE_IP) && str_contains($host, '.');
  }

  public function ready(string $mode, string $origin): bool {
    return self::validOrigin($origin) && $this->secret($mode, 'access_token') !== '' && $this->secret($mode, 'webhook_secret') !== '';
  }

  public function request(string $method, string $path, string $mode, ?array $payload = NULL, ?string $idempotency = NULL): array {
    $token = $this->secret($mode, 'access_token');
    if ($token === '') { throw new PaymentGatewayException('Falta configurar el Access Token de Mercado Pago.'); }
    if (!($method === 'POST' && $path === '/checkout/preferences') && !($method === 'GET' && preg_match('#^/v1/payments/[0-9]{1,30}$#D', $path))) {
      throw new PaymentGatewayException('Recurso de Mercado Pago no permitido.');
    }
    $options = ['headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
      'timeout' => 20, 'connect_timeout' => 5, 'allow_redirects' => FALSE, 'http_errors' => FALSE, 'verify' => TRUE];
    if ($payload !== NULL) { $options['json'] = $payload; }
    if ($idempotency) { $options['headers']['X-Idempotency-Key'] = $idempotency; }
    try {
      $response = $this->http->request($method, 'https://api.mercadopago.com' . $path, $options);
      if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) { throw new \RuntimeException('Provider rejected request'); }
      $data = json_decode((string) $response->getBody(), TRUE, 512, JSON_THROW_ON_ERROR);
      if (!is_array($data)) { throw new \RuntimeException('Invalid API response'); }
      return $data;
    }
    catch (\Throwable $exception) {
      // Do not leak provider errors, credentials or buyer data into logs.
      throw new PaymentGatewayException('No se pudo verificar la operación con Mercado Pago. Inténtalo de nuevo más tarde.');
    }
  }
}
