<?php
namespace EasyCms\Tests;

use EasyCms\InvalidInput;
use EasyCms\Template;
use PHPUnit\Framework\TestCase;

final class TemplateTest extends TestCase
{
    private const FIELDS = [
        'titel' => ['type' => 'text'], 'text' => ['type' => 'richtext'], 'lang' => ['type' => 'textarea'], 'ziel' => ['type' => 'link'], 'bild' => ['type' => 'image'], 'bilder' => ['type' => 'images'],
        'gross' => ['type' => 'bool'], 'art' => ['type' => 'select', 'options' => ['a' => 'A', 'b' => 'B']],
        'zeilen' => ['type' => 'items', 'fields' => ['name' => ['type' => 'text'], 'preis' => ['type' => 'text']]],
    ];

    private function render(string $html, array $data = [], bool $script = false, bool $edit = false): string
    {
        Template::check($html, self::FIELDS, $script);
        return Template::render($html, self::FIELDS, $data + ['titel' => '', 'text' => '', 'lang' => '', 'ziel' => '', 'bild' => null, 'bilder' => [], 'gross' => false, 'art' => 'a', 'zeilen' => []], $script, [
            'image' => static fn(?int $id, string $class, string $path) => $id ? "<img src=\"/u/$id\"" . ($class !== '' ? " class=\"$class\"" : '') . '>' : '',
            'href' => static fn(string $l) => $l === '' ? null : (str_starts_with($l, 'page:') ? '/seite' : $l),
            'rich' => static fn(string $h) => $h, 'file' => static fn(?int $id) => null, 'video' => static fn(string $u) => '',
            'edit' => $edit ? static fn(string $path) => " data-edit=\"$path\"" : null,
        ]);
    }

    public function testInsertsEscapesRepeatsAndDecides(): void
    {
        self::assertSame('<h3>&lt;b&gt;&amp;</h3>', $this->render('<h3>{{titel}}</h3>', ['titel' => '<b>&']));
        self::assertSame('<ul><li>Brot <em>3 €</em></li><li>Ei <em>1 €</em></li></ul>',
            $this->render('<ul>{{#zeilen}}<li>{{name}} <em>{{preis}}</em></li>{{/zeilen}}</ul>', ['zeilen' => [['name' => 'Brot', 'preis' => '3 €'], ['name' => 'Ei', 'preis' => '1 €']]]));
        self::assertSame('<p>ja</p>', $this->render('{{#gross}}<p>ja</p>{{/gross}}{{^gross}}<p>nein</p>{{/gross}}', ['gross' => true]));
        self::assertSame('<p>B</p>', $this->render('{{#art=a}}<p>A</p>{{/art}}{{#art=b}}<p>B</p>{{/art}}', ['art' => 'b']));
        self::assertSame('<div class="box is-big">x</div>', $this->render('<div class="box {{#gross}}is-big{{/gross}}">x</div>', ['gross' => true]));
        self::assertSame('<table><tbody><tr><td>Brot</td></tr></tbody></table>', $this->render('<table><tbody>{{#zeilen}}<tr><td>{{name}}</td></tr>{{/zeilen}}</tbody></table>', ['zeilen' => [['name' => 'Brot', 'preis' => '']]]));
        self::assertSame('a<br>b', str_replace("\n", '', $this->render('{{lang}}', ['lang' => "a\nb"])));
    }

    public function testImagesLinksAndRichText(): void
    {
        self::assertSame('<img src="/u/4" class="rund">', $this->render('<img class="rund" src="{{bild}}" alt="">', ['bild' => 4]));
        self::assertSame('', $this->render('<img src="{{bild}}">'));
        self::assertSame('<img src="/u/1"><img src="/u/2">', $this->render('{{#bilder}}{{.}}{{/bilder}}', ['bilder' => [1, 2]]));
        self::assertSame('<a href="/seite">x</a>', $this->render('<a href="{{ziel}}">x</a>', ['ziel' => 'page:3']));
        self::assertSame('<a>x</a>', $this->render('<a href="{{ziel}}">x</a>'));
        self::assertSame('<a href="tel:+43">x</a>', $this->render('<a href="tel:{{titel}}">x</a>', ['titel' => '+43']));
        self::assertSame('<a>x</a>', $this->render('<a href="{{titel}}">x</a>', ['titel' => 'javascript:alert(1)']));
        self::assertSame('<div><div class="prose"><p>hi</p></div></div>', $this->render('<p>{{text}}</p>', ['text' => '<p>hi</p>']));
    }

    public function testValuesCannotBreakOut(): void
    {
        $evil = '"><script>alert(1)</script>{{#gross}} onx="';
        $out = $this->render('<div class="{{titel}}" title="{{titel}}">{{titel}}</div>', ['titel' => $evil]);
        self::assertStringNotContainsString('<script', $out);
        self::assertSame(1, preg_match('~^<div class="[^"<>]*" title="[^"<>]*">[^<>"]*</div>$~', $out), $out);
    }

    public function testEmptyElementsDisappearAndEditMarksAppear(): void
    {
        self::assertSame('<div></div>', $this->render('<div><h3>{{titel}}</h3></div>'));
        self::assertSame('<div><h3 data-edit="titel"></h3></div>', $this->render('<div><h3>{{titel}}</h3></div>', [], false, true));
        self::assertSame('<p>Von <span data-edit="zeilen.0.name">Ada</span></p>', $this->render('{{#zeilen}}<p>Von {{name}}</p>{{/zeilen}}', ['zeilen' => [['name' => 'Ada', 'preis' => '']]], false, true));
    }

    public function testRefusesWhatIsNotAllowed(): void
    {
        foreach ([
            '<script>1</script>', '<div onclick="x()">x</div>', '<iframe src="https://evil.example"></iframe>', '<a href="javascript:alert(1)">x</a>', '<a href="java&#10;script:alert(1)">x</a>',
            '<img src="https://evil.example/x.png">', '<style>*{}</style>', '<form action="/x"><input></form>', '<p style="color:red">x</p>', '<div id="menu">x</div>', '<div data-src="x">x</div>',
            '<svg><use href="//evil.example#x"></use></svg>', '<svg><foreignObject><p>x</p></foreignObject></svg>', '<svg><animate attributeName="href"></animate></svg>', '<object data="x"></object>', '<base href="/x">', '<meta http-equiv="refresh" content="0">', '<link rel="stylesheet" href="x">',
            '{{fehlt}}', '{{#zeilen}}<p>x</p>', '<p>{{/zeilen}}</p>', '{{#gross}}<div>{{/gross}}</div>', '{{gross}}', '{{ziel}}', '<p>{{name}}</p>', '{{#zeilen}}{{fehlt}}{{/zeilen}}', '<{{titel}}>x</{{titel}}>', '<div {{titel}}>x</div>', '{{#zeilen}}{{#zeilen}}x{{/zeilen}}{{/zeilen}}',
            '{{#art=c}}x{{/art}}', '', '<img alt="ohne Bild">',
        ] as $html) {
            try {
                Template::check($html, self::FIELDS, false);
                self::fail("Angenommen: $html");
            } catch (InvalidInput $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
    }

    public function testScriptBlocksMayUseFormElementsAndIds(): void
    {
        self::assertSame('<label for="a">x</label><input id="a" type="range" min="1"><canvas id="c"></canvas>', $this->render('<label for="a">x</label><input id="a" type="range" min="1"><canvas id="c"></canvas>', [], true));
        $this->expectException(InvalidInput::class);
        Template::check('<iframe></iframe>', self::FIELDS, true);
    }

    public function testInlineSvgIsAllowed(): void
    {
        self::assertStringContainsString('<path d="M1 1"', $this->render('<svg viewBox="0 0 2 2" fill="none" aria-hidden="true"><path d="M1 1" stroke="currentColor"/></svg>'));
    }
}
