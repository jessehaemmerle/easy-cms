<?php
namespace EasyCms\Tests;

use EasyCms\Blocks;
use EasyCms\InvalidInput;
use EasyCms\Settings;
use EasyCms\Theme;
use EasyCms\Tools;

/** Gestaltung ab 1.2: Hintergründe, Titelbereiche, neue Bausteine, Stile, Kopf, Vorlagen. */
final class DesignTest extends CmsTestCase
{
    private function show(array ...$blocks): string
    {
        $r = $this->app->content()->create('page', 'de', ['title' => 'Probe', 'blocks' => $blocks], $this->admin, [], true);
        $html = $this->req('GET', $this->app->content()->path($this->app->content()->entry($r['id']), 'de'))->body;
        preg_match('~<main.*</main>~s', $html, $m);
        return $m[0];
    }

    private function image(string $name = 'bild'): int
    {
        $f = $this->dir . "/$name.png";
        $im = imagecreatetruecolor(900, 600);
        imagefill($im, 0, 0, crc32($name) & 0xffffff);
        imagepng($im, $f);
        return $this->app->media()->add($f, "$name.png", $this->admin);
    }

    public function testTextStaysReadableOnEveryBackground(): void
    {
        foreach (['#ffff00', '#000000', '#ffffff', '#1f6f5c', '#ff0066', '#777777', '#8a5a00'] as $accent) {
            foreach (Settings::STYLES as $style) {
                foreach (Theme::tones(Theme::palette($style, $accent)) as $tone => $p) {
                    foreach (['text', 'muted', 'link'] as $fg) {
                        foreach (['bg', 'soft'] as $bg) {
                            self::assertGreaterThanOrEqual(4.5, Theme::contrast($p[$fg], $p[$bg]), "$style $accent $tone $fg auf $bg");
                        }
                    }
                    self::assertGreaterThanOrEqual(4.5, Theme::contrast($p['on-accent'], $p['accent']), "$style $accent $tone Button");
                    self::assertGreaterThanOrEqual(1.3, Theme::contrast($p['accent'], $p['bg']), "$style $accent $tone Button sichtbar");
                }
            }
        }
        // Weißer Text auf dem Schleier über einem weißen Bild
        $grey = (int) round(255 * (1 - Theme::SCRIM));
        self::assertGreaterThanOrEqual(4.5, Theme::contrast('#ffffff', sprintf('#%1$02x%1$02x%1$02x', $grey)));
        foreach (Settings::STYLES as $style) {
            $p = Theme::tones(Theme::palette($style, '#1f6f5c'))['image'];
            foreach (['link', 'muted'] as $fg) {
                self::assertGreaterThanOrEqual(4.5, Theme::contrast($p[$fg], sprintf('#%1$02x%1$02x%1$02x', $grey)), "$style $fg auf hellem Bild");
            }
        }
        self::assertStringContainsString('rgb(0 0 0/' . (int) (Theme::SCRIM * 100) . '%)', file_get_contents(dirname(__DIR__) . '/assets/site.css'));
    }

    public function testBackgroundSpaceAndAlignment(): void
    {
        $html = $this->show(['type' => 'text', 'text' => '<p>A</p>', 'background' => 'dark', 'space' => 'airy', 'align' => 'center'], ['type' => 'text', 'text' => '<p>B</p>']);
        self::assertStringContainsString('<section class="block block-text e-tone e-tone-dark e-space-airy e-align-center">', $html);
        self::assertStringContainsString('<section class="block block-text">', $html, 'Ohne Angaben bleibt alles wie vor 1.2');
        self::assertStringContainsString('--dark-bg:#', $this->req('GET', '/')->body);
    }

    public function testBackgroundImage(): void
    {
        $id = $this->image();
        $html = $this->show(['type' => 'quote', 'text' => 'Ja', 'background' => 'image', 'background_image' => $id]);
        self::assertMatchesRegularExpression('~e-tone e-tone-image"><img class="e-tone-img"[^>]* alt=""~', $html);
        self::assertStringContainsString('e-tone-dark', $this->show(['type' => 'quote', 'text' => 'Ja', 'background' => 'image']), 'Ohne Bild wird die Fläche dunkel');
        self::assertContains($id, Blocks::mediaIds(Blocks::normalize([['type' => 'quote', 'background_image' => $id]])));
    }

    public function testOldContentKeepsWorking(): void
    {
        $id = $this->app->content()->home();
        $row = $this->app->db()->one('SELECT rowid AS r, * FROM texts WHERE entry_id = ?', [$id]);
        $old = ['title' => 'Start', 'description' => '', 'image' => null, 'date' => null, 'blocks' => [['id' => 'b00000001', 'type' => 'hero', 'heading' => 'Alt', 'text' => '', 'image' => null, 'layout' => 'split', 'button_label' => '', 'button_link' => '']]] ;
        $old = array_intersect_key($old, json_decode($row['published'], true));
        $this->app->db()->run('UPDATE texts SET draft = ?, published = ? WHERE entry_id = ?', [json_encode($old), json_encode($old), $id]);
        $r = $this->req('GET', '/');
        self::assertSame(200, $r->status);
        self::assertStringContainsString('<section class="block block-hero is-split"><div class="hero-inner no-image"><div class="hero-text"><h1>Alt</h1></div></div></section>', $r->body);
        // Nur Lesen und unverändert Speichern ist keine Änderung.
        $t = $this->app->content()->text($id, 'de');
        self::assertSame($t['draft']['blocks'], Blocks::normalize($t['draft']['blocks']));
    }

    public function testHeroLayouts(): void
    {
        [$a, $b, $c] = [$this->image('a'), $this->image('b'), $this->image('c')];
        $hero = fn(string $layout, array $more = []) => $this->show(['type' => 'hero', 'layout' => $layout, 'heading' => 'Hallo', 'image' => $a, 'button_label' => 'Eins', 'button_link' => '/a', 'button2_label' => 'Zwei', 'button2_link' => '/b'] + $more);
        self::assertMatchesRegularExpression('~is-full e-tone e-tone-image"><img class="e-tone-img"~', $hero('full'));
        self::assertStringContainsString('is-panel e-tone e-tone-accent', $hero('panel'));
        self::assertStringContainsString('is-center', $hero('center'));
        self::assertSame(3, substr_count($hero('collage', ['image2' => $b, 'image3' => $c]), '<img'));
        self::assertStringContainsString('<p class="e-buttons"><a class="button" href="/a">Eins</a> <a class="button e-outline" href="/b">Zwei</a></p>', $hero('split'));
        self::assertStringContainsString('e-tone-dark', $this->show(['type' => 'hero', 'layout' => 'full', 'heading' => 'Ohne Bild']));
    }

    public function testNewBlocks(): void
    {
        $id = $this->image();
        $cases = [
            [['type' => 'carousel', 'items' => [['image' => $id, 'title' => 'Eins'], ['title' => 'Zwei', 'button_label' => 'Los', 'button_link' => '/x']]], ['data-slide="1"', '<h3>Zwei</h3>', 'href="/x"', 'aria-label="Nächstes Bild"']],
            [['type' => 'buttons', 'items' => [['label' => 'Buchen', 'link' => '/b'], ['label' => 'Mehr', 'link' => '/m', 'look' => 'outline']]], ['class="button" href="/b"', 'class="button e-outline" href="/m"']],
            [['type' => 'features', 'items' => [['icon' => 'leaf', 'title' => 'Bio', 'text' => 'Echt']]], ['<svg', '<h3>Bio</h3>', 'aria-hidden="true"']],
            [['type' => 'stats', 'items' => [['value' => '25', 'label' => 'Jahre']]], ['25', 'Jahre']],
            [['type' => 'testimonials', 'items' => [['text' => 'Super', 'name' => 'Ida', 'role' => 'Kundin']]], ['<blockquote>', 'Ida', 'Kundin']],
            [['type' => 'prices', 'items' => [['title' => 'Klein', 'price' => '29 €', 'note' => 'im Monat', 'features' => "A\n\nB", 'highlight' => true, 'button_label' => 'Nimm', 'button_link' => '/k']]], ['29 €', '<li>A</li><li>B</li>', 'tone-accent']],
            [['type' => 'steps', 'items' => [['title' => 'Anrufen', 'text' => 'x']]], ['<ol', 'Anrufen']],
            [['type' => 'team', 'items' => [['name' => 'Ida', 'role' => 'Chefin', 'image' => $id]]], ['Ida', 'Chefin', '<img']],
            [['type' => 'logos', 'images' => [$id]], ['<img']],
        ];
        foreach ($cases as [$block, $needles]) {
            $html = $this->show($block);
            foreach ($needles as $n) {
                self::assertStringContainsString($n, $html, $block['type']);
            }
            self::assertStringNotContainsString('<section', $this->show(['type' => $block['type']]), "$block[type] ist leer unsichtbar");
        }
    }

    public function testNewBlocksEscapeAndRefuse(): void
    {
        $x = '<b onclick=x>"';
        $html = $this->show(['type' => 'stats', 'items' => [['value' => $x, 'label' => $x]]], ['type' => 'prices', 'items' => [['title' => $x, 'price' => $x, 'features' => $x]]], ['type' => 'carousel', 'heading' => $x, 'items' => [['title' => $x]]],
            ['type' => 'testimonials', 'items' => [['text' => $x, 'name' => $x]]], ['type' => 'team', 'items' => [['name' => $x]]], ['type' => 'steps', 'items' => [['title' => $x]]], ['type' => 'features', 'items' => [['title' => $x]]], ['type' => 'buttons', 'items' => [['label' => $x, 'link' => '/a']]]);
        self::assertStringNotContainsString('<b onclick', $html);
        foreach ([['type' => 'features', 'items' => [['icon' => 'gibtsnicht']]], ['type' => 'text', 'background' => 'rosa'], ['type' => 'buttons', 'items' => [['label' => 'x', 'link' => 'javascript:1']]]] as $bad) {
            try {
                Blocks::normalize([$bad]);
                self::fail('Angenommen: ' . json_encode($bad));
            } catch (InvalidInput) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testViewsOfGalleryAndCards(): void
    {
        $id = $this->image();
        self::assertStringContainsString('view-mosaic', $this->show(['type' => 'gallery', 'view' => 'mosaic', 'images' => [$id]]));
        self::assertStringContainsString('view-tiles', $this->show(['type' => 'cards', 'view' => 'tiles', 'items' => [['title' => 'A', 'image' => $id]]]));
    }

    public function testOwnBlocksGetSectionFieldsUnlessNamesCollide(): void
    {
        $tools = new Tools($this->app, $this->claude);
        $make = fn(string $name, string $field) => $tools->call('save_block_type', ['name' => $name, 'fields' => [['name' => $field, 'label' => 'Feld', 'type' => 'text']], 'html' => "<p>{{{$field}}}</p>"])['type'];
        $free = $make('Frei', 'titel');
        $taken = $make('Belegt', 'background');
        self::assertStringContainsString('e-tone e-tone-soft', $this->show(['type' => $free, 'titel' => 'Hallo', 'background' => 'soft']));
        $html = $this->show(['type' => $taken, 'background' => 'Wort']);
        self::assertStringContainsString('<p>Wort</p>', $html);
        self::assertStringNotContainsString('e-tone', $html);
        self::assertSame(['titel'], array_column($tools->call('get_block_type', ['type' => $free])['fields'], 'name'), 'Die gemeinsamen Felder gehören nicht zur Art');
    }

    public function testStylesFontsAndHeader(): void
    {
        self::assertSame(['klar', 'warm', 'magazin', 'nacht', 'atelier', 'garten', 'fest', 'salon', 'werkstatt', 'abend'], Settings::STYLES);
        $css = file_get_contents(dirname(__DIR__) . '/assets/site.css');
        foreach (Settings::STYLES as $style) {
            self::assertSame($style, Theme::from(['style' => $style] + Theme::SUGGEST[$style], 'Probe')['base']);
            self::assertStringContainsString(".style-$style", $css);
            self::assertContains(Theme::SUGGEST[$style]['font'], Settings::FONTS);
        }
        $fonts = file_get_contents(dirname(__DIR__) . '/assets/fonts.css');
        preg_match_all('~url\((fonts/[^)]+)\)~', $fonts, $m);
        foreach ($m[1] as $f) {
            self::assertFileExists(dirname(__DIR__) . "/assets/$f");
        }
        $tools = new Tools($this->app, $this->claude);
        $tools->call('update_design', ['style' => 'garten', 'font' => 'fraunces', 'header' => 'over']);
        $html = $this->req('GET', '/')->body;
        self::assertStringContainsString('style-garten font-fraunces', $html);
        self::assertStringContainsString('<body class="head-over">', $html);
        $this->expectException(InvalidInput::class);
        $tools->call('update_design', ['header' => 'unten']);
    }

    public function testTemplatesCreateFullPages(): void
    {
        $this->login();
        $csrf = $this->csrf();
        foreach (['de', 'en'] as $lang) {
            foreach (require dirname(__DIR__) . "/app/lang/templates.$lang.php" as $key => $t) {
                self::assertNotSame([], Blocks::normalize(json_decode(str_replace('"{contact}"', '"page:1"', json_encode($t['blocks'])), true)), "$lang $key");
            }
        }
        $r = $this->req('POST', '/admin/pages/new', ['_csrf' => $csrf, 'type' => 'page', 'title' => 'Angebot', 'nav' => 'main', 'template' => 'services']);
        preg_match('/id=(\d+)/', $r->headers['Location'], $m);
        $draft = $this->app->content()->text((int) $m[1], 'de')['draft'];
        self::assertGreaterThan(3, count($draft['blocks']));
        self::assertStringNotContainsString('{', json_encode(array_column($draft['blocks'], 'heading')));
        self::assertStringContainsString('page:', json_encode($draft['blocks']), 'Buttons führen zur Kontaktseite');
        $this->req('POST', '/admin/pages/new', ['_csrf' => $csrf, 'type' => 'page', 'title' => 'Leer', 'template' => '../../etc']);
        self::assertStringContainsString('name="template"', $this->req('GET', '/admin/pages')->body);
    }

    public function testClaudeLearnsTheCommonFieldsOnce(): void
    {
        $o = (new Tools($this->app, $this->claude))->call('get_site_overview', []);
        self::assertArrayHasKey('background', $o['fields_of_every_block']);
        self::assertArrayNotHasKey('background', $o['block_types']['text']['fields']);
        self::assertStringContainsString('leaf', $o['block_types']['features']['fields']['items'][0]['icon']);
    }

    /** Eigene Bausteine liegen auf denselben Seiten. Neue Klassen im Stylesheet dürfen ihr HTML nicht zufällig treffen. */
    public function testNewClassesCannotHitOwnBlocks(): void
    {
        $known = explode(' ', 'block brand button cards col cta-inner error files gallery hero-inner hero-text hp js langs lead menu menu-button no-image notice own-frame page-head pager post-head posts prose site-foot site-head skip small vh video video-ask');
        $css = preg_replace('~/\*.*?\*/|url\([^)]*\)|\d*\.\d+~s', '', file_get_contents(dirname(__DIR__) . '/assets/site.css'));
        preg_match_all('/\.(-?[a-zA-Z_][\w-]*)/', $css, $m);
        $new = array_filter(array_unique($m[1]), static fn($c) => !in_array($c, $known, true) && !preg_match('/^(e|is|has|view|head|style|font|block|cols|image|ghost)-/', $c));
        self::assertSame([], array_values($new), 'Neue Klassen beginnen mit e-');
    }

    public function testCollageShowsWithoutTextOrFirstImage(): void
    {
        self::assertStringContainsString('e-collage has-2', $this->show(['type' => 'hero', 'layout' => 'collage', 'image2' => $this->image('a'), 'image3' => $this->image('b')]));
        self::assertStringNotContainsString('block-hero', $this->show(['type' => 'hero', 'layout' => 'split', 'image2' => $this->image('a')]));
    }

    public function testEventTemplateLeadsToItsOwnForm(): void
    {
        foreach (['de', 'en'] as $lang) {
            $blocks = (require dirname(__DIR__) . "/app/lang/templates.$lang.php")['event']['blocks'];
            $html = $this->show(...$blocks);
            self::assertStringContainsString('href="#contact"', $html);
            self::assertStringContainsString('id="contact"', $html);
        }
    }

    /** So zeigt der Editor eine Seite aus halb ausgefüllten Bausteinen. */
    private function draft(array ...$blocks): string
    {
        $this->login();
        $r = $this->app->content()->create('page', 'de', ['title' => 'Probe', 'blocks' => $blocks], $this->admin, [], false);
        preg_match('~<main.*</main>~s', $this->req('GET', "/admin/preview?id={$r['id']}&lang=de")->body, $m);
        return $m[0];
    }

    /** Wer eine Beschriftung schreibt, sieht den Button sofort, auch wenn das Ziel noch fehlt. Online erscheint er erst mit Ziel. */
    public function testEditorShowsButtonsWithoutTarget(): void
    {
        $one = ['button_label' => 'Knopf'];
        $blocks = [
            'buttons' => [['type' => 'buttons', 'items' => [['label' => 'Knopf']]], 'items.0.label'],
            'hero' => [['type' => 'hero', 'heading' => 'A', 'button2_label' => 'Knopf'], 'button2_label'],
            'cta' => [['type' => 'cta', 'heading' => 'A'] + $one, 'button_label'],
            'image_text' => [['type' => 'image_text', 'heading' => 'A'] + $one, 'button_label'],
            'carousel' => [['type' => 'carousel', 'items' => [['title' => 'A'] + $one]], 'items.0.button_label'],
            'prices' => [['type' => 'prices', 'items' => [['title' => 'A'] + $one]], 'items.0.button_label'],
            'cards' => [['type' => 'cards', 'items' => [['title' => 'A', 'link_label' => 'Knopf']]], 'items.0.link_label'],
        ];
        foreach ($blocks as $type => [$b, $path]) {
            $html = $this->draft($b);
            self::assertMatchesRegularExpression('~<a [^>]*data-edit="' . preg_quote($path) . '"[^>]*data-missing="Ziel fehlt"[^>]*>Knopf</a>~', $html, $type);
            self::assertStringNotContainsString('noch leer', $html, $type);
            self::assertStringNotContainsString('Knopf', $this->show($b), "$type online");
        }
        // Mit Ziel verschwindet der Hinweis; ein gelöschtes Ziel meldet sich wieder.
        self::assertStringNotContainsString('data-missing', $this->draft(['type' => 'buttons', 'items' => [['label' => 'Knopf', 'link' => '/kontakt']]]));
        self::assertStringContainsString('data-missing', $this->draft(['type' => 'buttons', 'items' => [['label' => 'Knopf', 'link' => 'page:999']]]));
        // Zeigt er auf einen Entwurf, fehlt er online. Auch das steht dabei, bis die Seite veröffentlicht ist.
        $to = $this->app->content()->create('page', 'de', ['title' => 'Ziel', 'blocks' => []], $this->admin, [], false)['id'];
        $b = ['type' => 'buttons', 'items' => [['label' => 'Knopf', 'link' => "page:$to"]]];
        self::assertStringContainsString('data-missing="Zielseite ist noch nicht online"', $this->draft($b));
        self::assertStringNotContainsString('Knopf', $this->show($b));
        // Frisch eingefügt steht schon ein Button zum Beschriften da.
        self::assertMatchesRegularExpression('~<a class="button ghost"[^>]*data-edit="items.0.label"~', $this->draft(['type' => 'buttons', 'items' => [[]]]));
        // Ohne Beschriftung nimmt die Zeile keinen Platz weg.
        self::assertStringContainsString('<p class="ghost"><a class="button ghost"', $this->draft(['type' => 'cta', 'heading' => 'A']));
    }

    /** Kein Baustein behauptet „noch leer“, wenn schon etwas darin steht, und er sagt, was noch fehlt. */
    public function testEditorNeverHidesWhatWasTyped(): void
    {
        $html = $this->draft(['type' => 'files', 'heading' => 'Unterlagen', 'items' => [['label' => 'Preisliste']]]);
        self::assertStringContainsString('Preisliste', $html);
        self::assertStringContainsString('Unterlagen', $html);
        self::assertStringContainsString('data-pick="items.0.file" data-kind="pdf"', $html);
        $html = $this->draft(['type' => 'video', 'title' => 'Rundgang']);
        self::assertStringContainsString('Rundgang', $html);
        self::assertStringContainsString('YouTube oder Vimeo', $html);
        $html = $this->draft(['type' => 'news', 'heading' => 'Neuigkeiten']);
        self::assertStringContainsString('Neuigkeiten', $html);
        self::assertStringContainsString('sobald einer veröffentlicht ist', $html);
        self::assertSame(1, substr_count($this->draft(['type' => 'carousel', 'items' => [[]]]), 'data-edit="heading"'));
        // Alle Einträge gelöscht: Die Überschrift bleibt stehen.
        foreach (['carousel', 'features', 'stats', 'testimonials', 'prices', 'steps', 'team', 'cards', 'faq', 'files'] as $type) {
            self::assertStringContainsString('Unser Titel', $this->draft(['type' => $type, 'heading' => 'Unser Titel', 'items' => []]), $type);
        }
        foreach (['files', 'video', 'news'] as $type) {
            self::assertStringNotContainsString("block-$type", $this->show(['type' => $type] + ($type === 'video' ? ['title' => 'X'] : ['heading' => 'X'])), "$type online");
        }
    }
}
