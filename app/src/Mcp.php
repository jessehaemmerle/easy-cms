<?php
declare(strict_types=1);

namespace EasyCms;

/** Schnittstelle für Claude: Model Context Protocol über HTTP, ohne Sitzungen, Antworten als JSON. */
final class Mcp
{
    private const VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26'];
    private const INSTRUCTIONS = <<<'TXT'
        This connector edits one website that runs on Easy CMS. Start with get_site_overview: it lists languages, pages, posts and the available content blocks.
        Read a page with get_page before changing it, and pass its version to update_page. Prefer block_changes for small edits so everything else stays untouched.
        Changes go live immediately unless you pass publish: false. Every change can be taken back with undo_change or restore_version, so tell the user what you changed and link to the page.
        If a result says that an unfinished draft by a person was found, ask the user before publishing it.
        If the site has several languages, offer to update the other language versions too.
        TXT;

    public function __construct(private App $app)
    {
    }

    public function handle(Request $req): Response
    {
        I18n::setLocale('en');
        return $this->answer($req)->with('Cache-Control', 'no-store');
    }

    private function answer(Request $req): Response
    {
        $origin = $req->header('origin');
        if ($origin !== '' && !in_array(parse_url($origin, PHP_URL_HOST), ['claude.ai', 'claude.com', parse_url('http://' . $req->host, PHP_URL_HOST)], true)) {
            return self::error(null, -32000, 'Origin not allowed.', 403);
        }
        $by = $this->app->oauth()->actor($req);
        if (!$by) {
            // „invalid_token“ steht nur da, wenn der Anmelde-Kopf angekommen ist; der Selbsttest liest das ab.
            $given = $req->header('authorization') !== '' ? 'error="invalid_token", ' : '';
            return self::error(null, -32000, 'Sign in required.', 401)
                ->with('WWW-Authenticate', 'Bearer ' . $given . 'resource_metadata="' . $this->app->absolute('/.well-known/oauth-protected-resource/mcp') . '"');
        }
        if ($req->method !== 'POST') {
            return self::error(null, -32000, 'Use POST.', 405)->with('Allow', 'POST');
        }
        $version = $req->header('mcp-protocol-version');
        if ($version !== '' && !in_array($version, self::VERSIONS, true)) {
            return self::error(null, -32000, 'Unsupported protocol version. Supported: ' . implode(', ', self::VERSIONS), 400);
        }
        $in = $req->json();
        if ($in === null) {
            return self::error(null, -32700, 'Invalid JSON.', 400);
        }
        $batch = array_is_list($in);
        if ($batch && ($in === [] || count($in) > 20)) {
            return self::error(null, -32600, 'Invalid request.', 400);
        }
        $out = [];
        foreach ($batch ? $in : [$in] as $msg) {
            if (($r = $this->message($msg, $by)) !== null) {
                $out[] = $r;
            }
        }
        return $out === [] ? new Response('', 202) : Response::json($batch ? $out : $out[0]);
    }

    /** @return array<string,mixed>|null keine Antwort auf Benachrichtigungen */
    private function message(mixed $m, Actor $by): ?array
    {
        $id = is_array($m) ? ($m['id'] ?? null) : null;
        $fail = static fn(int $code, string $text) => ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $text]];
        if (!is_array($m) || ($m['jsonrpc'] ?? '') !== '2.0' || (isset($m['method']) && !is_string($m['method'])) || !(is_string($id) || is_int($id) || $id === null)) {
            return $fail(-32600, 'Invalid request.');
        }
        if (!isset($m['method']) || $id === null) {
            return null;
        }
        $params = is_array($m['params'] ?? null) ? $m['params'] : [];
        $tools = new Tools($this->app, $by);
        switch ($m['method']) {
            case 'initialize':
                $want = $params['protocolVersion'] ?? '';
                $result = [
                    'protocolVersion' => in_array($want, self::VERSIONS, true) ? $want : self::VERSIONS[0], 'capabilities' => ['tools' => ['listChanged' => false]],
                    'serverInfo' => ['name' => 'easy-cms', 'title' => $this->app->settings()->text('site_name', $this->app->settings()->defaultLang()), 'version' => EASYCMS_VERSION],
                    'instructions' => self::INSTRUCTIONS,
                ];
                break;
            case 'ping':
                $result = (object) [];
                break;
            case 'tools/list':
                $result = ['tools' => $tools->list()];
                break;
            case 'tools/call':
                $name = $params['name'] ?? null;
                if (!is_string($name) || !$tools->has($name)) {
                    return $fail(-32602, 'Unknown tool.');
                }
                $result = $this->call($tools, $name, is_array($params['arguments'] ?? null) ? $params['arguments'] : []);
                break;
            default:
                return $fail(-32601, 'Method not found.');
        }
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    private function call(Tools $tools, string $name, array $args): array
    {
        try {
            return ['content' => [['type' => 'text', 'text' => Util::json($tools->call($name, $args))]]];
        } catch (InvalidInput | Conflict | NotFound | Forbidden $e) {
            $text = $e->getMessage();
        } catch (\Throwable $e) {
            error_log("Easy CMS, Werkzeug $name: $e");
            $text = 'Something went wrong on the website. Nothing was changed. The server log has the details.';
        }
        return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => true];
    }

    private static function error(?int $id, int $code, string $text, int $status): Response
    {
        return Response::json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $text]], $status);
    }
}
