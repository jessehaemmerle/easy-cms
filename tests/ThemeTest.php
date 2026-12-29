<?php
namespace EasyCms\Tests;

use EasyCms\Actor;
use EasyCms\Conflict;
use EasyCms\Forbidden;
use EasyCms\InvalidInput;
use EasyCms\Theme;
use EasyCms\Tools;

final class ThemeTest extends CmsTestCase
{
    private const FOREST = ['name' => 'Waldrand', 'base' => 'warm', 'accent' => '#2f6b3a', 'colors' => ['bg' => '#f4f7f0', 'soft' => '#e3ebdc', 'text' => '#1c2a1e', 'muted' => '#4b5b4d', 'line' => '#c3cfbd'],
        'font' => 'atkinson', 'heading_font' => 'bricolage', 'corners' => 'large', 'spacing' => 'airy', 'heading_size' => 'large', 'text_size' => 'normal', 'css' => '.site-head{border-bottom:3px dotted var(--accent)}'];

    private function tools(?Actor $by = null): Tools
    {
        return new Tools($this->app, $by ?? $this->claude);
    }

    public function testThemeGoesOnlineOnlyWhenApplied(): void
    {
        $r = $this->tools()->call('save_theme', self::FOREST);
        self::assertSame('t_waldrand', $r['theme']);
        self::assertStringNotContainsString('#f4f7f0', $this->req('GET', '/')->body);
        $this->tools()->call('update_design', ['style' => $r['theme']]);
        $html = $this->req('GET', '/')->body;
        self::assertStringContainsString('--bg:#f4f7f0', $html);
        self::assertStringContainsString('3px dotted', $html);
        self::assertMatchesRegularExpression('/<html[^>]*class="style-warm font-atkinson/', $html);
        self::assertGreaterThan(strpos($html, 'site.css'), strpos($html, '3px dotted'), 'Das Thema gilt nach dem Grundgerüst');
        // Änderungen am aktiven Thema wirken sofort und lassen sich zurücknehmen.
        $c = $this->tools()->call('save_theme', ['theme' => $r['theme'], 'colors' => ['bg' => '#ffffff']]);
        self::assertStringContainsString('--bg:#ffffff', $this->req('GET', '/')->body);
        self::assertStringContainsString('--soft:#e3ebdc', $this->req('GET', '/')->body);
        $this->tools()->call('undo_change', ['change_id' => $c['change_id']]);
        self::assertStringContainsString('--bg:#f4f7f0', $this->req('GET', '/')->body);
        self::assertSame('Waldrand', $this->tools()->call('get_site_overview', [])['own_themes'][0]['name']);
        self::assertSame(self::FOREST['css'], $this->tools()->call('get_theme', ['theme' => $r['theme']])['css']);
    }

    public function testActiveThemeCannotBeDeletedAndDeletedOneCannotReturnThroughUndo(): void
    {
        $t = $this->tools()->call('save_theme', self::FOREST)['theme'];
        $this->tools()->call('update_design', ['style' => $t]);
        try {
            $this->tools()->call('delete_theme', ['theme' => $t]);
            self::fail('Aktives Thema gelöscht');
        } catch (Conflict) {
            $this->addToAssertionCount(1);
        }
        $change = $this->tools()->call('update_design', ['style' => 'klar'])['change_id'];
        $this->tools()->call('delete_theme', ['theme' => $t]);
        $this->expectException(Conflict::class);
        $this->tools()->call('undo_change', ['change_id' => $change]);
    }

    public function testUnreadableOrDangerousThemesAreRefused(): void
    {
        foreach ([
            '/2,3:1|1,\d:1/' => ['colors' => ['text' => '#cccccc'] + self::FOREST['colors']], '/:1/' => ['colors' => ['muted' => '#b8c4b4'] + self::FOREST['colors']],
            '/bg|Farbe/' => ['colors' => ['bg' => 'red']], '/css|CSS/i' => ['css' => '@import "//evil.example";'], '/text/' => ['css' => ':root{--text:#fff}'], '/./' => ['font' => 'comic-sans'], '/Name/' => ['name' => ' '],
        ] as $says => $bad) {
            try {
                $this->tools()->call('save_theme', $bad + self::FOREST);
                self::fail("Angenommen: $says");
            } catch (InvalidInput $e) {
                self::assertMatchesRegularExpression($says, $e->getMessage());
            }
        }
    }

    public function testEditorsUseButDoNotChangeThemes(): void
    {
        $e = $this->addEditor();
        $this->expectException(Forbidden::class);
        $this->tools(new Actor($e->userId, 'editor', 'claude'))->call('save_theme', self::FOREST);
    }

    public function testThemeByHand(): void
    {
        $this->login();
        $csrf = $this->csrf();
        $r = $this->req('POST', '/admin/theme/new', ['_csrf' => $csrf]);
        self::assertMatchesRegularExpression('~/admin/theme\?theme=(t_[a-z_0-9]+)$~', $r->headers['Location']);
        $key = substr(strrchr($r->headers['Location'], '='), 1);
        self::assertSame(200, $this->req('GET', "/admin/theme?theme=$key")->status);
        $form = ['_csrf' => $csrf, 'theme' => $key] + self::FOREST;
        unset($form['css']);
        $this->req('POST', '/admin/theme', $form);
        self::assertSame('Waldrand', $this->app->custom()->theme($key)['name']);
        self::assertStringContainsString('--bg:#f4f7f0', $this->req('GET', '/admin/preview?id=1&design=' . $key)->body);
        self::assertStringNotContainsString('--bg:#f4f7f0', $this->req('GET', '/')->body);
        self::assertStringContainsString('Waldrand', $this->req('GET', '/admin/design')->body);
        $this->req('POST', '/admin/design', ['_csrf' => $csrf, 'style' => $key, 'logo' => '']);
        self::assertStringContainsString('--bg:#f4f7f0', $this->req('GET', '/')->body);
        // Eine schlechte Farbe kommt mit Erklärung und den eingegebenen Werten zurück.
        $r = $this->req('POST', '/admin/theme', ['name' => 'Bleich', 'colors' => ['text' => '#dddddd'] + self::FOREST['colors']] + $form);
        self::assertSame(422, $r->status);
        self::assertStringContainsString('Bleich', $r->body);
    }

    public function testBuiltInStylesLookAsBefore(): void
    {
        foreach (['klar' => '#ffffff', 'warm' => '#fff7f3', 'magazin' => '#ffffff', 'nacht' => '#171b2e'] as $style => $bg) {
            self::assertSame($bg, Theme::palette($style, '#1f6f5c')['bg']);
        }
    }
}
