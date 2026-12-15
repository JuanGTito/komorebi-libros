<?php

/** Run once after enabling komorebi_store: drush php:script scripts/seed.php. */
use Drupal\commerce_store\Entity\Store;
use Drupal\commerce_price\Entity\Currency;
use Drupal\commerce_product\Entity\Product;
use Drupal\commerce_product\Entity\ProductVariation;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\field\Entity\FieldConfig;
use Drupal\block\Entity\Block;
use Drupal\Core\Language\Language;
use Drupal\language\Entity\ConfigurableLanguage;

$currency = Currency::load('COP');
if (!$currency) {
  Currency::create(['currencyCode' => 'COP', 'name' => 'Peso colombiano', 'numericCode' => '170', 'symbol' => '$', 'fractionDigits' => 0])->save();
}
$stores = \Drupal::entityTypeManager()->getStorage('commerce_store')->loadByProperties(['name' => 'Komorebi Libros']);
$store = reset($stores);
if (!$store) {
  $store = Store::create(['type' => 'online', 'name' => 'Komorebi Libros', 'mail' => 'hola@komorebi.local',
    'default_currency' => 'COP', 'billing_countries' => ['CO'], 'is_default' => TRUE,
    'address' => ['country_code' => 'CO', 'administrative_area' => 'DC', 'locality' => 'Bogotá', 'address_line1' => 'Tienda local de demostración']]);
  $store->save();
}
$definitions = [
  'author' => ['Autor', 'string'], 'category' => ['Categoría', 'list_string'], 'cover' => ['Archivo de portada SVG', 'string'],
  'rating' => ['Valoración de muestra', 'string'], 'reviews' => ['Número de valoraciones de muestra', 'integer'],
  'badge' => ['Etiqueta de colección', 'string'], 'old_price' => ['Precio anterior (COP)', 'integer'],
  'publisher' => ['Editorial', 'string'], 'pages' => ['Páginas', 'integer'], 'format' => ['Formato', 'string'],
];
$form = \Drupal::service('entity_display.repository')->getFormDisplay('commerce_product', 'default', 'default');
$weight = 4;
foreach ($definitions as $key => [$label, $type]) {
  $name = 'field_' . $key;
  if (!FieldStorageConfig::loadByName('commerce_product', $name)) {
    $settings = $type === 'list_string' ? ['allowed_values' => array_combine(['Ficción', 'Literatura japonesa', 'Desarrollo personal', 'Infantil', 'No ficción'], ['Ficción', 'Literatura japonesa', 'Desarrollo personal', 'Infantil', 'No ficción'])] : [];
    FieldStorageConfig::create(['field_name' => $name, 'entity_type' => 'commerce_product', 'type' => $type, 'settings' => $settings])->save();
    FieldConfig::create(['field_name' => $name, 'entity_type' => 'commerce_product', 'bundle' => 'default', 'label' => $label])->save();
  }
  $widget = $type === 'list_string' ? 'options_select' : ($type === 'integer' ? 'number' : 'string_textfield');
  $form->setComponent($name, ['type' => $widget, 'weight' => $weight++]);
}
$form->save();
if (!FieldStorageConfig::loadByName('commerce_product', 'field_cover_image')) {
  FieldStorageConfig::create(['field_name' => 'field_cover_image', 'entity_type' => 'commerce_product', 'type' => 'image', 'settings' => ['uri_scheme' => 'public']])->save();
  FieldConfig::create(['field_name' => 'field_cover_image', 'entity_type' => 'commerce_product', 'bundle' => 'default', 'label' => 'Portada del libro',
    'settings' => ['file_directory' => 'portadas', 'file_extensions' => 'png jpg jpeg webp', 'max_filesize' => '5 MB', 'alt_field' => TRUE, 'alt_field_required' => TRUE]])->save();
}
$form->setComponent('field_cover_image', ['type' => 'image_image', 'weight' => 3])->save();
$books = json_decode(file_get_contents(__DIR__ . '/catalog.json'), TRUE, 512, JSON_THROW_ON_ERROR);
foreach ($books as $index => $book) {
  $sku = 'KOMO-' . str_pad($index + 1, 3, '0', STR_PAD_LEFT);
  $existing = \Drupal::entityTypeManager()->getStorage('commerce_product_variation')->loadByProperties(['sku' => $sku]);
  if ($existing) { continue; }
  $variation = ProductVariation::create(['type' => 'default', 'sku' => $sku, 'status' => 1,
    'price' => ['number' => (string) $book['price'], 'currency_code' => 'COP']]);
  $variation->save();
  $values = ['type' => 'default', 'title' => $book['title'], 'status' => 1, 'uid' => 1, 'langcode' => 'es',
    'stores' => [$store], 'variations' => [$variation],
    'body' => ['value' => $book['description'], 'format' => 'plain_text']];
  foreach ($definitions as $key => $definition) { $values['field_' . $key] = $book[$key]; }
  Product::create($values)->save();
}
\Drupal::configFactory()->getEditable('system.site')->set('name', 'Komorebi Libros')->set('slogan', 'Tu próxima historia empieza aquí.')->set('page.front', '/inicio')->save();
\Drupal::service('theme_installer')->install(['komorebi', 'claro']);
\Drupal::configFactory()->getEditable('system.theme')->set('default', 'komorebi')->set('admin', 'claro')->save();
if (!Block::load('komorebi_content')) {
  Block::create(['id' => 'komorebi_content', 'theme' => 'komorebi', 'region' => 'content', 'plugin' => 'system_main_block', 'settings' => ['label_display' => FALSE], 'weight' => 0])->save();
}
if (!Block::load('komorebi_messages')) {
  Block::create(['id' => 'komorebi_messages', 'theme' => 'komorebi', 'region' => 'highlighted', 'plugin' => 'system_messages_block', 'settings' => ['label_display' => FALSE]])->save();
}
foreach (Block::loadMultiple() as $block) {
  if ($block->getTheme() === 'komorebi' && !in_array($block->id(), ['komorebi_content', 'komorebi_messages'], TRUE)) {
    $block->disable()->save();
  }
}
\Drupal::configFactory()->getEditable('user.settings')->set('register', 'visitors')->set('verify_mail', FALSE)->save();
\Drupal::configFactory()->getEditable('system.performance')->set('css.preprocess', FALSE)->set('js.preprocess', FALSE)->save();
\Drupal::configFactory()->getEditable('system.date')->set('timezone.default', 'America/Bogota')->save();
// Keep the commerce payment step active and unconfigured: no accidental free orders.
$flow = \Drupal\commerce_checkout\Entity\CheckoutFlow::load('default');
if ($flow) {
  $config = $flow->getPlugin()->getConfiguration();
  $config['panes']['payment_information']['step'] = 'order_information';
  $config['panes']['payment_information']['weight'] = 10;
  $config['panes']['payment_process']['step'] = 'payment';
  $flow->set('configuration', $config)->save();
}
if (!ConfigurableLanguage::load('es')) { ConfigurableLanguage::createFromLangcode('es')->save(); }
\Drupal::configFactory()->getEditable('system.site')->set('default_langcode', 'es')->save();
\Drupal::configFactory()->getEditable('system.mail')->set('interface.default', 'php_mail')->save();
echo "Komorebi ready: " . count($books) . " books.\n";
