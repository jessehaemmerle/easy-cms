<?php
declare(strict_types=1);

namespace EasyCms;

use PDO;

/** Dünne Schicht über SQLite. Werte gehen ausschließlich als Parameter in die Abfragen. */
final class Db
{
    private const MIGRATIONS = [
        1 => <<<'SQL'
        CREATE TABLE settings (key TEXT PRIMARY KEY, value TEXT NOT NULL);
        CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE COLLATE NOCASE,
            password_hash TEXT NOT NULL, role TEXT NOT NULL, locale TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1,
            created_at INTEGER NOT NULL, last_login_at INTEGER);
        CREATE TABLE sessions (
            hash TEXT PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            csrf TEXT NOT NULL, flash TEXT, created_at INTEGER NOT NULL, seen_at INTEGER NOT NULL);
        CREATE TABLE password_resets (hash TEXT PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, expires_at INTEGER NOT NULL);
        CREATE TABLE entries (
            id INTEGER PRIMARY KEY AUTOINCREMENT, type TEXT NOT NULL, is_home INTEGER NOT NULL DEFAULT 0,
            nav TEXT NOT NULL DEFAULT 'none', parent_id INTEGER REFERENCES entries(id) ON DELETE SET NULL,
            sort INTEGER NOT NULL DEFAULT 0, trashed_at INTEGER, created_at INTEGER NOT NULL);
        CREATE TABLE texts (
            entry_id INTEGER NOT NULL REFERENCES entries(id) ON DELETE CASCADE, lang TEXT NOT NULL, slug TEXT NOT NULL,
            draft TEXT NOT NULL, published TEXT, hand_draft INTEGER NOT NULL DEFAULT 0, version INTEGER NOT NULL DEFAULT 1,
            updated_at INTEGER NOT NULL, updated_by INTEGER, updated_source TEXT NOT NULL,
            PRIMARY KEY (entry_id, lang));
        CREATE INDEX texts_slug ON texts(lang, slug);
        CREATE TABLE redirects (lang TEXT NOT NULL, type TEXT NOT NULL, slug TEXT NOT NULL,
            entry_id INTEGER NOT NULL REFERENCES entries(id) ON DELETE CASCADE, PRIMARY KEY (lang, type, slug, entry_id));
        CREATE TABLE changes (
            id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT NOT NULL, action TEXT NOT NULL, entry_id INTEGER, lang TEXT,
            before TEXT, after TEXT, user_id INTEGER, source TEXT NOT NULL, created_at INTEGER NOT NULL, undone_at INTEGER);
        CREATE INDEX changes_entry ON changes(entry_id, lang, id);
        CREATE TABLE media (
            id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT NOT NULL, file TEXT NOT NULL, name TEXT NOT NULL,
            width INTEGER, height INTEGER, size INTEGER NOT NULL, variants TEXT NOT NULL DEFAULT '{}',
            alt TEXT NOT NULL DEFAULT '{}', user_id INTEGER, source TEXT NOT NULL, created_at INTEGER NOT NULL);
        CREATE TABLE messages (
            id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NOT NULL, phone TEXT NOT NULL DEFAULT '',
            message TEXT NOT NULL, page TEXT NOT NULL, mailed INTEGER NOT NULL DEFAULT 0, read_at INTEGER, created_at INTEGER NOT NULL);
        CREATE TABLE throttle (key TEXT NOT NULL, at INTEGER NOT NULL);
        CREATE INDEX throttle_key ON throttle(key, at);
        CREATE TABLE oauth_clients (id TEXT PRIMARY KEY, name TEXT NOT NULL, redirect_uris TEXT NOT NULL, created_at INTEGER NOT NULL);
        CREATE TABLE oauth_grants (
            id INTEGER PRIMARY KEY AUTOINCREMENT, client_id TEXT NOT NULL REFERENCES oauth_clients(id) ON DELETE CASCADE,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, created_at INTEGER NOT NULL, used_at INTEGER, revoked_at INTEGER);
        CREATE TABLE oauth_codes (
            hash TEXT PRIMARY KEY, client_id TEXT NOT NULL, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            redirect_uri TEXT NOT NULL, challenge TEXT NOT NULL, expires_at INTEGER NOT NULL, grant_id INTEGER);
        CREATE TABLE oauth_tokens (
            hash TEXT PRIMARY KEY, grant_id INTEGER NOT NULL REFERENCES oauth_grants(id) ON DELETE CASCADE,
            kind TEXT NOT NULL, expires_at INTEGER NOT NULL, used_at INTEGER);
        SQL,
        // Eigene Themen und Baustein-Arten. Gelöschtes bleibt markiert stehen, damit ältere Seitenfassungen lesbar bleiben.
        2 => <<<'SQL'
        CREATE TABLE custom (
            kind TEXT NOT NULL, key TEXT NOT NULL, data TEXT NOT NULL, deleted INTEGER NOT NULL DEFAULT 0,
            updated_at INTEGER NOT NULL, updated_by INTEGER, updated_source TEXT NOT NULL, PRIMARY KEY (kind, key));
        SQL,
    ];

    private PDO $pdo;
    private int $depth = 0;

    public function __construct(string $file)
    {
        $this->pdo = new PDO('sqlite:' . $file, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_TIMEOUT => 8,
        ]);
        $this->pdo->exec('PRAGMA foreign_keys = ON');
    }

    /** Bringt die Datenbank nach einem Update auf den aktuellen Stand. */
    public function migrate(): void
    {
        $latest = max(array_keys(self::MIGRATIONS));
        if ($this->val('PRAGMA user_version') >= $latest) {
            return;
        }
        $this->tx(function () {
            $have = (int) $this->val('PRAGMA user_version');
            foreach (self::MIGRATIONS as $v => $sql) {
                if ($v > $have) {
                    $this->pdo->exec($sql);
                    $this->pdo->exec('PRAGMA user_version = ' . (int) $v);
                }
            }
        });
    }

    /** @param array<mixed> $params in der Reihenfolge der Fragezeichen */
    public function run(string $sql, array $params = []): \PDOStatement
    {
        $st = $this->pdo->prepare($sql);
        // Zahlen als Zahlen binden: SQLite unterscheidet in Vergleichen zwischen 1 und '1'.
        foreach (array_values($params) as $i => $v) {
            $st->bindValue($i + 1, $v, match (true) {
                is_int($v), is_bool($v) => PDO::PARAM_INT, $v === null => PDO::PARAM_NULL, default => PDO::PARAM_STR,
            });
        }
        $st->execute();
        return $st;
    }

    /** @return list<array<string,mixed>> */
    public function all(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function one(string $sql, array $params = []): ?array
    {
        return $this->run($sql, $params)->fetch() ?: null;
    }

    public function val(string $sql, array $params = []): mixed
    {
        $v = $this->run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    /** Tabellen- und Spaltennamen stammen immer aus dem Programm, nie aus Eingaben. */
    public function insert(string $table, array $row): int
    {
        $cols = array_keys($row);
        $this->run("INSERT INTO $table (" . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($row));
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @template T
     * @param callable():T $fn
     * @return T
     */
    public function tx(callable $fn): mixed
    {
        if ($this->depth > 0) {
            return $fn();
        }
        $this->pdo->exec('BEGIN IMMEDIATE');
        $this->depth++;
        try {
            $r = $fn();
            $this->pdo->exec('COMMIT');
            return $r;
        } catch (\Throwable $e) {
            $this->pdo->exec('ROLLBACK');
            throw $e;
        } finally {
            $this->depth--;
        }
    }

    public function copyTo(string $file): void
    {
        $this->run('VACUUM INTO ?', [$file]);
    }
}
