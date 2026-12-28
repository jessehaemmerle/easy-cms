<?php
// Easy CMS. Diese Datei muss auch auf altem PHP lesbar sein, damit sie einen klaren Hinweis geben kann.
if (PHP_VERSION_ID < 80100) {
    header('Content-Type: text/plain; charset=utf-8', true, 500);
    echo 'Easy CMS braucht PHP 8.1 oder neuer. Auf diesem Webspace läuft PHP ' . PHP_VERSION . ".\nDie Version lässt sich meist im Kundenbereich des Webhosters umstellen.\n\n"
        . 'Easy CMS needs PHP 8.1 or newer. This web space runs PHP ' . PHP_VERSION . ".\nYou can usually switch versions in your hosting control panel.\n";
    exit;
}
ini_set('display_errors', '0');
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/run.php';
