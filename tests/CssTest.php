<?php
namespace EasyCms\Tests;

use EasyCms\Css;
use EasyCms\InvalidInput;
use PHPUnit\Framework\TestCase;

final class CssTest extends TestCase
{
    public function testScopesEverySelector(): void
    {
        self::assertSame('.x a{color:red}.x b,.x c:is(d,e){margin:0}', Css::scope('a{color:red} b, c:is(d,e) { margin:0 }', '.x'));
        self::assertSame('.x{padding:1rem}.x:hover a{color:red}.x>p{margin:0}', Css::scope('&{padding:1rem} &:hover a{color:red} & > p{margin:0}', '.x'));
        self::assertSame('.x body{margin:0}.x :root{--a:1}', Css::scope('body{margin:0} :root{--a:1}', '.x'));
        self::assertSame('@media (max-width:30rem){.x a{color:red}}', Css::scope('@media (max-width:30rem){ a{color:red} }', '.x'));
        self::assertSame('@keyframes auf{from{opacity:0}50.5%{opacity:.5}to{opacity:1}}', Css::scope('@keyframes auf { from{opacity:0} 50.5%{opacity:.5} to{opacity:1} }', '.x'));
        self::assertSame('.x a::before{content:"} b{ /* x */ \2014"}', Css::scope('a::before{content:"} b{ /* x */ \2014"} /* weg */', '.x'));
        self::assertSame('', Css::scope('', '.x'));
    }

    public function testBackgroundPicturesOnlyAsData(): void
    {
        self::assertStringContainsString('url("data:image/svg+xml,%3Csvg%3E")', Css::check('a{background:url("data:image/svg+xml,%3Csvg%3E")}'));
    }

    public function testRefusesBreakoutsAndForeignContent(): void
    {
        foreach ([
            '</style><script>alert(1)</script>', 'a{color:red}}body{display:none}', 'a{color:red', '@import "https://evil.example/x.css";', '@import url(//evil.example);', 'a{background:url(https://evil.example/x.png)}',
            'a{background:url("//evil.example/x")}', 'a{background:u\\72l(//evil.example)}', 'a{background:image-set("https://evil.example/x" 1x)}', 'a{background:-webkit-image-set("//evil.example" 1x)}', '@font-face{font-family:x;src:local(x)}', '@charset "utf-8";',
            '& ~ section{display:none}', '&+section{display:none}', '&.a~b{color:red}', '&:hover + *{color:red}', ':is(&)~*{color:red}', 'a{b{color:red}}', '{color:red}', 'a{content:"x', "a{content:\"x\ny\"}", 'a{color:red}/*', 'a[b{color:red}', '@namespace x url(y);', 'a{src:src("x")}', 'a{behavior:url(x)}',
        ] as $css) {
            try {
                Css::scope($css, '.x');
                self::fail("Angenommen: $css");
            } catch (InvalidInput $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
    }
}
