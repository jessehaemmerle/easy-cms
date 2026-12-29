<?php
declare(strict_types=1);

namespace EasyCms;

/**
 * Reinigt formatierten Text. Es wird nichts „herausgefiltert“, sondern aus dem geparsten Baum
 * neues HTML geschrieben, das nur bekannte Elemente und das eine Attribut href enthält.
 */
final class Html
{
    private const RENAME = ['b' => 'strong', 'i' => 'em', 'h1' => 'h2', 'h5' => 'h4', 'h6' => 'h4', 'strike' => 's', 'del' => 's', 'div' => 'p', 'section' => 'p', 'article' => 'p'];
    private const DROP = ['script', 'style', 'svg', 'math', 'iframe', 'object', 'embed', 'template', 'noscript', 'title', 'head', 'form', 'input', 'button', 'select', 'textarea', 'video', 'audio', 'canvas', 'img'];
    private const INLINE = ['strong', 'em', 'u', 's', 'a', 'br', 'sub', 'sup', 'code'];
    private const BLOCK = ['p', 'h2', 'h3', 'h4', 'ul', 'ol', 'blockquote', 'table'];

    /** Grenze zwischen Blöcken, wo nur eine Zeile Platz hat: in Zellen und Listenpunkten. Daraus wird ein Umbruch. */
    private const EDGE = "\x01";
    private const EDGES = ['p', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'blockquote', 'table', 'tr', 'td', 'th'];

    public static function clean(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        $doc = new \DOMDocument();
        $before = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><html><body>' . str_replace(["\0", self::EDGE], '', $html) . '</body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $body = $doc->getElementsByTagName('body')->item(0);
        return $body ? self::blocks($body) : '';
    }

    /** Inhalt auf Blockebene: loser Text wird in Absätze gefasst. */
    private static function blocks(\DOMNode $node): string
    {
        $out = $line = '';
        $flush = static function () use (&$out, &$line): void {
            $line = self::flat($line);
            if (self::hasText($line)) {
                $out .= '<p>' . $line . '</p>';
            }
            $line = '';
        };
        foreach ($node->childNodes as $child) {
            $tag = self::tag($child);
            if ($tag === null) {
                continue;
            }
            if ($tag === '#text' || in_array($tag, self::INLINE, true)) {
                $line .= self::inline($child, $tag);
            } elseif (in_array($tag, self::BLOCK, true)) {
                $flush();
                $out .= self::block($child, $tag);
            } else {
                $flush();
                $out .= self::blocks($child);
            }
        }
        $flush();
        return $out;
    }

    private static function block(\DOMNode $n, string $tag): string
    {
        if ($tag === 'p' || $tag === 'h2' || $tag === 'h3' || $tag === 'h4') {
            foreach ($n->childNodes as $c) {
                if (in_array(self::tag($c), self::BLOCK, true)) {
                    return self::blocks($n);
                }
            }
            $inner = self::flat(self::children($n));
            return self::hasText($inner) ? "<$tag>$inner</$tag>" : '';
        }
        if ($tag === 'blockquote') {
            $inner = self::blocks($n);
            return $inner === '' ? '' : "<blockquote>$inner</blockquote>";
        }
        if ($tag === 'table') {
            $rows = '';
            foreach ($n instanceof \DOMElement ? $n->getElementsByTagName('tr') : [] as $tr) {
                for ($of = $tr->parentNode; $of && $of->nodeName !== 'table'; $of = $of->parentNode);
                if (!$of?->isSameNode($n)) {
                    continue; // Zeile einer Tabelle in der Tabelle, sie steht schon in ihrer Zelle
                }
                $cells = '';
                foreach ($tr->childNodes as $c) {
                    if (in_array($c->nodeName, ['td', 'th'], true)) {
                        $cells .= "<{$c->nodeName}>" . self::flat(self::children($c)) . "</{$c->nodeName}>";
                    }
                }
                $rows .= $cells === '' ? '' : "<tr>$cells</tr>";
            }
            return $rows === '' ? '' : "<table><tbody>$rows</tbody></table>";
        }
        $items = '';
        foreach ($n->childNodes as $li) {
            if (self::tag($li) === null || trim($li->textContent) === '') {
                continue;
            }
            $nested = $text = '';
            foreach ($li->nodeName === 'li' ? $li->childNodes : [$li] as $c) {
                $t = self::tag($c);
                if ($t === 'ul' || $t === 'ol') {
                    $nested .= self::block($c, $t);
                } elseif ($t !== null) {
                    $text .= self::inline($c, $t);
                }
            }
            $items .= '<li>' . self::flat($text) . $nested . '</li>';
        }
        return $items === '' ? '' : "<$tag>$items</$tag>";
    }

    private static function children(\DOMNode $n): string
    {
        $s = '';
        foreach ($n->childNodes as $c) {
            $tag = self::tag($c);
            $s .= $tag === null ? '' : self::inline($c, $tag);
        }
        return $s;
    }

    private static function flat(string $s): string
    {
        return trim((string) preg_replace(['/^[\s\x01]+|[\s\x01]+$/', '/\s*\x01[\s\x01]*/'], ['', '<br>'], $s));
    }

    private static function inline(\DOMNode $n, string $tag): string
    {
        if ($tag === '#text') {
            return htmlspecialchars((string) preg_replace('/[ \t\r\n]+/', ' ', (string) $n->nodeValue), ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        if ($tag === 'br') {
            return '<br>';
        }
        $inner = self::children($n);
        if (!in_array($tag, self::INLINE, true)) {
            return in_array($tag, self::EDGES, true) ? self::EDGE . $inner . self::EDGE : $inner;
        }
        if ($inner === '') {
            return '';
        }
        // Grenzen am Rand gehören nach außen, sonst stünde dort ein leerer Umbruch.
        [$before, $after] = [str_starts_with($inner, self::EDGE) ? self::EDGE : '', str_ends_with($inner, self::EDGE) ? self::EDGE : ''];
        $inner = trim($inner, self::EDGE);
        if ($tag === 'a') {
            $href = Util::link($n instanceof \DOMElement ? $n->getAttribute('href') : '');
            return $before . ($href === '' ? $inner : '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . "\">$inner</a>") . $after;
        }
        return "$before<$tag>$inner</$tag>$after";
    }

    /** Zielname des Elements oder null, wenn es samt Inhalt entfällt. */
    private static function tag(\DOMNode $n): ?string
    {
        if ($n instanceof \DOMText) {
            return '#text';
        }
        if (!$n instanceof \DOMElement) {
            return null;
        }
        $name = strtolower($n->nodeName);
        return in_array($name, self::DROP, true) ? null : (self::RENAME[$name] ?? $name);
    }

    private static function hasText(string $html): bool
    {
        return trim(str_replace(["\u{a0}", "\u{200b}"], '', strip_tags($html))) !== '';
    }
}
