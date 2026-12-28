<?php
declare(strict_types=1);

namespace EasyCms;

/** Anmeldung im Admin-Bereich. Das Cookie enthält ein Zufallsgeheimnis, die Datenbank nur dessen Prüfsumme. */
final class Auth
{
    public const COOKIE = 'easycms';
    private const DEVICE = 'easycms_device';
    private const RESET = 'easycms_reset';
    private const IDLE = 14 * 86400;
    private const MAX_AGE = 60 * 86400;
    public const RESET_FILE = 'passwort-zuruecksetzen.txt';

    /** @var array<string,mixed>|null */
    private ?array $session = null;
    /** @var array<string,mixed>|null */
    private ?array $user = null;

    public function __construct(private App $app)
    {
    }

    /** @return array<string,mixed>|null angemeldeter, aktiver Benutzer */
    public function user(Request $req): ?array
    {
        $secret = $req->cookies[self::COOKIE] ?? '';
        if ($secret === '') {
            return $this->user = null;
        }
        $db = $this->app->db();
        $s = $db->one('SELECT * FROM sessions WHERE hash = ? AND seen_at > ? AND created_at > ?', [Util::hash($secret), time() - self::IDLE, time() - self::MAX_AGE]);
        $u = $s ? $this->app->users()->get($s['user_id']) : null;
        if (!$u || !$u['active']) {
            return $this->user = null;
        }
        if ($s['seen_at'] < time() - 300) {
            $db->run('UPDATE sessions SET seen_at = ? WHERE hash = ?', [time(), $s['hash']]);
        }
        $this->session = $s;
        return $this->user = $u;
    }

    public function csrf(): string
    {
        return $this->session['csrf'] ?? '';
    }

    public function checkCsrf(Request $req): void
    {
        $given = $req->header('x-csrf') ?: $req->str('_csrf');
        if ($this->csrf() === '' || !hash_equals($this->csrf(), $given)) {
            throw new Forbidden(t('Die Seite war zu lange offen. Bitte neu laden und noch einmal versuchen.'));
        }
    }

    /** Einmalige Meldung für die nächste Seite. */
    public function flash(string $text, string $kind = 'ok'): void
    {
        if ($this->session) {
            // Auch im Speicher, damit die Meldung schon auf dieser Seite erscheinen kann.
            $this->session['flash'] = Util::json([$kind, $text]);
            $this->app->db()->run('UPDATE sessions SET flash = ? WHERE hash = ?', [$this->session['flash'], $this->session['hash']]);
        }
    }

    /** @return array{0:string,1:string}|null */
    public function takeFlash(): ?array
    {
        $f = $this->session['flash'] ?? null;
        if ($f === null) {
            return null;
        }
        $this->app->db()->run('UPDATE sessions SET flash = NULL WHERE hash = ?', [$this->session['hash']]);
        $this->session['flash'] = null;
        return json_decode($f, true);
    }

    /** @return array<string,mixed>|null Benutzer bei Erfolg */
    public function attempt(string $email, string $password, Request $req): ?array
    {
        $ip = $req->ip;
        $t = $this->app->throttle();
        $email = mb_strtolower(trim($email));
        $u = $this->app->users()->byEmail($email);
        // Wer sich mit diesem Browser schon angemeldet hat, bekommt eine eigene Zählung.
        // Sonst könnten Fremde den Zugang durch falsche Versuche sperren.
        $device = $u ? $this->device($req, $u['id']) : null;
        $keys = $device !== null ? ["login-device:$device"] : ["login:$ip:$email", "login-ip:$ip", "login-mail:$email"];
        if ($t->count($keys[0], 900) >= 8 || $device === null && ($t->count("login-ip:$ip", 900) >= 40 || $t->count("login-mail:$email", 3600) >= 100)) {
            throw new InvalidInput(t('Zu viele Versuche. Bitte in 15 Minuten noch einmal probieren.'));
        }
        // Auch bei unbekannter Adresse rechnen, damit die Antwortzeit nichts verrät.
        $ok = $u ? password_verify($password, $u['password_hash']) : password_hash('nur für die Rechenzeit', PASSWORD_DEFAULT) === '';
        if (!$u || !$ok || !$u['active']) {
            foreach ($keys as $k) {
                $t->hit($k);
            }
            return null;
        }
        $t->clear($keys[0]);
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            $this->app->db()->run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
        }
        return $u;
    }

    public function start(int $userId, Response $res): Response
    {
        $db = $this->app->db();
        $secret = Util::token();
        $db->run('DELETE FROM sessions WHERE seen_at < ? OR created_at < ?', [time() - self::IDLE, time() - self::MAX_AGE]);
        $db->insert('sessions', ['hash' => Util::hash($secret), 'user_id' => $userId, 'csrf' => Util::token(24), 'created_at' => time(), 'seen_at' => time()]);
        $db->run('UPDATE users SET last_login_at = ? WHERE id = ?', [time(), $userId]);
        return $this->remember($userId, $res)->cookie(self::COOKIE, $secret, time() + self::MAX_AGE);
    }

    /** Merkt sich diesen Browser für die Zählung falscher Versuche. Das Cookie meldet niemanden an. */
    public function remember(int $userId, Response $res): Response
    {
        $id = Util::token(12);
        return $res->cookie(self::DEVICE, $id . '.' . $this->deviceSign($userId, $id), time() + 365 * 86400);
    }

    private function device(Request $req, int $userId): ?string
    {
        [$id, $mac] = explode('.', $req->cookies[self::DEVICE] ?? '') + ['', ''];
        return $id !== '' && hash_equals($this->deviceSign($userId, $id), $mac) ? $id : null;
    }

    /** Hängt am Passwort: Nach einer Änderung gilt kein früherer Browser mehr als bekannt. */
    private function deviceSign(int $userId, string $id): string
    {
        return $this->sign("device:$userId:$id:" . ($this->app->users()->get($userId)['password_hash'] ?? ''));
    }

    private function sign(string $what): string
    {
        return hash_hmac('sha256', $what, (string) $this->app->config('secret'));
    }

    /** Zeigt dem Browser seinen Code für die Datei im Ordner data/. */
    public function offerReset(Request $req, callable $page): Response
    {
        $secret = $req->cookies[self::RESET] ?? '';
        $secret = strlen($secret) >= 20 ? $secret : Util::token();
        return $page($this->resetCode($secret))->cookie(self::RESET, $secret, time() + 86400);
    }

    private function resetCode(string $secret): string
    {
        return implode('-', str_split(substr($this->sign("reset:$secret"), 0, 20), 5));
    }

    public function stop(Response $res): Response
    {
        $this->app->db()->run('DELETE FROM sessions WHERE hash = ?', [$this->session['hash'] ?? '']);
        return $res->cookie(self::COOKIE, '', 1);
    }

    /**
     * Passwort vergessen. Verrät nicht, ob es die Adresse gibt. Liegt im Ordner data/ eine Datei mit
     * dem Code, den nur dieser Browser gesehen hat, ist der FTP-Zugang nachgewiesen und der Link kommt sofort.
     * @return string|null Link für den FTP-Weg
     */
    public function requestReset(string $email, Request $req): ?string
    {
        if (!$this->app->throttle()->allow("reset:{$req->ip}", 6, 3600)) {
            throw new InvalidInput(t('Zu viele Versuche. Bitte in einer Stunde noch einmal probieren.'));
        }
        $u = $this->app->users()->byEmail($email);
        if (!$u || !$u['active']) {
            return null;
        }
        $db = $this->app->db();
        $token = Util::token();
        $db->run('DELETE FROM password_resets WHERE expires_at < ?', [time()]);
        $db->insert('password_resets', ['hash' => Util::hash($token), 'user_id' => $u['id'], 'expires_at' => time() + 3600]);
        $path = '/admin/reset?token=' . $token;
        $file = $this->app->dataDir . '/' . self::RESET_FILE;
        $secret = $req->cookies[self::RESET] ?? '';
        if ($secret !== '' && is_file($file) && hash_equals($this->resetCode($secret), strtolower(trim((string) file_get_contents($file, false, null, 0, 300), "\xEF\xBB\xBF \r\n\t"))) && @unlink($file)) {
            return $this->app->url($path);
        }
        I18n::setLocale($u['locale']);
        $this->app->mailer()->send($u['email'], t('Neues Passwort für %s', $this->app->settings()->text('site_name', $this->app->settings()->defaultLang())),
            t("Hallo %s,\n\nüber diesen Link kannst du ein neues Passwort festlegen. Er gilt eine Stunde:\n\n%s\n\nDu hast das nicht angefordert? Dann ignoriere diese Nachricht.", $u['name'], $this->app->absolute($path)));
        return null;
    }

    public function resetUser(string $token): ?int
    {
        return $this->app->db()->val('SELECT r.user_id FROM password_resets r JOIN users u ON u.id = r.user_id WHERE r.hash = ? AND r.expires_at > ? AND u.active = 1', [Util::hash($token), time()]);
    }
}
