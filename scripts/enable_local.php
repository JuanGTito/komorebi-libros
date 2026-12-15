<?php

\Drupal::service('module_installer')->install(['toolbar', 'image', 'dblog']);
// Let the explicit import script manage local translations without Unix batches.
\Drupal::configFactory()->getEditable('locale.settings')->set('translation.import_enabled', FALSE)->save();
// Product content is Spanish; English is retained for untranslated admin strings.
foreach (\Drupal::entityTypeManager()->getStorage('commerce_product')->loadMultiple() as $product) {
  $product->set('langcode', 'es')->save();
}
\Drupal::configFactory()->getEditable('language.negotiation')->set('url.prefixes.es', '')->set('url.prefixes.en', 'en')->save();
echo "Local tools enabled.\n";
