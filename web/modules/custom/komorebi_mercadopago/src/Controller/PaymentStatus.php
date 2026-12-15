<?php

namespace Drupal\komorebi_mercadopago\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\commerce_order\Entity\OrderInterface;

final class PaymentStatus extends ControllerBase {
  public function page(OrderInterface $commerce_order): array {
    $payments = $this->entityTypeManager()->getStorage('commerce_payment')->loadByProperties(['order_id' => $commerce_order->id()]);
    $status = 'pending';
    foreach ($payments as $payment) {
      if ($payment->getPaymentGatewayId() === 'mercadopago') { $status = $payment->getRemoteState(); }
    }
    return ['#theme' => 'komorebi_payment_status', '#paid' => $commerce_order->isPaid(), '#status' => $status,
      '#order_id' => $commerce_order->id(), '#cache' => ['max-age' => 0]];
  }
}
