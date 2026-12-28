<?php
declare(strict_types=1);

namespace EasyCms;

/**
 * Anmeldung für Claude nach OAuth 2.1: Claude registriert sich, ein Benutzer stimmt im Browser zu,
 * danach arbeitet Claude mit kurzlebigen Tokens und den Rechten dieses Benutzers.
 */
final class OAuth
{
    private const CLAUDE = ['https://claude.ai/api/mcp/auth_callback', 'https://claude.com/api/mcp/auth_callback'];
    /** Claude Code nimmt die Antwort auf dem eigenen Rechner entgegen, mit wechselndem Port. */
    private const LOOPBACK = '~^http://(localhost|127\.0\.0\.1)(?::\d{1,5})?/callback$~D';
    public const FORM_ACTION = "'self' https://claude.ai https://claude.com http://localhost:* http://127.0.0.1:*";
    private const ACCESS = 3600;
    private const REFRESH = 90 * 86400;
    private const GRACE = 60;
    private const MAX_CLIENTS = 500;

    public function __construct(private App $app)
    {
    }

    /** Endpunkte für Programme, ohne Cookies. */
    public function handle(Request $req): Response
    {
        $res = match (true) {
            $req->method === 'OPTIONS' => new Response('', 204),
            in_array($req->path, ['/.well-known/oauth-protected-resource', '/.well-known/oauth-protected-resource/mcp'], true) => Response::json([
                'resource' => $this->app->absolute('/mcp'), 'authorization_servers' => [$this->issuer()], 'bearer_methods_supported' => ['header'],
                'scopes_supported' => ['site'], 'resource_name' => $this->app->settings()->text('site_name', $this->app->settings()->defaultLang()),
            ]),
            in_array($req->path, ['/.well-known/oauth-authorization-server', '/.well-known/openid-configuration'], true) => Response::json([
                'issuer' => $this->issuer(), 'authorization_endpoint' => $this->app->absolute('/oauth/authorize'),
                'token_endpoint' => $this->app->absolute('/oauth/token'), 'registration_endpoint' => $this->app->absolute('/oauth/register'),
                'response_types_supported' => ['code'], 'response_modes_supported' => ['query'], 'grant_types_supported' => ['authorization_code', 'refresh_token'],
                'token_endpoint_auth_methods_supported' => ['none'], 'code_challenge_methods_supported' => ['S256'], 'scopes_supported' => ['site'],
                'authorization_response_iss_parameter_supported' => true,
            ]),
            $req->path === '/oauth/register' && $req->method === 'POST' => $this->register($req),
            $req->path === '/oauth/token' && $req->method === 'POST' => $this->token($req),
            default => Response::json(['error' => 'not_found'], str_starts_with($req->path, '/oauth/') ? 405 : 404),
        };
        return $res->with('Cache-Control', 'no-store')->with('Access-Control-Allow-Origin', '*')
            ->with('Access-Control-Allow-Headers', 'Content-Type, MCP-Protocol-Version')->with('Access-Control-Allow-Methods', 'GET, POST');
    }

    private function issuer(): string
    {
        return $this->app->absolute('');
    }

    private static function fail(string $code, string $text, int $status = 400): Response
    {
        return Response::json(['error' => $code, 'error_description' => $text], $status);
    }

    // ---- Registrierung ----------------------------------------------------------------------

    private function register(Request $req): Response
    {
        $in = $req->json() ?? [];
        $uris = $in['redirect_uris'] ?? null;
        if (!is_array($uris) || $uris === [] || count($uris) > 10) {
            return self::fail('invalid_redirect_uri', 'redirect_uris is required.');
        }
        foreach ($uris as $u) {
            if (!is_string($u) || (!in_array($u, self::CLAUDE, true) && !preg_match(self::LOOPBACK, $u))) {
                return self::fail('invalid_redirect_uri', 'This site only connects to Claude (claude.ai, claude.com) and Claude Code (localhost).');
            }
        }
        if (!$this->app->throttle()->allow("register:{$req->ip}", 30, 3600)) {
            return self::fail('temporarily_unavailable', 'Too many registrations. Try again in an hour.', 429);
        }
        $db = $this->app->db();
        $this->tidy();
        if ($db->val('SELECT COUNT(*) FROM oauth_clients') >= self::MAX_CLIENTS) {
            return self::fail('temporarily_unavailable', 'Too many registered clients. Try again tomorrow.', 429);
        }
        $name = is_string($in['client_name'] ?? null) ? mb_substr(trim((string) preg_replace('/[\x00-\x1f\x7f]+/u', ' ', mb_scrub($in['client_name']))), 0, 80) : '';
        $id = Util::token(18);
        $db->insert('oauth_clients', ['id' => $id, 'name' => $name ?: 'Claude', 'redirect_uris' => Util::json(array_values($uris)), 'created_at' => time()]);
        return Response::json([
            'client_id' => $id, 'client_id_issued_at' => time(), 'client_name' => $name ?: 'Claude', 'redirect_uris' => array_values($uris),
            'token_endpoint_auth_method' => 'none', 'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code'],
        ], 201);
    }

    /** Räumt Abgelaufenes weg. Unbenutzte Registrierungen verschwinden nach 90 Tagen, bei Andrang nach einem. */
    private function tidy(): void
    {
        $db = $this->app->db();
        $db->run('DELETE FROM oauth_codes WHERE expires_at < ?', [time() - 86400]);
        $db->run('DELETE FROM oauth_tokens WHERE expires_at < ?', [time()]);
        $db->run('DELETE FROM oauth_grants WHERE created_at < ? AND id NOT IN (SELECT grant_id FROM oauth_tokens)', [time() - 86400]);
        $crowded = $db->val('SELECT COUNT(*) FROM oauth_clients') >= self::MAX_CLIENTS;
        $db->run('DELETE FROM oauth_clients WHERE created_at < ? AND id NOT IN (SELECT client_id FROM oauth_grants)', [time() - ($crowded ? 86400 : self::REFRESH)]);
    }

    // ---- Zustimmung im Browser --------------------------------------------------------------

    public function authorize(Request $req): Response
    {
        $in = [];
        foreach (['response_type', 'client_id', 'redirect_uri', 'state', 'code_challenge', 'code_challenge_method', 'resource', 'scope'] as $k) {
            $in[$k] = $req->method === 'POST' ? $req->str($k) : $req->q($k);
        }
        $user = $this->app->auth()->user($req);
        I18n::setLocale($user['locale'] ?? I18n::fromBrowser($req->header('accept-language')));
        $client = $this->app->db()->one('SELECT * FROM oauth_clients WHERE id = ?', [$in['client_id']]);
        // Ohne bekanntes Rücksprungziel darf nichts dorthin geschickt werden.
        if (!$client || !self::matches($in['redirect_uri'], json_decode($client['redirect_uris'], true))) {
            return View::response('message', ['app' => $this->app, 'title' => t('Verbindung nicht möglich'),
                'text' => t('Diese Verbindungsanfrage ist ungültig oder abgelaufen. Entferne die Website in Claude und füge sie noch einmal hinzu.')], 400);
        }
        $back = fn(array $p) => Response::redirect($in['redirect_uri'] . '?' . http_build_query($p + ['state' => $in['state'], 'iss' => $this->issuer()]))->with('Cache-Control', 'no-store');
        $error = match (true) {
            $in['response_type'] !== 'code' => 'unsupported_response_type',
            $in['code_challenge_method'] !== 'S256' || !preg_match('/^[\w-]{43}$/D', $in['code_challenge']) => 'invalid_request',
            $in['resource'] !== '' && rtrim($in['resource'], '/') !== $this->app->absolute('/mcp') => 'invalid_target',
            default => null,
        };
        if ($error !== null) {
            return $back(['error' => $error]);
        }
        if ($req->method === 'POST') {
            $this->app->auth()->checkCsrf($req);
            if ($req->str('decision') !== 'allow') {
                return $back(['error' => 'access_denied']);
            }
            $code = Util::token();
            $this->app->db()->insert('oauth_codes', ['hash' => Util::hash($code), 'client_id' => $client['id'], 'user_id' => $user['id'],
                'redirect_uri' => $in['redirect_uri'], 'challenge' => $in['code_challenge'], 'expires_at' => time() + 300]);
            return $back(['code' => $code]);
        }
        if (!$user) {
            return Response::redirect($this->app->url('/admin/login?next=' . rawurlencode('/oauth/authorize?' . http_build_query(array_filter($in, static fn($v) => $v !== '')))));
        }
        return View::response('consent', ['app' => $this->app, 'user' => $user, 'fields' => $in, 'csrf' => $this->app->auth()->csrf(),
            'host' => (string) parse_url($in['redirect_uri'], PHP_URL_HOST), 'client' => $client['name']], 200, self::FORM_ACTION);
    }

    /** @param list<string> $registered */
    private static function matches(string $uri, array $registered): bool
    {
        if (in_array($uri, $registered, true)) {
            return true;
        }
        $noPort = static fn(string $u) => preg_match(self::LOOPBACK, $u, $m) ? $m[1] : null;
        return $noPort($uri) !== null && in_array($noPort($uri), array_map($noPort, $registered), true);
    }

    // ---- Tokens -----------------------------------------------------------------------------

    private function token(Request $req): Response
    {
        return $this->app->db()->tx(fn() => match ($req->str('grant_type')) {
            'authorization_code' => $this->fromCode($req),
            'refresh_token' => $this->fromRefresh($req),
            default => self::fail('unsupported_grant_type', 'Use authorization_code or refresh_token.'),
        });
    }

    private function fromCode(Request $req): Response
    {
        $db = $this->app->db();
        $c = $db->one('SELECT * FROM oauth_codes WHERE hash = ?', [Util::hash($req->str('code'))]);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $req->str('code_verifier'), true)), '+/', '-_'), '=');
        if (!$c || $c['expires_at'] < time() || $c['client_id'] !== $req->str('client_id') || $c['redirect_uri'] !== $req->str('redirect_uri') || !hash_equals($c['challenge'], $challenge)) {
            return self::fail('invalid_grant', 'The code is invalid or has expired.');
        }
        if ($c['grant_id'] !== null) {
            // Zweimal eingelöst: Der Code ist in falsche Hände geraten.
            $this->end($c['grant_id']);
            return self::fail('invalid_grant', 'The code has already been used.');
        }
        $grant = $db->insert('oauth_grants', ['client_id' => $c['client_id'], 'user_id' => $c['user_id'], 'created_at' => time()]);
        $db->run('UPDATE oauth_codes SET grant_id = ? WHERE hash = ?', [$grant, $c['hash']]);
        return Response::json($this->issue($grant));
    }

    private function fromRefresh(Request $req): Response
    {
        $db = $this->app->db();
        $t = $this->find($req->str('refresh_token'), 'refresh');
        if (!$t || $t['client_id'] !== $req->str('client_id')) {
            return self::fail('invalid_grant', 'The refresh token is invalid or has expired. Connect again.');
        }
        if ($t['used_at'] !== null && $t['used_at'] < time() - self::GRACE) {
            $this->end($t['grant_id']);
            return self::fail('invalid_grant', 'The refresh token has already been used. Connect again.');
        }
        if ($t['used_at'] === null) {
            $db->run('UPDATE oauth_tokens SET used_at = ? WHERE hash = ?', [time(), $t['hash']]);
        }
        return Response::json($this->issue($t['grant_id']));
    }

    /** Neues Token-Paar für eine Verbindung. @return array<string,mixed> */
    public function issue(int $grant): array
    {
        $db = $this->app->db();
        [$access, $refresh] = [Util::token(), Util::token()];
        $db->run('DELETE FROM oauth_tokens WHERE grant_id = ? AND expires_at < ?', [$grant, time()]);
        $db->insert('oauth_tokens', ['hash' => Util::hash($access), 'grant_id' => $grant, 'kind' => 'access', 'expires_at' => time() + self::ACCESS]);
        $db->insert('oauth_tokens', ['hash' => Util::hash($refresh), 'grant_id' => $grant, 'kind' => 'refresh', 'expires_at' => time() + self::REFRESH]);
        return ['access_token' => $access, 'token_type' => 'Bearer', 'expires_in' => self::ACCESS, 'refresh_token' => $refresh, 'scope' => 'site'];
    }

    /** Gültiges Token einer bestehenden Verbindung eines aktiven Benutzers. @return array<string,mixed>|null */
    private function find(string $token, string $kind): ?array
    {
        return $this->app->db()->one('SELECT t.*, g.client_id, g.user_id, g.used_at AS grant_used_at, u.role FROM oauth_tokens t
            JOIN oauth_grants g ON g.id = t.grant_id JOIN users u ON u.id = g.user_id
            WHERE t.hash = ? AND t.kind = ? AND t.expires_at >= ? AND g.revoked_at IS NULL AND u.active = 1', [Util::hash($token), $kind, time()]);
    }

    public function actor(Request $req): ?Actor
    {
        $t = preg_match('/^Bearer +([\w-]+)$/iD', $req->header('authorization'), $m) ? $this->find($m[1], 'access') : null;
        if (!$t) {
            return null;
        }
        if (($t['grant_used_at'] ?? 0) < time() - 60) {
            $this->app->db()->run('UPDATE oauth_grants SET used_at = ? WHERE id = ?', [time(), $t['grant_id']]);
        }
        return new Actor($t['user_id'], $t['role'], 'claude');
    }

    // ---- Verbindungen verwalten -------------------------------------------------------------

    /** @return list<array<string,mixed>> Administratoren sehen alle, andere nur ihre eigenen */
    public function connections(Actor $by): array
    {
        return $this->app->db()->all("SELECT g.id, g.created_at, g.used_at, g.user_id, c.name, c.redirect_uris, u.name AS user_name FROM oauth_grants g
            JOIN oauth_clients c ON c.id = g.client_id JOIN users u ON u.id = g.user_id
            WHERE g.revoked_at IS NULL AND (? OR g.user_id = ?) AND EXISTS (SELECT 1 FROM oauth_tokens t WHERE t.grant_id = g.id AND t.kind = 'refresh' AND t.used_at IS NULL AND t.expires_at > ?)
            ORDER BY g.id DESC", [(int) $by->isAdmin(), $by->userId, time()]);
    }

    public function revoke(int $grant, Actor $by): void
    {
        if (!$this->app->db()->val('SELECT 1 FROM oauth_grants WHERE id = ? AND (? OR user_id = ?)', [$grant, (int) $by->isAdmin(), $by->userId])) {
            throw new NotFound(t('Diese Verbindung gibt es nicht mehr.'));
        }
        $this->app->db()->tx(fn() => $this->end($grant));
    }

    private function end(int $grant): void
    {
        $this->app->db()->run('UPDATE oauth_grants SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL', [time(), $grant]);
        $this->app->db()->run('DELETE FROM oauth_tokens WHERE grant_id = ?', [$grant]);
    }
}
