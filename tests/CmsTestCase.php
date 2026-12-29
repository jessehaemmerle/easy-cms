<?php
namespace EasyCms\Tests;

use EasyCms\Actor;
use EasyCms\App;
use EasyCms\Installer;
use EasyCms\Request;
use EasyCms\Response;
use PHPUnit\Framework\TestCase;

/** Jeder Test bekommt eine frische Installation in einem eigenen Ordner. */
abstract class CmsTestCase extends TestCase
{
    protected string $dir;
    protected App $app;
    protected Actor $admin;
    protected Actor $claude;
    /** @var array<string,string> */
    protected array $cookies = [];
    protected string $ip = '203.0.113.5';

    protected function setUp(): void
    {
        \EasyCms\I18n::setLocale('de'); // andere Tests stellen auf Englisch um
        $this->dir = sys_get_temp_dir() . '/easycms-' . bin2hex(random_bytes(6));
        mkdir($this->dir . '/data', 0777, true);
        mkdir($this->dir . '/uploads', 0777, true);
        $this->app = $this->newApp();
        (new Installer($this->app))->install([
            'site_name' => 'Testseite', 'lang' => 'de', 'name' => 'Ada', 'email' => 'ada@example.org',
            'password' => 'korrekt-pferd-batterie', 'locale' => 'de', 'mailer' => 'log',
        ], 'https://example.org');
        $this->app = $this->newApp();
        $this->admin = new Actor(1, 'admin', 'hand');
        $this->claude = new Actor(1, 'admin', 'claude');
    }

    protected function tearDown(): void
    {
        \EasyCms\Blocks::source(null);
        unset($this->app);
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    protected function newApp(): App
    {
        return new App(dirname(__DIR__), $this->dir . '/data', $this->dir . '/uploads');
    }

    protected function doc(string $title, string $text = 'Hallo', array $more = []): array
    {
        return $more + ['title' => $title, 'blocks' => [['type' => 'text', 'text' => "<p>$text</p>"]]];
    }

    /** @param array<string,mixed> $post */
    protected function req(string $method, string $url, array $post = [], array $headers = [], string $body = '', array $files = []): Response
    {
        $parts = parse_url($url);
        parse_str($parts['query'] ?? '', $query);
        if ($method === 'POST' && !isset($headers['origin'])) {
            $headers['origin'] = 'https://example.org';
        }
        array_walk_recursive($post, function (&$v) { $v = (string) $v; });
        $r = $this->app->handle(new Request($method, $parts['path'], $query, $post, array_filter($headers, fn($h) => $h !== ''),
            $this->cookies, $body, $files, $this->ip, 'https', 'example.org', ''));
        foreach ($r->cookies as $name => $c) {
            if ($c['value'] === '') { unset($this->cookies[$name]); } else { $this->cookies[$name] = $c['value']; }
        }
        return $r;
    }

    protected function login(string $email = 'ada@example.org', string $password = 'korrekt-pferd-batterie'): void
    {
        $r = $this->req('POST', '/admin/login', ['email' => $email, 'password' => $password]);
        self::assertSame(303, $r->status, $r->body);
    }

    protected function csrf(): string
    {
        $r = $this->req('GET', '/admin/profile');
        self::assertMatchesRegularExpression('/name="_csrf" value="([^"]+)"/', $r->body);
        preg_match('/name="_csrf" value="([^"]+)"/', $r->body, $m);
        return $m[1];
    }

    protected function addEditor(): Actor
    {
        $id = $this->app->users()->create('Edi', 'edi@example.org', 'editor', 'ein-gutes-passwort', 'de');
        return new Actor($id, 'editor', 'hand');
    }
}
