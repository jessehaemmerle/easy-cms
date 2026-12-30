<?php
// Easy CMS: lädt Klassen aus app/src und stellt zwei Hilfsfunktionen für Vorlagen bereit.
declare(strict_types=1);

const EASYCMS_VERSION = '1.2.0';

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'EasyCms\\')) {
        $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, 8)) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

/** Text für HTML maskieren. */
function e(string|int|null $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Text der Admin-Oberfläche: deutscher Text ist der Schlüssel, app/lang/en.php übersetzt. */
function t(string $de, string|int ...$args): string
{
    return \EasyCms\I18n::t($de, ...$args);
}
