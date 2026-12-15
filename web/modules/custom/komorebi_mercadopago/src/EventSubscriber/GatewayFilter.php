<?php

namespace Drupal\komorebi_mercadopago\EventSubscriber;

use Drupal\commerce_payment\Event\FilterPaymentGatewaysEvent;
use Drupal\commerce_payment\Event\PaymentEvents;
use Drupal\komorebi_mercadopago\Plugin\Commerce\PaymentGateway\MercadoPago;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final class GatewayFilter implements EventSubscriberInterface {
  public static function getSubscribedEvents(): array { return [PaymentEvents::FILTER_PAYMENT_GATEWAYS => ['filter', -50]]; }
  public function filter(FilterPaymentGatewaysEvent $event): void {
    $gateways = $event->getPaymentGateways();
    foreach ($gateways as $id => $gateway) {
      $plugin = $gateway->getPlugin();
      if ($plugin instanceof MercadoPago && (!$plugin->isConfigured() || $event->getOrder()->getTotalPrice()?->getCurrencyCode() !== 'COP')) { unset($gateways[$id]); }
    }
    $event->setPaymentGateways($gateways);
  }
}
