<?php

/** Restricted router for the loopback-only PHP development server. */
if (PHP_SAPI !== 'cli-server') { http_response_code(403); exit; }
$root = dirname(__DIR__) . '/web';
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$segments = explode('/', str_replace('\\', '/', $path));
foreach ($segments as $segment) {
  if (str_starts_with($segment, '.') || in_array(strtolower($segment), ['private', 'vendor'], TRUE)) {
    http_response_code(403); echo 'Access denied.'; return TRUE;
  }
}
$file = realpath($root . $path);
$allowed = ['css', 'js', 'svg', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'ico', 'woff', 'woff2', 'ttf', 'otf', 'eot', 'txt', 'pdf', 'epub'];
if ($file && is_file($file)) {
  $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
  $normalizedRoot = str_replace('\\', '/', realpath($root)) . '/';
  $normalizedFile = str_replace('\\', '/', $file);
  if (!str_starts_with($normalizedFile, $normalizedRoot) || !in_array($extension, $allowed, TRUE)) {
    if ($path !== '/index.php') { http_response_code(403); echo 'Access denied.'; return TRUE; }
  }
  else { return FALSE; }
}
$_SERVER['SCRIPT_FILENAME'] = $root . '/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
chdir($root);
require $root . '/index.php';
