<?php
namespace EasyCms\Tests;

use PHPUnit\Framework\TestCase;

final class TranslationTest extends TestCase
{
    /** @return array<string,string> Text => Fundstelle */
    private function used(): array
    {
        $root = dirname(__DIR__);
        $found = [];
        foreach ([...glob("$root/app/src/*.php"), ...glob("$root/app/views/{,*/}*.php", GLOB_BRACE)] as $f) {
            $tokens = array_values(array_filter(token_get_all(file_get_contents($f)), fn($t) => !is_array($t) || $t[0] !== T_WHITESPACE));
            foreach ($tokens as $i => $t) {
                if (is_array($t) && $t[1] === 't' && ($tokens[$i + 1] ?? '') === '(' && is_array($tokens[$i + 2]) && $tokens[$i + 2][0] === T_CONSTANT_ENCAPSED_STRING
                    && !(is_array($tokens[$i - 1]) && in_array($tokens[$i - 1][0], [T_DOUBLE_COLON, T_OBJECT_OPERATOR, T_FUNCTION], true))) {
                    $found[eval('return ' . $tokens[$i + 2][1] . ';')] = basename($f) . ':' . $t[2];
                }
            }
        }
        foreach (glob("$root/assets/admin*.js") as $f) {
            preg_match_all("/\\bT\\('((?:[^'\\\\]|\\\\.)*)'/", file_get_contents($f), $m);
            foreach ($m[1] as $s) {
                $found[stripslashes($s)] = basename($f);
            }
        }
        return $found;
    }

    public function testEveryAdminTextHasAnEnglishTranslation(): void
    {
        $en = require dirname(__DIR__) . '/app/lang/en.php';
        $used = $this->used();
        self::assertGreaterThan(200, count($used));
        self::assertSame([], array_diff_key($used, $en), 'fehlt in app/lang/en.php');
        self::assertSame([], array_diff_key($en, $used), 'wird nicht mehr benutzt');
        foreach ($en as $de => $text) {
            self::assertSame(substr_count($de, '%s'), substr_count($text, '%s'), $de);
        }
    }

    public function testSiteTextsAreComplete(): void
    {
        $site = require dirname(__DIR__) . '/app/lang/site.php';
        foreach ($site as $lang => $texts) {
            self::assertSame(array_keys($site['de']), array_keys($texts), $lang);
        }
    }
}
