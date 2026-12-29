<?php
declare(strict_types=1);

namespace EasyCms;

/**
 * Eigene Themen und Baustein-Arten. Nur Administratoren ändern sie, alle benutzen sie. Jede Änderung
 * steht im Protokoll. Löschen blendet nur aus: Ältere Seitenfassungen brauchen ihre Arten weiterhin.
 */
final class Custom
{
    private const MAX = 60;
    private const MAX_FIELDS = 24;
    private const MAX_JS = 60_000;
    private const PREFIX = ['theme' => 't_', 'block' => 'x_'];
    /** Feldart => höchste Zeichenzahl, 0 = keine Texte */
    private const KINDS = ['text' => 200, 'textarea' => 2000, 'richtext' => 60000, 'link' => 2000, 'video' => 500, 'image' => 0, 'images' => 0, 'file' => 0, 'select' => 0, 'bool' => 0, 'items' => 0];

    /** @var array<string,array<string,mixed>>|null */
    private ?array $schema = null;

    public function __construct(private Db $db, private Changes $changes, private Settings $settings)
    {
    }

    /** @return array<string,array<string,mixed>> Schlüssel => Angaben */
    public function all(string $kind): array
    {
        $out = [];
        foreach ($this->db->all('SELECT key, data FROM custom WHERE kind = ? AND deleted = 0 ORDER BY key', [$kind]) as $r) {
            $out[$r['key']] = json_decode($r['data'], true);
        }
        return $out;
    }

    /** @return array{data:array<string,mixed>,deleted:bool}|null */
    private function state(string $kind, string $key): ?array
    {
        $r = $this->db->one('SELECT data, deleted FROM custom WHERE kind = ? AND key = ?', [$kind, $key]);
        return $r ? ['data' => json_decode($r['data'], true), 'deleted' => (bool) $r['deleted']] : null;
    }

    /** @return array<string,mixed> */
    public function need(string $kind, string $key): array
    {
        $s = $this->state($kind, $key);
        return $s && !$s['deleted'] ? $s['data'] : throw new NotFound($kind === 'theme' ? t('Dieses Thema gibt es nicht: %s', $key) : t('Diese Baustein-Art gibt es nicht: %s', $key));
    }

    /** @return array<string,mixed>|null */
    public function theme(string $key): ?array
    {
        return str_starts_with($key, 't_') ? $this->state('theme', $key)['data'] ?? null : null;
    }

    /** Aussehen der Website, oder zum Ausprobieren eines anderen Stils. @return array<string,mixed> */
    public function look(?string $style = null): array
    {
        $d = $this->settings->get('design');
        $d['style'] = $style ?? $d['style'];
        return Theme::look($d, $this->theme($d['style']));
    }

    /** Ohne $key entsteht ein neues Thema, sonst ändert sich nur, was angegeben ist. @return array{key:string,change_id:int} */
    public function saveTheme(?string $key, array $new, Actor $by): array
    {
        $by->requireAdmin();
        return $this->db->tx(function () use ($key, $new, $by) {
            $old = $key === null ? [] : $this->need('theme', $key);
            if (isset($new['colors'])) {
                $new['colors'] += $old['colors'] ?? [];
            }
            return $this->save('theme', $key, Theme::check($new + $old), $by);
        });
    }

    /** @return array{key:string,change_id:int} */
    public function saveBlock(?string $key, array $new, Actor $by): array
    {
        $by->requireAdmin();
        return $this->db->tx(fn() => $this->save('block', $key, self::checkBlock($new + ($key === null ? [] : $this->need('block', $key))), $by));
    }

    private function save(string $kind, ?string $key, array $data, Actor $by): array
    {
        $before = $key === null ? null : $this->state($kind, $key);
        if ($key === null) {
            if ((int) $this->db->val('SELECT COUNT(*) FROM custom WHERE kind = ? AND deleted = 0', [$kind]) >= self::MAX) {
                throw new InvalidInput(t('Mehr als %s sind nicht möglich. Lösche zuerst, was du nicht mehr brauchst.', self::MAX));
            }
            $base = $key = self::PREFIX[$kind] . (substr(strtr(Util::slug($data['name']), '-', '_'), 0, 40) ?: 'neu');
            for ($n = 2; $this->state($kind, $key) !== null; $n++) {
                $key = "{$base}_$n";
            }
        }
        $this->write($kind, $key, $data, false, $by);
        return ['key' => $key, 'change_id' => $this->changes->add($kind, $before ? 'edit' : 'create', $by, $before ? ['key' => $key] + $before : null, ['key' => $key, 'data' => $data, 'deleted' => false])];
    }

    private function write(string $kind, string $key, array $data, bool $deleted, Actor $by): void
    {
        $this->db->run('INSERT OR REPLACE INTO custom (kind, key, data, deleted, updated_at, updated_by, updated_source) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$kind, $key, Util::json($data), (int) $deleted, time(), $by->userId, $by->source]);
        $this->schema = null;
    }

    /** @return array{change_id:int} */
    public function delete(string $kind, string $key, Actor $by): array
    {
        $by->requireAdmin();
        return $this->db->tx(function () use ($kind, $key, $by) {
            $data = $this->need($kind, $key);
            $this->unused($kind, $key);
            $this->write($kind, $key, $data, true, $by);
            return ['change_id' => $this->changes->add($kind, 'delete', $by, ['key' => $key, 'data' => $data, 'deleted' => false], ['key' => $key, 'data' => $data, 'deleted' => true])];
        });
    }

    private function unused(string $kind, string $key): void
    {
        if ($kind === 'theme' && $this->settings->get('design')['style'] === $key) {
            throw new Conflict(t('Dieses Thema ist gerade online. Wähle zuerst ein anderes.'));
        }
        if ($kind === 'block' && ($pages = $this->usedIn($key))) {
            throw new Conflict(t('Dieser Baustein wird noch benutzt: %s', implode(', ', array_column($pages, 'title'))));
        }
    }

    /** Seiten und Beiträge, die eine Baustein-Art benutzen, im Entwurf oder online. @return list<array{id:int,lang:string,title:string}> */
    public function usedIn(string $key): array
    {
        $out = [];
        foreach ($this->db->all('SELECT t.entry_id, t.lang, t.draft, t.published FROM texts t JOIN entries e ON e.id = t.entry_id WHERE e.trashed_at IS NULL AND (instr(t.draft, ?) OR instr(COALESCE(t.published, \'\'), ?)) ORDER BY t.entry_id, t.lang', [$key, $key]) as $r) {
            foreach ([$r['published'], $r['draft']] as $json) {
                $doc = $json === null ? null : json_decode($json, true);
                if ($doc && in_array($key, array_column(Blocks::flat($doc['blocks']), 'type'), true)) {
                    $out[] = ['id' => $r['entry_id'], 'lang' => $r['lang'], 'title' => $doc['title']];
                    break;
                }
            }
        }
        return $out;
    }

    public function undo(array $c, Actor $by): void
    {
        $by->requireAdmin();
        [$kind, $after, $before] = [$c['kind'], $c['after'], $c['before']];
        $key = $after['key'];
        if ($this->state($kind, $key) !== ['data' => $after['data'], 'deleted' => $after['deleted']]) {
            throw new Conflict(t('Seit dieser Änderung wurde weitergearbeitet.'));
        }
        // Wer das Anlegen zurücknimmt, löscht.
        $to = $before ?? ['key' => $key, 'data' => $after['data'], 'deleted' => true];
        if ($to['deleted']) {
            $this->unused($kind, $key);
        }
        $this->write($kind, $key, $to['data'], $to['deleted'], $by);
        $this->changes->add($kind, 'undo', $by, $after, $to);
    }

    // ---- Baustein-Arten ---------------------------------------------------------------------

    /** Eigene Arten im Format von Blocks::schema(). @return array<string,array<string,mixed>> */
    public function blockSchema(): array
    {
        if ($this->schema === null) {
            $this->schema = [];
            foreach ($this->db->all("SELECT key, data, deleted FROM custom WHERE kind = 'block' ORDER BY key") as $r) {
                $d = json_decode($r['data'], true);
                $this->schema[$r['key']] = ['label' => $d['name'], 'help' => $d['description'], 'fields' => self::defs($d['fields']), 'own' => true, 'script' => $d['js'] !== '', 'html' => $d['html'], 'css' => $d['css'], 'js' => $d['js']]
                    + ($r['deleted'] ? ['deleted' => true] : []);
            }
        }
        return $this->schema;
    }

    /** @return array<string,array<string,mixed>> */
    private static function defs(array $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            $d = ['type' => $f['type'], 'label' => $f['label'], 'help' => $f['help'] ?? ''];
            if (self::KINDS[$f['type']] > 0) {
                $d['max'] = self::KINDS[$f['type']];
            }
            $out[$f['name']] = $d + match ($f['type']) {
                'select' => ['options' => $f['options'], 'default' => (string) array_key_first($f['options'])],
                'bool' => ['default' => false],
                'items' => ['item_label' => $f['item_label'] ?? $f['label'], 'fields' => self::defs($f['fields'])],
                default => [],
            };
        }
        return $out;
    }

    /** @return array<string,mixed> */
    private static function checkBlock(array $b): array
    {
        $text = static function (string $k, int $max, bool $need = false) use ($b): string {
            $s = trim((string) ($b[$k] ?? ''));
            if (!mb_check_encoding($s, 'UTF-8') || mb_strlen($s) > $max || $need && $s === '') {
                throw new InvalidInput("$k: " . ($s === '' ? t('Bitte ausfüllen.') : t('ist zu lang (höchstens %s Zeichen).', $max)));
            }
            return $s;
        };
        $out = ['name' => $text('name', 60, true), 'description' => $text('description', 200), 'fields' => self::checkFields($b['fields'] ?? [], 'fields', false),
            'html' => $text('html', Template::MAX, true), 'css' => $text('css', Css::MAX), 'js' => $text('js', self::MAX_JS)];
        Template::check($out['html'], self::defs($out['fields']), $out['js'] !== '');
        Css::scope($out['css'], '.x');
        return $out;
    }

    private static function checkFields(mixed $fields, string $where, bool $nested): array
    {
        if (!is_array($fields) || !array_is_list($fields) || count($fields) > self::MAX_FIELDS) {
            throw new InvalidInput("$where: " . t('erwartet eine Liste mit höchstens %s Feldern.', self::MAX_FIELDS));
        }
        $out = [];
        foreach ($fields as $i => $f) {
            $w = "{$where}[$i]";
            $f = is_array($f) ? $f : [];
            $name = $f['name'] ?? null;
            if (!is_string($name) || !preg_match('/^[a-z][a-z0-9_]{0,29}$/D', $name) || in_array($name, ['id', 'type'], true) || isset($out[$name])) {
                throw new InvalidInput("$w.name: " . t('Kleinbuchstaben, Ziffern und _, am Anfang ein Buchstabe, jeder Name nur einmal, nicht id oder type.'));
            }
            $kinds = array_diff(array_keys(self::KINDS), $nested ? ['items'] : []);
            if (!in_array($f['type'] ?? null, $kinds, true)) {
                throw new InvalidInput("$w.type: " . t('Möglich sind: %s', implode(', ', $kinds)));
            }
            $one = ['name' => $name, 'type' => $f['type']];
            foreach (['label' => 80, 'help' => 200, 'item_label' => 80] as $k => $max) {
                $s = $f[$k] ?? '';
                if (!is_string($s) || !mb_check_encoding($s, 'UTF-8') || mb_strlen($s) > $max) {
                    throw new InvalidInput("$w.$k: " . t('ist zu lang (höchstens %s Zeichen).', $max));
                }
                if (trim($s) !== '') {
                    $one[$k] = trim($s);
                }
            }
            $one['label'] ??= ucfirst(strtr($name, '_', ' '));
            if ($f['type'] === 'select') {
                $options = is_array($f['options'] ?? null) ? $f['options'] : [];
                $options = array_is_list($options) ? array_combine(array_map(strval(...), array_filter($options, is_scalar(...))), array_map(strval(...), array_filter($options, is_scalar(...)))) : $options;
                if ($options === [] || count($options) > 30 || array_filter($options, static fn($l, $k) => !preg_match('/^[\w-]{1,40}$/D', (string) $k) || !is_string($l) || $l === '' || mb_strlen($l) > 80, ARRAY_FILTER_USE_BOTH)) {
                    throw new InvalidInput("$w.options: " . t('erwartet Auswahlmöglichkeiten wie {"hell": "Hell", "dunkel": "Dunkel"}.'));
                }
                $one['options'] = $options;
            }
            if ($f['type'] === 'items') {
                $one['fields'] = self::checkFields($f['fields'] ?? null, "$w.fields", true);
            }
            $out[$name] = $one;
        }
        return array_values($out);
    }
}
