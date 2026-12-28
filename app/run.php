<?php
// Bearbeitet eine Anfrage. Fehler landen im Protokoll des Servers, nie auf der Seite.
declare(strict_types=1);

try {
    $app = new EasyCms\App(dirname(__DIR__));
    $request = EasyCms\Request::fromGlobals((array) $app->config('proxies'));
    $app->handle($request)->send($request);
} catch (Throwable $e) {
    error_log('Easy CMS: ' . $e);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!DOCTYPE html><html lang="de"><meta charset="utf-8"><title>Fehler</title><p>Gerade ist ein Fehler aufgetreten. Bitte versuche es in ein paar Minuten noch einmal.</p>'
        . '<p lang="en">Something went wrong. Please try again in a few minutes.</p></html>';
}
