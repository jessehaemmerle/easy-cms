<?php
namespace EasyCms\Tests;

use EasyCms\Installer;
use EasyCms\InvalidInput;

final class InstallTest extends CmsTestCase
{
    public function testFreshInstallServesHomePage(): void
    {
        $r = $this->req('GET', '/');
        self::assertSame(200, $r->status);
        self::assertStringContainsString('Testseite', $r->body);
    }

    public function testSecondInstallIsRefused(): void
    {
        $this->expectException(\RuntimeException::class);
        (new Installer($this->app))->install(['site_name' => 'x', 'lang' => 'de', 'name' => 'x', 'email' => 'x@example.org', 'password' => 'xxxxxxxxxxxx'], 'https://example.org');
    }

    public function testInstallPageIsGoneAfterInstall(): void
    {
        self::assertSame(404, $this->req('GET', '/install')->status);
        self::assertSame(405, $this->req('POST', '/install', ['name' => 'Eve'])->status);
    }

    public function testUninstalledSiteShowsInstaller(): void
    {
        mkdir($this->dir . '/b/data', 0777, true);
        mkdir($this->dir . '/b/uploads', 0777, true);
        $this->app = new \EasyCms\App(dirname(__DIR__), $this->dir . '/b/data', $this->dir . '/b/uploads');
        self::assertSame(303, $this->req('GET', '/')->status);
        self::assertStringContainsString('name="site_name"', $this->req('GET', '/install')->body);
        $bad = $this->req('POST', '/install', ['site_name' => 'Neu', 'lang' => 'de', 'name' => 'A', 'email' => 'kaputt', 'password' => 'kurz']);
        self::assertSame(422, $bad->status);
        self::assertFileDoesNotExist($this->dir . '/b/data/config.php');
        $ok = $this->req('POST', '/install', ['site_name' => 'Neu', 'lang' => 'en', 'name' => 'A', 'email' => 'a@example.org', 'password' => 'lang-genug-hier', 'locale' => 'en']);
        self::assertSame(303, $ok->status, $ok->body);
        $this->app = new \EasyCms\App(dirname(__DIR__), $this->dir . '/b/data', $this->dir . '/b/uploads'); // nächste Anfrage
        self::assertStringContainsString('<html lang="en"', $this->req('GET', '/')->body);
        self::assertSame(200, $this->req('GET', '/admin')->status, 'nach der Installation direkt angemeldet');
    }

    public function testConfigPrintsNothingAndDatabaseNameIsRandom(): void
    {
        ob_start();
        $config = require $this->dir . '/data/config.php';
        self::assertSame('', ob_get_clean());
        self::assertMatchesRegularExpression('/^cms-[0-9a-f]{32}\.sqlite$/', $config['database']);
        self::assertFileExists($this->dir . '/data/' . $config['database']);
    }

    public function testShortPasswordRejected(): void
    {
        $this->expectException(InvalidInput::class);
        $this->app->users()->create('X', 'x@example.org', 'editor', 'kurz', 'de');
    }
}
