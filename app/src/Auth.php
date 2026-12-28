<?php
declare(strict_types=1);

namespace EasyCms;

/** Anmeldung im Admin-Bereich. Das Cookie enthält ein Zufallsgeheimnis, die Datenbank nur dessen Prüfsumme. */
final class Auth
{
    public const COOKIE = 'easycms';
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
        $this->app->db()->run('UPDATE sessions SET flash = ? WHERE hash = ?', [Util::json([$kind, $text]), $this->session['hash'] ?? '']);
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
    public function attempt(string $email, string $password, string $ip): ?array
    {
        $t = $this->app->throttle();
        $email = mb_strtolower(trim($email));
        if ($t->count("login:$ip:$email", 900) >= 8 || $t->count("login-ip:$ip", 900) >= 40 || $t->count("login-mail:$email", 3600) >= 100) {
            throw new InvalidInput(t('Zu viele Versuche. Bitte in 15 Minuten noch einmal probieren.'));
        }
        $u = $this->app->users()->byEmail($email);
        // Auch bei unbekannter Adresse rechnen, damit die Antwortzeit nichts verrät.
        $ok = $u ? password_verify($password, $u['password_hash']) : password_hash(substr($password, 0, 72), PASSWORD_DEFAULT) === '';
        if (!$u || !$ok || !$u['active']) {
            foreach (["login:$ip:$email", "login-ip:$ip", "login-mail:$email"] as $k) {
                $t->hit($k);
            }
            return null;
        }
        $t->clear("login:$ip:$email");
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
        return $res->cookie(self::COOKIE, $secret, time() + self::MAX_AGE);
    }

    public function stop(Response $res): Response
    {
        $this->app->db()->run('DELETE FROM sessions WHERE hash = ?', [$this->session['hash'] ?? '']);
        return $res->cookie(self::COOKIE, '', 1);
    }

    /**
     * Passwort vergessen. Verrät nicht, ob es die Adresse gibt. Liegt im Ordner data/ eine Datei
     * mit genau dieser E-Mail-Adresse, ist der FTP-Zugang nachgewiesen und der Link kommt sofort.
     * @return string|null Link für den FTP-Weg
     */
    public function requestReset(string $email, string $ip): ?string
    {
        if (!$this->app->throttle()->allow("reset:$ip", 6, 3600)) {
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
        if (is_file($file) && strcasecmp(trim((string) file_get_contents($file, false, null, 0, 300)), $u['email']) === 0 && @unlink($file)) {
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
