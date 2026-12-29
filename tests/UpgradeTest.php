<?php
namespace EasyCms\Tests;

use EasyCms\Content;

final class UpgradeTest extends CmsTestCase
{
    /** Eine Installation von 1.0.0 hat die neuen Tabellen nicht. */
    public function testDatabaseOfVersion100UpdatesItself(): void
    {
        $c = $this->app->content();
        $id = $c->create('page', 'de', $this->doc('Bestand', 'Alter Inhalt'), $this->admin, ['nav' => 'main'], true)['id'];
        $this->app->db()->run('DROP TABLE custom');
        $this->app->db()->run('PRAGMA user_version = 1');
        $this->app = $this->newApp();
        self::assertStringContainsString('Alter Inhalt', $this->req('GET', '/bestand')->body);
        self::assertSame('live', Content::status($this->app->content()->text($id, 'de')));
        self::assertSame(2, $this->app->db()->val('PRAGMA user_version'));
        self::assertSame([], $this->app->custom()->all('theme'));
        $this->login();
        self::assertSame(200, $this->req('GET', '/admin/design')->status);
    }
}
