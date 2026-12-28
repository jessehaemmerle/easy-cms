<?php
namespace EasyCms\Tests;

use EasyCms\Actor;
use EasyCms\Response;

final class McpTest extends CmsTestCase
{
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = $this->connect(1);
    }

    private function connect(int $user): string
    {
        $db = $this->app->db();
        $db->run("INSERT OR IGNORE INTO oauth_clients (id, name, redirect_uris, created_at) VALUES ('c', 'Claude', '[]', 1)");
        return $this->app->oauth()->issue($db->insert('oauth_grants', ['client_id' => 'c', 'user_id' => $user, 'created_at' => time()]))['access_token'];
    }

    private function rpc(array $msg, array $headers = []): Response
    {
        return $this->req('POST', '/mcp', [], $headers + ['authorization' => "Bearer {$this->token}", 'origin' => '', 'content-type' => 'application/json', 'accept' => 'application/json, text/event-stream'], json_encode($msg));
    }

    /** @return array<string,mixed> */
    private function call(string $tool, array $args = [], bool $error = false): array
    {
        $r = $this->rpc(['jsonrpc' => '2.0', 'id' => 7, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $args]]);
        self::assertSame(200, $r->status, $r->body);
        $j = json_decode($r->body, true);
        self::assertArrayHasKey('result', $j, $r->body);
        self::assertSame($error, $j['result']['isError'] ?? false, $r->body);
        $text = $j['result']['content'][0]['text'];
        return $error ? ['error' => $text] : json_decode($text, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testHandshake(): void
    {
        $r = json_decode($this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-11-25', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'x', 'version' => '1']]])->body, true);
        self::assertSame('2025-11-25', $r['result']['protocolVersion']);
        self::assertArrayHasKey('tools', $r['result']['capabilities']);
        $r = json_decode($this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '1999-01-01']])->body, true);
        self::assertSame('2025-11-25', $r['result']['protocolVersion']);
        $n = $this->rpc(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);
        self::assertSame([202, ''], [$n->status, $n->body]);
        self::assertSame(405, $this->req('GET', '/mcp', [], ['authorization' => "Bearer {$this->token}"])->status);
        self::assertSame(400, $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], ['mcp-protocol-version' => '2026-07-28'])->status);
        self::assertSame(403, $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], ['origin' => 'https://evil.example'])->status);
        self::assertSame(-32601, json_decode($this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'gibt/esnicht'])->body, true)['error']['code']);
        self::assertSame(-32700, json_decode($this->req('POST', '/mcp', [], ['authorization' => "Bearer {$this->token}", 'origin' => ''], '{kaputt')->body, true)['error']['code']);
    }

    public function testToolListIsWellFormed(): void
    {
        $r = $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);
        $tools = json_decode($r->body)->result->tools;
        self::assertGreaterThan(12, count($tools));
        foreach ($tools as $t) {
            self::assertMatchesRegularExpression('/^[a-z_]{3,64}$/', $t->name);
            self::assertSame('object', $t->inputSchema->type);
            self::assertIsObject($t->inputSchema->properties);
            self::assertIsBool($t->annotations->readOnlyHint);
            self::assertNotSame('', $t->annotations->title);
        }
    }

    public function testCreateEditAndUndo(): void
    {
        $p = $this->call('create_page', ['title' => 'Öffnungszeiten', 'lang' => 'de', 'nav' => 'main', 'blocks' => [['type' => 'text', 'text' => '<p>Mo–Fr 9–17 Uhr</p>'], ['type' => 'divider']]]);
        self::assertTrue($p['published']);
        self::assertSame('https://example.org/oeffnungszeiten', $p['url']);
        self::assertStringContainsString('9–17', $this->req('GET', '/oeffnungszeiten')->body);

        $page = $this->call('get_page', ['id' => $p['id'], 'lang' => 'de']);
        $block = $page['draft']['blocks'][0]['id'];
        $e = $this->call('update_page', ['id' => $p['id'], 'lang' => 'de', 'version' => $page['version'], 'block_changes' => [
            ['action' => 'update', 'block_id' => $block, 'data' => ['text' => '<p>Mo–Fr 8–18 Uhr</p>']],
            ['action' => 'add', 'after' => $block, 'data' => ['type' => 'quote', 'text' => 'Toll']],
            ['action' => 'remove', 'block_id' => $page['draft']['blocks'][1]['id']],
        ]]);
        self::assertTrue($e['published']);
        $html = $this->req('GET', '/oeffnungszeiten')->body;
        self::assertStringContainsString('8–18', $html);
        self::assertStringContainsString('Toll', $html);
        self::assertSame(['text', 'quote'], array_column($this->call('get_page', ['id' => $p['id'], 'lang' => 'de'])['draft']['blocks'], 'type'));

        $this->call('undo_change', ['change_id' => $e['change_id']]);
        self::assertStringContainsString('9–17', $this->req('GET', '/oeffnungszeiten')->body);
    }

    public function testStaleVersionIsRefused(): void
    {
        $p = $this->call('create_page', ['title' => 'X', 'lang' => 'de', 'blocks' => []]);
        $this->call('update_page', ['id' => $p['id'], 'lang' => 'de', 'version' => 1, 'title' => 'Y']);
        $this->call('update_page', ['id' => $p['id'], 'lang' => 'de', 'version' => 1, 'title' => 'Z'], true);
    }

    public function testHumanDraftIsProtected(): void
    {
        $c = $this->app->content();
        $id = $c->create('page', 'de', $this->doc('Preise', 'alt'), $this->admin, [], true)['id'];
        $c->saveDraft($id, 'de', $this->doc('Preise', 'halbfertig'), 1, $this->admin);
        $page = $this->call('get_page', ['id' => $id, 'lang' => 'de']);
        self::assertTrue($page['has_unfinished_human_draft']);
        $r = $this->call('update_page', ['id' => $id, 'lang' => 'de', 'version' => $page['version'], 'title' => 'Preise 2027']);
        self::assertFalse($r['published']);
        self::assertStringContainsString('include_unfinished_draft', $r['note']);
        self::assertStringNotContainsString('halbfertig', $this->req('GET', '/preise')->body);
        $this->call('publish_page', ['id' => $id, 'lang' => 'de'], true);
        $this->call('publish_page', ['id' => $id, 'lang' => 'de', 'include_unfinished_draft' => true]);
        self::assertStringContainsString('Preise 2027', $this->req('GET', '/preise')->body);
    }

    public function testOtherTools(): void
    {
        $o = $this->call('get_site_overview');
        self::assertSame('Testseite', $o['site_name']['de']);
        self::assertArrayHasKey('hero', $o['block_types']);
        self::assertStringNotContainsString('ada@example.org', json_encode($o), 'keine E-Mail-Adressen');

        $a = $this->call('create_page', ['title' => 'Eltern', 'lang' => 'de', 'blocks' => []])['id'];
        $b = $this->call('create_page', ['title' => 'Kind', 'lang' => 'de', 'blocks' => [], 'publish' => false])['id'];
        self::assertSame(404, $this->req('GET', '/kind')->status);
        $this->call('arrange_page', ['id' => $b, 'parent_id' => $a, 'nav' => 'main']);
        $this->call('publish_page', ['id' => $b, 'lang' => 'de']);
        $this->call('unpublish_page', ['id' => $b, 'lang' => 'de']);
        self::assertSame(404, $this->req('GET', '/kind')->status);
        $this->call('trash_page', ['id' => $b]);
        $this->call('get_page', ['id' => $b, 'lang' => 'de'], true);
        $this->call('restore_from_trash', ['id' => $b]);

        $this->call('update_page', ['id' => $a, 'lang' => 'de', 'version' => 1, 'title' => 'Eltern neu']);
        $v = $this->call('list_versions', ['id' => $a, 'lang' => 'de'])['versions'];
        self::assertCount(2, $v);
        $this->call('restore_version', ['id' => $a, 'lang' => 'de', 'version_id' => $v[1]['version_id']]);
        self::assertStringContainsString('<h1>Eltern</h1>', $this->req('GET', '/eltern')->body);

        $this->call('update_site_settings', ['site_name' => ['de' => 'Bäckerei Huber']]);
        $this->call('update_design', ['accent' => '#aa3311', 'style' => 'warm']);
        self::assertSame('warm', $this->app->settings()->get('design')['style']);
        $this->app->settings()->update(['langs' => ['de', 'en']], $this->admin);
        $t = $this->call('add_translation', ['id' => $a, 'lang' => 'en', 'title' => 'Parents', 'blocks' => []]);
        self::assertSame('https://example.org/en/parents', $t['url']);

        $post = $this->call('create_page', ['type' => 'post', 'title' => 'Neu im Laden', 'lang' => 'de', 'date' => '2026-12-01', 'blocks' => []]);
        self::assertSame('https://example.org/news/neu-im-laden', $post['url']);

        $im = $this->dir . '/x.png';
        imagepng(imagecreatetruecolor(30, 30), $im);
        $m = $this->app->media()->add($im, 'Laden.png', $this->admin);
        self::assertSame($m, $this->call('list_media')['media'][0]['id']);
        $this->call('set_image_alt', ['id' => $m, 'alt' => ['de' => 'Unser Laden von außen']]);
        self::assertSame('Unser Laden von außen', $this->app->media()->get($m)['alt']['de']);
        $this->call('import_image', ['url' => 'https://127.0.0.1/x.png'], true);
        $this->call('update_page', ['id' => $a, 'lang' => 'de', 'version' => 3, 'blocks' => [['type' => 'image', 'image' => 999]]], true);
    }

    public function testInvalidInputIsReportedNotFatal(): void
    {
        $bad = [
            ['create_page', []], ['create_page', ['title' => ['x'], 'lang' => 'de', 'blocks' => []]], ['create_page', ['title' => 'x', 'lang' => 'xx', 'blocks' => []]],
            ['create_page', ['title' => 'x', 'lang' => 'de', 'blocks' => 'text']], ['create_page', ['title' => 'x', 'lang' => 'de', 'blocks' => [], 'admin' => true]],
            ['get_page', ['id' => 'abc', 'lang' => 'de']], ['get_page', ['id' => 99999, 'lang' => 'de']], ['undo_change', ['change_id' => 99999]],
            ['update_page', ['id' => 1, 'lang' => 'de', 'version' => 1, 'block_changes' => [['action' => 'explodieren']]]],
            ['update_page', ['id' => 1, 'lang' => 'de', 'version' => 1, 'block_changes' => [['action' => 'remove', 'block_id' => 'b00000000']]]],
            ['update_site_settings', ['contact_email' => 'eve@example.org']],
        ];
        foreach ($bad as [$tool, $args]) {
            self::assertNotSame('', $this->call($tool, $args, true)['error'], $tool . json_encode($args));
        }
        $r = json_decode($this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'delete_everything']])->body, true);
        self::assertSame(-32602, $r['error']['code']);
    }

    public function testEditorRightsApplyThroughClaude(): void
    {
        $change = $this->call('update_design', ['accent' => '#aa3311'])['change_id'];
        $this->token = $this->connect($this->addEditor()->userId);
        $this->call('update_site_settings', ['site_name' => ['de' => 'Gekapert']], true);
        $this->call('update_design', ['accent' => '#000000'], true);
        $this->call('undo_change', ['change_id' => $change], true);
        $this->call('create_page', ['title' => 'Darf ich', 'lang' => 'de', 'blocks' => []]);
        $names = array_column(json_decode($this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->body, true)['result']['tools'], 'name');
        self::assertNotContains('update_design', $names);
        self::assertContains('create_page', $names);
    }

    public function testClaudeCannotReachMessages(): void
    {
        $this->app->db()->insert('messages', ['name' => 'Geheim', 'email' => 'geheim@example.net', 'message' => 'Privat', 'page' => '/', 'created_at' => time()]);
        $all = json_encode([$this->call('get_site_overview'), $this->call('get_page', ['id' => 1, 'lang' => 'de']), json_decode($this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->body)]);
        self::assertStringNotContainsString('Geheim', $all);
    }

    public function testRestoredHumanDraftIsNotReportedAsPublished(): void
    {
        $c = $this->app->content();
        $p = $c->create('page', 'de', $this->doc('Alt'), $this->admin, [], true);
        $v = $c->saveDraft($p['id'], 'de', $this->doc('Von Hand'), $p['version'], $this->admin);
        $c->edit($p['id'], 'de', $this->doc('Claude'), $v, $this->claude, false);
        $keep = $this->call('list_versions', ['id' => $p['id'], 'lang' => 'de'])['versions'][0];
        self::assertTrue($keep['unpublished_draft']);
        $r = $this->call('restore_version', ['id' => $p['id'], 'lang' => 'de', 'version_id' => $keep['version_id'], 'include_unfinished_draft' => true]);
        self::assertSame([false, 'changed'], [$r['published'], $r['status']]);
    }
}
