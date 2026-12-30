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
    /** Was nicht in Spalten passt. */
    public const TOP_ONLY = ['hero', 'columns'];
    /** Felder, die man im Seiteneditor direkt auf der Seite schreibt. Renderer kennzeichnet sie. */
    private const INLINE = ['hero' => ['heading', 'text'], 'text' => ['text'], 'image' => ['caption'], 'image_text' => ['heading', 'text'], 'gallery' => ['heading'], 'cards' => ['heading'], 'quote' => ['text', 'author'],
        'faq' => ['heading'], 'cta' => ['heading', 'text'], 'files' => ['heading'], 'contact' => ['heading', 'text'], 'news' => ['heading'],
        'carousel' => ['heading'], 'features' => ['heading', 'text'], 'stats' => ['heading'], 'testimonials' => ['heading'], 'prices' => ['heading', 'text'], 'steps' => ['heading', 'text'], 'team' => ['heading', 'text'], 'logos' => ['heading']];
    /** Titelbereiche, die ihre Fläche selbst mitbringen. Hintergrund, Abstand und Ausrichtung gelten dort nicht. */
    public const FULL_HEROES = ['cover', 'full', 'panel'];

    /** @var null|\Closure():array Eigene Baustein-Arten der Website */
    private static ?\Closure $custom = null;

    public static function source(?\Closure $custom): void
    {
        self::$custom = $custom;
    }

    /**
     * Alle Arten, auch eigene. Gelöschte eigene Arten tragen „deleted“: Vorhandene Inhalte funktionieren weiter.
     * @return array<string,array{label:string,help:string,fields:array<string,array<string,mixed>>}>
     */
    public static function schema(): array
    {
        $all = self::builtIn();
        foreach (self::INLINE as $type => $names) {
            foreach ($names as $n) {
                $all[$type]['fields'][$n]['inline'] = true;
            }
        }
        $all += self::$custom ? (self::$custom)() : [];
        $section = self::section();
        foreach ($all as $type => $s) {
            // Eigene Bausteine, die einen dieser Namen selbst benutzen, behalten ihr Feld.
            if ($type !== 'divider' && !array_intersect_key($s['fields'], $section)) {
                $all[$type]['fields'] += $type === 'hero' ? array_map(static fn($f) => ['when' => ['layout' => ['split', 'center', 'collage']] + ($f['when'] ?? [])] + $f, $section) : $section;
            }
        }
        return $all;
    }

    /** Felder, die jeder Baustein hat: Fläche, Abstand und Ausrichtung des Abschnitts. @return array<string,array<string,mixed>> */
    private static function section(): array
    {
        $select = static fn(string $label, array $options) => ['type' => 'select', 'label' => $label, 'options' => $options, 'default' => array_key_first($options), 'help' => '', 'section' => true];
        return [
            'background' => $select(t('Hintergrund'), ['none' => t('Ohne'), 'soft' => t('Sanft'), 'accent' => t('Akzentfarbe'), 'dark' => t('Dunkel'), 'image' => t('Bild')]),
            'background_image' => ['type' => 'image', 'label' => t('Hintergrundbild'), 'help' => '', 'section' => true, 'when' => ['background' => ['image']]],
            'space' => $select(t('Abstand oben und unten'), ['normal' => t('Normal'), 'tight' => t('Eng'), 'airy' => t('Luftig')]),
            'align' => $select(t('Ausrichtung'), ['left' => t('Links'), 'center' => t('Mitte')]),
        ];
    }

    /** @return array<string,array{label:string,help:string,fields:array<string,array<string,mixed>>}> */
    private static function builtIn(): array
    {
        $text = static fn(string $label, int $max = 200, string $help = '') => ['type' => 'text', 'label' => $label, 'max' => $max, 'help' => $help];
        $area = static fn(string $label, int $max = 1000) => ['type' => 'textarea', 'label' => $label, 'max' => $max, 'help' => ''];
        $rich = static fn(string $label) => ['type' => 'richtext', 'label' => $label, 'max' => 60000, 'help' => ''];
        $image = static fn(string $label) => ['type' => 'image', 'label' => $label, 'help' => ''];
        $link = static fn(string $label) => ['type' => 'link', 'label' => $label, 'max' => 2000, 'help' => ''];
        $select = static fn(string $label, array $options) => ['type' => 'select', 'label' => $label, 'options' => $options, 'default' => array_key_first($options), 'help' => ''];
        $bool = static fn(string $label, bool $default = false) => ['type' => 'bool', 'label' => $label, 'default' => $default, 'help' => ''];
        $items = static fn(string $label, string $one, array $fields) => ['type' => 'items', 'label' => $label, 'item_label' => $one, 'fields' => $fields, 'help' => ''];

        $icon = static fn(string $label) => ['type' => 'icon', 'label' => $label, 'options' => Icons::names(), 'default' => '', 'help' => ''];
        $when = static fn(array $def, string $field, string ...$is) => $def + ['when' => [$field => $is]];

        $groups = [
            t('Einstieg') => ['hero', 'carousel', 'cta', 'buttons'], t('Text und Aufbau') => ['text', 'columns', 'quote', 'faq', 'steps', 'divider'], t('Bilder und Medien') => ['image', 'image_text', 'gallery', 'video', 'logos', 'files'],
            t('Angebot und Vertrauen') => ['cards', 'features', 'prices', 'testimonials', 'stats', 'team'], t('Kontakt und Aktuelles') => ['contact', 'news'],
        ];
        $all = [
            'hero' => ['label' => t('Titelbereich'), 'help' => t('Große Überschrift mit Bild und Button, meist ganz oben'), 'fields' => [
                'heading' => $text(t('Überschrift')),
                'text' => $area(t('Text darunter'), 600),
                'image' => $image(t('Bild')),
                'layout' => $select(t('Anordnung'), ['split' => t('Bild neben dem Text'), 'cover' => t('Text im Kasten auf dem Bild'), 'full' => t('Großes Bild mit Text darauf'), 'center' => t('Text in der Mitte'), 'panel' => t('Farbfläche mit Bild'), 'collage' => t('Drei Bilder als Collage')]),
                'image2' => $when($image(t('Zweites Bild')), 'layout', 'collage'),
                'image3' => $when($image(t('Drittes Bild')), 'layout', 'collage'),
                'button_label' => $text(t('Beschriftung des Buttons'), 60),
                'button_link' => $link(t('Ziel des Buttons')),
                'button2_label' => $text(t('Beschriftung des zweiten Buttons'), 60),
                'button2_link' => $link(t('Ziel des zweiten Buttons')),
            ]],
            'carousel' => ['label' => t('Karussell'), 'help' => t('Bilder mit Text zum Durchblättern'), 'fields' => [
                'heading' => $text(t('Überschrift')),
                'view' => $select(t('Darstellung'), ['stage' => t('Ein großes Bild'), 'row' => t('Mehrere nebeneinander')]),
                'items' => $items(t('Bilder'), t('Bild'), [
                    'image' => $image(t('Bild')),
                    'title' => $text(t('Titel')),
                    'text' => $area(t('Text'), 600),
                    'button_label' => $text(t('Beschriftung des Buttons'), 60),
                    'button_link' => $link(t('Ziel des Buttons')),
                ]),
            ]],
            'buttons' => ['label' => t('Buttons'), 'help' => t('Ein oder mehrere Buttons nebeneinander'), 'fields' => [
                'items' => $items(t('Buttons'), t('Button'), [
                    'label' => $text(t('Beschriftung'), 60),
                    'link' => $link(t('Ziel')),
                    'look' => $select(t('Aussehen'), ['fill' => t('Gefüllt'), 'outline' => t('Umrandet'), 'plain' => t('Nur Text')]),
                ]),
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
                'view' => $select(t('Darstellung'), ['grid' => t('Gleichmäßiges Raster'), 'mosaic' => t('Mosaik mit großen und kleinen Bildern')]),
                'images' => ['type' => 'images', 'label' => t('Bilder'), 'help' => ''],
            ]],
            'logos' => ['label' => t('Logoleiste'), 'help' => t('Logos von Partnern, Kunden oder Marken'), 'fields' => [
                'heading' => $text(t('Überschrift')),
                'images' => ['type' => 'images', 'label' => t('Logos'), 'help' => ''],
                'gray' => $bool(t('In Grau zeigen'), true),
            ]],
            'cards' => ['label' => t('Karten'), 'help' => t('Leistungen, Team oder Produkte nebeneinander'), 'fields' => [
                'heading' => $text(t('Überschrift')),
                'view' => $select(t('Darstellung'), ['plain' => t('Schlicht'), 'boxes' => t('Kästen'), 'tiles' => t('Text auf dem Bild')]),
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
            'features' => ['label' => t('Vorteile'), 'help' => t('Kurze Punkte mit Symbolen'), 'fields' => [
                'heading' => $text(t('Überschrift')),
                'text' => $area(t('Text darunter'), 600),
                'view' => $select(t('Darstellung'), ['top' => t('Symbol über dem Text'), 'side' => t('Symbol neben dem Text')]),
                'items' => $items(t('Punkte'), t('Punkt'), [
                    'icon' => $icon(t('Symbol')),
                    'title' => $text(t('Titel')),
                    'text' => $area(t('Text'), 600),
                ]),
            ]],
            'stats' => ['label' => t('Zahlen'), 'help' => t('Große Zahlen, die für sich sprechen'), 'fields' => [
                'heading' => $text(t('Überschrift')),
                'items' => $items(t('Zahlen'), t('Zahl'), [
                    'value' => $text(t('Zahl'), 20),
                    'label' => $text(t('Wofür sie steht'), 120),
                ]),
            ]],
            'testimonials' => ['label' => t('Kundenstimmen'), 'help' => t('Mehrere Zitate nebeneinander, mit Foto'), 'fields' => [
                'heading' => $text(t('Überschrift')),
                'items' => $items(t('Stimmen'), t('Stimme'), [
                    'text' => $area(t('Zitat')),
                    'name' => $text(t('Name')),
                    'role' => $text(t('Wer das ist')),
                    'image' => $image(t('Foto')),
                ]),
            ]],
            'prices' => ['label' => t('Preise'), 'help' => t('Pakete oder Tarife zum Vergleichen'), 'fields' => [
                'heading' => $text(t('Überschrift')),
                'text' => $area(t('Text darunter'), 600),
                'items' => $items(t('Pakete'), t('Paket'), [
                    'title' => $text(t('Name'), 80),
                    'price' => $text(t('Preis'), 40),
                    'note' => $text(t('Zusatz zum Preis'), 80, t('Zum Beispiel „im Monat“ oder „pro Stunde“')),
                    'text' => $area(t('Text'), 400),
                    'features' => ['help' => t('Eine Zeile je Punkt')] + $area(t('Was dabei ist'), 1500),
                    'button_label' => $text(t('Beschriftung des Buttons'), 60),
                    'button_link' => $link(t('Ziel des Buttons')),
                    'highlight' => $bool(t('Hervorheben')),
                ]),
            ]],
            'steps' => ['label' => t('Ablauf'), 'help' => t('Schritte mit Nummern der Reihe nach'), 'fields' => [
                'heading' => $text(t('Überschrift')),
                'text' => $area(t('Text darunter'), 600),
                'items' => $items(t('Schritte'), t('Schritt'), [
                    'title' => $text(t('Titel')),
                    'text' => $area(t('Text'), 600),
                ]),
            ]],
            'team' => ['label' => t('Team'), 'help' => t('Menschen mit Foto, Name und Aufgabe'), 'fields' => [
                'heading' => $text(t('Überschrift')),
                'text' => $area(t('Text darunter'), 600),
                'items' => $items(t('Personen'), t('Person'), [
                    'image' => $image(t('Foto')),
                    'name' => $text(t('Name')),
                    'role' => $text(t('Aufgabe')),
                    'text' => $area(t('Text'), 400),
                ]),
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
            'columns' => ['label' => t('Spalten'), 'help' => t('2 bis 4 Spalten, in denen andere Bausteine liegen'), 'fields' => [
                'layout' => $select(t('Aufteilung'), ['equal' => t('Alle gleich breit'), 'first' => t('Erste Spalte breiter'), 'last' => t('Letzte Spalte breiter')]),
                'columns' => ['type' => 'columns', 'label' => t('Spalten'), 'help' => ''],
            ]],
        ];
        $out = [];
        foreach ($groups as $group => $types) {
            foreach ($types as $type) {
                $out[$type] = $all[$type] + ['group' => $group];
            }
        }
        return $out;
    }

    /**
     * Prüft und ergänzt Bausteine. Unbekanntes wird abgelehnt statt still verworfen. Nur mit $lenient fallen
     * Felder weg, die eine eigene Art nicht mehr hat: Ein offener Editor kennt ihre Änderung noch nicht.
     * @param array<mixed> $blocks
     * @return list<array<string,mixed>>
     */
    public static function normalize(array $blocks, bool $lenient = false): array
    {
        $seen = [];
        return self::sequence($blocks, '', false, $lenient, $seen);
    }

    /** @param array<string,true> $seen vergebene Nummern der ganzen Seite */
    private static function sequence(array $blocks, string $in, bool $nested, bool $lenient, array &$seen): array
    {
        $schema = self::schema();
        $out = [];
        foreach (array_values($blocks) as $i => $b) {
            if (count($seen) >= self::MAX_BLOCKS) {
                throw new InvalidInput(t('Eine Seite kann höchstens %s Bausteine haben.', self::MAX_BLOCKS));
            }
            $where = $in . t('Baustein %s', $i + 1);
            if (!is_array($b) || !is_string($b['type'] ?? null) || !isset($schema[$b['type']])) {
                throw new InvalidInput($where . ': ' . t('unbekannte Art. Möglich sind: %s', implode(', ', array_keys(array_filter($schema, static fn($s) => empty($s['deleted']))))));
            }
            $s = $schema[$b['type']];
            if ($nested && in_array($b['type'], self::TOP_ONLY, true)) {
                throw new InvalidInput($where . ': ' . t('„%s“ passt nicht in eine Spalte.', $s['label']));
            }
            $id = $b['id'] ?? null;
            if (!is_string($id) || !preg_match('/^b[0-9a-f]{8}$/', $id) || isset($seen[$id])) {
                $id = 'b' . bin2hex(random_bytes(4));
            }
            $seen[$id] = true;
            $data = $b;
            unset($data['id'], $data['type']);
            if ($lenient && !empty($s['own'])) {
                $data = array_intersect_key($data, $s['fields']);
            }
            $where .= ' (' . $s['label'] . ')';
            if ($b['type'] === 'columns') {
                $cols = $data['columns'] ?? [[], []];
                if (!is_array($cols) || count($cols) < 2 || count($cols) > 4 || array_filter($cols, static fn($c) => !is_array($c))) {
                    throw new InvalidInput($where . ' [columns]: ' . t('erwartet 2 bis 4 Listen von Bausteinen.'));
                }
                $data['columns'] = [];
                foreach (array_values($cols) as $n => $c) {
                    $data['columns'][] = self::sequence($c, "$where, " . t('Spalte %s', $n + 1) . ', ', true, $lenient, $seen);
                }
            }
            $out[] = ['id' => $id, 'type' => $b['type']] + self::fields($s['fields'], $data, $where);
        }
        return $out;
    }

    /**
     * Bringt gespeicherte Bausteine auf den heutigen Stand: Passendes bleibt, neue Felder bekommen ihren
     * Vorgabewert. Bei eigenen Arten wird auch jeder Wert nach seiner heutigen Feldart geprüft.
     */
    public static function adapt(array $blocks): array
    {
        return self::adaptAll($blocks, self::schema());
    }

    private static function adaptAll(array $blocks, array $schema): array
    {
        foreach ($blocks as &$b) {
            $s = $schema[$b['type']] ?? null;
            if ($b['type'] === 'columns') {
                $b['columns'] = array_map(static fn($c) => self::adaptAll($c, $schema), $b['columns']);
            }
            if ($s) {
                $b = ['id' => $b['id'], 'type' => $b['type']] + (empty($s['own']) ? self::fill($s['fields'], $b) : self::adaptFields($s['fields'], $b));
            }
        }
        return $blocks;
    }

    /** Ergänzt Felder, die es beim Speichern noch nicht gab. */
    private static function fill(array $defs, array $data): array
    {
        $out = [];
        foreach ($defs as $name => $def) {
            $out[$name] = array_key_exists($name, $data) ? $data[$name] : self::field($def, null, '');
            if ($def['type'] === 'items') {
                $out[$name] = array_map(static fn($x) => self::fill($def['fields'], $x), $out[$name]);
            }
        }
        return $out;
    }

    private static function adaptFields(array $defs, array $data): array
    {
        $out = [];
        foreach ($defs as $name => $def) {
            $v = $data[$name] ?? null;
            if ($def['type'] === 'items') {
                $out[$name] = array_map(static fn($x) => self::adaptFields($def['fields'], is_array($x) ? $x : []), is_array($v) ? array_values($v) : []);
                continue;
            }
            if (is_string($v) && isset($def['max']) && !in_array($def['type'], ['richtext', 'link', 'video'], true)) {
                $v = mb_substr($v, 0, $def['max']);
            }
            try {
                $out[$name] = self::field($def, $v, '');
            } catch (InvalidInput) {
                $out[$name] = self::field($def, null, '');
            }
        }
        return $out;
    }

    /** Alle Bausteine der Reihe nach, auch die in Spalten. @return list<array<string,mixed>> */
    public static function flat(array $blocks): array
    {
        $out = [];
        foreach ($blocks as $b) {
            $out[] = $b;
            foreach ($b['type'] === 'columns' ? $b['columns'] : [] as $c) {
                array_push($out, ...$c);
            }
        }
        return $out;
    }

    /** Weg zu einem Baustein: Schlüssel bis zu seiner Liste und die Stelle darin. @return array{0:list<int|string>,1:int}|null */
    public static function find(array $blocks, ?string $id): ?array
    {
        foreach ($blocks as $i => $b) {
            if (($b['id'] ?? null) === $id) {
                return [[], $i];
            }
            foreach (($b['type'] ?? '') === 'columns' && is_array($b['columns'] ?? null) ? $b['columns'] : [] as $n => $c) {
                foreach (is_array($c) ? $c : [] as $j => $x) {
                    if (($x['id'] ?? null) === $id) {
                        return [[$i, 'columns', $n], $j];
                    }
                }
            }
        }
        return null;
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
            case 'columns':
                return $v; // schon in sequence() geprüft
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
        if (in_array($def['type'], ['select', 'icon'], true)) {
            $s = $s === '' ? (string) $def['default'] : $s;
            if (!isset($def['options'][$s]) && !($def['type'] === 'icon' && $s === '')) {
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
        foreach (self::flat($blocks) as $b) {
            $walk($schema[$b['type']]['fields'] ?? [], $b);
        }
        return array_values(array_unique($ids));
    }

    /** Kurze Referenz für Claude: die gemeinsamen Felder einmal, danach jede Art. @return array{0:array<string,mixed>,1:array<string,mixed>} */
    public static function reference(): array
    {
        $describe = static function (array $defs) use (&$describe): array {
            $out = [];
            foreach ($defs as $name => $d) {
                if (!empty($d['section'])) {
                    continue;
                }
                $out[$name] = match ($d['type']) {
                    'icon' => 'icon or empty, one of: ' . implode(', ', array_keys($d['options'])),
                    'text', 'textarea' => "plain text, max {$d['max']} characters",
                    'richtext' => 'HTML limited to p, h2, h3, h4, strong, em, u, s, a, ul, ol, li, blockquote, table, br. Everything else is removed.',
                    'image', 'file' => $d['type'] === 'file' ? 'media id of a PDF or null' : 'media id of an image or null',
                    'images' => 'list of media ids',
                    'bool' => 'true or false',
                    'link' => 'https://…, mailto:…, tel:…, or page:ID for a page or post of this site (follows address and language)',
                    'video' => 'YouTube or Vimeo URL',
                    'select' => 'one of: ' . implode(', ', array_keys($d['options'])),
                    'items' => [$describe($d['fields'])],
                    'columns' => '2 to 4 lists of blocks, one per column: [[block, …], [block, …]]. Any type except ' . implode(' and ', self::TOP_ONLY),
                };
            }
            return $out;
        };
        $common = $describe(array_map(static fn($d) => ['section' => false] + $d, self::section()));
        return [$common, array_map(static fn($b) => ['use' => $b['label'] . ': ' . $b['help'], 'fields' => $describe($b['fields'])] + (empty($b['own']) ? [] : ['own' => true]), array_filter(self::schema(), static fn($b) => empty($b['deleted'])))];
    }
}
