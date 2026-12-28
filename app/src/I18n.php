<?php
declare(strict_types=1);

namespace EasyCms;

/** Sprache der Admin-Oberfläche und feste Texte der Website. */
final class I18n
{
    public const LOCALES = ['de' => 'Deutsch', 'en' => 'English'];

    /** Sprachen, in denen die Website geführt werden kann. */
    public const SITE_LANGS = [
        'de' => 'Deutsch', 'en' => 'English', 'fr' => 'Français', 'it' => 'Italiano', 'es' => 'Español',
        'pt' => 'Português', 'nl' => 'Nederlands', 'da' => 'Dansk', 'sv' => 'Svenska', 'no' => 'Norsk', 'fi' => 'Suomi',
        'pl' => 'Polski', 'cs' => 'Čeština', 'sk' => 'Slovenčina', 'sl' => 'Slovenščina', 'hr' => 'Hrvatski',
        'hu' => 'Magyar', 'ro' => 'Română', 'bg' => 'Български', 'el' => 'Ελληνικά', 'tr' => 'Türkçe',
        'uk' => 'Українська', 'ru' => 'Русский', 'sr' => 'Srpski', 'sq' => 'Shqip',
    ];

    private static string $locale = 'de';
    /** @var array<string,array<string,string>> */
    private static array $cache = [];

    public static function setLocale(string $locale): void
    {
        self::$locale = isset(self::LOCALES[$locale]) ? $locale : 'de';
    }

    public static function locale(): string
    {
        return self::$locale;
    }

    public static function t(string $de, string|int ...$args): string
    {
        $s = self::$locale === 'de' ? $de : (self::dictionary(self::$locale)[$de] ?? $de);
        return $args ? vsprintf($s, $args) : $s;
    }

    /** @return array<string,string> */
    public static function dictionary(string $locale): array
    {
        return $locale === 'de' ? [] : self::$cache["admin.$locale"] ??= require dirname(__DIR__) . "/lang/$locale.php";
    }

    public static function site(string $lang, string $key): string
    {
        self::$cache['site'] ??= require dirname(__DIR__) . '/lang/site.php';
        return self::$cache['site'][$lang][$key] ?? self::$cache['site']['en'][$key];
    }

    /** Bevorzugte Oberflächensprache aus dem Browser. */
    public static function fromBrowser(string $header): string
    {
        return preg_match('/^\s*(de|en)\b/i', $header, $m) ? strtolower($m[1]) : ($header === '' ? 'de' : 'en');
    }
}
