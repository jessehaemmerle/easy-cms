<?php
declare(strict_types=1);

namespace EasyCms;

final class Util
{
    /** @param mixed $v */
    public static function json($v): string
    {
        return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public static function token(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    /** Geheimnisse liegen nur als Prüfsumme in der Datenbank. */
    public static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    public static function slug(string $title): string
    {
        $s = strtr(mb_strtolower($title), [
            'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a', 'ą' => 'a', 'ă' => 'a',
            'æ' => 'ae', 'ç' => 'c', 'č' => 'c', 'ć' => 'c', 'ď' => 'd', 'đ' => 'd', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ę' => 'e', 'ě' => 'e',
            'ğ' => 'g', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ı' => 'i', 'ł' => 'l', 'ñ' => 'n', 'ń' => 'n', 'ň' => 'n',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ø' => 'o', 'ő' => 'o', 'œ' => 'oe', 'ř' => 'r', 'ś' => 's', 'š' => 's', 'ş' => 's', 'ș' => 's',
            'ť' => 't', 'ț' => 't', 'ţ' => 't', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ů' => 'u', 'ű' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'ź' => 'z', 'ż' => 'z', 'ž' => 'z',
            '&' => ' ',
        ]);
        $s = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', '-', $s), '-');
        return trim(mb_substr($s, 0, 80), '-');
    }

    /** Erlaubte Ziele für Links; leer heißt: ablehnen. */
    public static function link(string $url): string
    {
        $url = trim((string) preg_replace('/[\x00-\x20\x7f]+/', '', $url));
        if ($url === '' || preg_match('~^(https?://[^/]|mailto:[^?]+@|tel:[+0-9]|#|page:\d+$|file:\d+$|/(?![/\\\\]))~i', $url)) {
            return $url;
        }
        return '';
    }

    /**
     * Besucheradresse für die Mengenbremse. Ein vorgeschalteter Proxy zählt nur, wenn er in data/config.php
     * eingetragen ist, denn die Kopfzeile kann jeder schicken. IPv6 zählt je Anschluss (/64).
     * @param list<string> $proxies
     */
    public static function client(string $remote, string $forwarded, array $proxies): string
    {
        $last = trim((string) strrchr(',' . $forwarded, ','), ', ');
        $ip = in_array($remote, $proxies, true) && filter_var($last, FILTER_VALIDATE_IP) ? $last : $remote;
        $ip = (string) preg_replace('/^::ffff:(?=\d+\.)/i', '', $ip);
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return $ip;
        }
        return inet_ntop(substr((string) inet_pton($ip), 0, 8) . str_repeat("\0", 8)) . '/64';
    }

    public static function email(string $s): ?string
    {
        $s = trim($s);
        return strlen($s) <= 254 && !preg_match('/[\x00-\x20\x7f]/', $s) && filter_var($s, FILTER_VALIDATE_EMAIL) ? $s : null;
    }

    public static function plain(string $html, int $max = 200): string
    {
        $s = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES, 'UTF-8')));
        return mb_strlen($s) > $max ? rtrim(mb_substr($s, 0, $max - 1)) . '…' : $s;
    }

    /** ini-Wert wie "128M" in Bytes; -1 heißt unbegrenzt. */
    public static function bytes(string $ini): int
    {
        $n = (int) $ini;
        return match (strtolower(substr(trim($ini), -1))) {
            'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n,
        };
    }
}
