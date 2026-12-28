<?php
declare(strict_types=1);

namespace EasyCms;

final class Request
{
    public readonly string $path;

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed> $post
     * @param array<string,string> $headers Namen klein geschrieben
     * @param array<string,string> $cookies
     * @param array<string,mixed> $files
     * @param string $base Installationsordner, "" oder "/ordner"
     */
    public function __construct(
        public readonly string $method,
        string $path,
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly array $headers = [],
        public readonly array $cookies = [],
        public readonly string $body = '',
        public readonly array $files = [],
        public readonly string $ip = '',
        public readonly string $scheme = 'https',
        public readonly string $host = 'localhost',
        public readonly string $base = '',
    ) {
        $path = rawurldecode($path);
        $this->path = mb_check_encoding($path, 'UTF-8') && !preg_match('/[\x00-\x1f\\\\]/', $path) ? '/' . ltrim($path, '/') : '/%';
    }

    /** @param list<string> $proxies eigene Proxys, deren X-Forwarded-For gilt */
    public static function fromGlobals(array $proxies = []): self
    {
        $s = $_SERVER;
        $base = rtrim(str_replace('\\', '/', dirname((string) ($s['SCRIPT_NAME'] ?? '/index.php'))), '/.');
        $path = (string) parse_url('http://x' . ($s['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        $headers = [];
        foreach ($s as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) {
                $headers[strtolower(strtr(substr($k, 5), '_', '-'))] = (string) $v;
            }
        }
        // Viele Webhosts reichen den Authorization-Kopf nicht direkt an PHP durch.
        $auth = $s['HTTP_AUTHORIZATION'] ?? $s['REDIRECT_HTTP_AUTHORIZATION'] ?? $s['REDIRECT_REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if ($auth === '' && function_exists('apache_request_headers')) {
            $auth = array_change_key_case(apache_request_headers() ?: [])['authorization'] ?? '';
        }
        if ($auth !== '') {
            $headers['authorization'] = $auth;
        }
        $headers['content-type'] = (string) ($s['CONTENT_TYPE'] ?? '');
        $https = (!empty($s['HTTPS']) && strtolower((string) $s['HTTPS']) !== 'off') || ($s['SERVER_PORT'] ?? '') === '443'
            || strtolower(trim(explode(',', $headers['x-forwarded-proto'] ?? '')[0])) === 'https';
        $host = strtolower((string) ($s['HTTP_HOST'] ?? 'localhost'));
        return new self(
            strtoupper((string) ($s['REQUEST_METHOD'] ?? 'GET')), $path === '' ? '/' : $path, $_GET, $_POST, $headers, array_filter($_COOKIE, 'is_string'),
            (string) file_get_contents('php://input', false, null, 0, 4 << 20), $_FILES, Util::client((string) ($s['REMOTE_ADDR'] ?? ''), $headers['x-forwarded-for'] ?? '', $proxies),
            $https ? 'https' : 'http', preg_match('/^[a-z0-9.-]+(:\d+)?$|^\[[0-9a-f:]+\](:\d+)?$/', $host) ? $host : 'localhost', $base,
        );
    }

    public function header(string $name): string
    {
        return $this->headers[$name] ?? '';
    }

    /** Formularfeld als Text; Listen und Fehlendes ergeben "". */
    public function str(string $key): string
    {
        $v = $this->post[$key] ?? '';
        return is_string($v) && mb_check_encoding($v, 'UTF-8') ? $v : '';
    }

    public function q(string $key): string
    {
        $v = $this->query[$key] ?? '';
        return is_string($v) && mb_check_encoding($v, 'UTF-8') ? $v : '';
    }

    public function origin(): string
    {
        return "{$this->scheme}://{$this->host}";
    }

    /** @return array<string,mixed>|null */
    public function json(): ?array
    {
        $v = json_decode($this->body, true, 64);
        return is_array($v) ? $v : null;
    }
}
