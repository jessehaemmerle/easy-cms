<?php
declare(strict_types=1);

namespace EasyCms;

/** Farben der Website. Aus einer frei gewählten Akzentfarbe entstehen immer lesbare Kombinationen. */
final class Theme
{
    private const BASE = [
        'klar' => ['bg' => '#ffffff', 'soft' => '#edf2f0', 'text' => '#17211f', 'muted' => '#52605c', 'line' => '#cfd8d5'],
        'warm' => ['bg' => '#fff7f3', 'soft' => '#fde7dd', 'text' => '#33201c', 'muted' => '#735049', 'line' => '#efcfc2'],
        'magazin' => ['bg' => '#ffffff', 'soft' => '#eceff4', 'text' => '#12151c', 'muted' => '#535a68', 'line' => '#12151c'],
        'nacht' => ['bg' => '#171b2e', 'soft' => '#232943', 'text' => '#eef0fb', 'muted' => '#b4bad6', 'line' => '#3d4569'],
    ];

    /** @return array<string,string> */
    public static function palette(string $style, string $accent): array
    {
        $p = self::BASE[$style] ?? self::BASE['klar'];
        // Eine Akzentfarbe, die im Hintergrund verschwände, wird gerade so weit verändert, dass Flächen sichtbar sind.
        $p['accent'] = self::toward($accent, $p['text'], static fn($c) => self::contrast($c, $p['bg']) >= 1.3);
        $p['on-accent'] = self::contrast('#ffffff', $p['accent']) >= self::contrast('#000000', $p['accent']) ? '#ffffff' : '#000000';
        $p['link'] = self::toward($accent, $p['text'], static fn($c) => self::contrast($c, $p['bg']) >= 4.5 && self::contrast($c, $p['soft']) >= 4.5);
        return $p;
    }

    public static function css(string $style, string $accent): string
    {
        $css = '';
        foreach (self::palette($style, $accent) as $k => $v) {
            $css .= "--$k:$v;";
        }
        return ":root{{$css}}";
    }

    private static function toward(string $from, string $to, callable $ok): string
    {
        for ($i = 0; $i <= 20; $i++) {
            $c = self::mix($from, $to, $i / 20);
            if ($ok($c)) {
                return $c;
            }
        }
        return $to;
    }

    private static function mix(string $a, string $b, float $t): string
    {
        $x = self::rgb($a);
        $y = self::rgb($b);
        return vsprintf('#%02x%02x%02x', array_map(static fn($i) => (int) round($x[$i] + ($y[$i] - $x[$i]) * $t), [0, 1, 2]));
    }

    public static function contrast(string $a, string $b): float
    {
        $l = array_map(static function (string $c): float {
            [$r, $g, $b] = array_map(static fn($v) => ($v /= 255) <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, self::rgb($c));
            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
        }, [$a, $b]);
        return (max($l) + 0.05) / (min($l) + 0.05);
    }

    /** @return array{0:int,1:int,2:int} */
    private static function rgb(string $hex): array
    {
        return [(int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2))];
    }
}
