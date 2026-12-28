<?php
namespace EasyCms\Tests;

use EasyCms\Response;

final class OAuthTest extends CmsTestCase
{
    private const CB = 'https://claude.ai/api/mcp/auth_callback';
    private string $verifier = 'abcdefghijklmnopqrstuvwxyz0123456789ABCDEFGHIJKLMNO';

    private function json(Response $r): array
    {
        return json_decode($r->body, true, 512, JSON_THROW_ON_ERROR);
    }

    private function register(array $uris = [self::CB], int $expect = 201): array
    {
        $r = $this->req('POST', '/oauth/register', [], ['content-type' => 'application/json', 'origin' => ''], json_encode(['client_name' => 'Claude', 'redirect_uris' => $uris, 'token_endpoint_auth_method' => 'none']));
        self::assertSame($expect, $r->status, $r->body);
        return $this->json($r);
    }

    private function query(string $client, array $more = []): string
    {
        return http_build_query($more + ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => self::CB, 'state' => 'zu&stand', 'code_challenge_method' => 'S256',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $this->verifier, true)), '+/', '-_'), '='), 'resource' => 'https://example.org/mcp']);
    }

    private function approve(string $client, array $more = []): string
    {
        $q = $this->query($client, $more);
        $page = $this->req('GET', "/oauth/authorize?$q");
        self::assertSame(200, $page->status, $page->body);
        parse_str($q, $fields);
        $r = $this->req('POST', '/oauth/authorize', $fields + ['_csrf' => $this->csrf(), 'decision' => 'allow']);
        self::assertSame(303, $r->status, $r->body);
        parse_str(parse_url($r->headers['Location'], PHP_URL_QUERY), $back);
        self::assertSame('zu&stand', $back['state']);
        self::assertSame('https://example.org', $back['iss']);
        return $back['code'];
    }

    private function token(array $fields): Response
    {
        return $this->req('POST', '/oauth/token', $fields, ['origin' => '', 'content-type' => 'application/x-www-form-urlencoded']);
    }

    private function exchange(string $client, string $code, array $more = []): Response
    {
        return $this->token($more + ['grant_type' => 'authorization_code', 'client_id' => $client, 'code' => $code, 'redirect_uri' => self::CB, 'code_verifier' => $this->verifier]);
    }

    /** @return array{0:string,1:array} */
    private function connect(): array
    {
        $client = $this->register()['client_id'];
        return [$client, $this->json($this->exchange($client, $this->approve($client)))];
    }

    private function mcpStatus(string $token): int
    {
        return $this->req('POST', '/mcp', [], ['authorization' => "Bearer $token", 'origin' => '', 'content-type' => 'application/json'], '{"jsonrpc":"2.0","id":1,"method":"ping"}')->status;
    }

    public function testDiscovery(): void
    {
        $r = $this->req('POST', '/mcp', [], ['origin' => ''], '{}');
        self::assertSame(401, $r->status);
        self::assertSame('Bearer resource_metadata="https://example.org/.well-known/oauth-protected-resource/mcp"', $r->headers['WWW-Authenticate']);
        foreach (['/.well-known/oauth-protected-resource', '/.well-known/oauth-protected-resource/mcp'] as $p) {
            $m = $this->json($this->req('GET', $p));
            self::assertSame('https://example.org/mcp', $m['resource']);
            self::assertSame(['https://example.org'], $m['authorization_servers']);
        }
        foreach (['/.well-known/oauth-authorization-server', '/.well-known/openid-configuration'] as $p) {
            $m = $this->json($this->req('GET', $p));
            self::assertSame('https://example.org', $m['issuer']);
            self::assertSame(['S256'], $m['code_challenge_methods_supported']);
            self::assertSame('https://example.org/oauth/register', $m['registration_endpoint']);
        }
    }

    public function testFullFlow(): void
    {
        $this->login();
        [$client, $t] = $this->connect();
        self::assertSame('Bearer', $t['token_type']);
        self::assertSame(200, $this->mcpStatus($t['access_token']));
        self::assertSame(401, $this->mcpStatus($t['refresh_token']), 'Erneuerungs-Token ist kein Zugriffs-Token');
        self::assertSame(401, $this->mcpStatus('erfunden'));
        $db = file_get_contents(glob($this->dir . '/data/*.sqlite')[0]);
        self::assertStringNotContainsString($t['access_token'], $db);
        self::assertStringContainsString('claude.ai', $this->req('GET', '/oauth/authorize?' . $this->query($client))->body);
    }

    public function testLoginComesBackToConsent(): void
    {
        $client = $this->register()['client_id'];
        $r = $this->req('GET', '/oauth/authorize?' . $this->query($client));
        self::assertSame(303, $r->status);
        parse_str(parse_url($r->headers['Location'], PHP_URL_QUERY), $q);
        self::assertStringStartsWith('/oauth/authorize?', $q['next']);
        $r = $this->req('POST', '/admin/login', ['email' => 'ada@example.org', 'password' => 'korrekt-pferd-batterie', 'next' => $q['next']]);
        self::assertSame($q['next'], $r->headers['Location']);
        self::assertSame(200, $this->req('GET', $r->headers['Location'])->status);
    }

    public function testOnlyClaudeAndLoopbackMayRegister(): void
    {
        foreach (['https://evil.example/cb', 'http://claude.ai/api/mcp/auth_callback', 'https://claude.ai.evil.example/api/mcp/auth_callback', 'https://claude.ai@evil.example/', 'javascript:alert(1)', 'http://localhost.evil.example/callback', 'https://claude.ai/andere'] as $bad) {
            self::assertSame('invalid_redirect_uri', $this->register([$bad], 400)['error'], $bad);
        }
        $this->register(['http://localhost:3118/callback', 'http://127.0.0.1/callback']);
        $this->register([], 400);
    }

    public function testLoopbackPortMayDiffer(): void
    {
        $this->login();
        $client = $this->register(['http://localhost/callback'])['client_id'];
        self::assertSame(200, $this->req('GET', '/oauth/authorize?' . $this->query($client, ['redirect_uri' => 'http://localhost:51234/callback']))->status);
        self::assertSame(400, $this->req('GET', '/oauth/authorize?' . $this->query($client, ['redirect_uri' => 'http://localhost:51234/anders']))->status);
        self::assertSame(400, $this->req('GET', '/oauth/authorize?' . $this->query($client, ['redirect_uri' => self::CB]))->status, 'nicht registriert');
    }

    public function testBadAuthorizeRequests(): void
    {
        $this->login();
        $client = $this->register()['client_id'];
        self::assertSame(400, $this->req('GET', '/oauth/authorize?' . $this->query('gibtsnicht'))->status);
        foreach ([['code_challenge' => ''], ['code_challenge_method' => 'plain'], ['response_type' => 'token'], ['resource' => 'https://andere.example/mcp']] as $bad) {
            $r = $this->req('GET', '/oauth/authorize?' . $this->query($client, $bad));
            self::assertSame(303, $r->status);
            self::assertStringStartsWith(self::CB . '?error=', $r->headers['Location']);
        }
    }

    public function testDenialAndMissingCsrf(): void
    {
        $this->login();
        $client = $this->register()['client_id'];
        parse_str($this->query($client), $f);
        self::assertSame(403, $this->req('POST', '/oauth/authorize', $f + ['decision' => 'allow'])->status);
        $r = $this->req('POST', '/oauth/authorize', $f + ['decision' => 'deny', '_csrf' => $this->csrf()]);
        self::assertStringContainsString('error=access_denied', $r->headers['Location']);
        self::assertSame(0, (int) $this->app->db()->val('SELECT COUNT(*) FROM oauth_codes'));
    }

    public function testCodeNeedsVerifierAndWorksOnce(): void
    {
        $this->login();
        $client = $this->register()['client_id'];
        $code = $this->approve($client);
        self::assertSame('invalid_grant', $this->json($this->exchange($client, $code, ['code_verifier' => str_repeat('x', 50)]))['error']);
        self::assertSame('invalid_grant', $this->json($this->exchange($client, $code, ['redirect_uri' => 'http://localhost/callback']))['error']);
        self::assertSame('invalid_grant', $this->json($this->exchange($this->register()['client_id'], $code))['error']);
        $t = $this->json($this->exchange($client, $code));
        self::assertSame(200, $this->mcpStatus($t['access_token']));
        self::assertSame('invalid_grant', $this->json($this->exchange($client, $code))['error']);
        self::assertSame(401, $this->mcpStatus($t['access_token']), 'zweite Verwendung des Codes beendet die Verbindung');
    }

    public function testRefreshRotates(): void
    {
        $this->login();
        [$client, $t] = $this->connect();
        $refresh = fn(string $r) => $this->token(['grant_type' => 'refresh_token', 'client_id' => $client, 'refresh_token' => $r]);
        $t2 = $this->json($refresh($t['refresh_token']));
        self::assertSame(200, $this->mcpStatus($t2['access_token']));
        // Ging die Antwort verloren, darf Claude es gleich noch einmal versuchen.
        self::assertSame(200, $refresh($t['refresh_token'])->status);
        // Taucht ein altes Token später wieder auf, wurde es gestohlen: alles beenden.
        $this->app->db()->run('UPDATE oauth_tokens SET used_at = used_at - 600 WHERE used_at IS NOT NULL');
        self::assertSame('invalid_grant', $this->json($refresh($t['refresh_token']))['error']);
        self::assertSame(401, $this->mcpStatus($t2['access_token']));
        self::assertSame('invalid_grant', $this->json($refresh($t2['refresh_token']))['error']);
    }

    public function testExpiredTokenIsRefused(): void
    {
        $this->login();
        [, $t] = $this->connect();
        $this->app->db()->run('UPDATE oauth_tokens SET expires_at = ?', [time() - 1]);
        self::assertSame(401, $this->mcpStatus($t['access_token']));
    }

    public function testRevokeAndInactiveUser(): void
    {
        $this->addEditor();
        $this->login('edi@example.org', 'ein-gutes-passwort');
        [, $t] = $this->connect();
        [, $t2] = $this->connect();
        $grant = (int) $this->app->db()->val('SELECT MIN(id) FROM oauth_grants');
        self::assertSame(303, $this->req('POST', '/admin/claude/revoke', ['id' => $grant, '_csrf' => $this->csrf()])->status);
        self::assertSame(401, $this->mcpStatus($t['access_token']));
        self::assertSame(200, $this->mcpStatus($t2['access_token']));
        $this->app->db()->run('UPDATE users SET active = 0 WHERE email = ?', ['edi@example.org']);
        self::assertSame(401, $this->mcpStatus($t2['access_token']));
    }

    public function testEditorCannotRevokeOthers(): void
    {
        $this->login();
        [, $t] = $this->connect();
        $this->addEditor();
        $this->cookies = [];
        $this->login('edi@example.org', 'ein-gutes-passwort');
        self::assertSame(404, $this->req('POST', '/admin/claude/revoke', ['id' => 1, '_csrf' => $this->csrf()])->status);
        self::assertSame(200, $this->mcpStatus($t['access_token']));
    }
}
