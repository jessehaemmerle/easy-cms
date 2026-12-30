<?php
declare(strict_types=1);

namespace EasyCms;

/** Admin-Bereich: verteilt die Seiten, prüft Anmeldung, Rolle und CSRF an einer Stelle. */
final class Admin
{
    /** Pfad => [Methode, nur für Administratoren] */
    private const GET = [
        '' => ['dashboard', false], '/pages' => ['pages', false], '/posts' => ['posts', false], '/trash' => ['trash', false], '/edit' => ['edit', false],
        '/versions' => ['versions', false], '/preview' => ['preview', false], '/media' => ['media', false], '/messages' => ['messages', false],
        '/claude' => ['claude', false], '/profile' => ['profile', false], '/design' => ['design', true], '/settings' => ['settings', true],
        '/users' => ['users', true], '/users/edit' => ['userEdit', true], '/api/session' => ['apiSession', false], '/theme' => ['theme', true], '/blocks' => ['blocks', true], '/blocks/preview' => ['blockPreview', true], '/frame' => ['frame', false], '/api/media' => ['apiMedia', false],
    ];
    private const POST = [
        '/logout' => ['logout', false], '/pages/new' => ['create', false], '/translate' => ['translate', false], '/arrange' => ['arrange', false],
        '/unpublish' => ['unpublish', false], '/discard' => ['discard', false], '/trash' => ['toTrash', false], '/untrash' => ['untrash', false], '/destroy' => ['destroy', false],
        '/restore' => ['restore', false], '/undo' => ['undo', false], '/media/upload' => ['upload', false], '/media/alt' => ['alt', false], '/media/delete' => ['mediaDelete', false],
        '/messages/delete' => ['messageDelete', false], '/claude/revoke' => ['revoke', false], '/profile' => ['profileSave', false], '/profile/password' => ['password', false],
        '/design' => ['designSave', true], '/settings' => ['settingsSave', true], '/adopt-address' => ['adoptAddress', true], '/backup' => ['backup', true],
        '/users/save' => ['userSave', true], '/users/delete' => ['userDelete', true],
        '/api/save' => ['apiSave', false], '/api/publish' => ['apiPublish', false], '/api/palette' => ['apiPalette', true], '/api/theme' => ['apiTheme', true],
        '/theme' => ['themeSave', true], '/theme/new' => ['themeNew', true], '/theme/delete' => ['themeDelete', true], '/blocks/delete' => ['blockDelete', true],
    ];

    /** @var array<string,mixed> */
    private array $user = [];
    private Actor $by;
    private Request $req;

    public function __construct(private App $app)
    {
    }

    public function handle(Request $req): Response
    {
        $this->req = $req;
        $path = rtrim(substr($req->path, strlen('/admin')), '/');
        $user = $this->app->auth()->user($req);
        I18n::setLocale($user['locale'] ?? I18n::fromBrowser($req->header('accept-language')));
        if (in_array($path, ['/login', '/forgot', '/reset'], true)) {
            return $this->{substr($path, 1)}($user);
        }
        if (!$user) {
            if (str_starts_with($path, '/api/')) {
                return Response::json(['error' => t('Du bist nicht mehr angemeldet.')], 401);
            }
            $next = $req->method === 'GET' && $path !== '' ? '?next=' . rawurlencode($req->path . ($req->query ? '?' . http_build_query($req->query) : '')) : '';
            return Response::redirect($this->app->url('/admin/login' . $next));
        }
        $this->user = $user;
        $this->by = new Actor($user['id'], $user['role'], 'hand');
        $isPost = $req->method === 'POST';
        [$method, $adminOnly] = ($isPost ? self::POST : self::GET)[$path] ?? throw new NotFound(t('Diese Seite gibt es im Admin-Bereich nicht.'));
        if ($isPost) {
            $this->app->auth()->checkCsrf($req);
        }
        if ($adminOnly) {
            $this->by->requireAdmin();
        }
        try {
            return $this->$method();
        } catch (InvalidInput $e) {
            // Feldnamen in eckigen Klammern sind nur für Claude gedacht.
            throw new InvalidInput((string) preg_replace('/ \[\w+\]/', '', $e->getMessage()));
        }
    }

    // ---- Hilfen -----------------------------------------------------------------------------

    /** @param array<string,mixed> $vars */
    private function view(string $name, string $title, array $vars = [], int $status = 200): Response
    {
        $s = $this->app->settings();
        $vars += ['app' => $this->app, 'user' => $this->user, 'by' => $this->by, 'csrf' => $this->app->auth()->csrf(), 'title' => $title, 'error' => '',
            'site_name' => $s->text('site_name', $s->defaultLang()), 'langs' => $s->langs()];
        return View::response('admin/layout', $vars + [
            'content' => View::render("admin/$name", $vars), 'section' => $name, 'flash' => $this->app->auth()->takeFlash(),
            'unread' => (int) $this->app->db()->val('SELECT COUNT(*) FROM messages WHERE read_at IS NULL'),
            'moved' => $this->by->isAdmin() && $this->here() !== $s->baseUrl() ? $this->here() : null,
        ], $status);
    }

    private function here(): string
    {
        return $this->req->origin() . $this->req->base;
    }

    private function to(string $path, string $message = '', string $kind = 'ok'): Response
    {
        if ($message !== '') {
            $this->app->auth()->flash($message, $kind);
        }
        return Response::redirect($this->app->url('/admin' . $path));
    }

    private function id(): int
    {
        return (int) ($this->req->str('id') ?: $this->req->q('id'));
    }

    private function lang(): string
    {
        return $this->req->str('lang') ?: ($this->req->q('lang') ?: $this->app->settings()->defaultLang());
    }

    /** Führt eine Aktion aus; Einwände erscheinen als Meldung auf der Seite, von der sie kam. */
    private function attempt(callable $do, string $path, string $done): Response
    {
        try {
            $do();
            return $this->to($path, $done);
        } catch (InvalidInput | Conflict $e) {
            return $this->to($path, $e->getMessage(), 'error');
        }
    }

    /** Nur Ziele innerhalb des Admin-Bereichs und die Zustimmungsseite für Claude. */
    private static function next(string $next): string
    {
        return preg_match('~^/(admin(/[\w/-]*)?|oauth/authorize)(\?[\w.%&=+*-]*)?$~D', $next) ? $next : '/admin';
    }

    // ---- Anmeldung --------------------------------------------------------------------------

    private function outside(string $view, array $vars = [], int $status = 200): Response
    {
        return View::response($view, $vars + ['app' => $this->app, 'error' => '', 'site_name' => $this->app->settings()->text('site_name', $this->app->settings()->defaultLang())], $status);
    }

    private function login(?array $user): Response
    {
        $next = self::next($this->req->str('next') ?: $this->req->q('next'));
        if ($this->req->method !== 'POST') {
            return $user ? Response::redirect($this->app->url($next)) : $this->outside('login', ['next' => $next, 'email' => '', 'reset' => $this->req->q('reset') === '1']);
        }
        $auth = $this->app->auth();
        try {
            $u = $auth->attempt($this->req->str('email'), $this->req->str('password'), $this->req);
            $error = t('E-Mail-Adresse oder Passwort stimmt nicht.');
        } catch (InvalidInput $e) {
            [$u, $error] = [null, $e->getMessage()];
        }
        return $u ? $auth->start($u['id'], Response::redirect($this->app->url($next)))
            : $this->outside('login', ['next' => $next, 'email' => $this->req->str('email'), 'error' => $error, 'reset' => false], 422);
    }

    private function forgot(): Response
    {
        $page = fn(array $vars, int $status = 200) => $this->app->auth()->offerReset($this->req, fn(string $code) => $this->outside('forgot', $vars + ['code' => $code], $status));
        if ($this->req->method !== 'POST') {
            return $page(['sent' => false, 'email' => '']);
        }
        $email = $this->req->str('email');
        try {
            $link = $this->app->auth()->requestReset($email, $this->req);
        } catch (InvalidInput $e) {
            return $page(['sent' => false, 'email' => $email, 'error' => $e->getMessage()], 422);
        }
        I18n::setLocale(I18n::fromBrowser($this->req->header('accept-language')));
        return $link !== null ? Response::redirect($link) : $page(['sent' => true, 'email' => $email]);
    }

    private function reset(): Response
    {
        $token = $this->req->str('token') ?: $this->req->q('token');
        $id = $this->app->auth()->resetUser($token);
        if (!$id) {
            return $this->app->auth()->offerReset($this->req, fn(string $code) => $this->outside('forgot', ['code' => $code, 'sent' => false, 'email' => '', 'error' => t('Dieser Link ist abgelaufen oder wurde schon benutzt. Fordere einen neuen an.')], 422));
        }
        if ($this->req->method !== 'POST') {
            return $this->outside('reset', ['token' => $token])->with('Referrer-Policy', 'same-origin');
        }
        try {
            $this->app->users()->setPassword($id, $this->req->str('password'));
        } catch (InvalidInput $e) {
            return $this->outside('reset', ['token' => $token, 'error' => $e->getMessage()], 422);
        }
        return $this->app->auth()->remember($id, Response::redirect($this->app->url('/admin/login?reset=1')));
    }

    private function logout(): Response
    {
        return $this->app->auth()->stop(Response::redirect($this->app->url('/admin/login')));
    }

    // ---- Übersicht --------------------------------------------------------------------------

    private function dashboard(): Response
    {
        $c = $this->app->content();
        $s = $this->app->settings();
        $drafts = [];
        foreach ([...$c->list('page'), ...$c->list('post')] as $e) {
            foreach ($s->langs() as $l) {
                if (($t = $e['texts'][$l] ?? null) && ($st = Content::status($t)) !== 'live') {
                    $drafts[] = ['id' => $e['id'], 'lang' => $l, 'title' => $t['draft']['title'], 'status' => $st, 'claude' => $t['updated_source'] === 'claude', 'at' => $t['updated_at']];
                }
            }
        }
        usort($drafts, static fn($a, $b) => $b['at'] <=> $a['at']);
        $home = $c->home();
        $privacy = $s->get('privacy_page');
        $steps = [
            [t('Startseite anpassen'), t('Ersetze die Beispieltexte durch deine eigenen.'), "/edit?id=$home", $c->text($home, $s->defaultLang())['version'] > 1],
            [t('Aussehen wählen'), t('Stil, Farbe, Schrift und Logo.'), '/design', (bool) $this->app->db()->val("SELECT 1 FROM settings WHERE key = 'design'")],
            [t('Rechtliche Seiten ausfüllen'), t('Impressum und Datenschutz liegen als Entwurf bereit.'), $privacy && $c->entry($privacy) && $c->entry($privacy)['trashed_at'] === null ? "/edit?id=$privacy" : '/pages', $privacy && ($c->text($privacy, $s->defaultLang())['published'] ?? null) !== null],
            [t('Mit Claude verbinden'), t('Danach kannst du Änderungen einfach im Chat ansagen.'), '/claude', $this->app->oauth()->connections($this->by) !== []],
        ];
        return $this->view('dashboard', t('Übersicht'), [
            'welcome' => $this->req->q('welcome') === '1', 'drafts' => array_slice($drafts, 0, 8), 'steps' => $this->by->isAdmin() ? $steps : [], 'home' => $home,
            'recent' => array_map(fn($x) => $x + $c->describe($x), $c->changes()->all(null, 8)),
        ]);
    }

    // ---- Seiten und Beiträge ----------------------------------------------------------------

    private function pages(): Response
    {
        return $this->view('pages', t('Seiten'), ['entries' => $this->app->content()->list('page')]);
    }

    private function posts(): Response
    {
        return $this->view('posts', t('Beiträge'), ['entries' => $this->app->content()->list('post')]);
    }

    private function create(): Response
    {
        $type = $this->req->str('type');
        return $this->guard($type === 'post' ? '/posts' : '/pages', function () use ($type) {
            $lang = $this->app->settings()->defaultLang();
            $r = $this->app->content()->create($type, $lang, ['title' => $this->req->str('title'), 'blocks' => $type === 'page' ? $this->template($this->req->str('template'), $lang) : [['type' => 'text']]], $this->by, $type === 'page' ? ['nav' => $this->req->str('nav') ?: 'none'] : []);
            return $this->to("/edit?id={$r['id']}&lang=$lang");
        });
    }

    /** Bausteine einer Vorlage, sonst eine leere Seite. */
    private function template(string $key, string $lang): array
    {
        $all = require $this->app->root . '/app/lang/templates.' . ($lang === 'de' ? 'de' : 'en') . '.php';
        if (!isset($all[$key])) {
            return [['type' => 'text']];
        }
        // Die Buttons führen zur ersten Seite mit Kontaktformular.
        $contact = '';
        foreach ($this->app->content()->list('page') as $e) {
            $t = $this->app->content()->text($e['id'], $lang);
            if ($t && in_array('contact', array_column(Blocks::flat($t['draft']['blocks']), 'type'), true)) {
                $contact = 'page:' . $e['id'];
                break;
            }
        }
        return json_decode(str_replace('{contact}', $contact, Util::json($all[$key]['blocks'])), true);
    }

    /** Eigene Weiterleitung bei Erfolg, sonst Meldung auf $path. */
    private function guard(string $path, callable $do): Response
    {
        try {
            return $do();
        } catch (InvalidInput | Conflict $e) {
            return $this->to($path, $e->getMessage(), 'error');
        }
    }

    private function translate(): Response
    {
        [$id, $lang] = [$this->id(), $this->lang()];
        return $this->guard("/edit?id=$id", function () use ($id, $lang) {
            $c = $this->app->content();
            $from = $c->text($id, $this->app->settings()->defaultLang()) ?? $c->text($id, $this->req->str('from')) ?? $c->anyText($id) ?? throw new NotFound(t('Diese Seite gibt es nicht.'));
            $c->translate($id, $lang, array_diff_key($from['draft'], ['slug' => 1]), $this->by);
            return $this->to("/edit?id=$id&lang=$lang", t('Kopie angelegt. Jetzt die Texte übersetzen und veröffentlichen.'));
        });
    }

    private function edit(): Response
    {
        $c = $this->app->content();
        $s = $this->app->settings();
        $e = $c->entry($this->id());
        if (!$e || $e['trashed_at'] !== null) {
            throw new NotFound(t('Diese Seite gibt es nicht oder sie liegt im Papierkorb.'));
        }
        $lang = $this->lang();
        if (!in_array($lang, $s->langs(), true)) {
            throw new NotFound(t('Diese Sprache ist nicht eingerichtet: %s', $lang));
        }
        $versions = [];
        foreach ($s->langs() as $l) {
            $versions[$l] = Content::status($c->text($e['id'], $l));
        }
        $t = $c->text($e['id'], $lang);
        if (!$t) {
            return $this->view('translate', $c->title($e['id']), ['entry' => $e, 'lang' => $lang, 'versions' => $versions]);
        }
        $links = [];
        foreach (['page' => t('Seiten'), 'post' => t('Beiträge')] as $type => $label) {
            foreach ($c->list($type) as $x) {
                if ($x['texts']) {
                    $links[] = ['group' => $label, 'value' => 'page:' . $x['id'], 'label' => ($x['texts'][$lang] ?? $x['texts'][$s->defaultLang()] ?? reset($x['texts']))['draft']['title']];
                }
            }
        }
        foreach ($this->app->media()->all('pdf') as $m) {
            $links[] = ['group' => t('PDF-Dateien'), 'value' => 'file:' . $m['id'], 'label' => $m['name']];
        }
        $media = [];
        foreach (array_filter([$t['draft']['image'], ...Blocks::mediaIds($t['draft']['blocks'])]) as $id) {
            if ($m = $this->app->media()->get($id)) {
                $media[$id] = $this->mediaInfo($m);
            }
        }
        return $this->view('edit', $t['draft']['title'], ['entry' => $e, 'lang' => $lang, 'versions' => $versions, 'data' => [
            'id' => $e['id'], 'lang' => $lang, 'type' => $e['type'], 'home' => (bool) $e['is_home'], 'version' => $t['version'], 'doc' => $t['draft'],
            // Solange die Adresse aus dem Titel entstanden und nichts online ist, folgt sie ihm weiter.
            'autoSlug' => $t['published'] === null && preg_match('/^' . preg_quote(Util::slug($t['draft']['title']), '/') . '(-\d+)?$/u', $t['draft']['slug']) === 1, 'status' => Content::status($t),
            'schema' => array_map(static fn($s) => array_diff_key($s, ['html' => 1, 'css' => 1, 'js' => 1]), Blocks::schema()), 'topOnly' => Blocks::TOP_ONLY, 'icons' => Icons::all(), 'ui' => $this->app->url('/assets/admin-ui.css?v=' . EASYCMS_VERSION), 'links' => $links, 'media' => (object) $media, 'path' => $this->prefixOf($e, $lang), 'url' => $this->app->url($c->path($e, $lang)),
            'api' => $this->app->url('/admin/api'), 'preview' => $this->app->url("/admin/preview?id={$e['id']}&lang=$lang"),
        ] + $this->mediaConfig()]);
    }

    private function prefixOf(array $e, string $lang): string
    {
        return $this->app->settings()->baseUrl() . $this->app->content()->path($e, $lang, '');
    }

    /** Angaben für die Bildauswahl. @return array<string,mixed> */
    private function mediaConfig(): array
    {
        return ['upload' => $this->app->url('/admin/media/upload'), 'mediaList' => $this->app->url('/admin/api/media'), 'altUrl' => $this->app->url('/admin/media/alt'), 'maxUpload' => self::maxUpload(), 'defaultLang' => $this->app->settings()->defaultLang()];
    }

    public static function maxUpload(): int
    {
        $max = array_filter([Util::bytes((string) ini_get('upload_max_filesize')), Util::bytes((string) ini_get('post_max_size')), 25 << 20], static fn($n) => $n > 0);
        return min($max);
    }

    private function preview(): Response
    {
        [$e, $doc, $extra] = $this->shown();
        return $this->app->renderer()->page($e, $this->lang(), $doc, $extra, 200, true)->with('Cache-Control', 'no-store')->with('X-Robots-Tag', 'noindex');
    }

    /** Baustein mit Skript in der Vorschau, aus dem Entwurf oder einer früheren Version. */
    private function frame(): Response
    {
        if (($type = $this->req->q('type')) !== '') {
            $this->by->requireAdmin();
            return $this->app->renderer()->sample($type, $this->app->settings()->defaultLang(), true);
        }
        [$e, $doc, $extra] = $this->shown();
        return $this->app->renderer()->frame($e, $this->lang(), $doc, $this->req->q('block'), true, $extra);
    }

    /** Was die Vorschau zeigen soll. @return array{0:array,1:array,2:array<string,string>} Seite, Inhalt, Angaben für den Renderer */
    private function shown(): array
    {
        $c = $this->app->content();
        $e = $c->entry($this->id()) ?? throw new NotFound(t('Diese Seite gibt es nicht.'));
        $lang = $this->lang();
        $doc = null;
        $extra = array_filter(['version' => $this->req->q('version'), 'style' => $this->req->q('design')], static fn($x) => $x !== '');
        if (isset($extra['style'])) {
            $this->by->requireAdmin();
            if (!$this->app->settings()->styleExists($extra['style'])) {
                throw new NotFound(t('Dieses Thema gibt es nicht: %s', $extra['style']));
            }
        }
        if ($this->req->q('version') !== '') {
            foreach ($c->versions($e['id'], $lang) as $v) {
                $doc = $v['id'] === (int) $this->req->q('version') ? $v['doc'] : $doc;
            }
        } else {
            $doc = $c->text($e['id'], $lang)['draft'] ?? null;
        }
        if (!$doc) {
            throw new NotFound(t('Diese Version gibt es nicht.'));
        }
        return [$e, $doc, $extra];
    }

    private function versions(): Response
    {
        $c = $this->app->content();
        $t = $c->text($this->id(), $this->lang()) ?? throw new NotFound(t('Diese Seite gibt es nicht.'));
        $versions = $c->versions($this->id(), $this->lang());
        $show = (int) ($this->req->q('show') ?: ($versions[0]['id'] ?? 0));
        return $this->view('versions', t('Versionen'), ['text' => $t, 'versions' => $versions, 'show' => $show, 'id' => $this->id(), 'lang' => $this->lang()]);
    }

    private function restore(): Response
    {
        [$id, $lang] = [$this->id(), $this->lang()];
        $version = (int) $this->req->str('version');
        $draft = ($this->app->changes()->get($version)['kind'] ?? '') === 'hand';
        return $this->attempt(fn() => $this->app->content()->restore($id, $lang, $version, $this->by), "/edit?id=$id&lang=$lang", $draft ? t('Dieser Entwurf ist zurück. Online geht er erst, wenn du ihn veröffentlichst.') : t('Diese Version ist wieder online.'));
    }

    private function arrange(): Response
    {
        $c = $this->app->content();
        $id = $this->id();
        return $this->attempt(function () use ($c, $id) {
            $to = [];
            if (($move = $this->req->str('move')) !== '') {
                $to['position'] = $this->neighbour($id, $move === 'up' ? -1 : 1);
                if ($to['position'] === null) {
                    return;
                }
            }
            if (($nav = $this->req->str('nav')) !== '') {
                $to['nav'] = $nav;
            }
            if (isset($this->req->post['parent_id'])) {
                $to['parent_id'] = (int) $this->req->str('parent_id') ?: null;
            }
            $c->arrange($id, $to, $this->by);
        }, '/pages', $this->req->str('move') !== '' ? '' : t('Gespeichert.'));
    }

    /** Neue Stelle hinter oder vor der nächsten Seite im selben Menü. */
    private function neighbour(int $id, int $step): ?int
    {
        $e = $this->app->content()->entry($id) ?? throw new NotFound(t('Diese Seite gibt es nicht.'));
        $same = array_values(array_filter($this->app->content()->list('page'), static fn($x) => $x['parent_id'] === $e['parent_id']));
        for ($i = (int) array_search($id, array_column($same, 'id'), true) + $step; isset($same[$i]); $i += $step) {
            if ($same[$i]['nav'] === $e['nav']) {
                return $same[$i]['is_home'] ? null : $i;
            }
        }
        return null;
    }

    private function unpublish(): Response
    {
        [$id, $lang] = [$this->id(), $this->lang()];
        return $this->attempt(fn() => $this->app->content()->unpublish($id, $lang, $this->by), "/edit?id=$id&lang=$lang", t('Die Seite ist offline. Der Inhalt bleibt als Entwurf erhalten.'));
    }

    private function discard(): Response
    {
        [$id, $lang] = [$this->id(), $this->lang()];
        return $this->attempt(fn() => $this->app->content()->discardDraft($id, $lang, $this->by), "/edit?id=$id&lang=$lang", t('Entwurf verworfen. Du siehst wieder den veröffentlichten Stand.'));
    }

    private function listOf(int $id): string
    {
        return ($this->app->content()->entry($id)['type'] ?? '') === 'post' ? '/posts' : '/pages';
    }

    private function toTrash(): Response
    {
        $id = $this->id();
        return $this->attempt(fn() => $this->app->content()->trash($id, $this->by), $this->listOf($id), t('In den Papierkorb gelegt. Dort kannst du sie zurückholen.'));
    }

    private function trash(): Response
    {
        $c = $this->app->content();
        return $this->view('trash', t('Papierkorb'), ['entries' => [...$c->list('page', true), ...$c->list('post', true)]]);
    }

    private function untrash(): Response
    {
        $id = $this->id();
        return $this->attempt(fn() => $this->app->content()->untrash($id, $this->by), $this->listOf($id), t('Aus dem Papierkorb geholt.'));
    }

    private function destroy(): Response
    {
        return $this->attempt(fn() => $this->app->content()->destroy($this->id(), $this->by), '/trash', t('Endgültig gelöscht.'));
    }

    private function undo(): Response
    {
        return $this->attempt(fn() => $this->app->content()->undo($this->id(), $this->by), $this->req->str('from') === 'claude' ? '/claude' : '', t('Die Änderung ist zurückgenommen.'));
    }

    // ---- Editor-Schnittstelle ---------------------------------------------------------------

    private function apiSave(): Response
    {
        $in = $this->req->json() ?? [];
        [$id, $lang] = [(int) ($in['id'] ?? 0), is_string($in['lang'] ?? null) ? $in['lang'] : ''];
        $c = $this->app->content();
        try {
            $version = $c->saveDraft($id, $lang, is_array($in['doc'] ?? null) ? $in['doc'] : [], (int) ($in['version'] ?? 0), $this->by);
        } catch (Conflict $e) {
            return Response::json(['error' => $e->getMessage(), 'version' => $c->text($id, $lang)['version'] ?? 0], 409);
        }
        $t = $c->text($id, $lang);
        return Response::json(['version' => $version, 'status' => Content::status($t), 'slug' => $t['draft']['slug'], 'html' => $this->app->renderer()->fragment($c->entry($id), $lang, $t['draft'])]);
    }

    private function apiPublish(): Response
    {
        $in = $this->req->json() ?? [];
        [$id, $lang] = [(int) ($in['id'] ?? 0), is_string($in['lang'] ?? null) ? $in['lang'] : ''];
        $c = $this->app->content();
        return $this->app->db()->tx(function () use ($c, $id, $lang, $in) {
            $now = $c->text($id, $lang);
            if ($now && $now['version'] !== (int) ($in['version'] ?? 0)) {
                return Response::json(['error' => t('Diese Seite wurde inzwischen an anderer Stelle geändert (%s). Bitte neu laden.', (string) $now['updated_name']), 'version' => $now['version']], 409);
            }
            $r = $c->publish($id, $lang, $this->by);
            return Response::json(['version' => $r['version'], 'status' => 'live', 'url' => $this->app->url($c->path($id, $lang))]);
        });
    }

    /** Nach einer neuen Anmeldung in einem anderen Tab braucht eine offene Seite das neue Prüfzeichen. */
    private function apiSession(): Response
    {
        return Response::json(['csrf' => $this->app->auth()->csrf(), 'user' => $this->user['id']]);
    }

    private function apiPalette(): Response
    {
        $in = $this->req->json() ?? [];
        $accent = is_string($in['accent'] ?? null) && preg_match('/^#[0-9a-f]{6}$/iD', $in['accent']) ? strtolower($in['accent']) : '#1f6f5c';
        return Response::json(['palette' => Theme::look(['style' => in_array($in['style'] ?? null, Settings::STYLES, true) ? $in['style'] : 'klar', 'accent' => $accent, 'font' => 'figtree'], null)['vars']]);
    }

    private function mediaInfo(array $m): array
    {
        return ['id' => $m['id'], 'kind' => $m['kind'], 'name' => $m['name'], 'alt' => (object) $m['alt'], 'thumb' => $m['kind'] === 'image' ? $this->app->url('/uploads/' . ($m['variants'][480] ?? $m['file'])) : null];
    }

    private function apiMedia(): Response
    {
        $kind = in_array($this->req->q('kind'), ['image', 'pdf'], true) ? $this->req->q('kind') : null;
        return Response::json(['media' => array_map($this->mediaInfo(...), $this->app->media()->all($kind, $this->req->q('search'), 60, max(0, (int) $this->req->q('offset'))))]);
    }

    // ---- Bilder -----------------------------------------------------------------------------

    private function media(): Response
    {
        $media = $this->app->media();
        $page = max(1, (int) $this->req->q('page'));
        $search = $this->req->q('search');
        $rows = $media->all(null, $search, 41, ($page - 1) * 40);
        return $this->view('media', t('Bilder und Dateien'), [
            'items' => array_map(static fn($m) => $m + ['used' => $media->usedIn($m['id'])], array_slice($rows, 0, 40)), 'more' => count($rows) > 40, 'page' => $page, 'search' => $search, 'max' => self::maxUpload(),
        ]);
    }

    private function upload(): Response
    {
        $f = $this->req->files['file'] ?? null;
        $json = str_contains($this->req->header('accept'), 'application/json');
        try {
            if (!is_array($f) || !is_string($f['tmp_name'] ?? null) || in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                throw new InvalidInput(t('Die Datei ist zu groß für diesen Webspace (höchstens %s).', Renderer::size(self::maxUpload())));
            }
            if ($f['error'] !== UPLOAD_ERR_OK) {
                throw new InvalidInput($f['error'] === UPLOAD_ERR_NO_FILE ? t('Bitte eine Datei auswählen.') : t('Das Hochladen wurde unterbrochen. Bitte noch einmal versuchen.'));
            }
            $id = $this->app->media()->add($f['tmp_name'], (string) $f['name'], $this->by);
        } catch (InvalidInput $e) {
            return $json ? throw $e : $this->to('/media', $e->getMessage(), 'error');
        }
        return $json ? Response::json($this->mediaInfo($this->app->media()->get($id))) : $this->to('/media', t('Hochgeladen.'));
    }

    private function alt(): Response
    {
        $alt = $this->req->post['alt'] ?? [];
        $save = fn() => $this->app->media()->setAlt($this->id(), is_array($alt) ? $alt : [], $this->by);
        if (str_contains($this->req->header('accept'), 'application/json')) {
            $save();
            return Response::json(['ok' => true]);
        }
        return $this->attempt($save, '/media', t('Bildbeschreibung gespeichert.'));
    }

    private function mediaDelete(): Response
    {
        return $this->attempt(fn() => $this->app->media()->delete($this->id(), $this->by), '/media', t('Gelöscht.'));
    }

    // ---- Nachrichten ------------------------------------------------------------------------

    private function messages(): Response
    {
        $db = $this->app->db();
        $page = max(1, (int) $this->req->q('page'));
        $rows = $db->all('SELECT * FROM messages ORDER BY id DESC LIMIT 31 OFFSET ?', [($page - 1) * 30]);
        $res = $this->view('messages', t('Nachrichten'), ['items' => array_slice($rows, 0, 30), 'more' => count($rows) > 30, 'page' => $page]);
        $db->run('UPDATE messages SET read_at = ? WHERE read_at IS NULL AND id <= ?', [time(), $rows[0]['id'] ?? 0]);
        return $res;
    }

    private function messageDelete(): Response
    {
        $this->app->db()->run('DELETE FROM messages WHERE id = ?', [$this->id()]);
        return $this->to('/messages', t('Nachricht gelöscht.'));
    }

    // ---- Claude -----------------------------------------------------------------------------

    private function claude(): Response
    {
        $c = $this->app->content();
        $changes = $c->changes()->all('claude', 60, $this->by->isAdmin() ? null : $this->by->userId);
        return $this->view('claude', t('Claude'), [
            'connections' => $this->app->oauth()->connections($this->by), 'changes' => array_map(static fn($x) => $x + $c->describe($x), $changes),
            'url' => $this->app->absolute('/mcp'), 'sub' => $this->req->base !== '',
        ]);
    }

    private function revoke(): Response
    {
        $this->app->oauth()->revoke($this->id(), $this->by);
        return $this->to('/claude', t('Die Verbindung ist getrennt.'));
    }

    // ---- Design und Einstellungen -----------------------------------------------------------

    private function design(): Response
    {
        $d = $this->app->settings()->get('design');
        $logo = $d['logo'] ? $this->app->media()->get($d['logo']) : null;
        return $this->view('design', t('Design'), ['design' => $d, 'data' => ['suggest' => Theme::SUGGEST, 'media' => (object) ($logo ? [$logo['id'] => $this->mediaInfo($logo)] : []), 'api' => $this->app->url('/admin/api'), 'lang' => $this->app->settings()->defaultLang()] + $this->mediaConfig(), 'home' => $this->app->content()->home(), 'themes' => $this->app->custom()->all('theme')]);
    }

    private function designSave(): Response
    {
        $design = ['style' => $this->req->str('style'), 'logo' => $this->req->str('logo'), 'header' => $this->req->str('header') ?: 'normal'];
        if (in_array($design['style'], Settings::STYLES, true)) {
            $design += ['accent' => $this->req->str('accent'), 'font' => $this->req->str('font')];
        }
        return $this->attempt(fn() => $this->app->settings()->update(['design' => $design], $this->by), '/design', t('Das neue Design ist online.'));
    }

    private function theme(array $given = [], string $error = ''): Response
    {
        $key = $this->req->str('theme') ?: $this->req->q('theme');
        $theme = $given + $this->app->custom()->need('theme', $key);
        return $this->view('theme', $theme['name'], ['key' => $key, 'theme' => $theme, 'error' => $error, 'active' => $this->app->settings()->get('design')['style'] === $key, 'home' => $this->app->content()->home(),
            'data' => ['api' => $this->app->url('/admin/api')]], $error === '' ? 200 : 422);
    }

    /** @return array<string,mixed> */
    private function themeForm(): array
    {
        $out = [];
        foreach (['name', 'base', 'accent', 'font', 'heading_font', ...array_keys(Theme::SIZES)] as $k) {
            $out[$k] = $this->req->str($k);
        }
        $colors = $this->req->post['colors'] ?? [];
        $out['colors'] = array_map(static fn($c) => is_string($c) ? $c : '', is_array($colors) ? array_intersect_key($colors, array_flip(Theme::COLORS)) : []);
        return $out + ($this->req->str('drop_css') !== '' ? ['css' => ''] : []);
    }

    private function themeNew(): Response
    {
        $d = $this->app->settings()->get('design');
        $own = $this->app->custom()->theme($d['style']);
        $r = $this->app->custom()->saveTheme(null, $own ? ['name' => t('Eigenes Thema')] + $own : Theme::from($d, t('Eigenes Thema')), $this->by);
        return $this->to('/theme?theme=' . $r['key']);
    }

    private function themeSave(): Response
    {
        $form = $this->themeForm();
        $key = $this->req->str('theme');
        try {
            $this->app->custom()->saveTheme($key, $form, $this->by);
        } catch (InvalidInput $e) {
            return $this->theme($form, (string) preg_replace('/ \[\w+\]/', '', $e->getMessage()));
        }
        if ($this->req->str('apply') !== '') {
            $this->app->settings()->update(['design' => ['style' => $key]], $this->by);
            return $this->to("/theme?theme=$key", t('Dieses Thema ist jetzt online.'));
        }
        return $this->to("/theme?theme=$key", t('Gespeichert.'));
    }

    private function themeDelete(): Response
    {
        return $this->attempt(fn() => $this->app->custom()->delete('theme', $this->req->str('theme'), $this->by), '/design', t('Gelöscht.'));
    }

    /** Werte für die Vorschau, während jemand am Thema dreht. */
    private function apiTheme(): Response
    {
        $in = $this->req->json() ?? [];
        $look = Theme::look(['style' => ''], Theme::check(is_array($in['theme'] ?? null) ? array_filter($in['theme'], static fn($x) => is_string($x) || is_array($x)) : []));
        return Response::json(['vars' => $look['vars'] + $look['sizes'], 'class' => "style-{$look['base']} font-{$look['font']}", 'scheme' => $look['scheme']]);
    }

    // ---- Eigene Bausteine -------------------------------------------------------------------

    private function blocks(): Response
    {
        $c = $this->app->custom();
        $types = [];
        foreach ($c->all('block') as $key => $b) {
            $types[$key] = $b + ['used' => $c->usedIn($key)];
        }
        return $this->view('blocks', t('Eigene Bausteine'), ['types' => $types]);
    }

    private function blockPreview(): Response
    {
        $type = $this->req->q('type');
        $this->app->custom()->need('block', $type);
        return $this->app->renderer()->sample($type, $this->app->settings()->defaultLang(), false)->with('Cache-Control', 'no-store')->with('X-Robots-Tag', 'noindex');
    }

    private function blockDelete(): Response
    {
        return $this->attempt(fn() => $this->app->custom()->delete('block', $this->req->str('type'), $this->by), '/blocks', t('Gelöscht.'));
    }

    private function settings(string $error = '', int $status = 200): Response
    {
        return $this->view('settings', t('Einstellungen'), ['s' => $this->app->settings(), 'old' => $error !== '' ? $this->req->post : [], 'error' => $error, 'pages' => $this->app->content()->list('page'), 'zip' => class_exists(\ZipArchive::class)], $status);
    }

    private function settingsSave(): Response
    {
        $p = $this->req->post;
        $new = ['langs' => is_array($p['langs'] ?? null) ? $p['langs'] : []];
        foreach (['site_name', 'tagline', 'footer', 'news_title'] as $k) {
            $new[$k] = array_intersect_key(is_array($p[$k] ?? null) ? $p[$k] : [], array_flip($this->app->settings()->langs()));
        }
        $new += ['contact_email' => trim($this->req->str('contact_email')), 'privacy_page' => $this->req->str('privacy_page'), 'news_nav' => $this->req->str('news_nav') === '1'];
        try {
            $this->app->settings()->update($new, $this->by);
        } catch (InvalidInput $e) {
            return $this->settings($e->getMessage(), 422);
        }
        return $this->to('/settings', t('Einstellungen gespeichert.'));
    }

    private function adoptAddress(): Response
    {
        return $this->attempt(fn() => $this->app->settings()->update(['base_url' => $this->here()], $this->by), '', t('Die neue Adresse ist übernommen.'));
    }

    private function backup(): Response
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new InvalidInput(t('Auf diesem Webspace fehlt die PHP-Erweiterung „zip“. Kopiere stattdessen die Ordner data/ und uploads/ per FTP.'));
        }
        @set_time_limit(0);
        $dir = $this->app->dataDir;
        foreach (glob("$dir/backup-*") ?: [] as $old) {
            if (filemtime($old) < time() - 3600) {
                unlink($old);
            }
        }
        $stem = "$dir/backup-" . bin2hex(random_bytes(16));
        // Eine Momentaufnahme statt der Datei selbst, damit laufende Änderungen nichts beschädigen.
        $this->app->db()->copyTo("$stem.sqlite");
        try {
            $zip = new \ZipArchive();
            $zip->open("$stem.zip", \ZipArchive::CREATE | \ZipArchive::EXCL);
            $zip->addFile("$stem.sqlite", 'data/' . $this->app->config('database'));
            $zip->addFile("$dir/config.php", 'data/config.php');
            $root = $this->app->uploadsDir;
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $f) {
                if ($f->isFile() && $f->getFilename()[0] !== '.') {
                    $name = 'uploads/' . str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
                    $zip->addFile($f->getPathname(), $name);
                    $zip->setCompressionName($name, \ZipArchive::CM_STORE);
                }
            }
            if (!$zip->close()) {
                throw new InvalidInput(t('Die Sicherung konnte nicht geschrieben werden. Ist der Webspace voll?'));
            }
        } finally {
            @unlink("$stem.sqlite");
        }
        return Response::download("$stem.zip", 'easy-cms-' . date('Y-m-d') . '.zip')->with('Cache-Control', 'no-store');
    }

    // ---- Benutzer ---------------------------------------------------------------------------

    private function users(): Response
    {
        return $this->view('users', t('Benutzer'), ['users' => $this->app->users()->all()]);
    }

    private function userEdit(string $error = '', int $status = 200): Response
    {
        $id = $this->id();
        $edit = $id ? ($this->app->users()->get($id) ?? throw new NotFound(t('Diesen Benutzer gibt es nicht.'))) : ['id' => 0, 'name' => '', 'email' => '', 'role' => 'editor', 'active' => 1];
        if ($error !== '') {
            $edit = ['name' => $this->req->str('name'), 'email' => $this->req->str('email'), 'role' => $this->req->str('role'), 'active' => (int) $this->req->str('active')] + $edit;
        }
        return $this->view('user', $id ? t('Benutzer bearbeiten') : t('Benutzer anlegen'), ['edit' => $edit, 'error' => $error], $status);
    }

    private function userSave(): Response
    {
        $r = $this->req;
        $u = $this->app->users();
        try {
            if ($id = $this->id()) {
                $this->app->db()->tx(function () use ($u, $id, $r) {
                    $u->update($id, $r->str('name'), $r->str('email'), $r->str('role'), $r->str('active') === '1');
                    if ($r->str('password') !== '') {
                        $u->setPassword($id, $r->str('password'));
                    }
                });
            } else {
                $u->create($r->str('name'), $r->str('email'), $r->str('role'), $r->str('password'), $this->user['locale']);
            }
        } catch (InvalidInput $e) {
            return $this->userEdit($e->getMessage(), 422);
        }
        return $this->to('/users', t('Gespeichert.'));
    }

    private function userDelete(): Response
    {
        $this->app->users()->delete($this->id());
        return $this->to('/users', t('Benutzer gelöscht. Seine Inhalte bleiben erhalten.'));
    }

    private function profile(string $error = '', int $status = 200): Response
    {
        if ($this->req->q('changed') === '1') {
            $this->app->auth()->flash(t('Dein neues Passwort gilt ab sofort.'));
        }
        return $this->view('profile', t('Mein Konto'), ['error' => $error], $status);
    }

    private function profileSave(): Response
    {
        $r = $this->req;
        try {
            // Wer die Adresse ändert, könnte sich damit ein neues Passwort schicken lassen.
            if (strcasecmp(trim($r->str('email')), $this->user['email']) !== 0) {
                $this->checkOwnPassword();
            }
            $this->app->users()->update($this->user['id'], $r->str('name'), $r->str('email'), $this->user['role'], true);
        } catch (InvalidInput $e) {
            return $this->profile($e->getMessage(), 422);
        }
        $this->app->users()->setLocale($this->user['id'], $r->str('locale'));
        I18n::setLocale($r->str('locale'));
        return $this->to('/profile', t('Gespeichert.'));
    }

    private function checkOwnPassword(): void
    {
        $key = "own-password:{$this->user['id']}";
        if ($this->app->throttle()->count($key, 900) >= 8) {
            throw new InvalidInput(t('Zu viele Versuche. Bitte in 15 Minuten noch einmal probieren.'));
        }
        if (!password_verify($this->req->str('current'), $this->user['password_hash'])) {
            $this->app->throttle()->hit($key);
            throw new InvalidInput(t('Das aktuelle Passwort stimmt nicht.'));
        }
    }

    private function password(): Response
    {
        try {
            $this->checkOwnPassword();
            $this->app->users()->setPassword($this->user['id'], $this->req->str('password'));
        } catch (InvalidInput $e) {
            return $this->profile($e->getMessage(), 422);
        }
        // Alle anderen Anmeldungen sind beendet, diese hier geht mit neuem Cookie weiter.
        return $this->app->auth()->start($this->user['id'], Response::redirect($this->app->url('/admin/profile?changed=1')));
    }
}
