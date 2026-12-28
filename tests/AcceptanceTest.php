<?php
namespace EasyCms\Tests;

use EasyCms\Conflict;

/** Stellt die Befunde der unabhängigen Abnahme nach. */
final class AcceptanceTest extends CmsTestCase
{
    private function langs(): void
    {
        $this->app->settings()->update(['langs' => ['de', 'en']], $this->admin);
    }

    private function parents(array $ids): array
    {
        return array_map(fn($id) => $this->app->content()->entry($id)['parent_id'], $ids);
    }

    public function testUndoKeepsSubpagesUnderTheirParent(): void
    {
        $c = $this->app->content();
        // Die Elternseite entsteht zuletzt, damit die Reihenfolge der Nummern nicht zufällig hilft.
        $kids = array_map(fn($t) => $c->create('page', 'de', $this->doc($t), $this->admin, ['nav' => 'main'], true)['id'], ['K1', 'K2', 'K3']);
        $p = $c->create('page', 'de', $this->doc('Eltern'), $this->admin, ['nav' => 'main'], true)['id'];
        foreach ($kids as $k) {
            $c->arrange($k, ['parent_id' => $p], $this->admin);
        }
        $before = array_map(fn($id) => array_intersect_key($c->entry($id), ['nav' => 1, 'parent_id' => 1, 'sort' => 1]), $kids);
        $c->undo($c->arrange($kids[2], ['position' => 0], $this->claude)['change_id'], $this->claude);
        self::assertSame($before, array_map(fn($id) => array_intersect_key($c->entry($id), ['nav' => 1, 'parent_id' => 1, 'sort' => 1]), $kids));
        $c->undo($c->trash($p, $this->claude)['change_id'], $this->claude);
        self::assertSame([$p, $p, $p], $this->parents($kids));
        self::assertNull($c->entry($p)['trashed_at']);
    }

    public function testUndoDoesNotAttachToTrashedParent(): void
    {
        $c = $this->app->content();
        $p = $c->create('page', 'de', $this->doc('Eltern'), $this->admin, ['nav' => 'main'], true)['id'];
        $k = $c->create('page', 'de', $this->doc('Kind'), $this->admin, ['nav' => 'main', 'parent_id' => $p], true)['id'];
        $move = $c->arrange($k, ['parent_id' => null], $this->admin)['change_id'];
        $this->app->db()->run('UPDATE entries SET trashed_at = 1 WHERE id = ?', [$p]);
        $c->undo($move, $this->admin);
        self::assertSame([null], $this->parents([$k]));
    }

    public function testContactFormNeverPretendsSuccess(): void
    {
        $c = $this->app->content();
        $page = $c->create('page', 'de', ['title' => 'Kontakt neu', 'blocks' => [['type' => 'contact']]], $this->admin, [], true)['id'];
        $form = ['page' => $page, 'lang' => 'de', 'name' => 'Grace', 'email' => 'grace@example.net', 'message' => 'Hallo', 'website' => ''];
        foreach ([time() - 90000, time()] as $i => $at) {
            $r = $this->req('POST', '/contact-send', $form + ['ts' => $this->app->contact()->stamp($at)]);
            self::assertSame(422, $r->status);
            self::assertStringContainsString('noch einmal absenden', $r->body);
            preg_match('/name="ts" value="([^"]+)"/', $r->body, $m);
            self::assertSame(303, $this->req('POST', '/contact-send', $form + ['ts' => $m[1]])->status);
            self::assertSame($i + 1, (int) $this->app->db()->val('SELECT COUNT(*) FROM messages'));
        }
    }

    public function testNewTokenAfterSignInFromAnotherTab(): void
    {
        self::assertSame(401, $this->req('GET', '/admin/api/session')->status);
        $this->login();
        $r = $this->req('GET', '/admin/api/session');
        self::assertSame(['csrf' => $this->csrf(), 'user' => 1], json_decode($r->body, true));
    }

    public function testClaudeAsksBeforeReplacingHumanDraft(): void
    {
        $c = $this->app->content();
        $p = $c->create('page', 'de', $this->doc('Alt'), $this->admin, [], true);
        $c->saveDraft($p['id'], 'de', $this->doc('Von Hand'), $p['version'], $this->admin);
        try {
            $c->restore($p['id'], 'de', $p['change_id'], $this->claude);
            self::fail('Claude muss erst fragen');
        } catch (Conflict) {
        }
        self::assertSame('Von Hand', $c->text($p['id'], 'de')['draft']['title']);
        $c->restore($p['id'], 'de', $p['change_id'], $this->claude, true);
        self::assertSame('Alt', $c->text($p['id'], 'de')['draft']['title']);
    }

    public function testUndoOfClaudePublishBringsBackHumanDraft(): void
    {
        $c = $this->app->content();
        $p = $c->create('page', 'de', $this->doc('Alt'), $this->admin, [], true);
        $c->saveDraft($p['id'], 'de', $this->doc('Von Hand'), $p['version'], $this->admin);
        $c->undo($c->publish($p['id'], 'de', $this->claude, true)['change_id'], $this->claude);
        $t = $c->text($p['id'], 'de');
        self::assertSame(['Von Hand', 'Alt', 1], [$t['draft']['title'], $t['published']['title'], $t['hand_draft']]);
    }

    public function testNoDraftFlagWithoutDraft(): void
    {
        $c = $this->app->content();
        $p = $c->create('page', 'de', $this->doc('Alt'), $this->admin, [], true);
        $c->saveDraft($p['id'], 'de', $this->doc('Neu'), $p['version'], $this->admin);
        $c->undo($c->publish($p['id'], 'de', $this->admin)['change_id'], $this->admin);
        $t = $c->text($p['id'], 'de');
        self::assertSame([$t['published'], 0], [$t['draft'], $t['hand_draft']]);
    }

    public function testHomeLinkWorksBeforeHomeIsTranslated(): void
    {
        $this->langs();
        $c = $this->app->content();
        $c->create('page', 'en', $this->doc('Team'), $this->admin, [], true);
        $body = $this->req('GET', '/en/team')->body;
        self::assertStringNotContainsString('href="/en/"', $body);
        $c->translate($c->home(), 'en', $this->doc('Home'), $this->admin, true);
        self::assertStringContainsString('href="/en/"', $this->req('GET', '/en/team')->body);
    }

    public function testMissingPageAnswersInLanguageOfAddress(): void
    {
        $this->langs();
        self::assertStringContainsString('<html lang="en"', $this->req('GET', '/en/xyz')->body);
        self::assertStringContainsString('<html lang="de"', $this->req('GET', '/xyz')->body);
        self::assertStringContainsString('<html lang="de"', $this->req('GET', '/fr/xyz')->body);
    }

    public function testNewsListSwitchesLanguage(): void
    {
        $this->langs();
        $c = $this->app->content();
        $p = $c->create('post', 'de', $this->doc('Fest', 'So war es.') + ['date' => '2026-11-24'], $this->admin, [], true);
        self::assertStringNotContainsString('href="/en/news"', $this->req('GET', '/news')->body);
        $c->translate($p['id'], 'en', $this->doc('Party'), $this->claude, true);
        $body = $this->req('GET', '/news')->body;
        self::assertStringContainsString('href="/en/news"', $body);
        self::assertStringContainsString('hreflang="en" href="https://example.org/en/news"', $body);
        self::assertStringContainsString('hreflang="de" href="https://example.org/news"', $this->req('GET', '/en/news')->body);
        self::assertSame('2026-11-24', $c->text($p['id'], 'en')['published']['date'], 'Übersetzung übernimmt das Datum');
        self::assertStringContainsString('<description>So war es.</description>', $this->req('GET', '/news/feed.xml')->body);
    }

    public function testPageOnlyInRemovedLanguageStaysReachable(): void
    {
        $this->langs();
        $p = $this->app->content()->create('page', 'en', $this->doc('Only English'), $this->admin, [], true);
        $this->app->settings()->update(['langs' => ['de']], $this->admin);
        $this->login();
        self::assertStringNotContainsString("id={$p['id']}&amp;lang=en", $this->req('GET', '/admin/pages')->body);
        self::assertLessThan(400, $this->req('GET', "/admin/edit?id={$p['id']}&lang=de")->status);
    }

    public function testUndoRefusesThirdMenuLevel(): void
    {
        $c = $this->app->content();
        $p = $c->create('page', 'de', $this->doc('Eltern'), $this->admin, ['nav' => 'main'], true)['id'];
        $k = $c->create('page', 'de', $this->doc('Kind'), $this->admin, ['nav' => 'main', 'parent_id' => $p], true)['id'];
        $g = $c->create('page', 'de', $this->doc('Enkel'), $this->admin, ['nav' => 'main'], true)['id'];
        $move = $c->arrange($k, ['parent_id' => null], $this->claude)['change_id'];
        $c->arrange($g, ['parent_id' => $k], $this->claude);
        try {
            $c->undo($move, $this->admin);
            self::fail('Mehr als zwei Ebenen gibt es im Menü nicht');
        } catch (Conflict) {
        }
        self::assertSame([null, $k], $this->parents([$k, $g]));
    }

    public function testTextsOfRemovedLanguageCanBeReused(): void
    {
        $this->langs();
        $c = $this->app->content();
        $page = $c->create('page', 'en', $this->doc('Only English'), $this->admin, [], true)['id'];
        $post = $c->create('post', 'en', $this->doc('English post'), $this->admin, [], true)['id'];
        $this->app->settings()->update(['langs' => ['de']], $this->admin);
        $this->login();
        self::assertStringContainsString("id=$post&amp;lang=de", $this->req('GET', '/admin/posts')->body);
        foreach ([$page, $post] as $id) {
            self::assertSame(1, preg_match('/name="from" value="([^"]*)"/', $this->req('GET', "/admin/edit?id=$id&lang=de")->body, $m));
            $this->req('POST', '/admin/translate', ['id' => $id, 'lang' => 'de', 'from' => $m[1], '_csrf' => $this->csrf()]);
            self::assertNotNull($c->text($id, 'de'));
        }
    }

    public function testPasswordChangeIsConfirmedRightAway(): void
    {
        $this->login();
        $this->req('POST', '/admin/profile/password', ['current' => 'korrekt-pferd-batterie', 'password' => 'ein-ganz-neues-passwort', '_csrf' => $this->csrf()]);
        self::assertStringContainsString('Dein neues Passwort gilt ab sofort.', $this->req('GET', '/admin/profile?changed=1')->body);
        self::assertStringNotContainsString('Dein neues Passwort gilt ab sofort.', $this->req('GET', '/admin/pages')->body);
    }
}
