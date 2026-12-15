<?php

/** Direct import avoids Drush's Unix-only batch subprocess on Windows. */
foreach (glob(__DIR__ . '/translations/*.es.po') as $path) {
  $file = (object) ['uri' => $path, 'langcode' => 'es'];
  $transaction = \Drupal::database()->startTransaction();
  $report = \Drupal\locale\Gettext::fileToDatabase($file, [
    'overwrite_options' => ['not_customized' => TRUE, 'customized' => FALSE],
    'customized' => \Drupal\locale\LocaleDefaultOptions::NOT_CUSTOMIZED,
  ]);
  unset($transaction);
  echo basename($path) . ': ' . $report['additions'] . ' additions, ' . $report['updates'] . " updates.\n";
}
\Drupal::service('cache_tags.invalidator')->invalidateTags(['locale']);
