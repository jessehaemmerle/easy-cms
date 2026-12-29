<?php
declare(strict_types=1);

namespace EasyCms;

/** Öffentliche Website. */
final class Site
{
    public function __construct(private App $app)
    {
    }

    public function handle(Request $req): Response
    {
        $path = $req->path;
        if ($path === '/contact-send' && $req->method === 'POST') {
            return $this->app->contact()->handle($req);
        }
        if (!in_array($req->method, ['GET', 'HEAD'], true)) {
            return $this->app->renderer()->error(405)->with('Allow', 'GET, HEAD');
        }
        if ($path === '/robots.txt') {
            return new Response("User-agent: *\nDisallow: {$req->base}/admin\nSitemap: " . $this->app->absolute('/sitemap.xml') . "\n", 200, 'text/plain; charset=utf-8');
        }
        if (str_starts_with($path, '/block-frame/')) {
            return $this->frame(substr($path, strlen('/block-frame/')));
        }
        if ($path === '/sitemap.xml') {
            return $this->sitemap();
        }
        $settings = $this->app->settings();
        $lang = $settings->defaultLang();
        $parts = $path === '/' ? [] : explode('/', substr($path, 1));
        if ($parts && in_array($parts[0], $settings->langs(), true)) {
            $l = array_shift($parts);
            if ($l === $lang) {
                return Response::redirect($this->app->url('/' . ltrim(implode('/', array_map('rawurlencode', $parts)), '/')), 301);
            }
            if ($parts === []) {
                return Response::redirect($this->app->url("/$l/"), 301);
            }
            $lang = $l;
            $parts = $parts === [''] ? [] : $parts;
        }
        $c = $this->app->content();
        $r = $this->app->renderer();
        if ($parts === []) {
            $home = $c->entry($c->home());
            $t = $c->text($home['id'], $lang);
            return $t && $t['published'] ? $r->page($home, $lang, $t['published'], $this->extra($req)) : throw new NotFound('');
        }
        if (end($parts) === '' && count($parts) > 1) {
            array_pop($parts);
            return Response::redirect($this->app->url(($lang === $settings->defaultLang() ? '/' : "/$lang/") . implode('/', array_map('rawurlencode', $parts))), 301);
        }
        if ($parts === ['news']) {
            return $r->news($lang, $req->q('page') === '' ? 1 : (int) $req->q('page'));
        }
        if ($parts === ['news', 'feed.xml']) {
            return $r->feed($lang);
        }
        [$type, $slug] = match (true) {
            count($parts) === 1 => ['page', $parts[0]],
            count($parts) === 2 && $parts[0] === 'news' => ['post', $parts[1]],
            default => throw new NotFound(''),
        };
        if ($t = $c->findPublished($type, $lang, $slug)) {
            $entry = $c->entry($t['entry_id']);
            if ($entry['is_home']) {
                return Response::redirect($this->app->url($c->path($entry, $lang)), 301);
            }
            return $r->page($entry, $lang, $t['published'], $this->extra($req));
        }
        if ($to = $c->findRedirect($type, $lang, $slug)) {
            return Response::redirect($this->app->url($c->path($to, $lang)), 301);
        }
        throw new NotFound('');
    }

    /** Bausteine mit Skript laufen in eigenen Rahmen. Hier gibt es nur, was veröffentlicht ist. */
    private function frame(string $path): Response
    {
        if (preg_match('~^font/([a-z0-9-]+\.woff2)$~D', $path, $m) && is_file($file = "{$this->app->root}/assets/fonts/$m[1]")) {
            // Der Rahmen hat keine Herkunft, deshalb gibt der Browser ihm Schriften nur mit dieser Erlaubnis.
            return (new Response((string) file_get_contents($file), 200, 'font/woff2'))->with('Access-Control-Allow-Origin', '*')->with('Cache-Control', 'public, max-age=31536000');
        }
        if (preg_match('~^(\d{1,18})/([a-z]{2})/(b[0-9a-f]{8})$~D', $path, $m) && in_array($m[2], $this->app->settings()->langs(), true)) {
            $c = $this->app->content();
            $e = $c->entry((int) $m[1]);
            $doc = $e && $e['trashed_at'] === null ? $c->text($e['id'], $m[2])['published'] ?? null : null;
            if ($doc) {
                return $this->app->renderer()->frame($e, $m[2], $doc, $m[3], false);
            }
        }
        throw new NotFound('');
    }

    private function extra(Request $req): array
    {
        return $req->q('sent') === '1' ? ['sent' => true] : [];
    }

    private function sitemap(): Response
    {
        $c = $this->app->content();
        $out = '';
        foreach ([...$c->list('page'), ...$c->list('post')] as $e) {
            foreach ($e['texts'] as $lang => $t) {
                if ($t['published'] !== null && in_array($lang, $this->app->settings()->langs(), true)) {
                    $out .= '<url><loc>' . e($this->app->absolute($c->path($e, $lang, $t['slug']))) . '</loc><lastmod>' . date('Y-m-d', $t['updated_at']) . '</lastmod></url>';
                }
            }
        }
        return new Response('<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . $out . '</urlset>', 200, 'application/xml; charset=utf-8');
    }
}
