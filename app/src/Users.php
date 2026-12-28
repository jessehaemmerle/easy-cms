<?php
declare(strict_types=1);

namespace EasyCms;

final class Users
{
    public const ROLES = ['admin', 'editor'];

    public function __construct(private Db $db)
    {
    }

    /** @return array<string,mixed>|null */
    public function get(int $id): ?array
    {
        return $this->db->one('SELECT * FROM users WHERE id = ?', [$id]);
    }

    /** @return array<string,mixed>|null */
    public function byEmail(string $email): ?array
    {
        return $this->db->one('SELECT * FROM users WHERE email = ?', [trim($email)]);
    }

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        return $this->db->all('SELECT id, name, email, role, locale, active, created_at, last_login_at FROM users ORDER BY name COLLATE NOCASE');
    }

    public function create(string $name, string $email, string $role, string $password, string $locale): int
    {
        self::checkPassword($password);
        $this->check(null, $name, $email, $role);
        return $this->db->insert('users', [
            'name' => trim($name), 'email' => trim($email), 'role' => $role, 'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'locale' => isset(I18n::LOCALES[$locale]) ? $locale : 'de', 'created_at' => time(),
        ]);
    }

    public function update(int $id, string $name, string $email, string $role, bool $active): void
    {
        $this->db->tx(function () use ($id, $name, $email, $role, $active) {
            $u = $this->get($id) ?? throw new NotFound(t('Diesen Benutzer gibt es nicht.'));
            $this->check($id, $name, $email, $role);
            if ($u['role'] === 'admin' && $u['active'] && ($role !== 'admin' || !$active)) {
                $this->keepOneAdmin($id);
            }
            $this->db->run('UPDATE users SET name = ?, email = ?, role = ?, active = ? WHERE id = ?', [trim($name), trim($email), $role, (int) $active, $id]);
            if (strcasecmp($u['email'], trim($email)) !== 0) {
                $this->db->run('DELETE FROM password_resets WHERE user_id = ?', [$id]);
            }
            if (!$active) {
                $this->signOut($id);
            }
        });
    }

    public function setLocale(int $id, string $locale): void
    {
        if (isset(I18n::LOCALES[$locale])) {
            $this->db->run('UPDATE users SET locale = ? WHERE id = ?', [$locale, $id]);
        }
    }

    /** Ein neues Passwort beendet alle Anmeldungen und Claude-Verbindungen dieses Benutzers. */
    public function setPassword(int $id, string $password): void
    {
        self::checkPassword($password);
        $this->db->tx(function () use ($id, $password) {
            $this->db->run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $id]);
            $this->db->run('DELETE FROM password_resets WHERE user_id = ?', [$id]);
            $this->signOut($id);
        });
    }

    public function delete(int $id): void
    {
        $this->db->tx(function () use ($id) {
            $u = $this->get($id) ?? throw new NotFound(t('Diesen Benutzer gibt es nicht.'));
            if ($u['role'] === 'admin' && $u['active']) {
                $this->keepOneAdmin($id);
            }
            $this->db->run('DELETE FROM users WHERE id = ?', [$id]);
        });
    }

    private function signOut(int $id): void
    {
        $this->db->run('DELETE FROM sessions WHERE user_id = ?', [$id]);
        $this->db->run('UPDATE oauth_grants SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL', [time(), $id]);
        $this->db->run('DELETE FROM oauth_codes WHERE user_id = ?', [$id]);
    }

    private function keepOneAdmin(int $without): void
    {
        if (!$this->db->val("SELECT 1 FROM users WHERE role = 'admin' AND active = 1 AND id <> ?", [$without])) {
            throw new InvalidInput(t('Es muss mindestens einen aktiven Administrator geben.'));
        }
    }

    private function check(?int $id, string $name, string $email, string $role): void
    {
        if (trim($name) === '' || mb_strlen($name) > 100) {
            throw new InvalidInput(t('Bitte einen Namen eingeben.'));
        }
        if (Util::email($email) === null) {
            throw new InvalidInput(t('Das ist keine gültige E-Mail-Adresse.'));
        }
        if (!in_array($role, self::ROLES, true)) {
            throw new InvalidInput(t('Unbekannte Rolle.'));
        }
        $other = $this->byEmail($email);
        if ($other && $other['id'] !== $id) {
            throw new InvalidInput(t('Diese E-Mail-Adresse wird schon verwendet.'));
        }
    }

    public static function checkPassword(string $password): void
    {
        if (mb_strlen($password) < 10) {
            throw new InvalidInput(t('Das Passwort braucht mindestens 10 Zeichen.'));
        }
        if (str_contains($password, "\0")) {
            throw new InvalidInput(t('Das Passwort enthält ein unzulässiges Zeichen.'));
        }
        if (strlen($password) > 72) {
            throw new InvalidInput(t('Das Passwort ist zu lang (höchstens 72 Zeichen).'));
        }
    }
}
