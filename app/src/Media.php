<?php
declare(strict_types=1);

namespace EasyCms;

/** Bilder und PDF-Dateien. Bilder werden immer neu kodiert, damit nichts Verstecktes übrig bleibt. */
final class Media
{
    private const SIZES = [480, 960, 1600];
    private const MAX_WIDTH = 2560;
    private const MAX_BYTES = 25 << 20;

    public function __construct(private Db $db, private Changes $changes, private string $dir)
    {
    }

    /** @return array<string,mixed>|null */
    public function get(int $id): ?array
    {
        $r = $this->db->one('SELECT * FROM media WHERE id = ?', [$id]);
        return $r ? self::decode($r) : null;
    }

    /** @return list<array<string,mixed>> */
    public function all(?string $kind = null, string $search = '', int $limit = 500, int $offset = 0): array
    {
        $like = '%' . addcslashes($search, '%_\\') . '%';
        return array_map(self::decode(...), $this->db->all(
            "SELECT * FROM media WHERE (? IS NULL OR kind = ?) AND (? = '%%' OR name LIKE ? ESCAPE '\\' OR alt LIKE ? ESCAPE '\\') ORDER BY id DESC LIMIT ? OFFSET ?",
            [$kind, $kind, $like, $like, $like, $limit, $offset]));
    }

    public function add(string $path, string $name, Actor $by): int
    {
        $size = (int) @filesize($path);
        if ($size === 0) {
            throw new InvalidInput(t('Die Datei ist leer.'));
        }
        if ($size > self::MAX_BYTES) {
            throw new InvalidInput(t('Die Datei ist zu groß (höchstens %s MB).', self::MAX_BYTES >> 20));
        }
        $name = mb_substr(trim((string) preg_replace('/[\x00-\x1f\x7f]+/u', '', mb_scrub($name))), 0, 150) ?: 'datei';
        $slug = Util::slug((string) preg_replace('/\.\w{2,5}$/', '', $name));
        $stem = date('Y') . '/' . (preg_replace('/[^a-z0-9-]/', '', mb_substr($slug, 0, 40)) ?: 'datei') . '-' . bin2hex(random_bytes(5));
        if (!is_dir($this->dir . '/' . date('Y')) && !@mkdir($this->dir . '/' . date('Y'), 0755, true)) {
            throw new InvalidInput(t('Der Ordner „uploads“ ist nicht beschreibbar.'));
        }
        if (file_get_contents($path, false, null, 0, 5) === '%PDF-') {
            copy($path, "{$this->dir}/$stem.pdf");
            return $this->save(['kind' => 'pdf', 'file' => "$stem.pdf", 'name' => $name, 'size' => $size], $by);
        }
        [$img, $alpha] = $this->load($path);
        $ext = function_exists('imagewebp') ? 'webp' : ($alpha ? 'png' : 'jpg');
        if (imagesx($img) > self::MAX_WIDTH) {
            $img = imagescale($img, self::MAX_WIDTH) ?: $img;
        }
        $this->write($img, "$stem.$ext");
        $variants = [];
        foreach (self::SIZES as $w) {
            if ($w < imagesx($img)) {
                $variants[$w] = "$stem-$w.$ext";
                $this->write(imagescale($img, $w), $variants[$w]);
            }
        }
        return $this->save([
            'kind' => 'image', 'file' => "$stem.$ext", 'name' => $name, 'width' => imagesx($img), 'height' => imagesy($img),
            'size' => (int) filesize("{$this->dir}/$stem.$ext"), 'variants' => Util::json((object) $variants),
        ], $by);
    }

    private function save(array $row, Actor $by): int
    {
        $id = $this->db->insert('media', $row + ['user_id' => $by->userId, 'source' => $by->source, 'created_at' => time()]);
        if ($by->isClaude()) {
            $this->changes->add('media', 'import', $by, null, ['id' => $id, 'name' => $row['name'], 'alt' => []]);
        }
        return $id;
    }

    /** @return array{0:\GdImage,1:bool} Bild und ob es durchsichtige Stellen haben kann */
    private function load(string $path): array
    {
        $info = @getimagesize($path);
        $type = $info[2] ?? 0;
        if (!in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
            throw new InvalidInput(t('Erlaubt sind Bilder (JPG, PNG, WebP, GIF) und PDF-Dateien.'));
        }
        // GD braucht rund 5 Bytes je Bildpunkt, beim Verkleinern und Drehen ein zweites Mal.
        $need = $info[0] * $info[1] * 5 * 2 + (32 << 20);
        $limit = Util::bytes((string) ini_get('memory_limit'));
        if ($limit > 0 && $limit < $need + memory_get_usage()) {
            @ini_set('memory_limit', '512M');
            $limit = Util::bytes((string) ini_get('memory_limit'));
        }
        if ($info[0] * $info[1] > 60_000_000 || ($limit > 0 && $limit < $need + memory_get_usage())) {
            throw new InvalidInput(t('Das Bild ist mit %s × %s Punkten zu groß für diesen Webspace. Bitte vorher verkleinern, 2500 Punkte Breite reichen.', $info[0], $info[1]));
        }
        $img = @match ($type) {
            IMAGETYPE_JPEG => imagecreatefromjpeg($path),
            IMAGETYPE_PNG => imagecreatefrompng($path),
            IMAGETYPE_GIF => imagecreatefromgif($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? imagecreatefromwebp($path) : false,
        };
        if (!$img) {
            throw new InvalidInput(t('Das Bild ist beschädigt und lässt sich nicht öffnen.'));
        }
        imagepalettetotruecolor($img);
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            // Handyfotos sind oft gedreht gespeichert.
            $turn = [3 => 180, 6 => 270, 8 => 90][@exif_read_data($path)['Orientation'] ?? 0] ?? 0;
            $img = $turn ? (imagerotate($img, $turn, 0) ?: $img) : $img;
        }
        return [$img, $type !== IMAGETYPE_JPEG];
    }

    private function write(\GdImage $img, string $file): void
    {
        imagealphablending($img, false);
        imagesavealpha($img, true);
        $to = "{$this->dir}/$file";
        $ok = match (pathinfo($file, PATHINFO_EXTENSION)) {
            'webp' => imagewebp($img, $to, 84), 'png' => imagepng($img, $to), default => imagejpeg($img, $to, 84),
        };
        if (!$ok) {
            throw new InvalidInput(t('Das Bild konnte nicht gespeichert werden. Ist der Webspace voll?'));
        }
    }

    /** @param array<string,string> $alt je Sprache */
    public function setAlt(int $id, array $alt, Actor $by): int
    {
        $m = $this->get($id) ?? throw new NotFound(t('Dieses Bild gibt es nicht.'));
        $new = $m['alt'];
        foreach ($alt as $lang => $s) {
            if (!isset(I18n::SITE_LANGS[$lang]) || !is_string($s) || !mb_check_encoding($s, 'UTF-8') || mb_strlen($s) > 300) {
                throw new InvalidInput(t('Die Bildbeschreibung darf höchstens 300 Zeichen je Sprache haben.'));
            }
            $new[$lang] = trim($s);
        }
        $this->db->run('UPDATE media SET alt = ? WHERE id = ?', [Util::json((object) $new), $id]);
        return $this->changes->add('media', 'alt', $by, ['id' => $id, 'alt' => $m['alt']], ['id' => $id, 'alt' => $new]);
    }

    /** Titel der Seiten, die eine Datei benutzen. @return list<string> */
    public function usedIn(int $id): array
    {
        $out = [];
        foreach ($this->db->all('SELECT t.draft, t.published FROM texts t JOIN entries e ON e.id = t.entry_id WHERE e.trashed_at IS NULL') as $r) {
            foreach ([$r['published'], $r['draft']] as $json) {
                $doc = $json === null ? null : json_decode($json, true);
                if ($doc && ($doc['image'] === $id || in_array($id, Blocks::mediaIds(Blocks::adapt($doc['blocks'])), true))) {
                    $out[] = $doc['title'];
                    break;
                }
            }
        }
        return $out;
    }

    public function delete(int $id, Actor $by): void
    {
        $by->requireHuman();
        $m = $this->get($id) ?? throw new NotFound(t('Dieses Bild gibt es nicht.'));
        $this->db->run('DELETE FROM media WHERE id = ?', [$id]);
        foreach ([$m['file'], ...$m['variants']] as $f) {
            @unlink("{$this->dir}/$f");
        }
    }

    /** Lädt ein Bild von einer öffentlichen Webadresse. */
    public function import(string $url, Actor $by): int
    {
        if (!function_exists('curl_init')) {
            throw new InvalidInput(t('Auf diesem Webspace fehlt die PHP-Erweiterung „curl“. Bitte das Bild von Hand hochladen.'));
        }
        $tmp = (string) tempnam(sys_get_temp_dir(), 'cms');
        try {
            for ($hop = 0; $hop < 4; $hop++) {
                // Jede Weiterleitung wird neu geprüft; die Verbindung geht genau an die geprüfte IP.
                [$host, $ip] = self::publicTarget($url);
                $f = fopen($tmp, 'wb');
                $got = 0;
                $c = curl_init($url);
                curl_setopt_array($c, [
                    CURLOPT_RESOLVE => ["$host:443:" . (str_contains($ip, ':') ? "[$ip]" : $ip)],
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROXY => '',
                    CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 25, CURLOPT_USERAGENT => 'EasyCMS',
                    CURLOPT_WRITEFUNCTION => static function ($c, string $data) use ($f, &$got): int {
                        $got += strlen($data);
                        return $got > self::MAX_BYTES ? 0 : (int) fwrite($f, $data);
                    },
                ]);
                curl_exec($c);
                $status = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
                $next = (string) curl_getinfo($c, CURLINFO_REDIRECT_URL);
                $failed = curl_errno($c) !== 0;
                fclose($f);
                if ($status >= 300 && $status < 400 && $next !== '') {
                    $url = $next;
                    continue;
                }
                if ($failed || $status !== 200) {
                    throw new InvalidInput(t('Das Bild ließ sich nicht laden (Antwort %s).', $status ?: '–'));
                }
                return $this->add($tmp, rawurldecode(basename((string) parse_url($url, PHP_URL_PATH))), $by);
            }
            throw new InvalidInput(t('Das Bild ließ sich nicht laden (zu viele Weiterleitungen).'));
        } finally {
            @unlink($tmp);
        }
    }

    /** @return array{0:string,1:string} Host und geprüfte IP-Adresse */
    public static function publicTarget(string $url): array
    {
        $bad = new InvalidInput(t('Bilder lassen sich nur von öffentlichen https-Adressen übernehmen.'));
        $p = parse_url($url);
        $host = strtolower($p['host'] ?? '');
        if (!is_array($p) || strtolower($p['scheme'] ?? '') !== 'https' || isset($p['user']) || ($p['port'] ?? 443) !== 443
            || !preg_match('/^(?=.{4,253}$)([a-z0-9-]{1,63}\.)+[a-z][a-z0-9-]{1,62}$/', $host)) {
            throw $bad;
        }
        $ips = gethostbynamel($host) ?: [];
        if (!$ips) {
            $ips = array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');
        }
        if (!$ips || count(array_filter($ips, self::isPublicIp(...))) !== count($ips)) {
            throw $bad;
        }
        return [$host, $ips[0]];
    }

    public static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $n = ip2long($ip);
            return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
                && ($n & 0xFFC00000) !== ip2long('100.64.0.0') && ($n & 0xFFFE0000) !== ip2long('198.18.0.0')
                && ($n & 0xFFFFFF00) !== ip2long('192.0.0.0') && $n < ip2long('224.0.0.0');
        }
        $b = @inet_pton($ip);
        // Nur weltweit gültige IPv6-Adressen (2000::/3), ohne 6to4, Teredo und Dokumentation.
        return is_string($b) && strlen($b) === 16 && (ord($b[0]) & 0xE0) === 0x20
            && !str_starts_with($b, "\x20\x02") && !str_starts_with($b, "\x20\x01\x00") && !str_starts_with($b, "\x20\x01\x0d\xb8");
    }

    private static function decode(array $r): array
    {
        $r['alt'] = json_decode($r['alt'], true) ?: [];
        $r['variants'] = json_decode($r['variants'], true) ?: [];
        return $r;
    }
}
