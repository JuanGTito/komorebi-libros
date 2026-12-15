<?php

use Drupal\commerce_payment\Entity\PaymentGateway;

\Drupal::service('module_installer')->install(['komorebi_mercadopago']);
$gateway = PaymentGateway::load('mercadopago');
if (!$gateway) {
  PaymentGateway::create(['id' => 'mercadopago', 'label' => 'Mercado Pago · Komorebi', 'status' => TRUE, 'weight' => 0,
    'plugin' => 'komorebi_mercadopago', 'configuration' => ['display_label' => 'Mercado Pago', 'mode' => 'test',
      'public_base_url' => '', 'payment_method_types' => [], 'collect_billing_information' => TRUE], 'conditions' => [], 'conditionOperator' => 'AND'])->save();
}
echo "Mercado Pago instalado. No se activan cobros sin credenciales y URL HTTPS.\n";
