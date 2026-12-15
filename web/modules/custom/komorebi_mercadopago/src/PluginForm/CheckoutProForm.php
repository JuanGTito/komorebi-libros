<?php

namespace Drupal\komorebi_mercadopago\PluginForm;

use Drupal\commerce_payment\PluginForm\PaymentOffsiteForm;
use Drupal\Core\Form\FormStateInterface;

final class CheckoutProForm extends PaymentOffsiteForm {
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildConfigurationForm($form, $form_state);
    $gateway = $this->entity->getPaymentGateway()->getPlugin();
    $url = $gateway->checkoutUrl($this->entity->getOrder(), $form['#return_url'], $form['#cancel_url']);
    return $this->buildRedirectForm($form, $form_state, $url, [], self::REDIRECT_GET);
  }
}
