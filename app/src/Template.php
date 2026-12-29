<?php
declare(strict_types=1);

namespace EasyCms;

/**
 * HTML-Vorlagen eigener Bausteine. Die Vorlage wird zu einem Baum aus bekannten Elementen gelesen;
 * Platzhalter gibt es nur in Texten und Attributwerten, und dort werden Werte immer maskiert.
 *
 * {{feld}} einsetzen, {{#feld}}…{{/feld}} wiederholen oder wenn ausgefüllt, {{^feld}}…{{/feld}} wenn leer,
 * {{#feld=wert}}…{{/feld}} wenn die Auswahl passt, {{.}} das Bild in einer Bilderliste.
 */
final class Template
{
    public const MAX = 20_000;
    private const VOID = ['img', 'br', 'hr', 'input'];
    private const TAGS = ['div', 'section', 'article', 'header', 'footer', 'aside', 'nav', 'figure', 'figcaption', 'p', 'h2', 'h3', 'h4', 'h5', 'h6', 'span', 'strong', 'em', 'b', 'i', 'u', 's', 'small', 'sub', 'sup', 'mark', 'time', 'abbr', 'code', 'pre',
        'blockquote', 'cite', 'q', 'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'hr', 'br', 'a', 'img', 'details', 'summary'];
    private const SVG = ['svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon'];
    private const SCRIPT_TAGS = ['button', 'input', 'select', 'option', 'optgroup', 'textarea', 'label', 'canvas', 'output', 'progress', 'meter', 'fieldset', 'legend'];
    private const ATTRS = ['class', 'title', 'lang', 'dir', 'role', 'hidden', 'open', 'datetime', 'colspan', 'rowspan', 'scope', 'start', 'reversed', 'target', 'rel', 'alt', 'width', 'height', 'loading'];
    private const SVG_ATTRS = ['viewbox', 'fill', 'stroke', 'd', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'x2', 'y1', 'y2', 'points', 'transform', 'opacity', 'fill-rule', 'clip-rule', 'fill-opacity', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-dasharray', 'stroke-dashoffset', 'stroke-opacity', 'preserveaspectratio', 'focusable', 'xmlns'];
    private const SCRIPT_ATTRS = ['id', 'for', 'type', 'value', 'min', 'max', 'low', 'high', 'optimum', 'step', 'placeholder', 'name', 'disabled', 'checked', 'selected', 'multiple', 'rows', 'cols', 'maxlength', 'tabindex', 'autocomplete', 'inputmode', 'readonly', 'label'];
    private const PLAIN = ['text', 'textarea', 'select'];

    /** @var array<string,list<array>> */
    private static array $trees = [];

    /** @param array<string,array<string,mixed>> $fields */
    public static function check(string $html, array $fields, bool $script): void
    {
        if (strlen($html) > self::MAX || trim($html) === '') {
            throw self::no(trim($html) === '' ? t('Die Vorlage ist leer.') : t('ist zu lang (höchstens %s Zeichen).', self::MAX));
        }
        if (!mb_check_encoding($html, 'UTF-8') || str_contains($html, "\0")) {
            throw self::no(t('enthält ungültige Zeichen.'));
        }
        self::tree($html, $fields, $script);
    }

    /**
     * @param array<string,array<string,mixed>> $fields
     * @param array<string,mixed> $data
     * @param array{image:callable,href:callable,rich:callable,file:callable,video:callable,edit:?callable} $how
     */
    public static function render(string $html, array $fields, array $data, bool $script, array $how): string
    {
        return self::out(self::tree($html, $fields, $script), [['fields' => $fields, 'data' => $data, 'path' => '']], $how);
    }

    // ---- Lesen ------------------------------------------------------------------------------

    /** @return list<array> */
    private static function tree(string $html, array $fields, bool $script): array
    {
        return self::$trees[md5(serialize([$html, $fields, $script]))] ??= (static function () use ($html, $fields, $script): array {
            if (preg_match('~</?\{\{|<[a-z][^<>"\'{]*(?:"[^"]*"[^<>"\'{]*|\'[^\']*\'[^<>"\'{]*)*\{\{~i', $html)) {
                throw self::no(t('Platzhalter dürfen nur in Texten und in Werten von Attributen stehen.'));
            }
            $doc = new \DOMDocument();
            $before = libxml_use_internal_errors(true);
            $doc->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NONET);
            libxml_clear_errors();
            libxml_use_internal_errors($before);
            $body = $doc->getElementsByTagName('body')->item(0);
            // Was der Parser in den Kopf verschiebt (style, meta, link …), gehört nicht in eine Vorlage.
            foreach ($doc->getElementsByTagName('head') as $head) {
                foreach ($head->childNodes as $n) {
                    if ($n instanceof \DOMElement) {
                        throw self::no(t('<%s> ist hier nicht erlaubt.', $n->nodeName));
                    }
                }
            }
            return $body ? self::children($body, [$fields], $script) : [];
        })();
    }

    /**
     * @param list<array<string,array<string,mixed>>> $scopes innerste Felder zuletzt
     * @return list<array>
     */
    private static function children(\DOMNode $node, array $scopes, bool $script): array
    {
        $parts = [];
        foreach ($node->childNodes as $n) {
            if ($n instanceof \DOMText) {
                array_push($parts, ...self::tokens((string) $n->nodeValue));
            } elseif ($n instanceof \DOMElement) {
                $parts[] = ['node', $n];
            } elseif (!$n instanceof \DOMComment) {
                throw self::no(t('enthält ungültige Zeichen.'));
            }
        }
        $i = 0;
        return self::sequence($parts, $i, null, $scopes, $script, false);
    }

    /** Zerlegt Text in feste Teile und Platzhalter. @return list<array> */
    private static function tokens(string $s): array
    {
        $out = [];
        foreach (preg_split('/(\{\{.*?\}\})/s', $s, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $p) {
            if ($i % 2 === 0) {
                if (str_contains($p, '{{') || str_contains($p, '}}')) {
                    throw self::no(t('Ein Platzhalter ist nicht geschlossen.'));
                }
                if ($p !== '') {
                    $out[] = ['t', $p];
                }
            } elseif (preg_match('/^\{\{\s*([#^\/]?)\s*(\.|[a-z][a-z0-9_]*)\s*(?:=\s*([\w-]+)\s*)?\}\}$/', $p, $m) && (!isset($m[3]) || $m[1] === '#')) {
                $out[] = [['' => 'v', '#' => 'open', '^' => 'open', '/' => 'close'][$m[1]], $m[2], $m[1] === '^', $m[3] ?? null];
            } else {
                throw self::no(t('Unbekannter Platzhalter: %s', $p));
            }
        }
        return $out;
    }

    /** Baut aus einer flachen Folge einen Baum. Ein Abschnitt endet immer im selben Element, in dem er beginnt. */
    private static function sequence(array $parts, int &$i, ?string $until, array $scopes, bool $script, bool $attr): array
    {
        $out = [];
        while ($i < count($parts)) {
            $p = $parts[$i++];
            switch ($p[0]) {
                case 't':
                    $out[] = $p;
                    break;
                case 'node':
                    $out[] = self::element($p[1], $scopes, $script);
                    break;
                case 'v':
                    [$level, $def] = self::lookup($p[1], $scopes);
                    if ($attr ? !in_array($def['type'], self::PLAIN, true) : in_array($def['type'], ['bool', 'link', 'images', 'items'], true)) {
                        throw self::no(match ($def['type']) {
                            'link', 'file' => t('{{%s}} gehört in ein href-Attribut: <a href="{{%s}}">.', $p[1], $p[1]),
                            'image' => t('{{%s}} gehört in den Text oder in <img src="{{%s}}">.', $p[1], $p[1]),
                            default => t('{{%s}} lässt sich nur als Abschnitt benutzen: {{#%s}}…{{/%s}}', $p[1], $p[1], $p[1]),
                        });
                    }
                    $out[] = ['v', $p[1], $level, $def];
                    break;
                case 'open':
                    [$level, $def] = self::lookup($p[1], $scopes);
                    $inner = $scopes;
                    $repeat = !$p[2] && in_array($def['type'], ['items', 'images'], true);
                    if ($repeat) {
                        if ($attr || count($scopes) > 1) {
                            throw self::no(t('Listen lassen sich nicht in Attributen oder in anderen Listen wiederholen: %s', $p[1]));
                        }
                        $inner[] = $def['type'] === 'items' ? $def['fields'] : ['.' => ['type' => 'image']];
                    }
                    if ($p[3] !== null && ($def['type'] !== 'select' || !isset($def['options'][$p[3]]))) {
                        throw self::no(t('„%s“ ist keine Auswahl von %s.', $p[3], $p[1]));
                    }
                    $out[] = ['s', $p[1], $level, $p[2], $p[3], $repeat, self::sequence($parts, $i, $p[1], $inner, $script, $attr)];
                    break;
                case 'close':
                    if ($p[1] === $until) {
                        return $out;
                    }
                    throw self::no(t('{{/%s}} hat im selben Element keinen Anfang.', $p[1]));
            }
        }
        if ($until !== null) {
            throw self::no(t('{{#%s}} wird im selben Element nicht geschlossen.', $until));
        }
        return $out;
    }

    /** @return array{0:int,1:array<string,mixed>} */
    private static function lookup(string $name, array $scopes): array
    {
        for ($l = count($scopes) - 1; $l >= 0; $l--) {
            if (isset($scopes[$l][$name])) {
                return [$l, $scopes[$l][$name]];
            }
        }
        throw self::no(t('Das Feld „%s“ gibt es hier nicht. Möglich sind: %s', $name, implode(', ', array_merge(...array_map('array_keys', $scopes)))));
    }

    private static function element(\DOMElement $n, array $scopes, bool $script): array
    {
        $tag = strtolower($n->nodeName);
        $svg = in_array($tag, self::SVG, true);
        if (!$svg && !in_array($tag, self::TAGS, true) && !($script && in_array($tag, self::SCRIPT_TAGS, true))) {
            throw self::no(in_array($tag, ['script', 'style'], true) ? t('<%s> gehört nicht in die Vorlage. Dafür gibt es die Angaben css und js.', $tag) : t('<%s> ist hier nicht erlaubt.', $tag));
        }
        $attrs = [];
        foreach ($n->attributes as $a) {
            $name = strtolower($a->nodeName);
            $parts = self::tokens($a->nodeValue ?? '');
            $only = count($parts) === 1 && $parts[0][0] === 'v' ? self::lookup($parts[0][1], $scopes) : null;
            if ($tag === 'a' && $name === 'href') {
                if ($only && in_array($only[1]['type'], ['link', 'file'], true)) {
                    $attrs['href'] = ['field', $parts[0][1], ...$only];
                    continue;
                }
                if (count($parts) <= 1 && ($parts[0][0] ?? 't') === 't' && Util::link($parts[0][1] ?? '') === '') {
                    throw self::no(t('%s: ist keine gültige Adresse. Beispiele: https://beispiel.de, mailto:name@beispiel.de, tel:+43123456', $a->nodeValue ?? ''));
                }
            } elseif ($tag === 'img' && $name === 'src') {
                if (!$only || $only[1]['type'] !== 'image') {
                    throw self::no(t('Bilder kommen aus einem Bildfeld: <img src="{{feldname}}">.'));
                }
                $attrs['src'] = ['field', $parts[0][1], ...$only];
                continue;
            } elseif (!in_array($name, self::ATTRS, true) && !preg_match('/^aria-[a-z]+$/', $name) && !($svg && in_array($name, self::SVG_ATTRS, true))
                && !($script && (in_array($name, self::SCRIPT_ATTRS, true) || preg_match('/^data-[a-z0-9-]+$/', $name)))) {
                throw self::no(t('Das Attribut %s ist hier nicht erlaubt.', $name));
            }
            if ($svg && str_contains(strtolower($a->nodeValue ?? ''), 'url(')) {
                throw self::no(t('Das Attribut %s ist hier nicht erlaubt.', $name));
            }
            $i = 0;
            $attrs[$name] = ['parts', self::sequence($parts, $i, null, $scopes, $script, true)];
        }
        if ($tag === 'img' && !isset($attrs['src'])) {
            throw self::no(t('Bilder kommen aus einem Bildfeld: <img src="{{feldname}}">.'));
        }
        $kids = self::children($n, $scopes, $script);
        // Formatierter Text besteht aus Absätzen; ein Absatz im Absatz wäre ungültig.
        return ['e', $tag === 'p' && self::hasRich($kids) ? 'div' : $tag, $attrs, $kids];
    }

    private static function hasRich(array $nodes): bool
    {
        foreach ($nodes as $n) {
            if ($n[0] === 'v' && in_array($n[3]['type'], ['richtext', 'video'], true) || $n[0] === 's' && self::hasRich($n[6])) {
                return true;
            }
        }
        return false;
    }

    // ---- Schreiben --------------------------------------------------------------------------

    private static function out(array $nodes, array $scopes, array $how): string
    {
        $out = '';
        foreach ($nodes as $n) {
            $out .= match ($n[0]) {
                't' => e($n[1]),
                'v' => self::value($n, $scopes, $how, true),
                'e' => self::tag($n, $scopes, $how),
                's' => self::section($n, $scopes, static fn($nodes, $scopes) => self::out($nodes, $scopes, $how)),
            };
        }
        return $out;
    }

    private static function section(array $n, array $scopes, callable $inner): string
    {
        [, $name, $level, $not, $equals, $repeat, $nodes] = $n;
        $v = $scopes[$level]['data'][$name] ?? null;
        if (!$repeat) {
            $on = $equals !== null ? $v === $equals : !in_array($v, [null, '', false, []], true);
            return $on !== $not ? $inner($nodes, $scopes) : '';
        }
        $out = '';
        foreach ($v ?? [] as $i => $item) {
            $out .= $inner($nodes, [...$scopes, ['data' => is_array($item) ? $item : ['.' => $item], 'path' => "$name.$i."]]);
        }
        return $out;
    }

    /** Wert im Text, je nach Feldart. Mit $mark bekommt er eine Marke zum Schreiben auf der Seite. */
    private static function value(array $n, array $scopes, array $how, bool $mark): string
    {
        [, $name, $level, $def] = $n;
        $v = $scopes[$level]['data'][$name] ?? null;
        $kind = ['text' => 'text', 'textarea' => 'area', 'richtext' => 'rich'][$def['type']] ?? null;
        $edit = $mark && $kind && $how['edit'] ? $how['edit']($scopes[$level]['path'] . $name) : '';
        $s = match ($def['type']) {
            'text' => e((string) $v),
            'textarea' => nl2br(e((string) $v), false),
            'select' => e((string) ($def['options'][$v] ?? '')),
            'richtext' => $v || $edit !== '' ? "<div class=\"prose\"$edit>" . $how['rich']((string) $v) . '</div>' : '',
            'image' => $how['image']($v, '', self::path($scopes[$level]['path'], $name)),
            'file' => e((string) ($how['file']($v)['name'] ?? '')),
            'video' => $how['video']((string) $v),
        };
        return $edit !== '' && $kind !== 'rich' ? "<span$edit>$s</span>" : $s;
    }

    /** Weg zu einem Wert wie „zeilen.0.name“; in einer Bilderliste zeigt schon „bilder.0“ auf das Bild. */
    private static function path(string $scope, string $name): string
    {
        return $name === '.' ? rtrim($scope, '.') : $scope . $name;
    }

    private static function tag(array $n, array $scopes, array $how): string
    {
        [, $tag, $attrs, $kids] = $n;
        $plain = static fn(array $parts) => self::flat($parts, $scopes);
        if ($tag === 'img') {
            [, $name, $level] = $attrs['src'];
            return $how['image']($scopes[$level]['data'][$name] ?? null, isset($attrs['class']) ? trim($plain($attrs['class'][1])) : '', self::path($scopes[$level]['path'], $name));
        }
        $h = "<$tag";
        foreach ($attrs as $name => $a) {
            if ($name === 'href') {
                if ($a[0] === 'field') {
                    $v = $scopes[$a[2]]['data'][$a[1]] ?? null;
                    $href = $a[3]['type'] === 'file' ? ($how['file']($v)['url'] ?? null) : $how['href'](Util::link((string) $v));
                } else {
                    $href = $how['href'](Util::link($plain($a[1])));
                }
                $h .= $href === null ? '' : ' href="' . e($href) . '"';
                continue;
            }
            $value = $plain($a[1]);
            if (in_array($tag, self::SVG, true) && stripos($value, 'url(') !== false) {
                continue;
            }
            $h .= ' ' . (['viewbox' => 'viewBox', 'preserveaspectratio' => 'preserveAspectRatio'][$name] ?? $name) . '="' . e($name === 'class' ? trim($value) : $value) . '"';
        }
        if (in_array($tag, self::VOID, true)) {
            return "$h>";
        }
        // Steht nur ein Wert im Element, trägt es selbst die Marke, und ohne Wert entfällt es ganz.
        $real = array_values(array_filter($kids, static fn($k) => $k[0] !== 't' || trim($k[1]) !== ''));
        if (count($real) === 1 && $real[0][0] === 'v' && in_array($real[0][3]['type'], ['text', 'textarea'], true)) {
            [, $name, $level, $def] = $real[0];
            $edit = $how['edit'] ? $how['edit']($scopes[$level]['path'] . $name) : '';
            $s = self::value($real[0], $scopes, $how, false);
            return $s === '' && $edit === '' ? '' : "$h$edit>$s</$tag>";
        }
        return "$h>" . self::out($kids, $scopes, $how) . "</$tag>";
    }

    /** Unmaskierter Text für einen Attributwert. */
    private static function flat(array $nodes, array $scopes): string
    {
        $out = '';
        foreach ($nodes as $n) {
            $out .= match ($n[0]) {
                't' => $n[1],
                'v' => (string) ($scopes[$n[2]]['data'][$n[1]] ?? ''),
                's' => self::section($n, $scopes, self::flat(...)),
            };
        }
        return $out;
    }

    private static function no(string $why): InvalidInput
    {
        return new InvalidInput('HTML: ' . $why);
    }
}
