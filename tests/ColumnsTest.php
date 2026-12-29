<?php
namespace EasyCms\Tests;

use EasyCms\Blocks;
use EasyCms\InvalidInput;
use EasyCms\Tools;

final class ColumnsTest extends CmsTestCase
{
    private function columns(array ...$cols): array
    {
        return ['type' => 'columns', 'columns' => $cols];
    }

    public function testNormalizesNestedBlocks(): void
    {
        [$b] = Blocks::normalize([$this->columns([['type' => 'text', 'text' => '<p onclick=x>Links</p>']], [])]);
        self::assertSame('equal', $b['layout']);
        self::assertSame('<p>Links</p>', $b['columns'][0][0]['text']);
        self::assertMatchesRegularExpression('/^b[0-9a-f]{8}$/', $b['columns'][0][0]['id']);
        self::assertSame([], $b['columns'][1]);
    }

    public function testIdsAreUniqueOnTheWholePage(): void
    {
        $same = ['id' => 'b12345678', 'type' => 'divider'];
        $b = Blocks::normalize([$same, $this->columns([$same], [$same])]);
        self::assertCount(3, array_unique([$b[0]['id'], $b[1]['columns'][0][0]['id'], $b[1]['columns'][1][0]['id']]));
    }

    public function testWhatDoesNotBelongInColumnsIsRefused(): void
    {
        foreach ([
            [$this->columns([['type' => 'hero']], [])], [$this->columns([$this->columns([], [])], [])], [$this->columns([])], [$this->columns([], [], [], [], [])],
            [['type' => 'columns', 'columns' => 'nein']], [['type' => 'columns', 'columns' => ['nein', 'nein']]], [$this->columns(array_fill(0, 101, ['type' => 'divider']), [])],
        ] as $i => $blocks) {
            try {
                Blocks::normalize($blocks);
                self::fail("Fall $i wurde angenommen");
            } catch (InvalidInput $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
        self::assertCount(2, Blocks::normalize([['type' => 'columns']])[0]['columns']);
    }

    public function testRendersAndCountsImagesInside(): void
    {
        $this->app->content()->create('page', 'de', ['title' => 'Zwei Spalten', 'blocks' => [$this->columns([['type' => 'text', 'text' => '<p>Links</p>']], [['type' => 'contact', 'heading' => 'Rechts']])]], $this->admin, [], true);
        $html = $this->req('GET', '/zwei-spalten')->body;
        self::assertMatchesRegularExpression('~block-columns is-equal cols-2"><div class="col"><section class="block block-text">.*Links.*</section></div><div class="col"><section class="block block-contact"~s', $html);
        self::assertStringNotContainsString('data-block', $html);
        self::assertSame([7], Blocks::mediaIds([$this->columns([['type' => 'image', 'image' => 7]], [])]));
        // Das Formular in der Spalte nimmt Nachrichten an.
        preg_match('/name="page" value="(\d+)"/', $html, $page);
        preg_match('/name="ts" value="([^"]+)"/', $html, $ts);
        $r = $this->req('POST', '/contact-send', ['page' => $page[1], 'lang' => 'de', 'ts' => $ts[1], 'name' => 'Eva', 'email' => 'eva@example.org', 'message' => 'Hallo', 'website' => '']);
        self::assertNotSame(404, $r->status);
    }

    public function testClaudeChangesSingleBlocksInColumns(): void
    {
        $tools = new Tools($this->app, $this->claude);
        $r = $tools->call('create_page', ['title' => 'Spalten', 'lang' => 'de', 'blocks' => [['type' => 'divider'], $this->columns([['type' => 'text', 'text' => 'A']], [['type' => 'text', 'text' => 'B']])]]);
        $doc = $tools->call('get_page', ['id' => $r['id'], 'lang' => 'de'])['draft'];
        [$line, $cols] = $doc['blocks'];
        [$a, $b] = [$cols['columns'][0][0]['id'], $cols['columns'][1][0]['id']];
        $r = $tools->call('update_page', ['id' => $r['id'], 'lang' => 'de', 'version' => $r['version'], 'block_changes' => [
            ['action' => 'update', 'block_id' => $a, 'data' => ['text' => 'A neu']],
            ['action' => 'move', 'block_id' => $line['id'], 'after' => $b],
            ['action' => 'add', 'into' => $cols['id'], 'column' => 1, 'after' => 'start', 'data' => ['type' => 'quote', 'text' => 'Oben']],
            ['action' => 'add', 'into' => $cols['id'], 'column' => 2, 'data' => ['type' => 'quote', 'text' => 'Unten']],
        ]]);
        $page = $tools->call('get_page', ['id' => $r['id'], 'lang' => 'de', 'block_ids' => [$a]]);
        self::assertSame([$a], array_column($page['draft']['blocks'], 'id'));
        $blocks = $tools->call('get_page', ['id' => $r['id'], 'lang' => 'de'])['draft']['blocks'];
        self::assertCount(1, $blocks);
        self::assertSame(['quote', 'text'], array_column($blocks[0]['columns'][0], 'type'));
        self::assertSame('<p>A neu</p>', $blocks[0]['columns'][0][1]['text']);
        self::assertSame(['text', 'divider', 'quote'], array_column($blocks[0]['columns'][1], 'type'));
        // Ein Baustein lässt sich nicht in sich selbst verschieben.
        $this->expectException(InvalidInput::class);
        $tools->call('update_page', ['id' => $r['id'], 'lang' => 'de', 'version' => $r['version'], 'block_changes' => [['action' => 'move', 'block_id' => $cols['id'], 'into' => $cols['id'], 'column' => 1]]]);
    }
}
