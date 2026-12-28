<?php
namespace EasyCms\Tests;

use EasyCms\Conflict;
use EasyCms\Forbidden;
use EasyCms\InvalidInput;
use EasyCms\Request;
use EasyCms\Util;

/** Stellt die Befunde der Sicherheitsprüfung nach. */
final class ReviewTest extends CmsTestCase
{
    // ---- Passwort über FTP ------------------------------------------------------------------

    private function resetCode(): string
    {
        self::assertSame(1, preg_match('~<code>([a-z0-9-]{12,})</code>~', $this->req('GET', '/admin/forgot')->body, $m));
        return $m[1];
    }

    public function testFtpFileOnlyWorksInTheBrowserThatShowsItsCode(): void
    {
        $code = $this->resetCode();
        self::assertSame($code, $this->resetCode(), 'Der Code bleibt beim Neuladen gleich');
        $file = $this->dir . '/data/passwort-zuruecksetzen.txt';
        file_put_contents($file, "$code\n");
        $mine = $this->cookies;
        $this->cookies = [];
        self::assertSame(200, $this->req('POST', '/admin/forgot', ['email' => 'ada@example.org'])->status);
        self::assertFileExists($file);
        $this->cookies = $mine;
        $r = $this->req('POST', '/admin/forgot', ['email' => 'ada@example.org']);
        self::assertSame(303, $r->status);
        self::assertStringStartsWith('/admin/reset?token=', $r->headers['Location']);
        self::assertFileDoesNotExist($file);
    }

    public function testAddressAloneInFtpFileIsWorthless(): void
    {
        file_put_contents($this->dir . '/data/passwort-zuruecksetzen.txt', 'ada@example.org');
        self::assertSame(200, $this->req('POST', '/admin/forgot', ['email' => 'ada@example.org'])->status);
    }

    public function testEmailChangeEndsResetLinks(): void
    {
        $this->app->db()->insert('password_resets', ['hash' => Util::hash('tok'), 'user_id' => 1, 'expires_at' => time() + 3600]);
        $this->app->users()->update(1, 'Ada L.', 'ada@example.org', 'admin', true);
        self::assertSame(1, $this->app->auth()->resetUser('tok'));
        $this->app->users()->update(1, 'Ada L.', 'ada2@example.org', 'admin', true);
        self::assertNull($this->app->auth()->resetUser('tok'));
    }

    public function testResetPageKeepsItsAddressToItself(): void
    {
        $this->app->db()->insert('password_resets', ['hash' => Util::hash('tok'), 'user_id' => 1, 'expires_at' => time() + 3600]);
        // Nicht „no-referrer“: Damit schickt der Browser „Origin: null“, und das Formular käme nicht durch.
        self::assertSame('same-origin', $this->req('GET', '/admin/reset?token=tok')->headers['Referrer-Policy']);
    }

    // ---- Anmeldung --------------------------------------------------------------------------

    public function testKnownBrowserIsNotLockedOutByOthers(): void
    {
        $this->login();
        unset($this->cookies['easycms']);
        $mine = $this->cookies;
        $this->cookies = [];
        for ($i = 0; $i < 9; $i++) {
            $this->req('POST', '/admin/login', ['email' => 'ada@example.org', 'password' => 'falsch']);
        }
        self::assertSame(422, $this->req('POST', '/admin/login', ['email' => 'ada@example.org', 'password' => 'korrekt-pferd-batterie'])->status);
        $this->cookies = $mine;
        $this->login();
    }

    public function testKnownBrowserHasItsOwnLimitAndCannotBeForged(): void
    {
        $this->login();
        unset($this->cookies['easycms']);
        for ($i = 0; $i < 8; $i++) {
            $this->req('POST', '/admin/login', ['email' => 'ada@example.org', 'password' => 'falsch']);
        }
        self::assertSame(422, $this->req('POST', '/admin/login', ['email' => 'ada@example.org', 'password' => 'korrekt-pferd-batterie'])->status);
        $this->cookies = ['easycms_device' => 'abc.' . str_repeat('0', 64)];
        for ($i = 0; $i < 8; $i++) {
            $this->req('POST', '/admin/login', ['email' => 'edi@example.org', 'password' => 'falsch']);
        }
        self::assertStringContainsString('Zu viele Versuche', $this->req('POST', '/admin/login', ['email' => 'edi@example.org', 'password' => 'falsch'])->body);
    }

    public function testNulByteInPasswordLooksLikeAnyWrongPassword(): void
    {
        foreach (['ada@example.org', 'niemand@example.org'] as $mail) {
            for ($i = 0; $i < 8; $i++) {
                self::assertStringContainsString('stimmt nicht', $this->req('POST', '/admin/login', ['email' => $mail, 'password' => "a\0b"])->body);
            }
            self::assertStringContainsString('Zu viele Versuche', $this->req('POST', '/admin/login', ['email' => $mail, 'password' => "a\0b"])->body);
        }
        $this->expectException(InvalidInput::class);
        $this->app->users()->setPassword(1, "lang-genug\0-passwort");
    }

    public function testVisitorAddressBehindProxyAndIpv6(): void
    {
        self::assertSame('2001:db8:1:2::/64', Util::client('2001:db8:1:2:3:4:5:6', '', []));
        self::assertSame('203.0.113.9', Util::client('203.0.113.9', '198.51.100.1', []), 'Kopfzeile zählt nicht ohne Einstellung');
        self::assertSame('198.51.100.1', Util::client('10.0.0.1', '6.6.6.6, 198.51.100.1', ['10.0.0.1']), 'nur der letzte Eintrag stammt vom Proxy');
        self::assertSame('10.0.0.1', Util::client('10.0.0.1', 'quatsch', ['10.0.0.1']));
        self::assertSame('203.0.113.9', Util::client('::ffff:203.0.113.9', '', []));
    }

    // ---- Eingaben ---------------------------------------------------------------------------

    public function testLanguagePrefixDoesNotRedirectToOtherSites(): void
    {
        foreach (['/de//evil.example', '/de/%2Fevil.example', '/de/%2F%2Fevil.example'] as $path) {
            $r = $this->app->handle(new Request('GET', $path, host: 'example.org'));
            self::assertDoesNotMatchRegularExpression('~^//|^/\\\\~', $r->headers['Location'] ?? '', $path);
        }
        self::assertSame('/kontakt', $this->req('GET', '/de/kontakt')->headers['Location']);
    }

    public function testEmailWithControlCharactersIsInvalid(): void
    {
        self::assertNull(Util::email("\"\\\nBcc:v@x.org\\\n\"@example.com"));
        self::assertSame('a@example.org', Util::email(" a@example.org\n"));
    }

    // ---- Claude: Grenzen und Rücknahme -------------------------------------------------------

    public function testClaudeCannotUndoProtectedSettings(): void
    {
        $s = $this->app->settings();
        $id = $s->update(['contact_email' => 'neu@example.org', 'tagline' => ['de' => 'Hallo']], $this->admin);
        try {
            $this->app->content()->undo($id, $this->claude);
            self::fail('Claude darf die Empfängeradresse nicht ändern');
        } catch (Forbidden) {
        }
        self::assertSame('neu@example.org', $s->get('contact_email'));
        $this->app->content()->undo($id, $this->admin);
        self::assertNotSame('neu@example.org', $s->get('contact_email'));
    }

    public function testOnlyRealChangesOfSettingsAreLogged(): void
    {
        $s = $this->app->settings();
        $id = $s->update(['contact_email' => $s->get('contact_email'), 'tagline' => ['de' => 'Hallo']], $this->admin);
        self::assertSame(['tagline'], array_keys($this->app->changes()->get($id)['after']));
        $this->app->content()->undo($id, $this->claude);
        self::assertSame('', $s->text('tagline', 'de'));
    }

    public function testHumanDraftSurvivesAnyNumberOfClaudeDrafts(): void
    {
        $c = $this->app->content();
        $p = $c->create('page', 'de', $this->doc('Öffentlich'), $this->admin, [], true);
        $v = $c->saveDraft($p['id'], 'de', $this->doc('Stunden von Handarbeit'), $p['version'], $this->admin);
        for ($i = 0; $i < 55; $i++) {
            $v = $c->edit($p['id'], 'de', $this->doc("Claude $i"), $v, $this->claude, false)['version'];
        }
        $saved = array_values(array_filter($c->versions($p['id'], 'de'), fn($x) => $x['doc']['title'] === 'Stunden von Handarbeit'));
        self::assertCount(1, $saved);
        self::assertTrue($saved[0]['draft']);
        $c->restore($p['id'], 'de', $saved[0]['id'], $this->admin);
        $t = $c->text($p['id'], 'de');
        self::assertSame('Stunden von Handarbeit', $t['draft']['title']);
        self::assertSame('Öffentlich', $t['published']['title'], 'Ein Entwurf geht beim Zurückholen nicht online');
        // Die Sicherung ist keine Änderung: weder in der Liste noch zurücknehmbar.
        self::assertNotContains($saved[0]['id'], array_column($this->app->changes()->all(null, 500), 'id'));
        $this->expectException(\EasyCms\NotFound::class);
        $c->undo($saved[0]['id'], $this->admin);
    }

    public function testDraftKeptWhenClaudeRestoresOrUnpublishes(): void
    {
        $c = $this->app->content();
        foreach (['restore', 'unpublish'] as $how) {
            $p = $c->create('page', 'de', $this->doc("Seite $how"), $this->admin, [], true);
            $c->saveDraft($p['id'], 'de', $this->doc('Von Hand'), $p['version'], $this->admin);
            $how === 'restore' ? $c->restore($p['id'], 'de', $p['change_id'], $this->claude, true) : $c->unpublish($p['id'], 'de', $this->claude);
            self::assertContains('Von Hand', array_map(fn($x) => $x['doc']['title'], $c->versions($p['id'], 'de')), $how);
        }
    }

    public function testUndoOfCreateKeepsHomeOnlineAndCanBeUndone(): void
    {
        $c = $this->app->content();
        $this->app->settings()->update(['langs' => ['de', 'en']], $this->admin);
        $home = $c->home();
        if (!$c->text($home, 'en')) {
            $c->translate($home, 'en', $this->doc('Home'), $this->admin, true);
        }
        $create = $this->app->db()->val("SELECT MIN(id) FROM changes WHERE kind = 'text' AND entry_id = ? AND lang = 'de'", [$home]);
        if (!$create) {
            $create = $this->app->changes()->add('text', 'create', $this->admin, null, ['draft' => $c->text($home, 'de')['draft'], 'published' => $c->text($home, 'de')['published'], 'hand' => 0], $home, 'de');
        }
        try {
            $c->undo($create, $this->claude);
            self::fail('Die Startseite muss online bleiben');
        } catch (InvalidInput) {
        }
        self::assertSame(200, $this->req('GET', '/')->status);

        $p = $c->create('page', 'de', $this->doc('Team'), $this->admin, [], true);
        $tr = $c->translate($p['id'], 'en', $this->doc('Our team'), $this->admin, true);
        $c->undo($tr['change_id'], $this->claude);
        self::assertSame(404, $this->req('GET', '/en/our-team')->status);
        $c->undo($this->app->changes()->all(null, 1)[0]['id'], $this->admin);
        self::assertSame(200, $this->req('GET', '/en/our-team')->status);
        self::assertSame('Our team', $c->text($p['id'], 'en')['published']['title']);
    }

    public function testUndoOfDeletionConflictsWithNewText(): void
    {
        $c = $this->app->content();
        $this->app->settings()->update(['langs' => ['de', 'en']], $this->admin);
        $p = $c->create('page', 'de', $this->doc('Team'), $this->admin, [], true);
        $c->undo($c->translate($p['id'], 'en', $this->doc('Our team'), $this->admin, true)['change_id'], $this->admin);
        $undo = $this->app->changes()->all(null, 1)[0]['id'];
        $c->translate($p['id'], 'en', $this->doc('New'), $this->admin, true);
        $this->expectException(Conflict::class);
        $c->undo($undo, $this->admin);
    }

    public function testBorrowedAddressReturnsToItsRedirect(): void
    {
        $c = $this->app->content();
        $p = $c->create('page', 'de', $this->doc('Alt', 'Hallo', ['slug' => 'alt']), $this->admin, [], true);
        $c->edit($p['id'], 'de', $this->doc('Neu', 'Hallo', ['slug' => 'neu']), $p['version'], $this->admin, true);
        self::assertSame('/neu', $this->req('GET', '/alt')->headers['Location'] ?? '');
        $q = $c->create('page', 'de', $this->doc('Alt', 'Hallo', ['slug' => 'alt']), $this->claude, [], true);
        self::assertSame(200, $this->req('GET', '/alt')->status);
        $c->undo($q['change_id'], $this->claude);
        self::assertSame('/neu', $this->req('GET', '/alt')->headers['Location'] ?? '');
    }

    public function testAddressFindsItsWayBackThroughSeveralOwners(): void
    {
        $c = $this->app->content();
        $a = $c->create('page', 'de', $this->doc('Alt', 'Hallo', ['slug' => 'alt']), $this->admin, [], true);
        $c->edit($a['id'], 'de', $this->doc('Neu', 'Hallo', ['slug' => 'neu']), $a['version'], $this->admin, true);
        $y = $c->create('page', 'de', $this->doc('Alt', 'Hallo', ['slug' => 'alt']), $this->claude, [], true);
        $move = $c->edit($y['id'], 'de', $this->doc('Weg', 'Hallo', ['slug' => 'weg']), $y['version'], $this->claude, true);
        self::assertSame('/weg', $this->req('GET', '/alt')->headers['Location'], 'Zuletzt gehörte die Adresse der zweiten Seite');
        $c->undo($move['change_id'], $this->claude);
        $c->undo($y['change_id'], $this->claude);
        self::assertSame('/neu', $this->req('GET', '/alt')->headers['Location'] ?? '');
    }

    public function testPasswordChangeForgetsKnownBrowsers(): void
    {
        $this->login();
        unset($this->cookies['easycms']);
        $this->app->users()->setPassword(1, 'ein-ganz-neues-passwort');
        $old = $this->cookies;
        for ($i = 0; $i < 8; $i++) {
            $this->cookies = [];
            $this->req('POST', '/admin/login', ['email' => 'ada@example.org', 'password' => 'falsch']);
        }
        $this->cookies = $old;
        self::assertSame(422, $this->req('POST', '/admin/login', ['email' => 'ada@example.org', 'password' => 'ein-ganz-neues-passwort'])->status);
    }

    public function testReturnedTextIsNewerThanAnyOpenEditor(): void
    {
        $c = $this->app->content();
        $this->app->settings()->update(['langs' => ['de', 'en']], $this->admin);
        $p = $c->create('page', 'de', $this->doc('Team'), $this->admin, [], true);
        $t = $c->translate($p['id'], 'en', $this->doc('Our team'), $this->admin, true);
        $e = $c->edit($p['id'], 'en', $this->doc('Seen'), $t['version'], $this->admin, true);
        $c->undo($e['change_id'], $this->claude);
        $c->undo($t['change_id'], $this->claude);
        $c->undo($this->app->changes()->all(null, 1)[0]['id'], $this->claude);
        self::assertGreaterThan($e['version'] + 1, $c->text($p['id'], 'en')['version']);
        $c->undo($this->app->changes()->all(null, 1)[0]['id'], $this->claude);
        $again = $c->translate($p['id'], 'en', $this->doc('Again'), $this->claude, true);
        self::assertSame($again['version'], $c->text($p['id'], 'en')['version']);
        self::assertGreaterThan($e['version'] + 1, $again['version']);
    }
}
