<?php
namespace EasyCms\Tests;

use EasyCms\Blocks;
use EasyCms\InvalidInput;
use PHPUnit\Framework\TestCase;

final class BlocksTest extends TestCase
{
    public function testFillsDefaultsAndIds(): void
    {
        [$b] = Blocks::normalize([['type' => 'hero', 'heading' => 'Hallo']]);
        self::assertSame('Hallo', $b['heading']);
        self::assertSame('', $b['text']);
        self::assertMatchesRegularExpression('/^b[0-9a-f]{8}$/', $b['id']);
    }

    public function testKeepsIdsAndMakesDuplicatesUnique(): void
    {
        $b = Blocks::normalize([['id' => 'b12345678', 'type' => 'divider'], ['id' => 'b12345678', 'type' => 'divider']]);
        self::assertSame('b12345678', $b[0]['id']);
        self::assertNotSame('b12345678', $b[1]['id']);
    }

    public function testSanitizesNestedRichText(): void
    {
        [$b] = Blocks::normalize([['type' => 'faq', 'items' => [['question' => 'Wann?', 'answer' => '<p onclick=x>Jetzt</p><script>1</script>']]]]);
        self::assertSame('<p>Jetzt</p>', $b['items'][0]['answer']);
    }

    public function testRejects(): void
    {
        $bad = [
            [['type' => 'gibtsnicht']],
            [['type' => 'text', 'txt' => 'Tippfehler']],
            [['type' => 'hero', 'heading' => ['array']]],
            [['type' => 'cta', 'heading' => 'x', 'button_link' => 'javascript:alert(1)']],
            [['type' => 'image_text', 'image_side' => 'oben']],
            ['kein array'],
        ];
        foreach ($bad as $i => $blocks) {
            try {
                Blocks::normalize($blocks);
                self::fail("Fall $i wurde angenommen");
            } catch (InvalidInput $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
    }

    public function testVideoAcceptsUsualAddresses(): void
    {
        foreach (['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=3', 'https://youtu.be/dQw4w9WgXcQ', 'https://www.youtube.com/shorts/dQw4w9WgXcQ'] as $u) {
            self::assertSame(['youtube', 'dQw4w9WgXcQ'], Blocks::video($u));
        }
        self::assertSame(['vimeo', '123456'], Blocks::video('https://vimeo.com/123456'));
        self::assertNull(Blocks::video('https://evil.example/youtube.com/watch?v=dQw4w9WgXcQ'));
    }

    public function testEveryTypeNormalizesFromDefaults(): void
    {
        foreach (array_keys(Blocks::schema()) as $type) {
            self::assertCount(1, Blocks::normalize([['type' => $type]]), $type);
        }
    }
}
