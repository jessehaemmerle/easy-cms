<?php
declare(strict_types=1);

namespace EasyCms;

/** Mengenbremse. IP-Adressen werden nur als verschlüsselte Prüfsumme und nur kurz gespeichert. */
final class Throttle
{
    public function __construct(private Db $db, private string $secret)
    {
    }

    public function count(string $key, int $seconds): int
    {
        return (int) $this->db->val('SELECT COUNT(*) FROM throttle WHERE key = ? AND at > ?', [$this->key($key), time() - $seconds]);
    }

    public function hit(string $key): void
    {
        $this->db->run('DELETE FROM throttle WHERE at < ?', [time() - 86400]);
        $this->db->insert('throttle', ['key' => $this->key($key), 'at' => time()]);
    }

    /** Zählt mit und sagt, ob es noch erlaubt ist. */
    public function allow(string $key, int $max, int $seconds): bool
    {
        if ($this->count($key, $seconds) >= $max) {
            return false;
        }
        $this->hit($key);
        return true;
    }

    public function clear(string $key): void
    {
        $this->db->run('DELETE FROM throttle WHERE key = ?', [$this->key($key)]);
    }

    private function key(string $key): string
    {
        return hash_hmac('sha256', $key, $this->secret);
    }
}
