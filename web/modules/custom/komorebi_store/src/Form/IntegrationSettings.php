<?php

namespace Drupal\komorebi_store\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

final class IntegrationSettings extends ConfigFormBase {
  public function getFormId(): string { return 'komorebi_integration_settings'; }
  protected function getEditableConfigNames(): array { return ['komorebi_store.settings']; }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('komorebi_store.settings');
    $form['webhook_url'] = ['#type' => 'url', '#title' => 'Webhook de producción n8n (HTTPS)',
      '#default_value' => $config->get('webhook_url'),
      '#description' => 'Recibe message, session_id y products. Debe responder JSON: {"reply":"Tu respuesta"}. El secreto se configura en settings.php, nunca en el navegador.'];
    $form['whatsapp_number'] = ['#type' => 'textfield', '#title' => 'WhatsApp (opcional)',
      '#default_value' => $config->get('whatsapp_number'),
      '#description' => 'Número internacional, solo dígitos. Déjalo vacío para mantener oculto el botón.'];
    return parent::buildForm($form, $form_state);
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    $url = trim((string) $form_state->getValue('webhook_url'));
    if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_USER) || parse_url($url, PHP_URL_PASS))) {
      $form_state->setErrorByName('webhook_url', 'Introduce una URL HTTPS válida sin credenciales en la dirección.');
    }
    $number = trim((string) $form_state->getValue('whatsapp_number'));
    if ($number !== '' && !preg_match('/^[1-9][0-9]{7,14}$/', $number)) {
      $form_state->setErrorByName('whatsapp_number', 'Usa de 8 a 15 dígitos, incluido el código de país.');
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('komorebi_store.settings')->set('webhook_url', trim((string) $form_state->getValue('webhook_url')))
      ->set('whatsapp_number', trim((string) $form_state->getValue('whatsapp_number')))->save();
    parent::submitForm($form, $form_state);
  }
}
