<?php
declare(strict_types=1);

namespace EasyCms;

/**
 * Prüft CSS von Claude und schreibt es neu. Erlaubt sind einfache Regeln, @media, @supports, @container
 * und @keyframes. Nichts darf von fremden Servern laden oder aus dem style-Element ausbrechen.
 */
final class Css
{
    public const MAX = 20_000;
    private const AT = ['media', 'supports', 'container', 'keyframes'];

    /** Geprüftes CSS für die ganze Website. */
    public static function check(string $css): string
    {
        return self::write($css, null);
    }

    /** Geprüftes CSS, das nur innerhalb von $root gilt. „&“ steht für den Baustein selbst. */
    public static function scope(string $css, string $root): string
    {
        return self::write($css, $root);
    }

    private static function write(string $css, ?string $root): string
    {
        if (strlen($css) > self::MAX) {
            throw self::no(t('ist zu lang (höchstens %s Zeichen).', self::MAX));
        }
        if (!mb_check_encoding($css, 'UTF-8') || preg_match('/[<\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $css)) {
            throw self::no(t('enthält ungültige Zeichen.'));
        }
        // Zeichenketten durch Marken ersetzen, damit Klammern darin nicht zählen, und Kommentare entfernen.
        $strings = [];
        $css = (string) preg_replace_callback('~/\*.*?\*/|"(?:[^"\\\\\n\r]|\\\\[^\n\r])*"|\'(?:[^\'\\\\\n\r]|\\\\[^\n\r])*\'~s', static function ($m) use (&$strings) {
            if ($m[0][0] === '/') {
                return ' ';
            }
            $strings[] = $m[0];
            return "\x01" . (count($strings) - 1) . "\x01";
        }, $css);
        if (preg_match('~["\'\\\\]|/\*~', $css)) {
            throw self::no(t('Anführungszeichen oder Kommentare sind nicht geschlossen, oder es steht ein \\ außerhalb von Anführungszeichen.'));
        }
        $full = static fn(string $s) => (string) preg_replace_callback("/\x01(\\d+)\x01/", static fn($m) => $strings[(int) $m[1]], $s);
        preg_match_all('/url\((.{0,40})/is', $full($css), $urls);
        foreach ($urls[1] as $u) {
            if (!preg_match('~^\s*["\']?data:image/(png|jpeg|gif|webp|avif|svg\+xml)[;,]~i', $u)) {
                throw self::no(t('url(…) darf nur eingebettete Bilder enthalten (data:image/…).'));
            }
        }
        if (preg_match('/(image-set|cross-fade|expression|element|(?<![\w-])(?:src|image))\s*\(|-moz-binding|(?<![\w-])behavior\s*:/i', $css, $m)) {
            throw self::no(t('%s ist hier nicht erlaubt.', rtrim($m[0], '( :')));
        }
        $css = trim((string) preg_replace('/\s+/', ' ', $css));
        $at = 0;
        $out = self::rules($css, $at, $root, false);
        if ($at < strlen($css)) {
            throw self::no(t('Klammern passen nicht zusammen.'));
        }
        return $full($out);
    }

    /** Liest Regeln bis zur schließenden Klammer oder zum Ende. */
    private static function rules(string $css, int &$i, ?string $root, bool $frames): string
    {
        $out = '';
        while (true) {
            $head = trim(self::until($css, $i, '{};'));
            $end = $css[$i] ?? '';
            if ($end === '' || $end === '}') {
                if ($head !== '') {
                    throw self::no(t('Klammern passen nicht zusammen.'));
                }
                return $out;
            }
            if ($head !== '' && $head[0] === '@') {
                $name = preg_match('/^@([a-z-]+)/i', $head, $m) ? strtolower($m[1]) : '';
                if ($end === ';' || $frames || !in_array($name, self::AT, true)) {
                    throw self::no(t('%s ist hier nicht erlaubt.', "@$name"));
                }
                $i++;
                $inner = self::rules($css, $i, $root, $name === 'keyframes');
                self::close($css, $i);
                $out .= $head . '{' . $inner . '}';
                continue;
            }
            if ($end === ';' || $head === '') {
                throw self::no(t('Vor „{“ fehlt ein Selektor.'));
            }
            $i++;
            $body = trim(self::until($css, $i, '{}'));
            self::close($css, $i);
            $out .= ($root === null || $frames ? $head : self::selectors($head, $root)) . '{' . $body . '}';
        }
    }

    private static function close(string $css, int &$i): void
    {
        if (($css[$i] ?? '') !== '}') {
            throw self::no(t('Klammern passen nicht zusammen, oder Regeln sind ineinander geschachtelt.'));
        }
        $i++;
    }

    /** Text bis zu einem der Zeichen, runde und eckige Klammern bleiben ganz. */
    private static function until(string $css, int &$i, string $stop): string
    {
        $from = $i;
        $open = [];
        for (; $i < strlen($css); $i++) {
            $c = $css[$i];
            if ($c === '(' || $c === '[') {
                $open[] = $c === '(' ? ')' : ']';
            } elseif ($c === ')' || $c === ']') {
                if (array_pop($open) !== $c) {
                    throw self::no(t('Klammern passen nicht zusammen.'));
                }
            } elseif ($c === '{' || $c === '}' || $open === []) {
                if ($open !== []) {
                    throw self::no(t('Klammern passen nicht zusammen.'));
                }
                if (str_contains($stop, $c)) {
                    break;
                }
            }
        }
        if ($open !== []) {
            throw self::no(t('Klammern passen nicht zusammen.'));
        }
        return substr($css, $from, $i - $from);
    }

    private static function selectors(string $list, string $root): string
    {
        $out = [];
        for ($i = 0; $i <= strlen($list); $i++) {
            $one = trim(self::until($list, $i, ','));
            if ($one === '' || preg_match('/^[>+~]/', $one)) {
                throw self::no(t('Vor „{“ fehlt ein Selektor.'));
            }
            if (!str_contains($one, '&')) {
                $out[] = "$root $one";
                continue;
            }
            // Vom Baustein aus darf ein Selektor nur nach innen zeigen, nie zu Geschwistern.
            $end = 1;
            self::until($one, $end, ' >+~');
            if ($one[0] !== '&' || substr_count($one, '&') > 1 || preg_match('/^\s*[+~]/', substr($one, $end))) {
                throw self::no(t('„&“ darf nur am Anfang stehen und nicht von + oder ~ gefolgt werden.'));
            }
            $out[] = $root . preg_replace('/\s*([>+~])\s*/', '$1', substr($one, 1));
        }
        return implode(',', $out);
    }

    private static function no(string $why): InvalidInput
    {
        return new InvalidInput('CSS: ' . $why);
    }
}
