<?php
namespace EasyCms\Tests;

use EasyCms\Actor;
use EasyCms\Conflict;
use EasyCms\Forbidden;
use EasyCms\InvalidInput;

final class ContentTest extends CmsTestCase
{
    private function page(string $title = 'Leistungen', ?Actor $by = null, string $type = 'page'): int
    {
        $c = $this->app->content();
        $id = $c->create($type, 'de', $this->doc($title), $by ?? $this->admin)['id'];
        $c->publish($id, 'de', $by ?? $this->admin);
        return $id;
    }

    public function testDraftIsInvisibleUntilPublished(): void
    {
        $c = $this->app->content();
        $id = $c->create('page', 'de', $this->doc('Über Äpfel'), $this->admin)['id'];
        self::assertSame(404, $this->req('GET', '/ueber-aepfel')->status);
        $c->publish($id, 'de', $this->admin);
        self::assertSame(200, $this->req('GET', '/ueber-aepfel')->status);
        $c->saveDraft($id, 'de', $this->doc('Über Äpfel', 'GEHEIM'), $c->text($id, 'de')['version'], $this->admin);
        self::assertStringNotContainsString('GEHEIM', $this->req('GET', '/ueber-aepfel')->body);
    }

    /** Ging nur die Antwort verloren, schickt der Editor dasselbe noch einmal. */
    public function testRepeatingTheSameSaveIsNoConflict(): void
    {
        $c = $this->app->content();
        $id = $c->create('page', 'de', $this->doc('Eins'), $this->admin)['id'];
        $doc = $c->text($id, 'de')['draft'];
        $doc['title'] = 'Zwei';
        self::assertSame(2, $c->saveDraft($id, 'de', $doc, 1, $this->admin));
        self::assertSame(2, $c->saveDraft($id, 'de', $doc, 1, $this->admin));
        $this->expectException(Conflict::class);
        $c->saveDraft($id, 'de', ['title' => 'Drei'] + $doc, 1, $this->admin);
    }

    public function testSecondWriterGetsConflict(): void
    {
        $c = $this->app->content();
        $id = $this->page();
        $v = $c->text($id, 'de')['version'];
        $c->saveDraft($id, 'de', $this->doc('Eins'), $v, $this->admin);
        try {
            $c->saveDraft($id, 'de', $this->doc('Zwei'), $v, $this->claude);
            self::fail('kein Konflikt');
        } catch (Conflict) {
        }
        self::assertSame('Eins', $c->text($id, 'de')['draft']['title']);
    }

    public function testSlugCollisionsAndReservedPaths(): void
    {
        $c = $this->app->content();
        $a = $this->page('Angebot');
        $b = $this->page('Angebot');
        self::assertSame('angebot', $c->text($a, 'de')['slug']);
        self::assertSame('angebot-2', $c->text($b, 'de')['slug']);
        foreach (['admin' => 'Admin', 'news' => 'News', 'en' => 'EN', 'mcp' => 'MCP'] as $reserved => $title) {
            self::assertNotSame($reserved, $c->text($this->page($title), 'de')['slug']);
        }
        $this->expectException(InvalidInput::class);
        $c->saveDraft($b, 'de', $this->doc('Angebot', 'x', ['slug' => 'angebot']), $c->text($b, 'de')['version'], $this->admin);
    }

    public function testOldAddressRedirectsAfterChange(): void
    {
        $c = $this->app->content();
        $id = $this->page('Alt');
        $c->saveDraft($id, 'de', $this->doc('Alt', 'x', ['slug' => 'neu']), $c->text($id, 'de')['version'], $this->admin);
        self::assertSame(200, $this->req('GET', '/alt')->status, 'Entwurf ändert die Adresse noch nicht');
        $c->publish($id, 'de', $this->admin);
        $r = $this->req('GET', '/alt');
        self::assertSame(301, $r->status);
        self::assertSame('/neu', $r->headers['Location']);
        $new = $this->page('Alt');
        self::assertSame(200, $this->req('GET', '/alt')->status, 'neue Seite gewinnt gegen alte Weiterleitung');
        self::assertNotSame($id, $new);
    }

    public function testClaudeDoesNotPublishHumanDraftWithoutConsent(): void
    {
        $c = $this->app->content();
        $id = $this->page();
        $c->saveDraft($id, 'de', $this->doc('Leistungen', 'halbfertig'), $c->text($id, 'de')['version'], $this->admin);
        $c->saveDraft($id, 'de', $this->doc('Leistungen', 'halbfertig plus Claude'), $c->text($id, 'de')['version'], $this->claude);
        try {
            $c->publish($id, 'de', $this->claude);
            self::fail('Entwurf wurde veröffentlicht');
        } catch (Conflict) {
        }
        $c->publish($id, 'de', $this->claude, true);
        self::assertStringContainsString('plus Claude', json_encode($c->text($id, 'de')['published']));
        // Der Entwurf des Menschen ist weiterhin erreichbar.
        $log = array_filter($c->changes()->all(), fn($x) => str_contains(json_encode($x['before'], JSON_UNESCAPED_UNICODE), '<p>halbfertig<'));
        self::assertNotEmpty($log);
    }

    public function testUndoRestoresPreviousStateButRefusesAfterLaterEdits(): void
    {
        $c = $this->app->content();
        $id = $this->page();
        $c->saveDraft($id, 'de', $this->doc('Claude war da'), $c->text($id, 'de')['version'], $this->claude);
        $change = $c->publish($id, 'de', $this->claude)['change_id'];
        $c->undo($change, $this->admin);
        self::assertSame('Leistungen', $c->text($id, 'de')['published']['title']);

        $c->saveDraft($id, 'de', $this->doc('Noch mal'), $c->text($id, 'de')['version'], $this->claude);
        $change = $c->publish($id, 'de', $this->claude)['change_id'];
        $c->saveDraft($id, 'de', $this->doc('Mensch'), $c->text($id, 'de')['version'], $this->admin);
        $this->expectException(Conflict::class);
        $c->undo($change, $this->admin);
    }

    public function testUndoOfCreationMovesToTrash(): void
    {
        $c = $this->app->content();
        $r = $c->create('page', 'de', $this->doc('Versehen'), $this->claude, ['nav' => 'main'], true);
        self::assertSame(200, $this->req('GET', '/versehen')->status);
        $c->undo($r['change_id'], $this->admin);
        self::assertSame(404, $this->req('GET', '/versehen')->status);
        self::assertNotNull($c->entry($r['id'])['trashed_at']);
    }

    public function testRestoreOldVersion(): void
    {
        $c = $this->app->content();
        $id = $this->page('Erste');
        $first = $c->versions($id, 'de')[0]['id'];
        $c->saveDraft($id, 'de', $this->doc('Zweite'), $c->text($id, 'de')['version'], $this->admin);
        $c->publish($id, 'de', $this->admin);
        $c->restore($id, 'de', $first, $this->admin);
        self::assertSame('Erste', $c->text($id, 'de')['published']['title']);
        self::assertCount(3, $c->versions($id, 'de'));
    }

    public function testClaudeNeverPushesOutHumanVersions(): void
    {
        $c = $this->app->content();
        $id = $this->page('Mensch');
        for ($i = 0; $i < 60; $i++) {
            $c->saveDraft($id, 'de', $this->doc("Claude $i"), $c->text($id, 'de')['version'], $this->claude);
            $c->publish($id, 'de', $this->claude);
        }
        $versions = $c->versions($id, 'de');
        self::assertCount(51, $versions);
        self::assertSame('Mensch', end($versions)['doc']['title']);
    }

    public function testArrangeAndUndo(): void
    {
        $c = $this->app->content();
        $a = $this->page('A-Seite');
        $b = $this->page('B-Seite');
        $r = $c->arrange($b, ['nav' => 'main', 'parent_id' => $a], $this->claude);
        self::assertSame($a, $c->entry($b)['parent_id']);
        $c->undo($r['change_id'], $this->admin);
        self::assertNull($c->entry($b)['parent_id']);
        self::assertSame('none', $c->entry($b)['nav']);
        $c->arrange($b, ['parent_id' => $a], $this->admin);
        foreach ([[$a, ['parent_id' => $b]], [$a, ['parent_id' => $a]], [$b, ['parent_id' => 999]], [$b, ['nav' => 'quer']]] as [$x, $to]) {
            try {
                $c->arrange($x, $to, $this->admin);
                self::fail(json_encode($to));
            } catch (InvalidInput) {
            }
        }
    }

    public function testHomeCannotBeTrashedOrUnpublished(): void
    {
        $home = $this->app->content()->home();
        foreach (['trash', 'unpublish'] as $do) {
            try {
                $do === 'trash' ? $this->app->content()->trash($home, $this->admin) : $this->app->content()->unpublish($home, 'de', $this->admin);
                self::fail($do);
            } catch (InvalidInput) {
                self::assertSame(200, $this->req('GET', '/')->status);
            }
        }
    }

    public function testTrashFreesAddressAndUntrashResolvesCollision(): void
    {
        $c = $this->app->content();
        $a = $this->page('Doppelt');
        $c->trash($a, $this->claude);
        self::assertSame(404, $this->req('GET', '/doppelt')->status);
        $b = $this->page('Doppelt');
        self::assertSame('doppelt', $c->text($b, 'de')['slug']);
        $c->untrash($a, $this->admin);
        self::assertSame(200, $this->req('GET', '/doppelt-2')->status);
    }

    public function testOnlyHumansDeleteForever(): void
    {
        $c = $this->app->content();
        $id = $this->page('Weg');
        $c->trash($id, $this->admin);
        try {
            $c->destroy($id, $this->claude);
            self::fail('Claude durfte löschen');
        } catch (Forbidden) {
        }
        $c->destroy($id, $this->admin);
        self::assertNull($c->entry($id));
    }

    public function testSettingsUndo(): void
    {
        $s = $this->app->settings();
        $change = $s->update(['site_name' => ['de' => 'Neu']], $this->claude);
        self::assertSame('Neu', $s->text('site_name', 'de'));
        $this->app->content()->undo($change, $this->admin);
        self::assertSame('Testseite', $s->text('site_name', 'de'));
    }

    public function testEditorMayNotChangeSettings(): void
    {
        $this->expectException(Forbidden::class);
        $this->app->settings()->update(['site_name' => ['de' => 'Neu']], $this->addEditor());
    }

    public function testClaudeMayNotRedirectContactMail(): void
    {
        $this->expectException(Forbidden::class);
        $this->app->settings()->update(['contact_email' => 'eve@example.org'], $this->claude);
    }

    public function testTranslationHasOwnAddressAndUndoRemovesIt(): void
    {
        $this->app->settings()->update(['langs' => ['de', 'en']], $this->admin);
        $c = $this->app->content();
        $id = $this->page('Preise');
        $r = $c->translate($id, 'en', $this->doc('Prices'), $this->claude, true);
        self::assertSame(200, $this->req('GET', '/en/prices')->status);
        self::assertSame(404, $this->req('GET', '/prices')->status);
        $c->undo($r['change_id'], $this->admin);
        self::assertSame(404, $this->req('GET', '/en/prices')->status);
        self::assertSame(200, $this->req('GET', '/preise')->status);
        $this->expectException(InvalidInput::class);
        $c->translate($id, 'fr', $this->doc('Prix'), $this->admin);
    }
}
