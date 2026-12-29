<?php
namespace EasyCms\Tests;

use EasyCms\Html;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HtmlTest extends TestCase
{
    public static function cases(): array
    {
        return [
            'umlaute' => ['<p>Größe &amp; „Maß“ 😀</p>', '<p>Größe &amp; „Maß“ 😀</p>'],
            'script' => ['<p>a</p><script>alert(1)</script>', '<p>a</p>'],
            'style' => ['<style>p{}</style><p style="color:red">a</p>', '<p>a</p>'],
            'onclick' => ['<p onclick="x()">a</p>', '<p>a</p>'],
            'javascript' => ['<a href="javascript:alert(1)">a</a>', '<p>a</p>'],
            'javascript getarnt' => ["<p><a href=\"java\nscript:alert(1)\">a</a></p>", '<p>a</p>'],
            'data' => ['<p><a href="data:text/html,x">a</a></p>', '<p>a</p>'],
            'protokollrelativ' => ['<p><a href="//evil.example">a</a></p>', '<p>a</p>'],
            'extern' => ['<p><a href="https://example.org/?a=1&amp;b=2" target="_blank">a</a></p>', '<p><a href="https://example.org/?a=1&amp;b=2">a</a></p>'],
            'seite' => ['<p><a href="page:12">a</a></p>', '<p><a href="page:12">a</a></p>'],
            'b und i' => ['<p><b>a</b><i>b</i></p>', '<p><strong>a</strong><em>b</em></p>'],
            'div wird absatz' => ['<div>a</div><div>b</div>', '<p>a</p><p>b</p>'],
            'loser text' => ['nur <b>Text</b>', '<p>nur <strong>Text</strong></p>'],
            'h1 wird h2' => ['<h1>a</h1>', '<h2>a</h2>'],
            'svg' => ['<svg><script>1</script><a xlink:href="javascript:1">x</a></svg><p>b</p>', '<p>b</p>'],
            'kommentar' => ['<p>a<!-- x --></p>', '<p>a</p>'],
            'liste' => ['<ul><li>a</li><li>b</li></ul>', '<ul><li>a</li><li>b</li></ul>'],
            'tabelle' => ['<table><tr><th>Mo</th><td>9–17</td></tr></table>', '<table><tbody><tr><th>Mo</th><td>9–17</td></tr></tbody></table>'],
            'absätze in zelle' => ['<table><tr><td><p>a</p><p>b</p></td><td>c</td></tr></table>', '<table><tbody><tr><td>a<br>b</td><td>c</td></tr></tbody></table>'],
            'liste in zelle' => ['<table><tr><td><ul><li>a</li><li>b</li></ul></td></tr></table>', '<table><tbody><tr><td>a<br>b</td></tr></tbody></table>'],
            'absätze in liste' => ['<ul><li><p>a</p><p>b</p></li><li><p>c</p></li></ul>', '<ul><li>a<br>b</li><li>c</li></ul>'],
            'absätze in einem link' => ['<ul><li><a href="https://a.at"><p>x</p><p>y</p></a></li></ul>', '<ul><li><a href="https://a.at">x<br>y</a></li></ul>'],
            'tabelle in zelle' => ['<table><tr><td>x<table><tr><td>a</td><td>b</td></tr></table></td></tr><tr><td>y</td></tr></table>', '<table><tbody><tr><td>x<br>a<br>b</td></tr><tr><td>y</td></tr></tbody></table>'],
            'spitze klammer' => ['<p>1 &lt; 2</p>', '<p>1 &lt; 2</p>'],
            'leer' => ['', ''],
            'leerer absatz' => ['<p><br></p><p>&nbsp;</p>', ''],
        ];
    }

    #[DataProvider('cases')]
    public function testClean(string $in, string $out): void
    {
        self::assertSame($out, Html::clean($in));
        self::assertSame($out, Html::clean(Html::clean($in)), 'zweimal reinigen ändert nichts');
    }
}
