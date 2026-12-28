<?php
declare(strict_types=1);

namespace EasyCms;

/** Vorlagen aus app/views. */
final class View
{
    /** @param array<string,mixed> $vars */
    public static function render(string $name, array $vars): string
    {
        return (static function (string $__file, array $__vars): string {
            extract($__vars, EXTR_SKIP);
            ob_start();
            try {
                require $__file;
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        })(dirname(__DIR__) . "/views/$name.php", $vars);
    }

    /** Admin-Seite mit strenger Inhaltsrichtlinie: keine eingebetteten Skripte, nichts von außen. */
    public static function response(string $name, array $vars, int $status = 200, string $formAction = "'self'"): Response
    {
        return (new Response(self::render($name, $vars), $status))
            ->with('Content-Security-Policy', "default-src 'self'; img-src 'self' data: blob:; style-src 'self'; script-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'self'; form-action $formAction")
            ->with('Cache-Control', 'no-store')
            ->with('X-Robots-Tag', 'noindex');
    }
}
