<?php
declare(strict_types=1);

namespace EasyCms;

final class Settings
{
    public const STYLES = ['klar', 'warm', 'magazin', 'nacht', 'atelier', 'garten', 'fest', 'salon', 'werkstatt', 'abend'];
    public const FONTS = ['figtree', 'source-serif', 'bricolage', 'atkinson', 'fraunces', 'bodoni-moda', 'unbounded', 'big-shoulders', 'newsreader', 'instrument-sans'];
    /** Seitenkopf: Name links und Menü rechts, beides in der Mitte, oder über dem ersten Bild */
    public const HEADERS = ['normal', 'center', 'over'];
    private const PER_LANG = ['site_name' => 80, 'tagline' => 160, 'footer' => 1000, 'news_title' => 80];
    /** Nur diese Einstellungen darf Claude ändern, und auch nur für einen Administrator. */
    public const CLAUDE = ['site_name', 'tagline', 'footer', 'news_title', 'design'];
    private const DEFAULTS = [
        'site_name' => [], 'tagline' => [], 'footer' => [], 'news_title' => [], 'langs' => ['de'], 'base_url' => '',
        'contact_email' => '', 'privacy_page' => null, 'news_nav' => true,
        'design' => ['style' => 'klar', 'accent' => '#1f6f5c', 'font' => 'figtree', 'logo' => null, 'header' => 'normal'],
    ];

    /** @var array<string,mixed>|null */
    private ?array $data = null;

    public function __construct(private Db $db, private Changes $changes)
    {
    }

    public function get(string $key): mixed
    {
        if ($this->data === null) {
            $this->data = self::DEFAULTS;
            foreach ($this->db->all('SELECT key, value FROM settings') as $r) {
                $this->data[$r['key']] = json_decode($r['value'], true);
            }
            $this->data['design'] += self::DEFAULTS['design'];
        }
        return $this->data[$key] ?? null;
    }

    /** Text in der gewünschten Sprache, sonst in der Standardsprache. */
    public function text(string $key, string $lang): string
    {
        $v = (array) $this->get($key);
        return (string) (($v[$lang] ?? '') !== '' ? $v[$lang] : ($v[$this->defaultLang()] ?? ''));
    }

    /** @return list<string> Standardsprache zuerst */
    public function langs(): array
    {
        return $this->get('langs');
    }

    public function defaultLang(): string
    {
        return $this->langs()[0];
    }

    public function baseUrl(): string
    {
        return (string) $this->get('base_url');
    }

    /** @param array<string,mixed> $new nur die geänderten Schlüssel */
    public function update(array $new, Actor $by): int
    {
        $by->requireAdmin();
        $clean = [];
        foreach ($new as $key => $v) {
            if ($by->isClaude() && !in_array($key, self::CLAUDE, true)) {
                throw new Forbidden(t('Diese Einstellung lässt sich nur von Hand ändern: %s', $key));
            }
            $clean[$key] = $this->check($key, $v);
        }
        return $this->write($clean, $by, 'edit');
    }

    /** Schreibt geprüfte Werte und protokolliert sie. */
    public function write(array $values, Actor $by, string $action): int
    {
        return $this->db->tx(function () use ($values, $by, $action) {
            $changed = array_filter($values, fn($v, $key) => $v !== $this->get($key), ARRAY_FILTER_USE_BOTH);
            $values = $changed ?: $values;
            $before = [];
            foreach ($values as $key => $v) {
                $before[$key] = $this->get($key);
                $this->db->run('INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value', [$key, Util::json($v)]);
            }
            $this->data = null;
            return $this->changes->add('settings', $action, $by, $before, $values);
        });
    }

    private function check(string $key, mixed $v): mixed
    {
        if (isset(self::PER_LANG[$key])) {
            if (!is_array($v)) {
                throw new InvalidInput(t('Texte werden je Sprache angegeben, zum Beispiel {"de": "…"}.'));
            }
            $out = (array) $this->get($key);
            foreach ($v as $lang => $s) {
                if (!in_array($lang, $this->langs(), true) || !is_string($s)) {
                    throw new InvalidInput(t('Diese Sprache ist nicht eingerichtet: %s', (string) $lang));
                }
                $s = trim($s);
                if (mb_strlen($s) > self::PER_LANG[$key] || !mb_check_encoding($s, 'UTF-8')) {
                    throw new InvalidInput(t('Der Text ist zu lang (höchstens %s Zeichen).', self::PER_LANG[$key]));
                }
                $out[$lang] = $s;
            }
            if ($key === 'site_name' && ($out[$this->defaultLang()] ?? '') === '') {
                throw new InvalidInput(t('Die Website braucht einen Namen.'));
            }
            return $out;
        }
        return match ($key) {
            'design' => $this->design($v),
            'langs' => $this->checkLangs($v),
            'contact_email' => $v === '' ? '' : (Util::email((string) $v) ?? throw new InvalidInput(t('Das ist keine gültige E-Mail-Adresse.'))),
            'privacy_page' => $v ? (int) $v : null,
            'news_nav' => (bool) $v,
            'base_url' => is_string($v) && preg_match('~^https?://[a-z0-9.-]+(:\d+)?(/[\w./-]*)?$~i', $v) ? rtrim($v, '/') : throw new InvalidInput(t('Das ist keine gültige Adresse.')),
            default => throw new InvalidInput(t('Unbekannte Einstellung: %s', $key)),
        };
    }

    /** Eingebauter Stil oder eigenes, nicht gelöschtes Thema */
    public function styleExists(string $style): bool
    {
        return in_array($style, self::STYLES, true) || $this->db->val("SELECT 1 FROM custom WHERE kind = 'theme' AND key = ? AND deleted = 0", [$style]);
    }

    private function design(mixed $v): array
    {
        $d = $this->get('design');
        if (is_array($v) && !in_array($v['style'] ?? $d['style'], self::STYLES, true) && (isset($v['accent']) || isset($v['font']))) {
            throw new InvalidInput(t('Farben und Schriften gehören zum eigenen Thema und werden dort geändert.'));
        }
        foreach (is_array($v) ? $v : [] as $k => $x) {
            $ok = match ($k) {
                'style' => is_string($x) && $this->styleExists($x),
                'font' => in_array($x, self::FONTS, true),
                'header' => in_array($x, self::HEADERS, true),
                'accent' => is_string($x) && preg_match('/^#[0-9a-f]{6}$/i', $x) === 1,
                'logo' => $x === null || $x === '' || ctype_digit((string) $x) && $this->db->val("SELECT 1 FROM media WHERE id = ? AND kind = 'image'", [(int) $x]),
                default => false,
            };
            if (!$ok) {
                throw new InvalidInput(t('Ungültige Angabe zum Design: %s', (string) $k));
            }
            $d[$k] = $k === 'logo' ? ((int) $x ?: null) : strtolower($x);
        }
        return $d;
    }

    private function checkLangs(mixed $v): array
    {
        $v = array_values(array_unique(array_filter((array) $v, static fn($l) => is_string($l) && isset(I18n::SITE_LANGS[$l]))));
        // Die Standardsprache bleibt fest, sonst änderten sich alle Adressen.
        return array_values(array_unique([$this->defaultLang(), ...$v]));
    }

    /** Erste Werte bei der Installation. */
    public function init(array $values): void
    {
        foreach ($values as $key => $v) {
            $this->db->insert('settings', ['key' => $key, 'value' => Util::json($v)]);
        }
        $this->data = null;
    }

    public function refresh(): void
    {
        $this->data = null;
    }
}
