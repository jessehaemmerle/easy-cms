<?php
namespace EasyCms\Tests;

final class ContactTest extends CmsTestCase
{
    private int $page;

    protected function setUp(): void
    {
        parent::setUp();
        $this->page = $this->app->content()->create('page', 'de', ['title' => 'Schreib uns', 'blocks' => [['type' => 'contact', 'phone' => true]]], $this->admin, [], true)['id'];
        $this->app->settings()->update(['contact_email' => 'chef@example.org'], $this->admin);
    }

    private function form(array $more = [], int $age = 10): array
    {
        return $more + ['page' => $this->page, 'lang' => 'de', 'ts' => $this->app->contact()->stamp(time() - $age), 'name' => 'Grace', 'email' => 'grace@example.net', 'phone' => '', 'message' => "Hallo\nWelt", 'website' => ''];
    }

    private function stored(): int
    {
        return (int) $this->app->db()->val('SELECT COUNT(*) FROM messages');
    }

    public function testMessageIsStoredAndMailed(): void
    {
        $r = $this->req('POST', '/contact-send', $this->form());
        self::assertSame(303, $r->status);
        self::assertSame('/schreib-uns?sent=1#contact', $r->headers['Location']);
        self::assertStringContainsString('Danke', $this->req('GET', '/schreib-uns?sent=1')->body);
        self::assertSame(1, $this->stored());
        $mail = file_get_contents($this->dir . '/data/mail.log');
        self::assertStringContainsString('To: chef@example.org', $mail);
        self::assertStringContainsString('Reply-To: grace@example.net', $mail);
    }

    public function testBadInputShowsFormAgainWithText(): void
    {
        $r = $this->req('POST', '/contact-send', $this->form(['email' => 'kaputt', 'message' => 'Mein <b>langer</b> Text']));
        self::assertSame(422, $r->status);
        self::assertStringContainsString('Mein &lt;b&gt;langer&lt;/b&gt; Text', $r->body);
        self::assertSame(0, $this->stored());
    }

    public function testBotsAreIgnored(): void
    {
        $this->req('POST', '/contact-send', $this->form(['website' => 'http://spam']));
        $this->req('POST', '/contact-send', $this->form([], 0));
        $this->req('POST', '/contact-send', $this->form(['ts' => time() . '.falsch']));
        self::assertSame(0, $this->stored());
    }

    public function testHeaderInjectionIsImpossible(): void
    {
        $this->req('POST', '/contact-send', $this->form(['email' => "a@example.net\r\nBcc: alle@example.net"]));
        $this->req('POST', '/contact-send', $this->form(['name' => "Eve\r\nBcc: alle@example.net"]));
        $mail = (string) @file_get_contents($this->dir . '/data/mail.log');
        self::assertDoesNotMatchRegularExpression('/^Bcc:/m', $mail);
    }

    /** Prüfsummen wie „.e44…“ oder „.0e7…“ dürfen nicht als Exponent einer Zahl gelesen werden. */
    public function testEveryGenuineStampCounts(): void
    {
        $age = new \ReflectionMethod($this->app->contact(), 'age');
        for ($i = 5; $i < 505; $i++) {
            self::assertEqualsWithDelta($i, $age->invoke($this->app->contact(), $this->app->contact()->stamp(time() - $i)), 1);
        }
        self::assertNull($age->invoke($this->app->contact(), (time() - 10) . '.falsch'));
        self::assertNull($age->invoke($this->app->contact(), 'x'));
    }

    public function testTooManyMessagesAreStopped(): void
    {
        for ($i = 0; $i < 8; $i++) {
            $last = $this->req('POST', '/contact-send', $this->form());
        }
        self::assertSame(429, $last->status);
        self::assertSame(5, $this->stored());
        self::assertStringNotContainsString($this->ip, implode(' ', array_column($this->app->db()->all('SELECT key FROM throttle'), 'key')));
    }

    public function testPageWithoutFormTakesNoMessages(): void
    {
        self::assertSame(404, $this->req('POST', '/contact-send', $this->form(['page' => $this->app->content()->home()]))->status);
    }
}
