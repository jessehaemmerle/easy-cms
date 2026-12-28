<?php
// Für den eingebauten PHP-Server: php -S 127.0.0.1:8080 tests/router.php
// Bildet die Regeln aus .htaccess nach.
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$root = $_SERVER['DOCUMENT_ROOT'];
if (preg_match('~^/(assets|uploads)/~', $path) && !str_contains($path, '..') && is_file($root . $path) && !str_ends_with($path, '.php') && !str_contains($path, '/.')) {
    return false;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $root . '/index.php';
