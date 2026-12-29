<?php
namespace EasyCms\Tests;

use EasyCms\Actor;
use EasyCms\Conflict;
use EasyCms\Forbidden;
use EasyCms\InvalidInput;
use EasyCms\Tools;

final class BlockTypeTest extends CmsTestCase
{
    private const PRICES = [
        'name' => 'Preisliste', 'description' => 'Leistungen mit Preis',
        'fields' => [
            ['name' => 'titel', 'label' => 'Titel', 'type' => 'text'],
            ['name' => 'art', 'label' => 'Art', 'type' => 'select', 'options' => ['schlicht' => 'Schlicht', 'bunt' => 'Bunt']],
            ['name' => 'zeilen', 'label' => 'Zeilen', 'type' => 'items', 'item_label' => 'Zeile', 'fields' => [['name' => 'name', 'label' => 'Name', 'type' => 'text'], ['name' => 'preis', 'label' => 'Preis', 'type' => 'text']]],
        ],
        'html' => '<h2>{{titel}}</h2><ul class="{{art}}">{{#zeilen}}<li>{{name}} <strong>{{preis}}</strong></li>{{/zeilen}}</ul>',
        'css' => 'ul{list-style:none} & strong{color:var(--link)}',
    ];

    private function tools(?Actor $by = null): Tools
    {
        return new Tools($this->app, $by ?? $this->claude);
    }

    /** @return array{0:string,1:array} Art und Seite */
    private function pageWithPrices(array $more = []): array
    {
        $type = $this->tools()->call('save_block_type', $more + self::PRICES)['type'];
        return [$type, $this->tools()->call('create_page', ['title' => 'Preise', 'lang' => 'de', 'blocks' => [['type' => $type, 'titel' => 'Unsere <Preise>', 'zeilen' => [['name' => 'Schnitt', 'preis' => '30 €']]]]])];
    }

    public function testClaudeCreatesAndUsesABlock(): void
    {
        [$type, $page] = $this->pageWithPrices();
        self::assertSame('x_preisliste', $type);
        self::assertArrayHasKey($type, $this->tools()->call('get_site_overview', [])['block_types']);
        $html = $this->req('GET', '/preise')->body;
        self::assertStringContainsString('<h2>Unsere &lt;Preise&gt;</h2><ul class="schlicht"><li>Schnitt <strong>30 €</strong></li></ul>', $html);
        self::assertStringContainsString('.x-preisliste ul{list-style:none}.x-preisliste strong{color:var(--link)}', $html);
        self::assertStringContainsString('class="block block-own x-preisliste"', $html);
        self::assertStringNotContainsString('.x-preisliste', $this->req('GET', '/')->body, 'CSS nur auf Seiten, die den Baustein benutzen');
        self::assertStringNotContainsString('data-edit', $html);
    }

    public function testChangingFieldsKeepsMatchingContent(): void
    {
        [$type, $page] = $this->pageWithPrices();
        $fields = self::PRICES['fields'];
        array_splice($fields, 1, 1, [['name' => 'hinweis', 'label' => 'Hinweis', 'type' => 'textarea']]);
        $r = $this->tools()->call('save_block_type', ['type' => $type, 'fields' => $fields, 'html' => '<h2>{{titel}}</h2><p>{{hinweis}}</p>{{#zeilen}}<p>{{name}}: {{preis}}</p>{{/zeilen}}']);
        self::assertStringContainsString('<p>Schnitt: 30 €</p>', $this->req('GET', '/preise')->body);
        // Der Editor schickt noch das alte Feld: Es fällt still weg, statt das Speichern zu blockieren.
        $block = $this->app->content()->text($page['id'], 'de')['draft']['blocks'][0];
        self::assertArrayNotHasKey('art', $block);
        $this->app->content()->saveDraft($page['id'], 'de', ['title' => 'Preise', 'blocks' => [$block + ['art' => 'bunt']]], $page['version'], $this->admin);
        // Zurücknehmen bringt Felder und Aussehen wieder.
        $this->tools()->call('undo_change', ['change_id' => $r['change_id']]);
        self::assertStringContainsString('<ul class="schlicht"><li>Schnitt', $this->req('GET', '/preise')->body);
    }

    public function testTextNeverTurnsIntoCodeWhenAFieldChangesItsKind(): void
    {
        $f = static fn(string $kind) => ['name' => 'Probe', 'fields' => [['name' => 'a', 'label' => 'A', 'type' => $kind], ['name' => 'b', 'label' => 'B', 'type' => $kind === 'text' ? 'text' : 'link']], 'html' => $kind === 'text' ? '<p>{{a}}{{b}}</p>' : '<div>{{a}}</div><a href="{{b}}">x</a>'];
        $type = $this->tools()->call('save_block_type', $f('text'))['type'];
        $this->tools()->call('create_page', ['title' => 'Probe', 'lang' => 'de', 'blocks' => [['type' => $type, 'a' => '<img src=x onerror=alert(1)><script>1</script>', 'b' => 'javascript:alert(1)']]]);
        $this->tools()->call('save_block_type', ['type' => $type] + $f('richtext'));
        $html = $this->req('GET', '/probe')->body;
        self::assertStringNotContainsString('onerror', $html);
        self::assertStringNotContainsString('javascript:', $html);
    }

    public function testUsedBlocksStayAndDeletionCanBeUndone(): void
    {
        [$type, $page] = $this->pageWithPrices();
        try {
            $this->tools()->call('delete_block_type', ['type' => $type]);
            self::fail('Benutzter Baustein gelöscht');
        } catch (Conflict $e) {
            self::assertStringContainsString('Preise', $e->getMessage());
        }
        $this->tools()->call('update_page', ['id' => $page['id'], 'lang' => 'de', 'version' => $page['version'], 'blocks' => [['type' => 'text', 'text' => 'leer']]]);
        $r = $this->tools()->call('delete_block_type', ['type' => $type]);
        self::assertArrayNotHasKey($type, $this->tools()->call('get_site_overview', [])['block_types']);
        // Eine ältere Seitenfassung mit dem gelöschten Baustein bleibt lesbar und bearbeitbar.
        $old = $this->app->content()->versions($page['id'], 'de');
        $this->app->content()->restore($page['id'], 'de', end($old)['id'], $this->admin);
        self::assertStringContainsString('Schnitt', $this->req('GET', '/preise')->body);
        $this->tools()->call('undo_change', ['change_id' => $r['change_id']]);
        self::assertArrayHasKey($type, $this->tools()->call('get_site_overview', [])['block_types']);
        // Ein neuer Baustein gleichen Namens überschreibt den alten nicht.
        self::assertSame('x_preisliste_2', $this->tools()->call('save_block_type', self::PRICES)['type']);
    }

    public function testCreationOfAUsedBlockCannotBeUndone(): void
    {
        $r = $this->tools()->call('save_block_type', self::PRICES);
        $this->tools()->call('create_page', ['title' => 'P', 'lang' => 'de', 'blocks' => [['type' => 'columns', 'columns' => [[['type' => $r['type']]], []]]]]);
        $this->expectException(Conflict::class);
        $this->tools()->call('undo_change', ['change_id' => $r['change_id']]);
    }

    public function testOnlyAdministratorsChangeBlockTypes(): void
    {
        [$type] = $this->pageWithPrices();
        $editor = $this->addEditor();
        $tools = $this->tools(new Actor($editor->userId, 'editor', 'claude'));
        self::assertSame([], array_intersect(array_column($tools->list(), 'name'), ['save_block_type', 'delete_block_type', 'save_theme', 'delete_theme']));
        $tools->call('create_page', ['title' => 'Vom Redakteur', 'lang' => 'de', 'blocks' => [['type' => $type]]]);
        foreach (['save_block_type' => self::PRICES, 'delete_block_type' => ['type' => $type]] as $name => $args) {
            try {
                $tools->call($name, $args);
                self::fail($name);
            } catch (Forbidden) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testInvalidTypesAreRefused(): void
    {
        $f = static fn(array ...$x) => ['fields' => $x] + self::PRICES;
        foreach ([
            ['name' => ''] + self::PRICES, $f(['name' => 'id', 'label' => 'x', 'type' => 'text']), $f(['name' => 'Titel!', 'label' => 'x', 'type' => 'text']), $f(['name' => 'a', 'label' => 'x', 'type' => 'code']),
            $f(['name' => 'a', 'label' => 'x', 'type' => 'select']), $f(['name' => 'a', 'label' => 'x', 'type' => 'text'], ['name' => 'a', 'label' => 'x', 'type' => 'text']), $f(['name' => 'a', 'label' => 'x', 'type' => 'items', 'fields' => [['name' => 'b', 'label' => 'x', 'type' => 'items', 'fields' => []]]]),
            ['html' => '<p onclick="x">a</p>'] + self::PRICES, ['css' => '</style>'] + self::PRICES, ['type' => 'x_gibtsnicht'] + self::PRICES, ['type' => 'hero'] + self::PRICES,
        ] as $i => $args) {
            try {
                $this->tools()->call('save_block_type', $args);
                self::fail("Fall $i angenommen");
            } catch (InvalidInput|\EasyCms\NotFound $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
    }

    public function testScriptRunsOnlyInAClosedFrame(): void
    {
        $js = 'block.root.append("</script><b>" + block.data.titel)';
        [$type, $page] = $this->pageWithPrices(['name' => 'Rechner', 'js' => $js, 'html' => '<button>{{titel}}</button>']);
        $html = $this->req('GET', '/preise')->body;
        self::assertStringNotContainsString('block.root', $html);
        self::assertMatchesRegularExpression('~<iframe sandbox="allow-scripts" [^>]*src="(/block-frame/\d+/de/b[0-9a-f]{8})"~', $html);
        preg_match('~src="(/block-frame/[^"]+)"~', $html, $m);
        $r = $this->req('GET', $m[1]);
        self::assertSame(200, $r->status);
        $csp = $r->headers['Content-Security-Policy'];
        self::assertStringContainsString('sandbox allow-scripts;', $csp);
        self::assertStringContainsString("default-src 'none'", $csp);
        self::assertStringNotContainsString('allow-same-origin', $csp . $html);
        self::assertSame(2, substr_count($r->body, '</script>'), 'Skript bricht nicht aus seinem Element aus');
        // Nur die öffentliche Fassung ist öffentlich.
        $this->app->content()->unpublish($page['id'], 'de', $this->admin);
        self::assertSame(404, $this->req('GET', $m[1])->status);
        self::assertSame(303, $this->req('GET', "/admin/frame?id={$page['id']}&lang=de&block=" . basename($m[1]))->status);
        $this->login();
        self::assertSame(200, $this->req('GET', "/admin/frame?id={$page['id']}&lang=de&block=" . basename($m[1]))->status);
        self::assertSame(404, $this->req('GET', '/block-frame/1/de/b00000000')->status);
    }

    public function testAdminPageShowsUseAndCode(): void
    {
        $this->pageWithPrices();
        $this->login();
        $html = $this->req('GET', '/admin/blocks')->body;
        self::assertStringContainsString('Preisliste', $html);
        self::assertStringContainsString('Preise', $html);
        self::assertStringContainsString('{{#zeilen}}', $html);
        $this->app->users()->create('Edi', 'edi@example.org', 'editor', 'ein-gutes-passwort', 'de');
        $this->cookies = [];
        $this->login('edi@example.org', 'ein-gutes-passwort');
        self::assertSame(403, $this->req('GET', '/admin/blocks')->status);
    }

    public function testPreviewMarksWhatCanBeWrittenOnThePage(): void
    {
        [, $page] = $this->pageWithPrices();
        $this->login();
        $html = $this->req('GET', "/admin/preview?id={$page['id']}&lang=de")->body;
        self::assertStringContainsString('data-edit="zeilen.0.name"', $html);
        self::assertStringContainsString('data-edit="titel"', $html);
        self::assertStringContainsString('.x-preisliste ul', $html);
    }
}
