<?php
namespace EasyCms\Tests;

use PHPUnit\Framework\Attributes\DataProvider;

final class AdminTest extends CmsTestCase
{
    public function testLoginIsRequired(): void
    {
        foreach (['/admin', '/admin/pages', '/admin/settings', '/admin/messages', '/admin/claude', '/admin/edit?id=1&lang=de'] as $p) {
            $r = $this->req('GET', $p);
            self::assertSame(303, $r->status, $p);
            self::assertStringStartsWith('/admin/login', $r->headers['Location']);
        }
        self::assertSame(401, $this->req('POST', '/admin/api/save', [], ['accept' => 'application/json'], '{}')->status);
    }

    public function testLoginLogoutAndWrongPassword(): void
    {
        $r = $this->req('POST', '/admin/login', ['email' => 'ada@example.org', 'password' => 'falsch']);
        self::assertSame(422, $r->status);
        $unknown = $this->req('POST', '/admin/login', ['email' => 'niemand@example.org', 'password' => 'falsch']);
        self::assertSame(strip_tags(str_replace('ada@', 'x@', $r->body)), strip_tags(str_replace('niemand@', 'x@', $unknown->body)));
        $this->login();
        self::assertSame(200, $this->req('GET', '/admin')->status);
        $old = $this->cookies;
        self::assertSame(303, $this->req('POST', '/admin/logout', ['_csrf' => $this->csrf()])->status);
        $this->cookies = $old;
        self::assertSame(303, $this->req('GET', '/admin')->status, 'altes Cookie gilt nicht mehr');
    }

    public function testLoginIsThrottled(): void
    {
        for ($i = 0; $i < 8; $i++) {
            $this->req('POST', '/admin/login', ['email' => 'ada@example.org', 'password' => 'falsch']);
        }
        self::assertSame(422, $this->req('POST', '/admin/login', ['email' => 'ada@example.org', 'password' => 'korrekt-pferd-batterie'])->status);
        $this->ip = '198.51.100.9';
        $this->login();
    }

    public function testLoginRedirectsOnlyWithinAdmin(): void
    {
        foreach (['https://evil.example/', '//evil.example', '/\\evil.example', 'javascript:alert(1)', "/admin\r\nX: y"] as $next) {
            $r = $this->req('POST', '/admin/login', ['email' => 'ada@example.org', 'password' => 'korrekt-pferd-batterie', 'next' => $next]);
            self::assertSame('/admin', $r->headers['Location'], $next);
        }
        $r = $this->req('POST', '/admin/login', ['email' => 'ada@example.org', 'password' => 'korrekt-pferd-batterie', 'next' => '/oauth/authorize?client_id=x']);
        self::assertSame('/oauth/authorize?client_id=x', $r->headers['Location']);
    }

    public function testPostsNeedCsrfAndSameOrigin(): void
    {
        $this->login();
        self::assertSame(403, $this->req('POST', '/admin/pages/new', ['title' => 'X', 'type' => 'page', 'lang' => 'de'])->status);
        self::assertSame(403, $this->req('POST', '/admin/pages/new', ['title' => 'X', 'type' => 'page', 'lang' => 'de', '_csrf' => $this->csrf()], ['origin' => 'https://evil.example'])->status);
        self::assertSame(303, $this->req('POST', '/admin/pages/new', ['title' => 'X', 'type' => 'page', 'lang' => 'de', '_csrf' => $this->csrf()])->status);
    }

    public function testNewPageGoesWhereTheFormSays(): void
    {
        $this->login();
        foreach (['main', 'footer', 'none'] as $nav) {
            $r = $this->req('POST', '/admin/pages/new', ['title' => "Neu $nav", 'type' => 'page', 'nav' => $nav, '_csrf' => $this->csrf()]);
            preg_match('/id=(\d+)/', $r->headers['Location'], $m);
            self::assertSame($nav, $this->app->content()->entry((int) $m[1])['nav']);
        }
        self::assertSame(303, $this->req('POST', '/admin/pages/new', ['title' => 'Post', 'type' => 'post', '_csrf' => $this->csrf()])->status);
    }

    public static function adminOnly(): array
    {
        return [['/admin/users'], ['/admin/settings'], ['/admin/design'], ['/admin/users/save', 'POST'], ['/admin/settings', 'POST'], ['/admin/design', 'POST'], ['/admin/backup', 'POST'], ['/admin/users/delete', 'POST']];
    }

    #[DataProvider('adminOnly')]
    public function testEditorIsKeptOut(string $path, string $method = 'GET'): void
    {
        $this->addEditor();
        $this->login('edi@example.org', 'ein-gutes-passwort');
        $r = $this->req($method, $path, $method === 'POST' ? ['_csrf' => $this->csrf(), 'id' => 1] : []);
        self::assertSame(403, $r->status);
        self::assertNotNull($this->app->users()->get(1));
    }

    public function testEveryScreenOpensInBothLanguages(): void
    {
        $this->app->media()->add($this->png(), 'Bild.png', $this->admin);
        $this->app->content()->create('post', 'de', $this->doc('Beitrag'), $this->claude, [], true);
        $this->login();
        $home = $this->app->content()->home();
        foreach (['de', 'en'] as $locale) {
            $this->app->users()->setLocale(1, $locale);
            foreach (['', '/pages', '/posts', '/trash', '/media', '/messages', '/design', '/settings', '/users', '/users/edit', '/users/edit?id=1', '/profile', '/claude', "/edit?id=$home&lang=de", "/versions?id=$home&lang=de", "/preview?id=$home&lang=de"] as $p) {
                $r = $this->req('GET', "/admin$p");
                self::assertSame(200, $r->status, "$locale $p " . $r->body);
                if (!str_starts_with($p, '/preview')) {
                    self::assertStringContainsString("<html lang=\"$locale\"", $r->body, $p);
                    self::assertStringNotContainsString("'unsafe-inline'", $r->headers['Content-Security-Policy']);
                    self::assertDoesNotMatchRegularExpression('/ (style|on\w+)="/', $r->body, "$p enthält eingebettete Stile oder Skripte, die die Richtlinie blockiert");
                }
            }
        }
    }

    private function png(): string
    {
        $f = $this->dir . '/b.png';
        imagepng(imagecreatetruecolor(20, 20), $f);
        return $f;
    }

    /** @return array<string,mixed> */
    private function api(string $path, array $data, int $expect = 200): array
    {
        $r = $this->req('POST', "/admin/api/$path", [], ['x-csrf' => $this->csrf(), 'content-type' => 'application/json', 'accept' => 'application/json'], json_encode($data));
        self::assertSame($expect, $r->status, $r->body);
        return json_decode($r->body, true);
    }

    public function testEditorSavesPublishesAndReportsConflict(): void
    {
        $this->login();
        $id = $this->app->content()->create('page', 'de', $this->doc('Neu'), $this->admin)['id'];
        $r = $this->api('save', ['id' => $id, 'lang' => 'de', 'version' => 1, 'doc' => $this->doc('Neu', 'Zweiter Stand')]);
        self::assertSame(2, $r['version']);
        self::assertStringContainsString('Zweiter Stand', $r['html']);
        self::assertStringContainsString('data-block="', $r['html']);
        self::assertSame('changed' === $r['status'] || 'draft' === $r['status'], true);
        $this->api('save', ['id' => $id, 'lang' => 'de', 'version' => 1, 'doc' => $this->doc('Alt')], 409);
        $r = $this->api('publish', ['id' => $id, 'lang' => 'de', 'version' => 2]);
        self::assertSame('live', $r['status']);
        self::assertStringContainsString('Zweiter Stand', $this->req('GET', '/neu')->body);
    }

    public function testPublishRefusesStaleVersion(): void
    {
        $this->login();
        $id = $this->app->content()->create('page', 'de', $this->doc('Neu'), $this->admin)['id'];
        $this->app->content()->saveDraft($id, 'de', $this->doc('Fremd'), 1, $this->claude);
        $this->api('publish', ['id' => $id, 'lang' => 'de', 'version' => 1], 409);
    }

    public function testPasswordResetByMailUsesConfiguredHost(): void
    {
        $r = $this->app->handle(new \EasyCms\Request('POST', '/admin/forgot', [], ['email' => 'ada@example.org'], [], [], '', [], '203.0.113.5', 'https', 'evil.example', ''));
        self::assertSame(200, $r->status);
        $mail = file_get_contents($this->dir . '/data/mail.log');
        self::assertStringNotContainsString('evil.example', $mail);
        self::assertSame(1, preg_match('~https://example\.org(/admin/reset\?token=([\w-]+))~', $mail, $m));
        self::assertSame(200, $this->req('GET', $m[1])->status);
        self::assertSame(422, $this->req('POST', '/admin/reset', ['token' => $m[2], 'password' => 'kurz'])->status);
        self::assertSame(303, $this->req('POST', '/admin/reset', ['token' => $m[2], 'password' => 'ganz-neues-passwort'])->status);
        self::assertSame(422, $this->req('POST', '/admin/reset', ['token' => $m[2], 'password' => 'noch-ein-passwort'])->status, 'Link gilt nur einmal');
        $this->login('ada@example.org', 'ganz-neues-passwort');
    }

    public function testPasswordResetWithFile(): void
    {
        file_put_contents($this->dir . '/data/passwort-zuruecksetzen.txt', "ada@example.org\n");
        $r = $this->req('POST', '/admin/forgot', ['email' => 'ada@example.org']);
        self::assertSame(303, $r->status);
        self::assertStringStartsWith('/admin/reset?token=', $r->headers['Location']);
        self::assertFileDoesNotExist($this->dir . '/data/passwort-zuruecksetzen.txt');
    }

    public function testForgotDoesNotRevealAccounts(): void
    {
        $a = $this->req('POST', '/admin/forgot', ['email' => 'ada@example.org']);
        $b = $this->req('POST', '/admin/forgot', ['email' => 'wer@example.org']);
        self::assertSame($a->status, $b->status);
        self::assertSame(str_replace('ada@', '', $a->body), str_replace('wer@', '', $b->body));
    }

    public function testLastAdminStays(): void
    {
        $this->login();
        $csrf = $this->csrf();
        self::assertSame(422, $this->req('POST', '/admin/users/delete', ['id' => 1, '_csrf' => $csrf])->status);
        self::assertSame(422, $this->req('POST', '/admin/users/save', ['id' => 1, 'name' => 'Ada', 'email' => 'ada@example.org', 'role' => 'editor', 'active' => 1, '_csrf' => $csrf])->status);
        self::assertSame('admin', $this->app->users()->get(1)['role']);
    }

    public function testMovedSiteOffersNewAddress(): void
    {
        $this->app->settings()->update(['base_url' => 'https://test.example.org'], $this->admin);
        $this->login();
        self::assertStringContainsString('https://test.example.org', $this->req('GET', '/admin')->body);
        self::assertSame(303, $this->req('POST', '/admin/adopt-address', ['_csrf' => $this->csrf()])->status);
        self::assertSame('https://example.org', $this->app->settings()->baseUrl());
    }

    public function testBackupContainsEverything(): void
    {
        $this->login();
        $this->app->media()->add($this->png(), 'Bild.png', $this->admin);
        $r = $this->req('POST', '/admin/backup', ['_csrf' => $this->csrf()]);
        self::assertSame(200, $r->status);
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($r->file));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) { $names[] = $zip->getNameIndex($i); }
        self::assertContains('data/config.php', $names);
        self::assertNotEmpty(preg_grep('~^data/cms-\w+\.sqlite$~', $names));
        self::assertNotEmpty(preg_grep('~^uploads/\d+/bild-~', $names));
        unlink($r->file);
    }

    public function testMessagesAreEscapedAndCanBeDeleted(): void
    {
        $this->app->db()->insert('messages', ['name' => '<script>x</script>', 'email' => 'a@example.net', 'message' => '<img onerror=x>', 'page' => '/', 'created_at' => time()]);
        $this->login();
        $html = $this->req('GET', '/admin/messages')->body;
        self::assertStringNotContainsString('<script>x', $html);
        self::assertStringNotContainsString('<img onerror', $html);
        self::assertSame(303, $this->req('POST', '/admin/messages/delete', ['id' => 1, '_csrf' => $this->csrf()])->status);
        self::assertSame(0, (int) $this->app->db()->val('SELECT COUNT(*) FROM messages'));
    }

    public function testUndoClaudeChangeFromAdmin(): void
    {
        $r = $this->app->content()->create('page', 'de', $this->doc('Von Claude'), $this->claude, [], true);
        $this->login();
        self::assertStringContainsString('Von Claude', $this->req('GET', '/admin/claude')->body);
        self::assertSame(303, $this->req('POST', '/admin/undo', ['id' => $r['change_id'], '_csrf' => $this->csrf()])->status);
        self::assertSame(404, $this->req('GET', '/von-claude')->status);
    }
}
