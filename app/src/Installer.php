<?php
declare(strict_types=1);

namespace EasyCms;

final class Installer
{
    public function __construct(private App $app)
    {
    }

    public function handle(Request $req): Response
    {
        if ($req->path !== '/install') {
            return in_array($req->path, ['/', '/admin', '/index.php'], true) ? Response::redirect($this->app->url('/install')) : new Response('', 404);
        }
        $problems = $this->problems();
        $data = [];
        foreach (['site_name', 'lang', 'name', 'email', 'password', 'locale'] as $k) {
            $data[$k] = $req->str($k);
        }
        if ($req->q('locale') !== '') {
            I18n::setLocale($req->q('locale'));
        }
        $error = '';
        if ($req->method === 'POST' && !$problems) {
            I18n::setLocale($data['locale']);
            try {
                $this->install($data, $req->origin() . $req->base);
                $app = new App($this->app->root, $this->app->dataDir, $this->app->uploadsDir);
                $this->adopt($app);
                return $app->auth()->start(1, Response::redirect($this->app->url('/admin?welcome=1')));
            } catch (InvalidInput $e) {
                $error = $e->getMessage();
            }
        }
        return View::response('install', ['app' => $this->app, 'problems' => $problems, 'error' => $error, 'data' => $data, 'https' => $req->scheme === 'https'], $error !== '' ? 422 : 200);
    }

    /** Die laufende Anfrage soll nach der Installation mit der neuen Konfiguration weitergehen. */
    private function adopt(App $app): void
    {
        $app->base = $this->app->base;
    }

    /** @return list<string> Was dem Webspace fehlt */
    public function problems(): array
    {
        $out = [];
        if (PHP_VERSION_ID < 80100) {
            $out[] = t('PHP %s ist zu alt. Nötig ist mindestens PHP 8.1. Das lässt sich meist im Kundenbereich deines Webhosters umstellen.', PHP_VERSION);
        }
        foreach (['pdo_sqlite', 'mbstring', 'dom', 'gd'] as $ext) {
            if (!extension_loaded($ext)) {
                $out[] = t('Die PHP-Erweiterung „%s“ fehlt. Dein Webhoster kann sie einschalten.', $ext);
            }
        }
        foreach (['data' => $this->app->dataDir, 'uploads' => $this->app->uploadsDir] as $name => $dir) {
            if ((!is_dir($dir) && !@mkdir($dir, 0755, true)) || !is_writable($dir)) {
                $out[] = t('Der Ordner „%s“ ist nicht beschreibbar. Gib ihm im FTP-Programm die Rechte 755 oder 775.', $name);
            }
        }
        return $out;
    }

    /** @param array<string,string> $data site_name, lang, name, email, password, locale */
    public function install(array $data, string $baseUrl): void
    {
        $configFile = $this->app->dataDir . '/config.php';
        if ($this->app->installed() || is_file($configFile)) {
            throw new \RuntimeException('Easy CMS ist schon installiert.');
        }
        $site = trim($data['site_name']);
        if ($site === '' || mb_strlen($site) > 80) {
            throw new InvalidInput(t('Bitte einen Namen für die Website eingeben (höchstens 80 Zeichen).'));
        }
        if (!isset(I18n::SITE_LANGS[$data['lang']])) {
            throw new InvalidInput(t('Bitte eine Sprache für die Website wählen.'));
        }
        $dbName = 'cms-' . bin2hex(random_bytes(16)) . '.sqlite';
        $file = $this->app->dataDir . '/' . $dbName;
        try {
            $db = new Db($file);
            $db->migrate();
            $db->tx(function () use ($db, $data, $site, $baseUrl) {
                $changes = new Changes($db);
                $settings = new Settings($db, $changes);
                $user = (new Users($db))->create($data['name'], $data['email'], 'admin', $data['password'], $data['locale'] ?? 'de');
                $settings->init(['langs' => [$data['lang']], 'site_name' => [$data['lang'] => $site], 'base_url' => rtrim($baseUrl, '/'), 'contact_email' => trim($data['email'])]);
                $this->seed($db, new Content($db, $changes, $settings, new Custom($db, $changes, $settings)), $settings, $data['lang'], $site, new Actor($user, 'admin', 'hand'));
            });
            $zone = date_default_timezone_get();
            $config = ['database' => $dbName, 'secret' => bin2hex(random_bytes(32)), 'timezone' => $zone === 'UTC' ? 'Europe/Berlin' : $zone, 'mailer' => ($data['mailer'] ?? '') === 'log' ? 'log' : 'mail'];
            $h = @fopen($configFile, 'xb') ?: throw new \RuntimeException('data/config.php lässt sich nicht anlegen.');
            fwrite($h, "<?php\n// Von Easy CMS angelegt. Nicht löschen: Hier steht, wo die Datenbank liegt.\nreturn " . var_export($config, true) . ";\n");
            fclose($h);
            @chmod($configFile, 0600);
            @chmod($file, 0600);
        } catch (\Throwable $e) {
            unset($db);
            @unlink($file);
            throw $e;
        }
    }

    /** Startinhalte, damit niemand vor einer leeren Seite sitzt. */
    private function seed(Db $db, Content $c, Settings $settings, string $lang, string $site, Actor $by): void
    {
        $seed = require $this->app->root . '/app/lang/seed.' . ($lang === 'de' ? 'de' : 'en') . '.php';
        $ids = [];
        foreach ($seed as $key => $p) {
            $doc = json_decode(str_replace(['{site}', '"{contact}"'], [substr(Util::json($site), 1, -1), '"page:' . ($ids['contact'] ?? 0) . '"'], Util::json($p['doc'])), true);
            $ids[$key] = $c->create('page', $lang, $doc, $by, $p['place'], $p['publish'])['id'];
        }
        $db->run('UPDATE entries SET is_home = 1, sort = 0 WHERE id = ?', [$ids['home']]);
        if (isset($ids['privacy'])) {
            $settings->init(['privacy_page' => $ids['privacy']]);
        }
    }
}
