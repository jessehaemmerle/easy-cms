<?php
declare(strict_types=1);

namespace EasyCms;

/**
 * Farben und Maße der Website. Aus einer frei gewählten Akzentfarbe entstehen immer lesbare Kombinationen.
 * Eigene Themen bauen auf einem der mitgelieferten Stile auf und ändern Farben, Schriften, Ecken, Abstände, Größen und CSS.
 */
final class Theme
{
    private const BASE = [
        'klar' => ['bg' => '#ffffff', 'soft' => '#edf2f0', 'text' => '#17211f', 'muted' => '#52605c', 'line' => '#cfd8d5'],
        'warm' => ['bg' => '#fff7f3', 'soft' => '#fde7dd', 'text' => '#33201c', 'muted' => '#735049', 'line' => '#efcfc2'],
        'magazin' => ['bg' => '#ffffff', 'soft' => '#eceff4', 'text' => '#12151c', 'muted' => '#535a68', 'line' => '#12151c'],
        'nacht' => ['bg' => '#171b2e', 'soft' => '#232943', 'text' => '#eef0fb', 'muted' => '#b4bad6', 'line' => '#3d4569'],
        'atelier' => ['bg' => '#eef0f2', 'soft' => '#dfe3e7', 'text' => '#101214', 'muted' => '#4c545c', 'line' => '#b9c0c7'],
        'garten' => ['bg' => '#f3f8ec', 'soft' => '#dcebc9', 'text' => '#163420', 'muted' => '#42604a', 'line' => '#b7cfa6'],
        'fest' => ['bg' => '#ffffff', 'soft' => '#efe6ff', 'text' => '#1d0f3a', 'muted' => '#564a72', 'line' => '#1d0f3a'],
        'salon' => ['bg' => '#fcf7f9', 'soft' => '#f3e3ea', 'text' => '#33172a', 'muted' => '#71505f', 'line' => '#dfc3d0'],
        'werkstatt' => ['bg' => '#f2f5f7', 'soft' => '#dde5ea', 'text' => '#12222d', 'muted' => '#485b68', 'line' => '#a9b9c3'],
        'abend' => ['bg' => '#0f2a29', 'soft' => '#173b39', 'text' => '#f4efe1', 'muted' => '#b9cbc2', 'line' => '#315a56'],
    ];
    /** Farbe und Schrift, mit denen ein Stil gedacht ist. Der Admin-Bereich schlägt sie beim Wechsel vor. */
    public const SUGGEST = [
        'klar' => ['accent' => '#1f6f5c', 'font' => 'figtree'], 'warm' => ['accent' => '#c8503a', 'font' => 'figtree'], 'magazin' => ['accent' => '#c81e3a', 'font' => 'bricolage'], 'nacht' => ['accent' => '#8fa2ff', 'font' => 'figtree'],
        'atelier' => ['accent' => '#1d3fd1', 'font' => 'instrument-sans'], 'garten' => ['accent' => '#2f7d3b', 'font' => 'fraunces'], 'fest' => ['accent' => '#6a2be0', 'font' => 'unbounded'],
        'salon' => ['accent' => '#8c2f5b', 'font' => 'bodoni-moda'], 'werkstatt' => ['accent' => '#f0701a', 'font' => 'big-shoulders'], 'abend' => ['accent' => '#e9b44c', 'font' => 'newsreader'],
    ];
    /** So dicht liegt der dunkle Schleier in site.css über Bildern mit Text. */
    public const SCRIM = 0.62;

    public const COLORS = ['bg', 'soft', 'text', 'muted', 'line'];
    private const STACKS = ['figtree' => 'Figtree,system-ui,-apple-system,"Segoe UI",sans-serif', 'source-serif' => '"Source Serif",Georgia,serif', 'bricolage' => 'Bricolage,Figtree,system-ui,sans-serif', 'atkinson' => 'Atkinson,Figtree,system-ui,sans-serif',
        'fraunces' => 'Fraunces,Georgia,serif', 'bodoni-moda' => '"Bodoni Moda",Didot,Georgia,serif', 'unbounded' => 'Unbounded,Figtree,system-ui,sans-serif', 'big-shoulders' => '"Big Shoulders","Arial Narrow",Figtree,sans-serif', 'newsreader' => 'Newsreader,Georgia,serif', 'instrument-sans' => '"Instrument Sans",Figtree,system-ui,sans-serif'];
    /** Überschriften-Schriften, zu denen der Text eine ruhigere bekommt. Ebenso in site.css. */
    private const BODY = ['bricolage' => 'figtree', 'fraunces' => 'figtree', 'bodoni-moda' => 'instrument-sans', 'unbounded' => 'figtree', 'big-shoulders' => 'figtree'];
    /** Auswahl => Werte der CSS-Variablen. Die erste Auswahl gilt, wenn nichts angegeben ist. */
    public const SIZES = [
        'corners' => ['small' => ['radius' => '.4rem', 'button' => '.4rem'], 'none' => ['radius' => '0', 'button' => '0'], 'large' => ['radius' => '.9rem', 'button' => '.9rem'], 'round' => ['radius' => '1.4rem', 'button' => '99px']],
        'spacing' => ['normal' => ['gap' => 'clamp(3rem,2rem + 4vw,5.5rem)'], 'tight' => ['gap' => 'clamp(2rem,1.4rem + 2.5vw,3.5rem)'], 'airy' => ['gap' => 'clamp(4rem,2.4rem + 6vw,8rem)']],
        'heading_size' => ['normal' => ['h1' => 'clamp(2.1rem,1.4rem + 3vw,3.4rem)', 'h2' => 'clamp(1.55rem,1.2rem + 1.4vw,2.2rem)'], 'small' => ['h1' => 'clamp(1.8rem,1.3rem + 2vw,2.6rem)', 'h2' => 'clamp(1.35rem,1.1rem + 1vw,1.8rem)'],
            'large' => ['h1' => 'clamp(2.4rem,1.3rem + 4.6vw,4.4rem)', 'h2' => 'clamp(1.7rem,1.2rem + 1.9vw,2.6rem)'], 'huge' => ['h1' => 'clamp(2.6rem,1.2rem + 6.4vw,5.6rem)', 'h2' => 'clamp(1.8rem,1.2rem + 2.4vw,3rem)']],
        'text_size' => ['normal' => ['size' => '1.09rem'], 'small' => ['size' => '1rem'], 'large' => ['size' => '1.2rem']],
    ];

    /** Maße der eingebauten Stile, wie sie in site.css stehen. Rahmen mit Skripten brauchen sie ausgeschrieben. */
    private const LIKE = [
        'klar' => ['corners' => 'small', 'spacing' => 'normal', 'heading_size' => 'normal', 'text_size' => 'normal'], 'warm' => ['corners' => 'round', 'spacing' => 'normal', 'heading_size' => 'normal', 'text_size' => 'normal'],
        'magazin' => ['corners' => 'none', 'spacing' => 'normal', 'heading_size' => 'huge', 'text_size' => 'normal'], 'nacht' => ['corners' => 'small', 'spacing' => 'normal', 'heading_size' => 'normal', 'text_size' => 'normal'],
        'atelier' => ['corners' => 'none', 'spacing' => 'airy', 'heading_size' => 'large', 'text_size' => 'normal'], 'garten' => ['corners' => 'large', 'spacing' => 'normal', 'heading_size' => 'large', 'text_size' => 'normal'],
        'fest' => ['corners' => 'large', 'spacing' => 'normal', 'heading_size' => 'normal', 'text_size' => 'normal'], 'salon' => ['corners' => 'none', 'spacing' => 'airy', 'heading_size' => 'large', 'text_size' => 'normal'],
        'werkstatt' => ['corners' => 'none', 'spacing' => 'normal', 'heading_size' => 'huge', 'text_size' => 'normal'], 'abend' => ['corners' => 'small', 'spacing' => 'airy', 'heading_size' => 'large', 'text_size' => 'large'],
    ];

    /** @return array<string,string> */
    public static function palette(string $style, string $accent): array
    {
        return self::derive(self::BASE[$style] ?? self::BASE['klar'], $accent);
    }

    /**
     * Alles, was eine Seite über ihr Aussehen wissen muss.
     * @param array<string,mixed> $design
     * @param array<string,mixed>|null $theme eigenes Thema, falls gewählt
     * @return array{base:string,font:string,scheme:string,vars:array<string,string>,sizes:array<string,string>,css:string} css steht nach dem Grundgerüst
     */
    public static function look(array $design, ?array $theme): array
    {
        if ($theme === null) {
            $base = isset(self::BASE[$design['style']]) ? $design['style'] : 'klar';
            $theme = self::from(['style' => $base] + $design, 'x');
            return ['base' => $base, 'font' => $design['font'], 'scheme' => self::scheme(self::BASE[$base]['bg']), 'vars' => self::withTones(self::palette($base, $design['accent'])), 'sizes' => self::sizes($theme), 'css' => ''];
        }
        $colors = self::derive($theme['colors'], $theme['accent']);
        $sizes = self::sizes($theme);
        $scheme = self::scheme($theme['colors']['bg']);
        return ['base' => $theme['base'], 'font' => $theme['font'], 'scheme' => $scheme, 'vars' => self::withTones($colors), 'sizes' => $sizes,
            'css' => self::css($sizes) . ":root{color-scheme:$scheme}" . Css::check($theme['css'])];
    }

    /** Eigenes Thema, das so aussieht wie ein eingebauter Stil. @return array<string,mixed> */
    public static function from(array $design, string $name): array
    {
        $head = $design['font'];
        return self::check(['name' => $name, 'base' => $design['style'], 'accent' => $design['accent'], 'font' => self::BODY[$head] ?? $head, 'heading_font' => $head] + self::LIKE[$design['style']]);
    }

    /** Schriften und Maße eines Themas als CSS-Variablen. @return array<string,string> */
    private static function sizes(array $theme): array
    {
        $vars = ['body' => self::STACKS[$theme['font']], 'head' => self::STACKS[$theme['heading_font']]];
        foreach (self::SIZES as $k => $options) {
            $vars += $options[$theme[$k]];
        }
        return $vars;
    }

    /**
     * Prüft ein Thema und ergänzt, was fehlt.
     * @param array<string,mixed> $t
     * @return array<string,mixed>
     */
    public static function check(array $t): array
    {
        $name = trim((string) ($t['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 60 || !mb_check_encoding($name, 'UTF-8')) {
            throw new InvalidInput(t('Bitte einen Namen mit höchstens %s Zeichen eingeben.', 60));
        }
        $pick = static fn(string $k, array $of) => in_array($t[$k] ?? $of[0], $of, true) ? $t[$k] ?? $of[0] : throw new InvalidInput("$k: " . t('Möglich sind: %s', implode(', ', $of)));
        $base = $pick('base', array_keys(self::BASE));
        $colors = [];
        foreach (['accent' => $t['accent'] ?? '#1f6f5c'] + ($t['colors'] ?? []) + self::BASE[$base] as $k => $c) {
            if (!in_array($k, ['accent', ...self::COLORS], true) || !is_string($c) || !preg_match('/^#[0-9a-f]{6}$/iD', $c)) {
                throw new InvalidInput(t('%s ist keine Farbe. Farben sehen so aus: #1f6f5c. Möglich sind: %s', (string) $k, implode(', ', self::COLORS)));
            }
            $colors[$k] = strtolower($c);
        }
        $names = ['text' => t('Text'), 'muted' => t('Nebentext'), 'bg' => t('Hintergrund'), 'soft' => t('Flächen')];
        foreach (['text', 'muted'] as $fg) {
            foreach (['bg', 'soft'] as $bg) {
                if (($c = self::contrast($colors[$fg], $colors[$bg])) < 4.5) {
                    throw new InvalidInput(t('%s [%s] auf %s [%s] ist schlecht lesbar: Kontrast %s:1, nötig sind mindestens 4,5:1.', $names[$fg], $fg, $names[$bg], $bg, number_format(floor($c * 10) / 10, 1, ',', '')));
                }
            }
        }
        $css = trim((string) ($t['css'] ?? ''));
        if (preg_match('/--((?:(?:soft|accent|dark|image)-)?(?:bg|soft|text|muted|line|accent|on-accent|link))\s*:/i', Css::check($css), $m)) {
            throw new InvalidInput('CSS: ' . t('--%s kommt aus den Farben des Themas und lässt sich hier nicht ändern.', $m[1]));
        }
        $out = ['name' => $name, 'base' => $base, 'accent' => $colors['accent'], 'colors' => array_intersect_key($colors, self::BASE['klar']), 'font' => $pick('font', Settings::FONTS)];
        $out['heading_font'] = $pick('heading_font', array_values(array_unique([$out['font'], ...Settings::FONTS])));
        foreach (self::SIZES as $k => $options) {
            $out[$k] = $pick($k, array_keys($options));
        }
        return $out + ['css' => $css];
    }

    /** @return array<string,string> */
    private static function derive(array $p, string $accent): array
    {
        // Eine Akzentfarbe, die im Hintergrund verschwände, wird gerade so weit verändert, dass Flächen sichtbar sind.
        $p['accent'] = self::toward($accent, $p['text'], static fn($c) => self::contrast($c, $p['bg']) >= 1.3);
        $p['on-accent'] = self::on($p['accent']);
        $p['link'] = self::toward($accent, $p['text'], static fn($c) => self::contrast($c, $p['bg']) >= 4.5 && self::contrast($c, $p['soft']) >= 4.5);
        return $p;
    }

    /** Kleines Bild eines Stils für die Auswahl. @param array<string,string> $c Farben, siehe BASE */
    public static function swatch(array $c, string $accent, string $font, int $round): string
    {
        return '<svg class="swatch-own" viewBox="0 0 120 56" aria-hidden="true"><rect width="120" height="56" fill="' . e($c['bg']) . '"/><rect x="70" width="50" height="56" fill="' . e($c['soft'] ?? $c['bg']) . '"/><text x="9" y="28" font-size="22" font-weight="600" font-family="' . e(str_replace('"', "'", self::STACKS[$font])) . '" fill="' . e($c['text']) . '">Aa</text>'
            . '<rect x="10" y="38" width="30" height="9" rx="' . $round . '" fill="' . e($accent) . '"/><rect x="79" y="14" width="32" height="28" rx="' . $round * 1.6 . '" fill="' . e($c['muted']) . '" opacity=".55"/></svg>';
    }

    public static function builtInSwatch(string $style): string
    {
        return self::swatch(self::BASE[$style], self::SUGGEST[$style]['accent'], self::SUGGEST[$style]['font'], ['none' => 0, 'small' => 2, 'large' => 5, 'round' => 5][self::LIKE[$style]['corners']]);
    }

    private static function scheme(string $bg): string
    {
        return self::contrast('#ffffff', $bg) > self::contrast('#000000', $bg) ? 'dark' : 'light';
    }

    /**
     * Farben für Abschnitte mit eigenem Hintergrund. Text, Nebentext und Links bleiben auf Grund und Flächen lesbar.
     * @param array<string,string> $p Farben der Seite, siehe palette()
     * @return array<string,array<string,string>>
     */
    public static function tones(array $p): array
    {
        $dark = self::scheme($p['bg']) === 'dark';
        return [
            'soft' => ['soft' => $p['bg'], 'bg' => $p['soft'], 'accent' => $a = self::toward($p['accent'], $p['text'], static fn($c) => self::contrast($c, $p['soft']) >= 1.5), 'on-accent' => self::on($a)] + $p,
            'accent' => self::tone($p['accent'], $p['on-accent'], $p['on-accent']),
            'dark' => $dark ? self::tone(self::mix($p['bg'], '#000000', 0.45), $p['text'], $p['accent']) : self::tone(self::ink($p['text']), '#ffffff', $p['accent']),
            // Unter dem Schleier kann ein weißes Bild liegen, deshalb zählt auch dessen Grau.
            'image' => self::tone('#1a1c1e', '#ffffff', $p['accent'], (int) round(255 * (1 - self::SCRIM))),
        ];
    }

    /** Dunkle Fläche aus der Textfarbe: dunkel genug für weißen Text, auch bei eigenen Themen. */
    private static function ink(string $text): string
    {
        return self::toward($text, '#000000', static fn($c) => self::contrast('#ffffff', $c) >= 9);
    }

    /** @return array<string,string> */
    private static function tone(string $bg, string $text, string $accent, ?int $grey = null): array
    {
        $soft = self::mix($bg, $text, 0.1);
        if (self::contrast($text, $soft) < 6) {
            $soft = self::mix($bg, self::contrast($text, '#000000') > self::contrast($text, '#ffffff') ? '#000000' : '#ffffff', 0.16);
        }
        $readable = static fn($c) => self::contrast($c, $bg) >= 4.5 && self::contrast($c, $soft) >= 4.5 && ($grey === null || self::contrast($c, sprintf('#%1$02x%1$02x%1$02x', $grey)) >= 4.5);
        $button = self::toward($accent, $text, static fn($c) => self::contrast($c, $bg) >= 2);
        return ['bg' => $bg, 'soft' => $soft, 'text' => $text, 'muted' => self::toward(self::mix($text, $bg, 0.28), $text, $readable), 'line' => self::mix($bg, $text, 0.28),
            'accent' => $button, 'on-accent' => $button === $text ? $bg : self::on($button), 'link' => self::toward($accent, $text, $readable)];
    }

    /** Die Farben der Abschnitte als eigene Variablen: --dark-bg, --accent-text … @param array<string,string> $p @return array<string,string> */
    private static function withTones(array $p): array
    {
        $out = $p;
        foreach (self::tones($p) as $tone => $vars) {
            foreach ($vars as $k => $v) {
                $out["$tone-$k"] = $v;
            }
        }
        return $out;
    }

    private static function on(string $c): string
    {
        return self::contrast('#ffffff', $c) >= self::contrast('#000000', $c) ? '#ffffff' : '#000000';
    }

    /** @param array<string,string> $vars */
    public static function css(array $vars): string
    {
        $css = '';
        foreach ($vars as $k => $v) {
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
