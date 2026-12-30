<?php
declare(strict_types=1);

namespace EasyCms;

/** Kleine Bauteile der Admin-Vorlagen. */
final class Ui
{
    /** Mitgelieferte Stile: Name und Beschreibung. @return array<string,array{0:string,1:string}> */
    public static function styles(): array
    {
        return ['klar' => [t('Klar'), t('Viel Weiß, ruhige Flächen')], 'warm' => [t('Warm'), t('Weiche Formen, freundlicher Ton')], 'magazin' => [t('Magazin'), t('Große Überschriften, kräftige Linien')], 'nacht' => [t('Nacht'), t('Heller Text auf dunklem Grund')],
            'atelier' => [t('Atelier'), t('Kühl, eckig, viel Luft für Bilder')], 'garten' => [t('Garten'), t('Zartes Grün, Bilder wie Blätter')], 'fest' => [t('Fest'), t('Dicke Rahmen und harte Schatten')], 'salon' => [t('Salon'), t('Elegante Schrift, Bilder im Bogen')],
            'werkstatt' => [t('Werkstatt'), t('Schmale, große Schrift und schräge Kanten')], 'abend' => [t('Abend'), t('Tiefes Grün mit warmem Licht')]];
    }

    /** @return array<string,string> */
    public static function fonts(): array
    {
        return ['figtree' => 'Figtree', 'source-serif' => 'Source Serif', 'bricolage' => 'Bricolage Grotesque', 'atkinson' => 'Atkinson Hyperlegible', 'fraunces' => 'Fraunces', 'bodoni-moda' => 'Bodoni Moda', 'unbounded' => 'Unbounded', 'big-shoulders' => 'Big Shoulders', 'newsreader' => 'Newsreader', 'instrument-sans' => 'Instrument Sans'];
    }

    public static function status(string $status): string
    {
        $label = ['live' => t('Online'), 'changed' => t('Online, Änderungen offen'), 'draft' => t('Entwurf'), 'missing' => t('Fehlt noch')][$status];
        return '<span class="tag is-' . $status . '">' . e($label) . '</span>';
    }

    public static function who(string $source, ?string $name): string
    {
        return $source === 'claude' ? '<span class="tag is-claude">' . e($name === null ? 'Claude' : t('Claude für %s', $name)) . '</span>' : e($name ?? t('gelöschter Benutzer'));
    }

    public static function date(?int $at): string
    {
        if (!$at) {
            return t('noch nie');
        }
        $day = date('Y-m-d', $at);
        return match ($day) {
            date('Y-m-d') => t('heute, %s Uhr', date('H:i', $at)),
            date('Y-m-d', strtotime('yesterday')) => t('gestern, %s Uhr', date('H:i', $at)),
            default => date(I18n::locale() === 'de' ? 'd.m.Y, H:i' : 'j M Y, H:i', $at),
        };
    }

    /**
     * Knopf, der genau eine Aktion auslöst.
     * @param array<string,string|int|null> $fields
     */
    public static function action(string $url, string $csrf, array $fields, string $label, string $class = '', string $confirm = '', string $aria = ''): string
    {
        $h = '<form method="post" action="' . e($url) . '"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '><input type="hidden" name="_csrf" value="' . e($csrf) . '">';
        foreach ($fields as $k => $v) {
            $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
        }
        return $h . '<button class="' . e($class ?: 'quiet') . '"' . ($aria !== '' ? ' aria-label="' . e($aria) . '"' : '') . '>' . e($label) . '</button></form>';
    }

    /** Daten für Skripte. Als JSON-Block, den der Browser nicht ausführt. */
    public static function data(string $id, mixed $data): string
    {
        return '<script type="application/json" id="' . $id . '">' . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) . '</script>';
    }

    /** Übersetzungen der Texte, die in den Admin-Skripten vorkommen. @return array<string,string> */
    public static function scriptTexts(string $root): array
    {
        $all = I18n::dictionary(I18n::locale());
        if ($all === []) {
            return [];
        }
        $used = [];
        foreach (glob("$root/assets/admin*.js") ?: [] as $f) {
            preg_match_all("/\\bT\\('((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents($f), $m);
            foreach ($m[1] as $s) {
                $used[stripslashes($s)] = true;
            }
        }
        return array_intersect_key($all, $used);
    }
}
