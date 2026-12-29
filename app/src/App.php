<?php
declare(strict_types=1);

namespace EasyCms;

/** Hält die Dienste zusammen und verteilt Anfragen. */
final class App
{
    public readonly string $dataDir;
    public readonly string $uploadsDir;
    /** @var array<string,mixed>|null */
    private ?array $config = null;
    /** @var array<string,object> */
    private array $made = [];
    public string $base = '';

    public function __construct(public readonly string $root, ?string $dataDir = null, ?string $uploadsDir = null)
    {
        $this->dataDir = $dataDir ?? $root . '/data';
        $this->uploadsDir = $uploadsDir ?? $root . '/uploads';
        if (is_file($this->dataDir . '/config.php')) {
            $this->config = require $this->dataDir . '/config.php';
            date_default_timezone_set($this->config['timezone'] ?? 'Europe/Berlin');
            Blocks::source(fn() => $this->custom()->blockSchema());
        }
    }

    public function installed(): bool
    {
        return $this->config !== null;
    }

    public function config(string $key): mixed
    {
        return $this->config[$key] ?? null;
    }

    /** @template T of object @param class-string<T> $class @return T */
    private function make(string $class, callable $how): object
    {
        return $this->made[$class] ??= $how();
    }

    public function db(): Db
    {
        return $this->make(Db::class, function () {
            $file = $this->dataDir . '/' . $this->config('database');
            if (!is_file($file)) {
                throw new \RuntimeException('Datenbankdatei fehlt: data/' . $this->config('database'));
            }
            $db = new Db($file);
            $db->migrate();
            return $db;
        });
    }

    public function changes(): Changes { return $this->make(Changes::class, fn() => new Changes($this->db())); }
    public function settings(): Settings { return $this->make(Settings::class, fn() => new Settings($this->db(), $this->changes())); }
    public function content(): Content { return $this->make(Content::class, fn() => new Content($this->db(), $this->changes(), $this->settings(), $this->custom())); }
    public function custom(): Custom { return $this->make(Custom::class, fn() => new Custom($this->db(), $this->changes(), $this->settings())); }
    public function media(): Media { return $this->make(Media::class, fn() => new Media($this->db(), $this->changes(), $this->uploadsDir)); }
    public function users(): Users { return $this->make(Users::class, fn() => new Users($this->db())); }
    public function throttle(): Throttle { return $this->make(Throttle::class, fn() => new Throttle($this->db(), (string) $this->config('secret'))); }
    public function mailer(): Mailer { return $this->make(Mailer::class, fn() => new Mailer($this)); }
    public function auth(): Auth { return $this->make(Auth::class, fn() => new Auth($this)); }
    public function contact(): Contact { return $this->make(Contact::class, fn() => new Contact($this)); }
    public function renderer(): Renderer { return $this->make(Renderer::class, fn() => new Renderer($this)); }
    public function oauth(): OAuth { return $this->make(OAuth::class, fn() => new OAuth($this)); }

    /** Adresse innerhalb der Website, passend zum Installationsordner. */
    public function url(string $path): string
    {
        return $this->base . $path;
    }

    /** Vollständige Adresse; der Host stammt aus den Einstellungen, nie aus der Anfrage. */
    public function absolute(string $path): string
    {
        return $this->settings()->baseUrl() . $path;
    }

    public function handle(Request $req): Response
    {
        $this->base = $req->base;
        try {
            $res = $this->route($req);
        } catch (NotFound $e) {
            $res = $this->error($req, 404, $e->getMessage());
        } catch (Forbidden $e) {
            $res = $this->error($req, 403, $e->getMessage());
        } catch (Conflict $e) {
            $res = $this->error($req, 409, $e->getMessage());
        } catch (InvalidInput $e) {
            $res = $this->error($req, 422, $e->getMessage());
        }
        $res->headers += ['Referrer-Policy' => 'strict-origin-when-cross-origin'];
        return $res
            ->with('X-Content-Type-Options', 'nosniff')
            ->with('X-Frame-Options', 'SAMEORIGIN');
    }

    private function route(Request $req): Response
    {
        if (!$this->installed()) {
            I18n::setLocale(I18n::fromBrowser($req->header('accept-language')));
            return (new Installer($this))->handle($req);
        }
        $p = $req->path;
        // Endpunkte für Programme: eigene Anmeldung per Token, keine Cookies.
        if ($p === '/mcp') {
            return (new Mcp($this))->handle($req);
        }
        if (str_starts_with($p, '/.well-known/') || in_array($p, ['/oauth/token', '/oauth/register'], true)) {
            return $this->oauth()->handle($req);
        }
        if ($req->method === 'POST' && ($o = $req->header('origin')) !== '' && parse_url($o, PHP_URL_HOST) !== parse_url('http://' . $req->host, PHP_URL_HOST)) {
            throw new Forbidden(t('Diese Anfrage kam von einer anderen Website.'));
        }
        if ($p === '/oauth/authorize') {
            return $this->oauth()->authorize($req);
        }
        if ($p === '/admin' || str_starts_with($p, '/admin/')) {
            return (new Admin($this))->handle($req);
        }
        return (new Site($this))->handle($req);
    }

    private function error(Request $req, int $status, string $message): Response
    {
        $json = str_contains($req->header('accept'), 'application/json');
        if ($json) {
            return Response::json(['error' => $message], $status);
        }
        if ($this->installed() && !str_starts_with($req->path, '/admin') && !str_starts_with($req->path, '/oauth')) {
            return $this->renderer()->error($status, $req->path);
        }
        return View::response('message', ['title' => $status === 404 ? t('Nicht gefunden') : t('Das hat nicht geklappt'), 'text' => $message, 'app' => $this], $status);
    }
}
