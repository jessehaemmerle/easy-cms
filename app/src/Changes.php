<?php
declare(strict_types=1);

namespace EasyCms;

/** Protokoll aller Änderungen mit Stand vorher und nachher. Grundlage für Versionen und „Rückgängig“. */
final class Changes
{
    private const KEEP = 50;

    public function __construct(private Db $db)
    {
    }

    public function add(string $kind, string $action, Actor $by, mixed $before, mixed $after, ?int $entry = null, ?string $lang = null): int
    {
        $id = $this->db->insert('changes', [
            'kind' => $kind, 'action' => $action, 'entry_id' => $entry, 'lang' => $lang,
            'before' => $before === null ? null : Util::json($before), 'after' => $after === null ? null : Util::json($after),
            'user_id' => $by->userId, 'source' => $by->source, 'created_at' => time(),
        ]);
        if ($kind === 'text') {
            // Getrennt nach Mensch und Claude, damit Claude keine von Hand erstellte Version verdrängt,
            // und getrennt nach Entwurf und öffentlicher Fassung.
            $draft = (int) ($action === 'draft');
            $same = "kind = 'text' AND entry_id = ? AND lang = ? AND source = ? AND (action = 'draft') = ?";
            $this->db->run("DELETE FROM changes WHERE $same AND id NOT IN (SELECT id FROM changes WHERE $same ORDER BY id DESC LIMIT " . self::KEEP . ')',
                [$entry, $lang, $by->source, $draft, $entry, $lang, $by->source, $draft]);
        }
        return $id;
    }

    /**
     * Hebt einen von Hand geschriebenen Entwurf auf, bevor Claude ihn ersetzt. Keine Änderung,
     * sondern eine Sicherung: Sie steht unter „Versionen“ und wird nie von Claude verdrängt.
     */
    public function keepDraft(int $entry, string $lang, array $doc, ?int $user): void
    {
        $this->db->insert('changes', ['kind' => 'hand', 'action' => 'keep', 'entry_id' => $entry, 'lang' => $lang,
            'after' => Util::json(['draft' => $doc]), 'user_id' => $user, 'source' => 'hand', 'created_at' => time()]);
        $same = "kind = 'hand' AND entry_id = ? AND lang = ?";
        $this->db->run("DELETE FROM changes WHERE $same AND id NOT IN (SELECT id FROM changes WHERE $same ORDER BY id DESC LIMIT " . self::KEEP . ')', [$entry, $lang, $entry, $lang]);
    }

    /** @return array<string,mixed>|null */
    public function get(int $id): ?array
    {
        $r = $this->db->one('SELECT * FROM changes WHERE id = ?', [$id]);
        return $r ? self::decode($r) : null;
    }

    /** @return list<array<string,mixed>> neueste zuerst */
    public function all(?string $source = null, int $limit = 100, ?int $user = null): array
    {
        $rows = $this->db->all("SELECT c.*, u.name AS user_name FROM changes c LEFT JOIN users u ON u.id = c.user_id
            WHERE c.kind <> 'hand' AND (? IS NULL OR c.source = ?) AND (? IS NULL OR c.user_id = ?) ORDER BY c.id DESC LIMIT " . max(1, min(500, $limit)), [$source, $source, $user, $user]);
        return array_map(self::decode(...), $rows);
    }

    /** Jede Fassung, die einmal öffentlich war, und gesicherte Entwürfe, neueste zuerst. @return list<array<string,mixed>> */
    public function versions(int $entry, string $lang): array
    {
        $rows = $this->db->all("SELECT c.*, u.name AS user_name FROM changes c LEFT JOIN users u ON u.id = c.user_id
            WHERE c.kind IN ('text', 'hand') AND c.entry_id = ? AND c.lang = ? ORDER BY c.id DESC", [$entry, $lang]);
        $out = [];
        foreach (array_map(self::decode(...), $rows) as $c) {
            $draft = $c['kind'] === 'hand';
            $now = $c['after'][$draft ? 'draft' : 'published'] ?? null;
            if ($now !== null && $now !== ($c['before']['published'] ?? null)) {
                $out[] = ['id' => $c['id'], 'doc' => $now, 'draft' => $draft, 'action' => $c['action'], 'source' => $c['source'], 'user_name' => $c['user_name'], 'created_at' => $c['created_at']];
            }
        }
        return $out;
    }

    public function markUndone(int $id): void
    {
        $this->db->run('UPDATE changes SET undone_at = ? WHERE id = ?', [time(), $id]);
    }

    private static function decode(array $r): array
    {
        $r['before'] = $r['before'] === null ? null : json_decode($r['before'], true);
        $r['after'] = $r['after'] === null ? null : json_decode($r['after'], true);
        if (in_array($r['kind'], ['text', 'hand'], true)) {
            foreach (['before', 'after'] as $k) {
                foreach (['draft', 'published'] as $x) {
                    if (isset($r[$k][$x]['blocks'])) {
                        $r[$k][$x]['blocks'] = Blocks::adapt($r[$k][$x]['blocks']);
                    }
                }
            }
        }
        return $r;
    }
}
