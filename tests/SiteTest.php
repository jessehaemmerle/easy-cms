<?php
namespace EasyCms\Tests;

final class SiteTest extends CmsTestCase
{
    private function make(string $type, array $doc, array $place = [], string $lang = 'de'): int
    {
        return $this->app->content()->create($type, $lang, $doc, $this->admin, $place, true)['id'];
    }

    public function testMenuShowsPublishedPagesAndSubpages(): void
    {
        $a = $this->make('page', $this->doc('Leistungen'), ['nav' => 'main']);
        $this->make('page', $this->doc('Beratung'), ['nav' => 'main', 'parent_id' => $a]);
        $this->app->content()->create('page', 'de', $this->doc('Unfertig'), $this->admin, ['nav' => 'main']);
        $html = $this->req('GET', '/')->body;
        self::assertStringContainsString('href="/leistungen"', $html);
        self::assertStringContainsString('href="/beratung"', $html);
        self::assertStringNotContainsString('Unfertig', $html);
    }

    public function testTitlesAreEscaped(): void
    {
        $this->make('page', $this->doc('<img src=x onerror=alert(1)>', 'x', ['slug' => 'xss', 'description' => '"><script>alert(1)</script>']), ['nav' => 'main']);
        $html = $this->req('GET', '/xss')->body;
        self::assertStringNotContainsString('<img src=x', $html);
        self::assertStringNotContainsString('<script>alert', $html);
    }

    /** Die Vorschau zeigt den Datenschutz-Hinweis erst, wenn ihn auch Besucher sehen. */
    public function testPreviewShowsPrivacyLinkOnlyWhenPublished(): void
    {
        $privacy = (int) $this->app->settings()->get('privacy_page');
        $id = $this->make('page', ['title' => 'Schreib uns', 'blocks' => [['type' => 'contact']]]);
        $this->login();
        self::assertStringNotContainsString('Umgang mit deinen Daten', $this->req('GET', "/admin/preview?id=$id&lang=de")->body);
        $this->app->content()->publish($privacy, 'de', $this->admin);
        self::assertStringContainsString('Umgang mit deinen Daten', $this->req('GET', "/admin/preview?id=$id&lang=de")->body);
    }

    public function testEveryBlockRenders(): void
    {
        $blocks = [];
        foreach (array_keys(\EasyCms\Blocks::schema()) as $type) {
            $blocks[] = ['type' => $type] + match ($type) {
                'hero', 'cta', 'image_text' => ['heading' => "H-$type", 'button_label' => 'Los', 'button_link' => 'page:1'],
                'text' => ['text' => '<p>T</p>'],
                'cards' => ['items' => [['title' => 'Karte', 'link_label' => 'Mehr', 'link' => 'https://example.com']]],
                'faq' => ['items' => [['question' => 'Wann?', 'answer' => '<p>Jetzt</p>']]],
                'video' => ['url' => 'https://youtu.be/dQw4w9WgXcQ'],
                'quote' => ['text' => 'Gut', 'author' => 'Ada'],
                default => [],
            };
        }
        $this->make('page', ['title' => 'Alles', 'blocks' => $blocks]);
        $r = $this->req('GET', '/alles');
        self::assertSame(200, $r->status);
        foreach (['H-hero', 'H-cta', 'Karte', 'Wann?', 'dQw4w9WgXcQ', '<form', 'Gut'] as $s) {
            self::assertStringContainsString($s, $r->body);
        }
        self::assertStringNotContainsString('<iframe', $r->body, 'Video lädt erst nach Klick');
        self::assertStringNotContainsString('page:1', $r->body);
    }

    public function testLinksToMissingPagesDoNotBreak(): void
    {
        $this->make('page', $this->doc('Verweis', '<a href="page:999">weg</a> <a href="page:' . $this->app->content()->home() . '">da</a>'));
        $html = $this->req('GET', '/verweis')->body;
        self::assertStringContainsString('<p>weg <a href="/">da</a></p>', $html);
    }

    public function testLanguagesAndHreflang(): void
    {
        $this->app->settings()->update(['langs' => ['de', 'en']], $this->admin);
        $id = $this->make('page', $this->doc('Preise'), ['nav' => 'main']);
        $html = $this->req('GET', '/preise')->body;
        self::assertStringNotContainsString('hreflang="en"', $html);
        self::assertSame(404, $this->req('GET', '/en/')->status);
        $c = $this->app->content();
        $c->translate($id, 'en', $this->doc('Prices'), $this->admin, true);
        $c->translate($c->home(), 'en', $this->doc('Welcome'), $this->admin, true);
        $html = $this->req('GET', '/en/prices')->body;
        self::assertStringContainsString('<html lang="en"', $html);
        self::assertStringContainsString('<link rel="alternate" hreflang="de" href="https://example.org/preise">', $html);
        self::assertStringContainsString('<link rel="alternate" hreflang="en" href="https://example.org/en/prices">', $html);
        self::assertSame(301, $this->req('GET', '/en')->status);
        self::assertSame(404, $this->req('GET', '/fr')->status);
        self::assertSame(301, $this->req('GET', '/de/preise')->status);
    }

    public function testNewsOverviewPagingAndFeed(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->make('post', $this->doc("Beitrag Nr$i.", 'x', ['date' => sprintf('2026-01-%02d', $i), 'description' => "Kurz & gut $i"]));
        }
        $html = $this->req('GET', '/news')->body;
        self::assertStringContainsString('Beitrag Nr12.', $html);
        self::assertStringNotContainsString('Beitrag Nr2.', $html);
        self::assertStringContainsString('Beitrag Nr2.', $this->req('GET', '/news?page=2')->body);
        self::assertSame(404, $this->req('GET', '/news?page=99')->status);
        self::assertSame(200, $this->req('GET', '/news/beitrag-nr1')->status);
        $feed = $this->req('GET', '/news/feed.xml');
        self::assertStringStartsWith('application/rss+xml', $feed->headers['Content-Type']);
        $xml = simplexml_load_string($feed->body);
        self::assertSame('Beitrag Nr12.', (string) $xml->channel->item[0]->title);
        self::assertSame('https://example.org/news/beitrag-nr12', (string) $xml->channel->item[0]->link);
    }

    public function testSitemapListsOnlyPublishedPages(): void
    {
        $this->make('page', $this->doc('Sichtbar'));
        $this->app->content()->create('page', 'de', $this->doc('Unsichtbar'), $this->admin);
        $xml = $this->req('GET', '/sitemap.xml')->body;
        self::assertNotFalse(simplexml_load_string($xml));
        self::assertStringContainsString('https://example.org/sichtbar', $xml);
        self::assertStringNotContainsString('unsichtbar', $xml);
        self::assertStringContainsString('Sitemap: https://example.org/sitemap.xml', $this->req('GET', '/robots.txt')->body);
    }

    public function testSecurityHeadersAndNoExternalRequests(): void
    {
        $r = $this->req('GET', '/');
        self::assertStringContainsString("default-src 'self'", $r->headers['Content-Security-Policy']);
        self::assertStringNotContainsString('unsafe-inline', $r->headers['Content-Security-Policy']);
        self::assertSame('nosniff', $r->headers['X-Content-Type-Options']);
        self::assertDoesNotMatchRegularExpression('~(src|href)="https?://(?!example\.org)~', $r->body);
        self::assertSame([], $r->cookies, 'Besucher bekommen kein Cookie');
    }

    public function testOddPathsAreNotFound(): void
    {
        foreach (['/gibtsnicht', '/a/b/c', '/news/gibtsnicht', '/data/config.php', '/app/bootstrap.php', '/%00', "/\xff\xfe", '/admin/gibtsnicht'] as $p) {
            self::assertContains($this->req('GET', $p)->status, [404, 303], $p);
        }
        self::assertSame(405, $this->req('POST', '/')->status);
    }

    public function testAccentIsReadableOnEveryStyle(): void
    {
        foreach (['#ffff00', '#000000', '#ffffff', '#1f6f5c', '#ff0066'] as $accent) {
            foreach (\EasyCms\Settings::STYLES as $style) {
                $p = \EasyCms\Theme::palette($style, $accent);
                self::assertGreaterThanOrEqual(4.5, \EasyCms\Theme::contrast($p['link'], $p['bg']), "$style $accent Link");
                self::assertGreaterThanOrEqual(4.5, \EasyCms\Theme::contrast($p['link'], $p['soft']), "$style $accent Link auf Fläche");
                self::assertGreaterThanOrEqual(4.5, \EasyCms\Theme::contrast($p['on-accent'], $p['accent']), "$style $accent Button");
                self::assertGreaterThanOrEqual(4.5, \EasyCms\Theme::contrast($p['muted'], $p['soft']), "$style Nebentext");
            }
        }
    }
}
