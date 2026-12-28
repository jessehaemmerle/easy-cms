<?php
declare(strict_types=1);

namespace EasyCms;

/**
 * Die eine Beschreibung aller Bausteine. Editor, Prüfung, Darstellung und die Referenz für Claude
 * lesen alle von hier.
 */
final class Blocks
{
    public const MAX_BLOCKS = 100;
    private const MAX_ITEMS = 60;

    /** @return array<string,array{label:string,help:string,fields:array<string,array<string,mixed>>}> */
    public static function schema(): array
    {
        $text = static fn(string $label, int $max = 200, string $help = '') => ['type' => 'text', 'label' => $label, 'max' => $max, 'help' => $help];
        $area = static fn(string $label, int $max = 1000) => ['type' => 'textarea', 'label' => $label, 'max' => $max, 'help' => ''];
        $rich = static fn(string $label) => ['type' => 'richtext', 'label' => $label, 'max' => 60000, 'help' => ''];
        $image = static fn(string $label) => ['type' => 'image', 'label' => $label, 'help' => ''];
        $link = static fn(string $label) => ['type' => 'link', 'label' => $label, 'max' => 2000, 'help' => ''];
        $select = static fn(string $label, array $options) => ['type' => 'select', 'label' => $label, 'options' => $options, 'default' => array_key_first($options), 'help' => ''];
        $bool = static fn(string $label, bool $default = false) => ['type' => 'bool', 'label' => $label, 'default' => $default, 'help' => ''];
        $items = static fn(string $label, string $one, array $fields) => ['type' => 'items', 'label' => $label, 'item_label' => $one, 'fields' => $fields, 'help' => ''];

        return [
            'hero' => ['label' => t('Titelbereich'), 'help' => t('Große Überschrift mit Bild und Button, meist ganz oben'), 'fields' => [
                'heading' => $text(t('Überschrift')),
                'text' => $area(t('Text darunter'), 600),
                'image' => $image(t('Bild')),
                'layout' => $select(t('Anordnung'), ['split' => t('Bild neben dem Text'), 'cover' => t('Text auf dem Bild')]),
                'button_label' => $text(t('Beschriftung des Buttons'), 60),
                'button_link' => $link(t('Ziel des Buttons')),
            ]],
            'text' => ['label' => t('Text'), 'help' => t('Absätze, Überschriften, Listen, Tabellen'), 'fields' => [
                'text' => $rich(t('Text')),
            ]],
            'image' => ['label' => t('Bild'), 'help' => t('Ein einzelnes Bild mit Bildunterschrift'), 'fields' => [
                'image' => $image(t('Bild')),
                'caption' => $text(t('Bildunterschrift'), 300),
                'width' => $select(t('Breite'), ['normal' => t('Wie der Text'), 'wide' => t('Breit'), 'full' => t('Ganze Seitenbreite')]),
            ]],
            'image_text' => ['label' => t('Bild und Text'), 'help' => t('Bild auf der einen, Text auf der anderen Seite'), 'fields' => [
                'heading' => $text(t('Überschrift')),
                'text' => $rich(t('Text')),
                'image' => $image(t('Bild')),
                'image_side' => $select(t('Bild steht'), ['left' => t('Links'), 'right' => t('Rechts')]),
                'button_label' => $text(t('Beschriftung des Buttons'), 60),
                'button_link' => $link(t('Ziel des Buttons')),
            ]],
            'gallery' => ['label' => t('Galerie'), 'help' => t('Mehrere Bilder im Raster'), 'fields' => [
                'heading' => $text(t('Überschrift')),
                'images' => ['type' => 'images', 'label' => t('Bilder'), 'help' => ''],
            ]],
            'cards' => ['label' => t('Karten'), 'help' => t('Leistungen, Team oder Produkte nebeneinander'), 'fields' => [
                'heading' => $text(t('Überschrift')),
                'items' => $items(t('Karten'), t('Karte'), [
                    'image' => $image(t('Bild')),
                    'title' => $text(t('Titel')),
                    'text' => $area(t('Text'), 1500),
                    'link_label' => $text(t('Beschriftung des Links'), 60),
                    'link' => $link(t('Ziel des Links')),
                ]),
            ]],
            'quote' => ['label' => t('Zitat'), 'help' => t('Kundenstimme oder Leitsatz'), 'fields' => [
                'text' => $area(t('Zitat')),
                'author' => $text(t('Von wem')),
            ]],
            'faq' => ['label' => t('Fragen und Antworten'), 'help' => t('Fragen, die sich zum Lesen aufklappen lassen'), 'fields' => [
                'heading' => $text(t('Überschrift')),
                'items' => $items(t('Fragen'), t('Frage'), [
                    'question' => $text(t('Frage'), 300),
                    'answer' => $rich(t('Antwort')),
                ]),
            ]],
            'cta' => ['label' => t('Aufruf mit Button'), 'help' => t('Farbige Fläche, die zu einer Handlung einlädt'), 'fields' => [
                'heading' => $text(t('Überschrift')),
                'text' => $area(t('Text'), 600),
                'button_label' => $text(t('Beschriftung des Buttons'), 60),
                'button_link' => $link(t('Ziel des Buttons')),
            ]],
            'video' => ['label' => t('Video'), 'help' => t('YouTube oder Vimeo, lädt erst nach einem Klick'), 'fields' => [
                'url' => ['type' => 'video', 'label' => t('Adresse des Videos'), 'max' => 500, 'help' => t('Zum Beispiel https://www.youtube.com/watch?v=…')],
                'title' => $text(t('Titel des Videos')),
                'image' => $image(t('Vorschaubild')),
            ]],
            'files' => ['label' => t('Downloads'), 'help' => t('PDF-Dateien zum Herunterladen'), 'fields' => [
                'heading' => $text(t('Überschrift')),
                'items' => $items(t('Dateien'), t('Datei'), [
                    'file' => ['type' => 'file', 'label' => t('PDF-Datei'), 'help' => ''],
                    'label' => $text(t('Beschriftung')),
                ]),
            ]],
            'contact' => ['label' => t('Kontaktformular'), 'help' => t('Nachrichten landen im Admin-Bereich und per E-Mail bei dir'), 'fields' => [
                'heading' => $text(t('Überschrift')),
                'text' => $area(t('Text darüber'), 600),
                'phone' => $bool(t('Auch nach der Telefonnummer fragen')),
            ]],
            'news' => ['label' => t('Neueste Beiträge'), 'help' => t('Zeigt automatisch die letzten Beiträge'), 'fields' => [
                'heading' => $text(t('Überschrift')),
                'count' => $select(t('Anzahl'), ['3' => '3', '6' => '6', '9' => '9']),
            ]],
            'divider' => ['label' => t('Trenner'), 'help' => t('Linie zwischen zwei Abschnitten'), 'fields' => []],
        ];
    }

    /**
     * Prüft und ergänzt Bausteine. Unbekanntes wird abgelehnt statt still verworfen.
     * @param array<mixed> $blocks
     * @return list<array<string,mixed>>
     */
    public static function normalize(array $blocks): array
    {
        if (count($blocks) > self::MAX_BLOCKS) {
            throw new InvalidInput(t('Eine Seite kann höchstens %s Bausteine haben.', self::MAX_BLOCKS));
        }
        $schema = self::schema();
        $out = $seen = [];
        foreach (array_values($blocks) as $i => $b) {
            $where = t('Baustein %s', $i + 1);
            if (!is_array($b) || !is_string($b['type'] ?? null) || !isset($schema[$b['type']])) {
                throw new InvalidInput($where . ': ' . t('unbekannte Art. Möglich sind: %s', implode(', ', array_keys($schema))));
            }
            $id = $b['id'] ?? null;
            if (!is_string($id) || !preg_match('/^b[0-9a-f]{8}$/', $id) || isset($seen[$id])) {
                $id = 'b' . bin2hex(random_bytes(4));
            }
            $seen[$id] = true;
            $data = $b;
            unset($data['id'], $data['type']);
            $out[] = ['id' => $id, 'type' => $b['type']] + self::fields($schema[$b['type']]['fields'], $data, $where . ' (' . $schema[$b['type']]['label'] . ')');
        }
        return $out;
    }

    private static function fields(array $defs, array $data, string $where): array
    {
        if ($extra = array_diff(array_keys($data), array_keys($defs))) {
            throw new InvalidInput($where . ': ' . t('unbekanntes Feld „%s“. Möglich sind: %s', (string) reset($extra), implode(', ', array_keys($defs)) ?: '–'));
        }
        $out = [];
        foreach ($defs as $name => $def) {
            // Der Feldname in eckigen Klammern hilft Claude; der Admin-Bereich blendet ihn aus.
            $out[$name] = self::field($def, $data[$name] ?? null, "$where, {$def['label']} [$name]");
        }
        return $out;
    }

    private static function field(array $def, mixed $v, string $where): mixed
    {
        switch ($def['type']) {
            case 'image':
            case 'file':
                return self::id($v, $where);
            case 'images':
                if ($v !== null && !is_array($v)) {
                    throw new InvalidInput("$where: " . t('erwartet eine Liste.'));
                }
                return array_values(array_filter(array_map(static fn($x) => self::id($x, $where), array_slice($v ?? [], 0, self::MAX_ITEMS))));
            case 'bool':
                return $v === null ? $def['default'] : in_array($v, [true, 1, '1', 'true', 'on'], true);
            case 'items':
                if ($v !== null && (!is_array($v) || count($v) > self::MAX_ITEMS)) {
                    throw new InvalidInput("$where: " . t('erwartet eine Liste.'));
                }
                $items = [];
                foreach (array_values($v ?? []) as $i => $item) {
                    if (!is_array($item)) {
                        throw new InvalidInput("$where: " . t('erwartet eine Liste.'));
                    }
                    $items[] = self::fields($def['fields'], $item, "$where " . ($i + 1));
                }
                return $items;
        }
        if ($v !== null && !is_scalar($v)) {
            throw new InvalidInput("$where: " . t('erwartet einen Text.'));
        }
        $s = trim((string) $v);
        if (!mb_check_encoding($s, 'UTF-8')) {
            throw new InvalidInput("$where: " . t('enthält ungültige Zeichen.'));
        }
        if ($def['type'] === 'select') {
            $s = $s === '' ? (string) $def['default'] : $s;
            if (!isset($def['options'][$s])) {
                throw new InvalidInput("$where: " . t('Möglich sind: %s', implode(', ', array_keys($def['options']))));
            }
            return $s;
        }
        if (mb_strlen($s) > $def['max']) {
            throw new InvalidInput("$where: " . t('ist zu lang (höchstens %s Zeichen).', $def['max']));
        }
        if ($def['type'] === 'richtext') {
            return Html::clean($s);
        }
        if ($def['type'] === 'link' && $s !== '') {
            $link = Util::link(preg_match('~^(www\.|[\w-]+(\.[\w-]+)*\.[a-z]{2,}(/|$))~i', $s) ? "https://$s" : $s);
            return $link !== '' ? $link : throw new InvalidInput("$where: " . t('ist keine gültige Adresse. Beispiele: https://beispiel.de, mailto:name@beispiel.de, tel:+43123456'));
        }
        if ($def['type'] === 'video' && $s !== '' && !self::video($s)) {
            throw new InvalidInput("$where: " . t('Bitte die Adresse eines Videos bei YouTube oder Vimeo eingeben.'));
        }
        return $s;
    }

    private static function id(mixed $v, string $where): ?int
    {
        if ($v === null || $v === '' || $v === 0) {
            return null;
        }
        if (!is_int($v) && !(is_string($v) && ctype_digit($v))) {
            throw new InvalidInput("$where: " . t('erwartet die Nummer einer Datei aus der Mediathek.'));
        }
        return (int) $v;
    }

    /** @return array{0:string,1:string}|null Anbieter und Kennung */
    public static function video(string $url): ?array
    {
        if (preg_match('~^https?://(?:www\.|m\.)?(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})(?![\w-])~i', $url, $m)) {
            return ['youtube', $m[1]];
        }
        if (preg_match('~^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d+)~i', $url, $m)) {
            return ['vimeo', $m[1]];
        }
        return null;
    }

    /** Alle Mediennummern, die in Bausteinen vorkommen. @return list<int> */
    public static function mediaIds(array $blocks): array
    {
        $ids = [];
        $walk = static function (array $defs, array $data) use (&$walk, &$ids): void {
            foreach ($defs as $name => $def) {
                $v = $data[$name] ?? null;
                if (in_array($def['type'], ['image', 'file'], true) && $v) {
                    $ids[] = $v;
                } elseif ($def['type'] === 'images') {
                    array_push($ids, ...($v ?? []));
                } elseif ($def['type'] === 'items') {
                    foreach ($v ?? [] as $item) {
                        $walk($def['fields'], $item);
                    }
                }
            }
        };
        $schema = self::schema();
        foreach ($blocks as $b) {
            $walk($schema[$b['type']]['fields'] ?? [], $b);
        }
        return array_values(array_unique($ids));
    }

    /** Kurze Referenz für Claude. @return array<string,mixed> */
    public static function reference(): array
    {
        $describe = static function (array $defs) use (&$describe): array {
            $out = [];
            foreach ($defs as $name => $d) {
                $out[$name] = match ($d['type']) {
                    'text', 'textarea' => "plain text, max {$d['max']} characters",
                    'richtext' => 'HTML limited to p, h2, h3, h4, strong, em, u, s, a, ul, ol, li, blockquote, table, br. Everything else is removed.',
                    'image', 'file' => $d['type'] === 'file' ? 'media id of a PDF or null' : 'media id of an image or null',
                    'images' => 'list of media ids',
                    'bool' => 'true or false',
                    'link' => 'https://…, mailto:…, tel:…, or page:ID for a page or post of this site (follows address and language)',
                    'video' => 'YouTube or Vimeo URL',
                    'select' => 'one of: ' . implode(', ', array_keys($d['options'])),
                    'items' => [$describe($d['fields'])],
                };
            }
            return $out;
        };
        return array_map(static fn($b) => ['use' => $b['label'] . ': ' . $b['help'], 'fields' => $describe($b['fields'])], self::schema());
    }
}
