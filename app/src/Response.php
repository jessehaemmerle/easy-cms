<?php
declare(strict_types=1);

namespace EasyCms;

final class Response
{
    /** @var array<string,string> */
    public array $headers = [];
    /** @var array<string,array{value:string,expires:int}> */
    public array $cookies = [];
    public ?string $file = null;

    public function __construct(public string $body = '', public int $status = 200, string $type = 'text/html; charset=utf-8')
    {
        $this->headers['Content-Type'] = $type;
    }

    public static function redirect(string $to, int $status = 303): self
    {
        $r = new self('', $status);
        $r->headers['Location'] = $to;
        return $r;
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self(Util::json($data), $status, 'application/json');
    }

    /** Schickt eine temporäre Datei und löscht sie danach. */
    public static function download(string $file, string $name): self
    {
        $r = new self('', 200, 'application/zip');
        $r->headers['Content-Disposition'] = 'attachment; filename="' . $name . '"';
        $r->file = $file;
        return $r;
    }

    public function with(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function cookie(string $name, string $value, int $expires): self
    {
        $this->cookies[$name] = ['value' => $value, 'expires' => $expires];
        return $this;
    }

    public function send(Request $req): void
    {
        http_response_code($this->status);
        header_remove('X-Powered-By');
        foreach ($this->headers as $k => $v) {
            header($k . ': ' . str_replace(["\r", "\n"], '', $v));
        }
        foreach ($this->cookies as $name => $c) {
            setcookie($name, $c['value'], ['expires' => $c['expires'], 'path' => $req->base . '/', 'secure' => $req->scheme === 'https', 'httponly' => true, 'samesite' => 'Lax']);
        }
        if ($this->file !== null) {
            header('Content-Length: ' . filesize($this->file));
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            ignore_user_abort(true);
            readfile($this->file);
            unlink($this->file);
        } elseif ($req->method !== 'HEAD') {
            echo $this->body;
        }
    }
}
