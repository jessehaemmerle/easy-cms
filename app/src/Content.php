<?php
declare(strict_types=1);

namespace EasyCms;

/**
 * Seiten und Beiträge. Admin-Bereich und Claude benutzen dieselben Methoden,
 * damit Regeln, Versionen und Rechte überall gleich sind.
 */
final class Content
{
    private const RESERVED = ['admin', 'mcp', 'oauth', 'install', 'news', 'app', 'data', 'uploads', 'assets', 'index', 'index-php', 'sitemap', 'robots', 'feed', 'contact-send', 'vendor', 'tests'];
    private const NAVS = ['none', 'main', 'footer'];

    public function __construct(private Db $db, private Changes $changes, private Settings $settings, private Custom $custom)
    {
    }

    public function changes(): Changes
    {
        return $this->changes;
    }

    // ---- Lesen ------------------------------------------------------------------------------

    /** @return array<string,mixed>|null */
    public function entry(int $id): ?array
    {
        return $this->db->one('SELECT * FROM entries WHERE id = ?', [$id]);
    }

    /** @return array<string,mixed> */
    private function need(int $id, bool $trashed = false): array
    {
        $e = $this->entry($id);
        if (!$e || ($e['trashed_at'] !== null && !$trashed)) {
            throw new NotFound($e ? t('Diese Seite liegt im Papierkorb.') : t('Diese Seite gibt es nicht.'));
        }
        return $e;
    }

    /** @return array<string,mixed>|null */
    public function text(int $id, string $lang): ?array
    {
        $r = $this->db->one('SELECT t.*, u.name AS updated_name FROM texts t LEFT JOIN users u ON u.id = t.updated_by WHERE entry_id = ? AND lang = ?', [$id, $lang]);
        return $r ? self::decode($r) : null;
    }

    /** @return array<string,mixed> */
    private function needText(int $id, string $lang): array
    {
        return $this->text($id, $lang) ?? throw new NotFound(t('Diese Seite gibt es in dieser Sprache noch nicht.'));
    }

    public function home(): int
    {
        return (int) $this->db->val('SELECT id FROM entries WHERE is_home = 1');
    }

    /**
     * Einträge samt Sprachfassungen, Seiten in Menü-Reihenfolge, Beiträge neueste zuerst.
     * @return list<array<string,mixed>>
     */
    public function list(string $type, bool $trashed = false): array
    {
        $entries = $this->db->all('SELECT * FROM entries WHERE type = ? AND trashed_at IS ' . ($trashed ? 'NOT NULL' : 'NULL') . ' ORDER BY is_home DESC, sort, id', [$type]);
        $texts = [];
        foreach ($this->db->all('SELECT t.*, u.name AS updated_name FROM texts t JOIN entries e ON e.id = t.entry_id LEFT JOIN users u ON u.id = t.updated_by WHERE e.type = ?', [$type]) as $r) {
            $texts[$r['entry_id']][$r['lang']] = self::decode($r);
        }
        foreach ($entries as &$e) {
            $e['texts'] = $texts[$e['id']] ?? [];
        }
        unset($e);
        if ($type === 'post') {
            $date = static fn($e) => ($t = reset($e['texts'])) ? ($t['published'] ?? $t['draft'])['date'] : '';
            usort($entries, static fn($a, $b) => [$date($b), $b['id']] <=> [$date($a), $a['id']]);
            return $entries;
        }
        // Unterseiten direkt hinter ihre Elternseite stellen.
        $out = [];
        $ids = array_column($entries, 'id');
        foreach ($entries as $e) {
            if ($e['parent_id'] === null || !in_array($e['parent_id'], $ids, true)) {
                $out[] = $e;
                array_push($out, ...array_values(array_filter($entries, static fn($c) => $c['parent_id'] === $e['id'])));
            }
        }
        return $out;
    }

    public static function status(?array $text): string
    {
        return match (true) {
            $text === null => 'missing',
            $text['published'] === null => 'draft',
            $text['published'] !== $text['draft'] => 'changed',
            default => 'live',
        };
    }

    /** Pfad auf der Website, ohne Installationsordner. */
    public function path(int|array $entry, string $lang, ?string $slug = null): string
    {
        $e = is_array($entry) ? $entry : $this->entry($entry);
        $prefix = $lang === $this->settings->defaultLang() ? '' : "/$lang";
        if ($e['is_home']) {
            return "$prefix/";
        }
        $slug ??= (string) $this->db->val('SELECT slug FROM texts WHERE entry_id = ? AND lang = ?', [$e['id'], $lang]);
        return $prefix . ($e['type'] === 'post' ? '/news/' : '/') . $slug;
    }

    /** @return array<string,mixed>|null Veröffentlichte Fassung zu einer Adresse */
    public function findPublished(string $type, string $lang, string $slug): ?array
    {
        $r = $this->db->one('SELECT t.* FROM texts t JOIN entries e ON e.id = t.entry_id WHERE e.type = ? AND t.lang = ? AND t.slug = ? AND t.published IS NOT NULL AND e.trashed_at IS NULL', [$type, $lang, $slug]);
        return $r ? self::decode($r) : null;
    }

    public function findRedirect(string $type, string $lang, string $slug): ?int
    {
        return $this->db->val('SELECT r.entry_id FROM redirects r JOIN entries e ON e.id = r.entry_id JOIN texts t ON t.entry_id = e.id AND t.lang = r.lang
            WHERE r.type = ? AND r.lang = ? AND r.slug = ? AND e.trashed_at IS NULL AND t.published IS NOT NULL ORDER BY r.rowid DESC LIMIT 1', [$type, $lang, $slug]);
    }

    /** @return list<array<string,mixed>> */
    public function versions(int $id, string $lang): array
    {
        return $this->changes->versions($id, $lang);
    }

    /**
     * Beschreibt einen Eintrag aus dem Änderungsprotokoll in Worten.
     * @return array{what:string,title:string,undoable:bool}
     */
    public function describe(array $c): array
    {
        $what = match ($c['kind'] . '.' . $c['action']) {
            'text.create' => t('Angelegt'), 'text.translate' => t('Übersetzung angelegt'), 'text.publish' => t('Veröffentlicht'), 'text.draft' => t('Entwurf geändert'),
            'text.unpublish' => t('Offline genommen'), 'text.discard' => t('Entwurf verworfen'), 'text.restore' => t('Ältere Version zurückgeholt'),
            'places.arrange' => t('Im Menü verschoben'), 'places.trash' => t('In den Papierkorb gelegt'), 'places.untrash' => t('Aus dem Papierkorb geholt'),
            'settings.edit' => isset($c['after']['design']) ? t('Design geändert') : t('Einstellungen geändert'),
            'media.import' => t('Bild übernommen'), 'media.alt' => t('Bildbeschreibung geändert'),
            'theme.create' => t('Thema angelegt'), 'theme.edit' => t('Thema geändert'), 'theme.delete' => t('Thema gelöscht'),
            'block.create' => t('Baustein-Art angelegt'), 'block.edit' => t('Baustein-Art geändert'), 'block.delete' => t('Baustein-Art gelöscht'),
            default => t('Änderung zurückgenommen'),
        };
        $doc = $c['kind'] === 'text' ? ($c['after'] ?? $c['before']) : null;
        $title = match ($c['kind']) {
            'text' => ($doc['draft'] ?? $doc['published'])['title'] ?? '',
            'places' => $this->title((int) $c['entry_id']),
            'theme', 'block' => ($c['after']['data'] ?? $c['before']['data'])['name'] ?? '',
            'media' => $c['after']['name'] ?? (string) $this->db->val('SELECT name FROM media WHERE id = ?', [$c['after']['id'] ?? 0]),
            default => '',
        };
        return ['what' => $what, 'title' => $title, 'undoable' => $c['undone_at'] === null && $c['kind'] . '.' . $c['action'] !== 'media.import'];
    }

    /** @return array<string,mixed>|null Fassung in der Standardsprache, sonst in der ersten vorhandenen, auch einer entfernten */
    public function anyText(int $id): ?array
    {
        $r = $this->db->one('SELECT * FROM texts WHERE entry_id = ? ORDER BY lang = ? DESC, lang LIMIT 1', [$id, $this->settings->defaultLang()]);
        return $r ? self::decode($r) : null;
    }

    public function title(int $id): string
    {
        return $this->anyText($id)['draft']['title'] ?? '';
    }

    // ---- Schreiben --------------------------------------------------------------------------

    /**
     * @param array<string,mixed> $doc
     * @param array<string,mixed> $place nav, parent_id
     * @return array{id:int,version:int,change_id:int}
     */
    public function create(string $type, string $lang, array $doc, Actor $by, array $place = [], bool $publish = false): array
    {
        if (!in_array($type, ['page', 'post'], true)) {
            throw new InvalidInput(t('Möglich sind Seite (page) oder Beitrag (post).'));
        }
        return $this->db->tx(function () use ($type, $lang, $doc, $by, $place, $publish) {
            $id = $this->db->insert('entries', [
                'type' => $type, 'created_at' => time(),
                'sort' => 1 + (int) $this->db->val('SELECT MAX(sort) FROM entries WHERE type = ?', [$type]),
            ]);
            if ($place) {
                $this->place($id, $place);
            }
            return ['id' => $id] + $this->translate($id, $lang, $doc, $by, $publish, 'create');
        });
    }

    /**
     * Neue Sprachfassung eines bestehenden Eintrags.
     * @return array{version:int,change_id:int}
     */
    public function translate(int $id, string $lang, array $doc, Actor $by, bool $publish = false, string $action = 'translate'): array
    {
        if (!in_array($lang, $this->settings->langs(), true)) {
            throw new InvalidInput(t('Diese Sprache ist nicht eingerichtet: %s', $lang));
        }
        return $this->db->tx(function () use ($id, $lang, $doc, $by, $publish, $action) {
            $e = $this->need($id);
            if ($this->text($id, $lang)) {
                throw new Conflict(t('Diese Seite gibt es in dieser Sprache schon.'));
            }
            $doc = $this->normalize($e, $lang, $doc, null, $by);
            $version = $this->firstVersion($id, $lang);
            $this->db->insert('texts', [
                'version' => $version,
                'entry_id' => $id, 'lang' => $lang, 'slug' => $doc['slug'], 'draft' => Util::json($doc),
                'published' => $publish ? Util::json($doc) : null, 'hand_draft' => (int) (!$publish && !$by->isClaude()),
                'updated_at' => time(), 'updated_by' => $by->userId, 'updated_source' => $by->source,
            ]);
            if ($publish) {
                $this->claimAddress($e, $lang, $doc['slug']);
            }
            $change = $this->changes->add('text', $action, $by, null, $this->state($id, $lang), $id, $lang);
            return ['version' => $version, 'change_id' => $change];
        });
    }

    /** Speichert den Entwurf. Von Hand geschieht das laufend und wird erst beim Veröffentlichen protokolliert. */
    public function saveDraft(int $id, string $lang, array $doc, int $version, Actor $by): int
    {
        return $this->edit($id, $lang, $doc, $version, $by, false)['version'];
    }

    /**
     * Ändert eine Sprachfassung und veröffentlicht sie auf Wunsch gleich.
     * @return array{version:int,change_id:?int,published:bool}
     */
    public function edit(int $id, string $lang, array $doc, int $version, Actor $by, bool $publish, bool $includeHandDraft = false): array
    {
        return $this->db->tx(function () use ($id, $lang, $doc, $version, $by, $publish, $includeHandDraft) {
            $e = $this->need($id);
            $old = $this->needText($id, $lang);
            if ($old['version'] !== $version) {
                if (!$publish && !$by->isClaude() && $this->normalize($e, $lang, $doc, $old, $by) === $old['draft']) {
                    return ['version' => $old['version'], 'change_id' => null, 'published' => false]; // steht schon so da, nur die Antwort ging verloren
                }
                throw new Conflict(t('Diese Seite wurde inzwischen an anderer Stelle geändert (%s). Bitte neu laden.', (string) $old['updated_name']));
            }
            $before = $this->state($id, $lang);
            $doc = $this->normalize($e, $lang, $doc, $old, $by);
            // Halbfertiges eines Menschen geht nicht nebenbei online.
            $publish = $publish && (!$by->isClaude() || !$old['hand_draft'] || $includeHandDraft);
            $hand = $by->isClaude() ? $old['hand_draft'] : (int) ($doc !== $old['published']);
            $this->store($id, $lang, $doc, $publish ? $doc : $old['published'], $publish ? 0 : $hand, $by);
            if ($publish) {
                $this->claimAddress($e, $lang, $doc['slug']);
            } elseif ($old['published'] === null) {
                $this->db->run('UPDATE texts SET slug = ? WHERE entry_id = ? AND lang = ?', [$doc['slug'], $id, $lang]);
            }
            $change = $publish || $by->isClaude() ? $this->changes->add('text', $publish ? 'publish' : 'draft', $by, $before, $this->state($id, $lang), $id, $lang) : null;
            return ['version' => $version + 1, 'change_id' => $change, 'published' => $publish];
        });
    }

    /** @return array{version:int,change_id:int} */
    public function publish(int $id, string $lang, Actor $by, bool $includeHandDraft = false): array
    {
        return $this->db->tx(function () use ($id, $lang, $by, $includeHandDraft) {
            $e = $this->need($id);
            $old = $this->needText($id, $lang);
            if ($by->isClaude() && $old['hand_draft'] && !$includeHandDraft) {
                throw new Conflict(t('Hier liegt ein unveröffentlichter Entwurf, an dem ein Mensch gearbeitet hat. Erst nachfragen, ob er mit veröffentlicht werden soll.'));
            }
            $before = $this->state($id, $lang);
            $doc = $this->normalize($e, $lang, $old['draft'], $old, $by);
            $this->store($id, $lang, $doc, $doc, 0, $by);
            $this->claimAddress($e, $lang, $doc['slug']);
            return ['version' => $old['version'] + 1, 'change_id' => $this->changes->add('text', 'publish', $by, $before, $this->state($id, $lang), $id, $lang)];
        });
    }

    /** @return array{version:int,change_id:int} */
    public function unpublish(int $id, string $lang, Actor $by): array
    {
        return $this->db->tx(function () use ($id, $lang, $by) {
            $e = $this->need($id);
            if ($e['is_home'] && $lang === $this->settings->defaultLang()) {
                throw new InvalidInput(t('Die Startseite muss online bleiben.'));
            }
            $old = $this->needText($id, $lang);
            $before = $this->state($id, $lang);
            $this->store($id, $lang, $old['draft'], null, $old['hand_draft'], $by);
            return ['version' => $old['version'] + 1, 'change_id' => $this->changes->add('text', 'unpublish', $by, $before, $this->state($id, $lang), $id, $lang)];
        });
    }

    /** Entwurf verwerfen und mit dem veröffentlichten Stand weiterarbeiten. */
    public function discardDraft(int $id, string $lang, Actor $by): void
    {
        $by->requireHuman();
        $this->db->tx(function () use ($id, $lang, $by) {
            $this->need($id);
            $old = $this->needText($id, $lang);
            if ($old['published'] === null) {
                throw new InvalidInput(t('Diese Seite war noch nie veröffentlicht.'));
            }
            $before = $this->state($id, $lang);
            $this->store($id, $lang, $old['published'], $old['published'], 0, $by);
            $this->changes->add('text', 'discard', $by, $before, $this->state($id, $lang), $id, $lang);
        });
    }

    /** @return array{version:int,change_id:int} */
    public function restore(int $id, string $lang, int $changeId, Actor $by, bool $includeHandDraft = false): array
    {
        return $this->db->tx(function () use ($id, $lang, $changeId, $by, $includeHandDraft) {
            $e = $this->need($id);
            $old = $this->needText($id, $lang);
            if ($by->isClaude() && $old['hand_draft'] && !$includeHandDraft) {
                throw new Conflict(t('Hier liegt ein unveröffentlichter Entwurf, an dem ein Mensch gearbeitet hat. Erst nachfragen, ob diese Version ihn ersetzen soll.'));
            }
            $change = $this->changes->get($changeId);
            if ($change && $change['kind'] === 'hand' && $change['entry_id'] === $id && $change['lang'] === $lang) {
                $before = $this->state($id, $lang);
                $doc = $change['after']['draft'];
                if ($old['published'] === null) {
                    $doc['slug'] = $this->freeSlug($e, $lang, $doc['slug']);
                    $this->db->run('UPDATE texts SET slug = ? WHERE entry_id = ? AND lang = ?', [$doc['slug'], $id, $lang]);
                }
                $this->store($id, $lang, $doc, $old['published'], 1, $by);
                return ['version' => $old['version'] + 1, 'change_id' => $this->changes->add('text', 'draft', $by, $before, $this->state($id, $lang), $id, $lang)];
            }
            $doc = $change && $change['kind'] === 'text' && $change['entry_id'] === $id && $change['lang'] === $lang ? $change['after']['published'] : null;
            if (!$doc) {
                throw new NotFound(t('Diese Version gibt es nicht.'));
            }
            $before = $this->state($id, $lang);
            $doc['slug'] = $this->freeSlug($e, $lang, $doc['slug']);
            $this->store($id, $lang, $doc, $doc, 0, $by);
            $this->claimAddress($e, $lang, $doc['slug']);
            return ['version' => $old['version'] + 1, 'change_id' => $this->changes->add('text', 'restore', $by, $before, $this->state($id, $lang), $id, $lang)];
        });
    }

    /**
     * Menü-Position, Elternseite und Reihenfolge.
     * @param array<string,mixed> $to nav, parent_id, position (0 = zuerst)
     * @return array{change_id:int}
     */
    public function arrange(int $id, array $to, Actor $by): array
    {
        return $this->db->tx(function () use ($id, $to, $by) {
            $e = $this->need($id);
            $before = $this->places($e['type']);
            $this->place($id, $to);
            return ['change_id' => $this->logPlaces('arrange', $by, $before, $e)];
        });
    }

    /** @return array{change_id:int} */
    public function trash(int $id, Actor $by): array
    {
        return $this->db->tx(function () use ($id, $by) {
            $e = $this->need($id);
            if ($e['is_home']) {
                throw new InvalidInput(t('Die Startseite lässt sich nicht löschen.'));
            }
            $before = $this->places($e['type']);
            $this->db->run('UPDATE entries SET parent_id = NULL WHERE parent_id = ?', [$id]);
            $this->db->run('UPDATE entries SET trashed_at = ? WHERE id = ?', [time(), $id]);
            return ['change_id' => $this->logPlaces('trash', $by, $before, $e)];
        });
    }

    /** @return array{change_id:int} */
    public function untrash(int $id, Actor $by): array
    {
        return $this->db->tx(function () use ($id, $by) {
            $e = $this->need($id, true);
            if ($e['trashed_at'] === null) {
                throw new InvalidInput(t('Diese Seite liegt nicht im Papierkorb.'));
            }
            $before = $this->places($e['type']);
            $this->db->run('UPDATE entries SET trashed_at = NULL, parent_id = NULL WHERE id = ?', [$id]);
            $this->freeAddresses($e);
            return ['change_id' => $this->logPlaces('untrash', $by, $before, $e)];
        });
    }

    /** Endgültig löschen, nur von Hand und nur aus dem Papierkorb. */
    public function destroy(int $id, Actor $by): void
    {
        $by->requireHuman();
        $this->db->tx(function () use ($id) {
            if ($this->need($id, true)['trashed_at'] === null) {
                throw new InvalidInput(t('Diese Seite liegt nicht im Papierkorb.'));
            }
            $this->db->run('DELETE FROM changes WHERE entry_id = ?', [$id]);
            $this->db->run('DELETE FROM entries WHERE id = ?', [$id]);
        });
    }

    /** Nimmt genau eine protokollierte Änderung zurück, sofern seither niemand weitergearbeitet hat. */
    public function undo(int $changeId, Actor $by): void
    {
        $this->db->tx(function () use ($changeId, $by) {
            $c = $this->changes->get($changeId);
            if (!$c || $c['kind'] === 'hand') {
                throw new NotFound(t('Diese Änderung gibt es nicht mehr.'));
            }
            if ($c['undone_at']) {
                throw new Conflict(t('Diese Änderung wurde schon zurückgenommen.'));
            }
            match ($c['kind']) {
                'text' => $this->undoText($c, $by),
                'places' => $this->undoPlaces($c, $by),
                'settings' => $this->undoSettings($c, $by),
                'media' => $this->undoMedia($c, $by),
                'theme', 'block' => $this->custom->undo($c, $by),
            };
            $this->changes->markUndone($changeId);
        });
    }

    private function undoText(array $c, Actor $by): void
    {
        [$id, $lang] = [$c['entry_id'], $c['lang']];
        $e = $this->need($id, true);
        $now = $this->text($id, $lang) ? $this->state($id, $lang) : null;
        if ($c['after'] === null && $now === null) {
            // Eine gelöschte Sprachfassung kommt zurück.
            [$draft, $published] = [$c['before']['draft'], $c['before']['published']];
            $slug = $this->freeSlug($e, $lang, ($published ?? $draft)['slug']);
            if ($published !== null) {
                $published['slug'] = $slug;
            }
            $draft['slug'] = $slug;
            $this->db->insert('texts', [
                'version' => $this->firstVersion($id, $lang),
                'entry_id' => $id, 'lang' => $lang, 'slug' => $slug, 'draft' => Util::json($draft), 'published' => $published === null ? null : Util::json($published),
                'hand_draft' => (int) $c['before']['hand'], 'updated_at' => time(), 'updated_by' => $by->userId, 'updated_source' => $by->source,
            ]);
            $this->changes->add('text', 'undo', $by, null, $this->state($id, $lang), $id, $lang);
            return;
        }
        if ($now === null || $c['after'] === null || [$now['draft'], $now['published']] !== [$c['after']['draft'], $c['after']['published']]) {
            throw new Conflict(t('Seit dieser Änderung wurde weitergearbeitet. Über „Versionen“ lässt sich ein älterer Stand zurückholen.'));
        }
        if ($c['before'] === null) {
            if ($e['is_home'] && $lang === $this->settings->defaultLang()) {
                throw new InvalidInput(t('Die Startseite muss online bleiben.'));
            }
            if ((int) $this->db->val('SELECT COUNT(*) FROM texts WHERE entry_id = ?', [$id]) > 1) {
                $this->db->run('DELETE FROM texts WHERE entry_id = ? AND lang = ?', [$id, $lang]);
                $this->changes->add('text', 'undo', $by, $now, null, $id, $lang);
            } elseif ($e['trashed_at'] === null) {
                $this->trash($id, $by);
            }
            return;
        }
        $published = $c['before']['published'];
        $draft = $c['before']['draft'];
        $hand = (int) $c['before']['hand'];
        // Wer seine eigene Veröffentlichung zurücknimmt, will den alten Stand auch im Editor sehen.
        // Hat Claude einen Entwurf von Hand veröffentlicht, wird daraus wieder ein Entwurf.
        if ($draft === $c['after']['draft'] && $published !== null && $c['action'] === 'publish' && !($c['source'] === 'claude' && $hand)) {
            [$draft, $hand] = [$published, 0];
        }
        if ($published !== null) {
            $published['slug'] = $this->freeSlug($e, $lang, $published['slug']);
            $this->claimAddress($e, $lang, $published['slug']);
        } elseif ($e['is_home'] && $lang === $this->settings->defaultLang()) {
            throw new InvalidInput(t('Die Startseite muss online bleiben.'));
        }
        $this->store($id, $lang, $draft, $published, $hand, $by);
        $this->changes->add('text', 'undo', $by, $now, $this->state($id, $lang), $id, $lang);
    }

    private function undoPlaces(array $c, Actor $by): void
    {
        $now = [];
        foreach ($c['after'] as $id => $_) {
            $now[$id] = ($e = $this->entry((int) $id)) ? self::placeOf($e) : null;
        }
        if ($now !== $c['after']) {
            throw new Conflict(t('Seit dieser Änderung wurde die Anordnung noch einmal geändert.'));
        }
        foreach ($c['before'] as $id => $p) {
            if ($p['parent_id'] !== null) {
                // Die Elternseite kann inzwischen fehlen oder im Papierkorb liegen, außer sie kommt gerade mit zurück.
                $parent = $c['before'][$p['parent_id']] ?? $this->entry($p['parent_id']);
                if (!$parent || $parent['trashed_at'] !== null) {
                    $p['parent_id'] = null;
                }
            }
            $this->db->run('UPDATE entries SET nav = ?, parent_id = ?, sort = ?, trashed_at = ? WHERE id = ?', [$p['nav'], $p['parent_id'], $p['sort'], $p['trashed_at'], $id]);
            if ($now[$id]['trashed_at'] !== null && $p['trashed_at'] === null) {
                $this->freeAddresses($this->entry((int) $id));
            }
        }
        if ($this->db->val('SELECT 1 FROM entries e JOIN entries p ON p.id = e.parent_id WHERE p.parent_id IS NOT NULL')) {
            throw new Conflict(t('Diese Seite hat inzwischen eigene Unterseiten und kann nicht wieder selbst eine werden.'));
        }
        $this->changes->add('places', 'undo', $by, $now, $c['before'], $c['entry_id']);
    }

    private function undoSettings(array $c, Actor $by): void
    {
        $by->requireAdmin();
        if ($by->isClaude() && ($no = array_diff(array_keys($c['before']), Settings::CLAUDE))) {
            throw new Forbidden(t('Diese Einstellung lässt sich nur von Hand ändern: %s', implode(', ', $no)));
        }
        foreach ($c['after'] as $key => $v) {
            if ($this->settings->get($key) !== $v) {
                throw new Conflict(t('Diese Einstellung wurde seither noch einmal geändert.'));
            }
        }
        if (isset($c['before']['design']) && !$this->settings->styleExists($c['before']['design']['style'])) {
            throw new Conflict(t('Das Thema von damals gibt es nicht mehr.'));
        }
        $this->settings->write($c['before'], $by, 'undo');
    }

    private function undoMedia(array $c, Actor $by): void
    {
        $alt = $this->db->val('SELECT alt FROM media WHERE id = ?', [$c['after']['id']]);
        if ($c['before'] === null) {
            throw new InvalidInput(t('Übernommene Bilder kannst du unter „Bilder“ löschen.'));
        }
        if ($alt === null || json_decode($alt, true) !== $c['after']['alt']) {
            throw new Conflict(t('Diese Bildbeschreibung wurde seither noch einmal geändert.'));
        }
        $this->db->run('UPDATE media SET alt = ? WHERE id = ?', [Util::json((object) $c['before']['alt']), $c['after']['id']]);
        $this->changes->add('media', 'undo', $by, $c['after'], $c['before']);
    }

    // ---- Innenleben -------------------------------------------------------------------------

    /**
     * @param array<string,mixed> $e
     * @param array<string,mixed>|null $old bisherige Fassung
     * @return array<string,mixed>
     */
    private function normalize(array $e, string $lang, array $doc, ?array $old, Actor $by): array
    {
        $known = ['title', 'slug', 'description', 'image', 'blocks', 'date'];
        if ($extra = array_diff(array_keys($doc), $known)) {
            throw new InvalidInput(t('Unbekannte Angabe: %s', (string) reset($extra)));
        }
        foreach (['title', 'slug', 'description', 'date'] as $k) {
            if (isset($doc[$k]) && (!is_string($doc[$k]) || !mb_check_encoding($doc[$k], 'UTF-8'))) {
                throw new InvalidInput(t('Ungültige Angabe: %s', $k));
            }
        }
        $title = trim((string) preg_replace('/\s+/u', ' ', $doc['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 200) {
            throw new InvalidInput(t('Bitte einen Titel mit höchstens 200 Zeichen eingeben.'));
        }
        $description = trim($doc['description'] ?? '');
        if (mb_strlen($description) > 500) {
            throw new InvalidInput(t('Die Kurzbeschreibung darf höchstens 500 Zeichen haben.'));
        }
        if (!is_array($doc['blocks'] ?? [])) {
            throw new InvalidInput(t('Bausteine müssen eine Liste sein.'));
        }
        $out = [
            'title' => $title,
            'slug' => $this->slugFor($e, $lang, trim($doc['slug'] ?? ''), $title, $old),
            'description' => $description,
            'image' => isset($doc['image']) && is_numeric($doc['image']) && $doc['image'] > 0 ? (int) $doc['image'] : null,
            'blocks' => Blocks::normalize($doc['blocks'] ?? [], !$by->isClaude()),
        ];
        if ($e['type'] === 'post') {
            // Eine Übersetzung bekommt das Datum des Beitrags.
            $date = ($doc['date'] ?? '') ?: ($old['draft']['date'] ?? $this->anyText($e['id'])['draft']['date'] ?? date('Y-m-d'));
            if (!preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $date, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                throw new InvalidInput(t('Das Datum muss so aussehen: 2026-12-31.'));
            }
            $out['date'] = $date;
        }
        if ($by->isClaude()) {
            $had = $old ? [...Blocks::mediaIds($old['draft']['blocks']), $old['draft']['image']] : [];
            foreach (array_diff(array_filter([$out['image'], ...Blocks::mediaIds($out['blocks'])]), $had) as $m) {
                if (!$this->db->val('SELECT 1 FROM media WHERE id = ?', [$m])) {
                    throw new InvalidInput(t('In der Mediathek gibt es keine Datei mit der Nummer %s.', $m));
                }
            }
        }
        return $out;
    }

    private function slugFor(array $e, string $lang, string $wanted, string $title, ?array $old): string
    {
        if ($e['is_home']) {
            return $old['draft']['slug'] ?? 'start';
        }
        if ($wanted === '') {
            return $old && $old['published'] !== null ? $old['draft']['slug'] : $this->freeSlug($e, $lang, Util::slug($title) ?: 'seite');
        }
        $slug = Util::slug($wanted);
        if ($slug === '') {
            throw new InvalidInput(t('Die Adresse braucht mindestens einen Buchstaben oder eine Ziffer.'));
        }
        if ($this->taken($e, $lang, $slug)) {
            throw new InvalidInput(t('Die Adresse „%s“ ist schon vergeben. Bitte eine andere wählen.', $slug));
        }
        return $slug;
    }

    private function freeSlug(array $e, string $lang, string $slug): string
    {
        $try = $slug;
        for ($n = 2; $this->taken($e, $lang, $try); $n++) {
            $try = "$slug-$n";
        }
        return $try;
    }

    private function taken(array $e, string $lang, string $slug): bool
    {
        if ($e['type'] === 'page' && (in_array($slug, self::RESERVED, true) || isset(I18n::SITE_LANGS[$slug]))) {
            return true;
        }
        if ($e['type'] === 'post' && ($slug === 'feed' || $slug === 'feed-xml')) {
            return true;
        }
        return (bool) $this->db->val('SELECT 1 FROM texts t JOIN entries x ON x.id = t.entry_id WHERE x.type = ? AND x.id <> ? AND x.trashed_at IS NULL AND t.lang = ? AND t.slug = ?', [$e['type'], $e['id'], $lang, $slug]);
    }

    /** Legt die öffentliche Adresse fest und leitet die bisherige dorthin um. Hatten mehrere Seiten sie, gilt die letzte, die noch online ist. */
    private function claimAddress(array $e, string $lang, string $slug): void
    {
        $old = $this->db->val('SELECT slug FROM texts WHERE entry_id = ? AND lang = ?', [$e['id'], $lang]);
        if ($old !== $slug) {
            $this->db->run('INSERT OR REPLACE INTO redirects (lang, type, slug, entry_id) VALUES (?, ?, ?, ?)', [$lang, $e['type'], $old, $e['id']]);
            $this->db->run('UPDATE texts SET slug = ? WHERE entry_id = ? AND lang = ?', [$slug, $e['id'], $lang]);
        }
    }

    /** Beim Zurückholen aus dem Papierkorb kann die Adresse inzwischen vergeben sein. */
    private function freeAddresses(array $e): void
    {
        foreach ($this->db->all('SELECT * FROM texts WHERE entry_id = ?', [$e['id']]) as $r) {
            $slug = $this->freeSlug($e, $r['lang'], $r['slug']);
            if ($slug === $r['slug']) {
                continue;
            }
            $t = self::decode($r);
            $t['draft']['slug'] = $slug;
            if ($t['published'] !== null) {
                $t['published']['slug'] = $slug;
            }
            $this->db->run('UPDATE texts SET slug = ?, draft = ?, published = ?, version = version + 1 WHERE entry_id = ? AND lang = ?',
                [$slug, Util::json($t['draft']), $t['published'] === null ? null : Util::json($t['published']), $e['id'], $r['lang']]);
        }
    }

    /** Gab es die Sprachfassung schon einmal, zählt sie weit oberhalb weiter. Sonst hielte ein noch offener Editor sie für seine. */
    private function firstVersion(int $id, string $lang): int
    {
        $last = $this->db->val('SELECT MAX(id) FROM changes WHERE entry_id = ? AND lang = ?', [$id, $lang]);
        return $last ? max(time(), (int) $last) + (int) $last : 1;
    }

    private function store(int $id, string $lang, array $draft, ?array $published, int $hand, Actor $by): void
    {
        $old = $this->needText($id, $lang);
        if ($by->isClaude() && $old['hand_draft'] && $old['updated_source'] !== 'claude') {
            $this->changes->keepDraft($id, $lang, $old['draft'], $old['updated_by']);
        }
        $this->db->run('UPDATE texts SET draft = ?, published = ?, hand_draft = ?, version = version + 1, updated_at = ?, updated_by = ?, updated_source = ? WHERE entry_id = ? AND lang = ?',
            [Util::json($draft), $published === null ? null : Util::json($published), $hand, time(), $by->userId, $by->source, $id, $lang]);
    }

    /** @return array{draft:array,published:?array,hand:int} */
    private function state(int $id, string $lang): array
    {
        $t = $this->needText($id, $lang);
        return ['draft' => $t['draft'], 'published' => $t['published'], 'hand' => $t['hand_draft']];
    }

    private function place(int $id, array $to): void
    {
        $e = $this->need($id);
        if ($extra = array_diff(array_keys($to), ['nav', 'parent_id', 'position'])) {
            throw new InvalidInput(t('Unbekannte Angabe: %s', (string) reset($extra)));
        }
        if ($e['type'] !== 'page') {
            throw new InvalidInput(t('Nur Seiten haben einen Platz im Menü.'));
        }
        if (array_key_exists('nav', $to)) {
            if (!in_array($to['nav'], self::NAVS, true)) {
                throw new InvalidInput(t('Möglich sind: %s', implode(', ', self::NAVS)));
            }
            $this->db->run('UPDATE entries SET nav = ? WHERE id = ?', [$to['nav'], $id]);
        }
        if (array_key_exists('parent_id', $to)) {
            $parent = $to['parent_id'] ? (int) $to['parent_id'] : null;
            if ($parent !== null) {
                $p = $this->entry($parent);
                if (!$p || $p['type'] !== 'page' || $p['trashed_at'] !== null || $p['parent_id'] !== null || $p['is_home'] || $parent === $id || $e['is_home']
                    || $this->db->val('SELECT 1 FROM entries WHERE parent_id = ?', [$id])) {
                    throw new InvalidInput(t('Unter diese Seite lässt sich die Seite nicht stellen. Unterseiten gibt es nur eine Ebene tief.'));
                }
            }
            $this->db->run('UPDATE entries SET parent_id = ? WHERE id = ?', [$parent, $id]);
        }
        if (isset($to['position'])) {
            $parent = $this->entry($id)['parent_id'];
            $ids = array_column($this->db->all("SELECT id FROM entries WHERE type = 'page' AND trashed_at IS NULL AND parent_id IS ? AND id <> ? ORDER BY is_home DESC, sort, id", [$parent, $id]), 'id');
            array_splice($ids, max(0, min(count($ids), (int) $to['position'])), 0, [$id]);
            foreach ($ids as $i => $x) {
                $this->db->run('UPDATE entries SET sort = ? WHERE id = ?', [$i + 1, $x]);
            }
        }
    }

    private static function placeOf(array $e): array
    {
        return ['nav' => $e['nav'], 'parent_id' => $e['parent_id'], 'sort' => $e['sort'], 'trashed_at' => $e['trashed_at']];
    }

    /** @return array<int,array<string,mixed>> */
    private function places(string $type): array
    {
        return array_map(self::placeOf(...), array_column($this->db->all('SELECT * FROM entries WHERE type = ?', [$type]), null, 'id'));
    }

    private function logPlaces(string $action, Actor $by, array $before, array $e): int
    {
        $after = array_filter($this->places($e['type']), static fn($p, $id) => $p !== ($before[$id] ?? null), ARRAY_FILTER_USE_BOTH);
        return $this->changes->add('places', $action, $by, array_intersect_key($before, $after), $after, $e['id']);
    }

    private static function decode(array $r): array
    {
        $r['draft'] = json_decode($r['draft'], true);
        $r['published'] = $r['published'] === null ? null : json_decode($r['published'], true);
        foreach (['draft', 'published'] as $k) {
            if ($r[$k] !== null) {
                $r[$k]['blocks'] = Blocks::adapt($r[$k]['blocks']);
            }
        }
        return $r;
    }
}
