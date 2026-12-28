<?php
namespace EasyCms\Tests;

use EasyCms\InvalidInput;
use EasyCms\Media;
use PHPUnit\Framework\Attributes\DataProvider;

final class MediaTest extends CmsTestCase
{
    private function image(int $w = 2000, int $h = 1000, string $type = 'jpeg'): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 200, 80, 40));
        $f = $this->dir . '/bild-' . bin2hex(random_bytes(3));
        ('image' . $type)($im, $f);
        return $f;
    }

    public function testImageIsReencodedWithSmallerSizes(): void
    {
        $id = $this->app->media()->add($this->image(), 'Mein Foto.JPG', $this->admin);
        $m = $this->app->media()->get($id);
        self::assertSame('image', $m['kind']);
        self::assertSame([2000, 1000], [$m['width'], $m['height']]);
        self::assertSame([480, 960, 1600], array_keys($m['variants']));
        foreach ([$m['file'], ...$m['variants']] as $f) {
            self::assertFileExists($this->dir . '/uploads/' . $f);
            self::assertMatchesRegularExpression('~^\d{4}/[a-z0-9-]+\.(webp|jpg|png)$~', $f);
        }
    }

    public function testCodeHiddenInImageIsGone(): void
    {
        $f = $this->image(50, 50);
        file_put_contents($f, '<?php system($_GET[0]); ?>', FILE_APPEND);
        $m = $this->app->media()->get($this->app->media()->add($f, 'bild.php', $this->admin));
        self::assertStringNotContainsString('<?php', file_get_contents($this->dir . '/uploads/' . $m['file']));
        self::assertStringNotContainsString('php', $m['file']);
    }

    public static function bad(): array
    {
        return [['<?php echo 1;', 'a.jpg'], ['<svg xmlns="http://www.w3.org/2000/svg"/>', 'a.svg'], ['<html>', 'a.pdf'], ['', 'leer.png'], ["GIF89a<?php echo 1;", 'a.gif']];
    }

    #[DataProvider('bad')]
    public function testRejectsOtherFiles(string $content, string $name): void
    {
        file_put_contents($this->dir . '/x', $content);
        $this->expectException(InvalidInput::class);
        $this->app->media()->add($this->dir . '/x', $name, $this->admin);
    }

    public function testHugeDimensionsGiveMessageInsteadOfCrash(): void
    {
        // Kopf eines PNG mit 30000 x 30000 Punkten
        $ihdr = 'IHDR' . pack('NNCCCCC', 30000, 30000, 8, 2, 0, 0, 0);
        file_put_contents($this->dir . '/x', "\x89PNG\r\n\x1a\n" . pack('N', 13) . $ihdr . pack('N', crc32($ihdr)));
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageMatches('/groß/');
        $this->app->media()->add($this->dir . '/x', 'riesig.png', $this->admin);
    }

    public function testPdfIsKept(): void
    {
        file_put_contents($this->dir . '/x', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n");
        $m = $this->app->media()->get($this->app->media()->add($this->dir . '/x', 'Preisliste 2026.pdf', $this->admin));
        self::assertSame('pdf', $m['kind']);
        self::assertStringEndsWith('.pdf', $m['file']);
    }

    public function testUsedImagesAreReportedAndDeletionRemovesFiles(): void
    {
        $media = $this->app->media();
        $id = $media->add($this->image(600, 300), 'a.jpg', $this->admin);
        $this->app->content()->create('page', 'de', ['title' => 'Mit Bild', 'blocks' => [['type' => 'gallery', 'images' => [$id]]]], $this->admin, [], true);
        self::assertSame(['Mit Bild'], $media->usedIn($id));
        $file = $this->dir . '/uploads/' . $media->get($id)['file'];
        $media->delete($id, $this->admin);
        self::assertFileDoesNotExist($file);
        self::assertSame(200, $this->req('GET', '/mit-bild')->status);
    }

    public static function urls(): array
    {
        return array_map(fn($u) => [$u], ['http://example.com/a.jpg', 'https://127.0.0.1/a.jpg', 'https://localhost/a.jpg', 'https://169.254.169.254/latest', 'https://[::1]/a.jpg',
            'https://10.0.0.1/a.jpg', 'file:///etc/passwd', 'https://user:pw@example.com/a.jpg', 'https://example.com:8080/a.jpg', 'https://2130706433/a.jpg', 'https://[::ffff:127.0.0.1]/a.jpg', 'gopher://example.com']);
    }

    #[DataProvider('urls')]
    public function testImportRefusesInternalAddresses(string $url): void
    {
        $this->expectException(InvalidInput::class);
        Media::publicTarget($url);
    }

    public function testPublicAddressCheck(): void
    {
        foreach (['8.8.8.8' => true, '192.168.1.1' => false, '100.64.0.1' => false, '0.0.0.0' => false, '2001:4860:4860::8888' => true, 'fd00::1' => false, 'fe80::1' => false, '::ffff:10.0.0.1' => false, '64:ff9b::7f00:1' => false, '2002:7f00:1::' => false] as $ip => $ok) {
            self::assertSame($ok, Media::isPublicIp($ip), $ip);
        }
    }
}
