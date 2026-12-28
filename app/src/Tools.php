<?php
declare(strict_types=1);

namespace EasyCms;

/**
 * Was Claude auf der Website tun kann. Alles läuft über dieselben Klassen wie der Admin-Bereich,
 * mit den Rechten des Benutzers, der verbunden hat. Bewusst nicht dabei: Kontaktnachrichten,
 * Benutzer, Passwörter, Empfängeradresse und endgültiges Löschen.
 */
final class Tools
{
    private const MAX_RESULT = 120_000;

    public function __construct(private App $app, private Actor $by)
    {
    }

    /** @return array<string,array{title:string,description:string,args:array<string,array>,required?:list<string>,read?:bool,destructive?:bool,admin?:bool}> */
    private static function defs(): array
    {
        $str = static fn(string $d, array $more = []) => ['type' => 'string', 'description' => $d] + $more;
        $int = static fn(string $d) => ['type' => 'integer', 'description' => $d];
        $bool = static fn(string $d) => ['type' => 'boolean', 'description' => $d];
        $byLang = static fn(string $d) => ['type' => 'object', 'description' => "$d Keys are language codes, e.g. {\"de\": \"…\"}.", 'additionalProperties' => ['type' => 'string']];
        $id = $int('Id of the page or post.');
        $lang = $str('Language code, e.g. "de".');
        $blocks = ['type' => 'array', 'items' => ['type' => 'object'], 'description' => 'The content from top to bottom. Each block is {"type": "...", ...fields}. Types and fields are listed in get_site_overview under block_types. The page title is shown as the main heading automatically, unless the first block is a hero with a heading.'];
        $doc = [
            'title' => $str('Title, also used in the menu.'),
            'slug' => $str('Last part of the address. Left out: made from the title, or unchanged. Old addresses redirect.'),
            'description' => $str('One or two sentences for search engines and previews.'),
            'image' => ['type' => ['integer', 'null'], 'description' => 'Media id of the preview image (header image for posts).'],
            'date' => $str('Posts only: date as YYYY-MM-DD.'),
        ];
        $publish = $bool('Default true: visible on the website right away. False keeps it as a draft.');
        $include = $bool('Only after the user agreed: also publish the unfinished draft a person left on this page.');
        return [
            'get_site_overview' => ['title' => 'Get site overview', 'read' => true, 'args' => ['posts_offset' => $int('Skip this many posts, for sites with more than 100.')],
                'description' => 'Languages, design, all pages and posts with ids, status and addresses, the trash, and the reference of content blocks. Call this first.'],
            'get_page' => ['title' => 'Read a page', 'read' => true, 'args' => ['id' => $id, 'lang' => $lang, 'block_ids' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Only return these blocks, for very long pages.']], 'required' => ['id', 'lang'],
                'description' => 'Full content of a page or post in one language: the draft, its version number and, if different, what is currently published.'],
            'create_page' => ['title' => 'Create a page or post', 'args' => ['type' => $str('"page" (default) or "post" for news.', ['enum' => ['page', 'post']]), 'lang' => $lang] + $doc + ['blocks' => $blocks,
                'nav' => $str('Pages only: where it is linked. Default none.', ['enum' => ['none', 'main', 'footer']]), 'parent_id' => $int('Pages only: makes it a sub-page of this page.'), 'publish' => $publish], 'required' => ['title', 'lang', 'blocks'],
                'description' => 'Creates a new page or news post and publishes it.'],
            'add_translation' => ['title' => 'Add a language version', 'args' => ['id' => $id, 'lang' => $lang] + $doc + ['blocks' => $blocks, 'publish' => $publish], 'required' => ['id', 'lang', 'title', 'blocks'],
                'description' => 'Adds a translation to an existing page or post. The language must be set up on the site.'],
            'update_page' => ['title' => 'Change a page', 'destructive' => true, 'args' => ['id' => $id, 'lang' => $lang, 'version' => $int('The version from get_page. The change is refused if someone edited the page in the meantime.')] + $doc + [
                'blocks' => ['description' => 'Replaces the whole content. Use block_changes for small edits.'] + $blocks,
                'block_changes' => ['type' => 'array', 'description' => 'Changes to single blocks, applied in order. Everything else stays as it is.', 'items' => ['type' => 'object', 'required' => ['action'], 'additionalProperties' => false, 'properties' => [
                    'action' => $str('What to do.', ['enum' => ['update', 'add', 'remove', 'move']]),
                    'block_id' => $str('The block to update, remove or move.'),
                    'after' => $str('For add and move: id of the block it goes after, or "start". Left out: at the end.'),
                    'data' => ['type' => 'object', 'description' => 'For update: only the fields that change. For add: the new block including its type.'],
                ]]], 'publish' => $publish, 'include_unfinished_draft' => $include], 'required' => ['id', 'lang', 'version'],
                'description' => 'Changes a page or post and publishes the change. Fields you leave out stay as they are.'],
            'publish_page' => ['title' => 'Publish a page', 'args' => ['id' => $id, 'lang' => $lang, 'include_unfinished_draft' => $include], 'required' => ['id', 'lang'], 'description' => 'Publishes the current draft of a page or post.'],
            'unpublish_page' => ['title' => 'Take a page offline', 'destructive' => true, 'args' => ['id' => $id, 'lang' => $lang], 'required' => ['id', 'lang'], 'description' => 'Hides one language version from the website. The content stays as a draft.'],
            'trash_page' => ['title' => 'Move a page to the trash', 'destructive' => true, 'args' => ['id' => $id], 'required' => ['id'], 'description' => 'Moves a page or post with all languages to the trash. It can be restored; permanent deletion is only possible by hand.'],
            'restore_from_trash' => ['title' => 'Restore from the trash', 'args' => ['id' => $id], 'required' => ['id'], 'description' => 'Brings a page or post back from the trash.'],
            'arrange_page' => ['title' => 'Move a page in the menu', 'args' => ['id' => $id, 'nav' => $str('Where the page is linked.', ['enum' => ['none', 'main', 'footer']]), 'parent_id' => ['type' => ['integer', 'null'], 'description' => 'Makes it a sub-page of this page; null for the top level.'],
                'position' => $int('Position among pages with the same parent, 0 is first.')], 'required' => ['id'], 'description' => 'Changes menu, parent page or order.'],
            'list_versions' => ['title' => 'List earlier versions', 'read' => true, 'args' => ['id' => $id, 'lang' => $lang], 'required' => ['id', 'lang'], 'description' => 'Every version that was once published, newest first. Entries with unpublished_draft are drafts a person wrote and Claude then replaced; restoring one brings it back as a draft, not online.'],
            'restore_version' => ['title' => 'Restore an earlier version', 'destructive' => true, 'args' => ['id' => $id, 'lang' => $lang, 'version_id' => $int('version_id from list_versions.'), 'include_unfinished_draft' => $bool('Set to true only after the user agreed that a person\'s unpublished draft on this page is replaced.')], 'required' => ['id', 'lang', 'version_id'], 'description' => 'Publishes an earlier version again. The current one stays in the history.'],
            'list_changes' => ['title' => 'List recent changes', 'read' => true, 'args' => ['only_claude' => $bool('Only changes made through Claude.')], 'description' => 'The latest changes on the site with their change_id, for undo_change.'],
            'undo_change' => ['title' => 'Undo a change', 'destructive' => true, 'args' => ['change_id' => $int('change_id from an earlier result or from list_changes.')], 'required' => ['change_id'], 'description' => 'Takes back exactly one change. Refused if the same content was edited again since.'],
            'list_media' => ['title' => 'List images and PDFs', 'read' => true, 'args' => ['search' => $str('Part of the file name or description.'), 'offset' => $int('Skip this many files.')], 'description' => 'Images and PDF files in the media library with ids, 100 at a time, newest first.'],
            'import_image' => ['title' => 'Import an image', 'args' => ['url' => $str('Public https address of a JPG, PNG, WebP or GIF, or of a PDF.'), 'alt' => $byLang('What the image shows, for people who cannot see it.')], 'required' => ['url'],
                'description' => 'Copies an image from the web into the media library and returns its id. Only use images the user may publish.'],
            'set_image_alt' => ['title' => 'Describe an image', 'args' => ['id' => $int('Media id.'), 'alt' => $byLang('What the image shows.')], 'required' => ['id', 'alt'], 'description' => 'Sets the alternative text of an image.'],
            'update_site_settings' => ['title' => 'Change site texts', 'destructive' => true, 'admin' => true, 'args' => ['site_name' => $byLang('Name of the website.'), 'tagline' => $byLang('Short line about the site.'), 'footer' => $byLang('Text in the footer.'), 'news_title' => $byLang('Heading of the news page.')],
                'description' => 'Changes name, tagline, footer text or the title of the news page.'],
            'update_design' => ['title' => 'Change the design', 'destructive' => true, 'admin' => true, 'args' => ['style' => $str('klar: light and plain, warm: soft and rounded, magazin: strong typography, nacht: dark.', ['enum' => Settings::STYLES]),
                'accent' => $str('Accent colour as #rrggbb. Readable text colours are derived automatically.'), 'font' => $str('Typeface.', ['enum' => Settings::FONTS]), 'logo' => ['type' => ['integer', 'null'], 'description' => 'Media id of the logo; null shows the site name.']],
                'description' => 'Changes style, colour, typeface or logo of the whole website.'],
        ];
    }

    /** @return list<array<string,mixed>> */
    public function list(): array
    {
        $out = [];
        foreach (self::defs() as $name => $d) {
            if (!empty($d['admin']) && !$this->by->isAdmin()) {
                continue;
            }
            $read = $d['read'] ?? false;
            $out[] = [
                'name' => $name, 'title' => $d['title'], 'description' => $d['description'],
                'inputSchema' => ['type' => 'object', 'properties' => (object) $d['args'], 'required' => $d['required'] ?? [], 'additionalProperties' => false],
                'annotations' => ['title' => $d['title'], 'readOnlyHint' => $read, 'destructiveHint' => $d['destructive'] ?? false, 'idempotentHint' => $read, 'openWorldHint' => $name === 'import_image'],
            ];
        }
        return $out;
    }

    public function has(string $name): bool
    {
        return isset(self::defs()[$name]);
    }

    /** @param array<string,mixed> $args @return array<string,mixed> */
    public function call(string $name, array $args): array
    {
        $def = self::defs()[$name];
        if (!empty($def['admin'])) {
            $this->by->requireAdmin();
        }
        $a = self::check(['type' => 'object', 'properties' => $def['args'], 'required' => $def['required'] ?? [], 'additionalProperties' => false], $args, '');
        $c = $this->app->content();
        return match ($name) {
            'get_site_overview' => $this->overview(max(0, $a['posts_offset'] ?? 0)),
            'get_page' => $this->read($a['id'], $a['lang'], $a['block_ids'] ?? null),
            'create_page' => $this->create($a),
            'add_translation' => $this->written($a['id'], $a['lang'], $c->translate($a['id'], $a['lang'], $this->doc($a), $this->by, $a['publish'] ?? true)),
            'update_page' => $this->update($a),
            'publish_page' => $this->written($a['id'], $a['lang'], $c->publish($a['id'], $a['lang'], $this->by, $a['include_unfinished_draft'] ?? false)),
            'unpublish_page' => $this->written($a['id'], $a['lang'], $c->unpublish($a['id'], $a['lang'], $this->by)),
            'trash_page' => $c->trash($a['id'], $this->by) + ['note' => 'Moved to the trash. restore_from_trash brings it back.'],
            'restore_from_trash' => $c->untrash($a['id'], $this->by) + ['page' => $this->summary($c->entry($a['id']))],
            'arrange_page' => $c->arrange($a['id'], array_diff_key($a, ['id' => 1]), $this->by) + ['page' => $this->summary($c->entry($a['id']))],
            'list_versions' => $this->versions($a['id'], $a['lang']),
            'restore_version' => $this->written($a['id'], $a['lang'], $c->restore($a['id'], $a['lang'], $a['version_id'], $this->by, $a['include_unfinished_draft'] ?? false)),
            'list_changes' => ['changes' => array_map(fn($x) => $this->change($x), $c->changes()->all(($a['only_claude'] ?? false) ? 'claude' : null, 40))],
            'undo_change' => $this->undo($a['change_id']),
            'list_media' => ['media' => array_map($this->media(...), $this->app->media()->all(null, $a['search'] ?? '', 100, max(0, $a['offset'] ?? 0)))],
            'import_image' => $this->import($a['url'], $a['alt'] ?? []),
            'set_image_alt' => ['change_id' => $this->app->media()->setAlt($a['id'], $a['alt'], $this->by)],
            'update_site_settings' => $this->settings($a),
            'update_design' => $a === [] ? throw new InvalidInput('Nothing to change.') : ['change_id' => $this->app->settings()->update(['design' => $a], $this->by), 'design' => $this->app->settings()->get('design'), 'url' => $this->app->absolute('/')],
        };
    }

    /** Prüft Angaben gegen die Beschreibung, damit Fehler verständlich gemeldet werden. */
    private static function check(array $schema, mixed $v, string $where): mixed
    {
        $types = (array) ($schema['type'] ?? 'object');
        // Manche Programme schicken Listen und Objekte als JSON-Text.
        if (is_string($v) && !in_array('string', $types, true) && array_intersect($types, ['array', 'object']) && is_array($x = json_decode($v, true))) {
            $v = $x;
        }
        $ok = false;
        foreach ($types as $t) {
            $ok = $ok || match ($t) {
                'string' => is_string($v), 'integer' => is_int($v), 'boolean' => is_bool($v), 'null' => $v === null,
                'array' => is_array($v) && array_is_list($v), 'object' => is_array($v) && ($v === [] || !array_is_list($v)),
            };
        }
        $label = $where === '' ? 'arguments' : $where;
        if (!$ok) {
            throw new InvalidInput("$label: expected " . implode(' or ', $types) . '.');
        }
        if (isset($schema['enum']) && !in_array($v, $schema['enum'], true)) {
            throw new InvalidInput("$label: must be one of " . implode(', ', $schema['enum']) . '.');
        }
        if (is_array($v) && isset($schema['items'])) {
            foreach ($v as $i => $x) {
                $v[$i] = self::check($schema['items'], $x, "{$label}[$i]");
            }
        }
        if (is_array($v) && isset($schema['properties'])) {
            foreach ($schema['required'] ?? [] as $r) {
                if (!array_key_exists($r, $v)) {
                    throw new InvalidInput(($where === '' ? '' : "$where: ") . "\"$r\" is missing.");
                }
            }
            foreach ($v as $k => $x) {
                if (!isset($schema['properties'][$k])) {
                    throw new InvalidInput(($where === '' ? '' : "$where: ") . "unknown argument \"$k\". Possible: " . implode(', ', array_keys($schema['properties'])) . '.');
                }
                $v[$k] = self::check($schema['properties'][$k], $x, $where === '' ? (string) $k : "$where.$k");
            }
        } elseif (is_array($v) && is_array($schema['additionalProperties'] ?? null)) {
            foreach ($v as $k => $x) {
                $v[$k] = self::check($schema['additionalProperties'], $x, "$label.$k");
            }
        }
        return $v;
    }

    // ---- Lesen ------------------------------------------------------------------------------

    private function overview(int $offset): array
    {
        $s = $this->app->settings();
        $c = $this->app->content();
        $posts = $c->list('post');
        return [
            'site_name' => (object) $s->get('site_name'), 'tagline' => (object) $s->get('tagline'), 'footer' => (object) $s->get('footer'), 'url' => $this->app->absolute('/'),
            'languages' => $s->langs(), 'default_language' => $s->defaultLang(), 'design' => $s->get('design'),
            'you_act_as' => $this->by->isAdmin() ? 'administrator' : 'editor (no access to site texts and design)',
            'pages' => array_map($this->summary(...), $c->list('page')),
            'posts' => array_map($this->summary(...), array_slice($posts, $offset, 100)), 'posts_total' => count($posts),
            'trash' => array_map($this->summary(...), [...$c->list('page', true), ...$c->list('post', true)]),
            'block_types' => Blocks::reference(),
        ];
    }

    private function summary(array $e): array
    {
        $c = $this->app->content();
        $langs = [];
        foreach ($this->app->settings()->langs() as $l) {
            if ($t = $e['texts'][$l] ?? $c->text($e['id'], $l)) {
                $langs[$l] = ['title' => $t['draft']['title'], 'status' => Content::status($t)] + ($t['published'] !== null && $e['trashed_at'] === null ? ['url' => $this->app->absolute($c->path($e, $l, $t['slug']))] : []);
                $date = $t['draft']['date'] ?? null;
            }
        }
        return ['id' => $e['id'], 'type' => $e['type']] + ($e['type'] === 'page' ? ['nav' => $e['nav'], 'parent_id' => $e['parent_id'], 'is_home' => (bool) $e['is_home']] : ['date' => $date ?? null]) + ['languages' => (object) $langs];
    }

    private function text(int $id, string $lang): array
    {
        $e = $this->app->content()->entry($id) ?? throw new NotFound('There is no page with this id. get_site_overview lists all pages.');
        if ($e['trashed_at'] !== null) {
            throw new NotFound('This page is in the trash. restore_from_trash brings it back.');
        }
        return $this->app->content()->text($id, $lang) ?? throw new NotFound("This page has no version in \"$lang\". Use add_translation to create one.");
    }

    private function read(int $id, string $lang, ?array $only): array
    {
        $t = $this->text($id, $lang);
        $out = ['id' => $id, 'lang' => $lang, 'version' => $t['version'], 'status' => Content::status($t), 'page' => $this->summary($this->app->content()->entry($id)),
            'has_unfinished_human_draft' => (bool) $t['hand_draft'], 'last_changed' => ['by' => $t['updated_name'], 'through' => $t['updated_source'] === 'claude' ? 'Claude' : 'admin area', 'at' => date(DATE_ATOM, $t['updated_at'])],
            'draft' => $t['draft']];
        if ($only !== null) {
            $out['draft']['blocks'] = array_values(array_filter($t['draft']['blocks'], static fn($b) => in_array($b['id'], $only, true)));
            $out['note'] = 'Only the requested blocks are shown.';
        } elseif ($t['published'] !== null && $t['published'] !== $t['draft']) {
            $out['published'] = $t['published'];
        }
        if (strlen(Util::json($out)) > self::MAX_RESULT) {
            unset($out['published']);
            $out['draft']['blocks'] = array_map(static fn($b) => ['id' => $b['id'], 'type' => $b['type'], 'starts_with' => Util::plain(implode(' ', array_filter($b, static fn($v, $k) => is_string($v) && !in_array($k, ['id', 'type'], true), ARRAY_FILTER_USE_BOTH)), 160)], $out['draft']['blocks']);
            $out['note'] = 'This page is very long, so blocks are only outlined. Read single blocks with block_ids and change them with block_changes.';
        }
        return $out;
    }

    private function versions(int $id, string $lang): array
    {
        $this->text($id, $lang);
        return ['versions' => array_map(static fn($v) => ['version_id' => $v['id'], 'title' => $v['doc']['title'], 'at' => date(DATE_ATOM, $v['created_at']), 'by' => $v['user_name'], 'through' => $v['source'] === 'claude' ? 'Claude' : 'admin area'] + ($v['draft'] ? ['unpublished_draft' => true] : []), $this->app->content()->versions($id, $lang))];
    }

    private function change(array $c): array
    {
        $d = $this->app->content()->describe($c);
        return ['change_id' => $c['id'], 'what' => $d['what'], 'title' => $d['title'], 'lang' => $c['lang'], 'page_id' => $c['entry_id'], 'by' => $c['user_name'], 'through' => $c['source'] === 'claude' ? 'Claude' : 'admin area',
            'at' => date(DATE_ATOM, $c['created_at']), 'undone' => $c['undone_at'] !== null];
    }

    private function media(array $m): array
    {
        return ['id' => $m['id'], 'kind' => $m['kind'], 'name' => $m['name'], 'url' => $this->app->absolute('/uploads/' . $m['file']), 'width' => $m['width'], 'height' => $m['height'], 'alt' => (object) $m['alt']];
    }

    // ---- Schreiben --------------------------------------------------------------------------

    private function doc(array $a): array
    {
        return array_intersect_key($a, array_flip(['title', 'slug', 'description', 'image', 'date', 'blocks']));
    }

    private function create(array $a): array
    {
        $r = $this->app->content()->create($a['type'] ?? 'page', $a['lang'], $this->doc($a), $this->by, array_intersect_key($a, ['nav' => 1, 'parent_id' => 1]), $a['publish'] ?? true);
        return $this->written($r['id'], $a['lang'], $r);
    }

    private function update(array $a): array
    {
        $t = $this->text($a['id'], $a['lang']);
        if (isset($a['blocks'], $a['block_changes'])) {
            throw new InvalidInput('Use either blocks or block_changes, not both.');
        }
        // Vor dem Zusammenbauen prüfen: Die Bausteinnummern gelten nur für genau diese Fassung.
        if ($t['version'] !== $a['version']) {
            throw new Conflict("The page was changed in the meantime (now version {$t['version']}). Read it again with get_page.");
        }
        $doc = $this->doc($a) + $t['draft'];
        foreach ($a['block_changes'] ?? [] as $i => $ch) {
            $doc['blocks'] = self::apply($doc['blocks'], $ch, "block_changes[$i]");
        }
        $r = $this->app->content()->edit($a['id'], $a['lang'], $doc, $a['version'], $this->by, $a['publish'] ?? true, $a['include_unfinished_draft'] ?? false);
        $out = $this->written($a['id'], $a['lang'], $r);
        if (!$r['published'] && ($a['publish'] ?? true)) {
            $out['note'] = 'NOT published: a person has unfinished changes in this draft. Your change is saved in the same draft. Ask the user whether everything may go online, then call publish_page with include_unfinished_draft: true.';
        }
        return $out;
    }

    private static function apply(array $blocks, array $ch, string $where): array
    {
        $at = static function (?string $id) use ($blocks, $where): int {
            $i = array_search($id, array_column($blocks, 'id'), true);
            return $i === false ? throw new InvalidInput("$where: there is no block \"$id\". Block ids are in get_page.") : (int) $i;
        };
        $block = null;
        if ($ch['action'] !== 'add') {
            $i = $at($ch['block_id'] ?? null);
            $block = $blocks[$i];
        }
        if (in_array($ch['action'], ['update', 'add'], true) && empty($ch['data'])) {
            throw new InvalidInput("$where: \"data\" is missing.");
        }
        if ($ch['action'] === 'update') {
            if (($ch['data']['type'] ?? $block['type']) !== $block['type']) {
                throw new InvalidInput("$where: the type of a block cannot be changed. Remove it and add a new one.");
            }
            $blocks[$i] = ['id' => $block['id'], 'type' => $block['type']] + $ch['data'] + $block;
            return $blocks;
        }
        $after = $ch['after'] ?? null;
        if ($after !== null && $after !== 'start') {
            $at($after);
        }
        if ($ch['action'] !== 'add') {
            if ($after === $block['id']) {
                return $blocks;
            }
            array_splice($blocks, $i, 1);
        }
        if ($ch['action'] !== 'remove') {
            $to = $after === null ? count($blocks) : ($after === 'start' ? 0 : 1 + (int) array_search($after, array_column($blocks, 'id'), true));
            // Gleich nummerieren, damit weitere Änderungen in derselben Liste richtig treffen.
            array_splice($blocks, $to, 0, [$block ?? ['id' => 'b' . bin2hex(random_bytes(4))] + $ch['data']]);
        }
        return $blocks;
    }

    /** Einheitliche Antwort nach einer Änderung. */
    private function written(int $id, string $lang, array $r): array
    {
        $c = $this->app->content();
        $t = $c->text($id, $lang);
        $live = $t['published'] !== null;
        return ['id' => $id, 'lang' => $lang, 'version' => $t['version'], 'change_id' => $r['change_id'], 'published' => $r['published'] ?? ($live && Content::status($t) === 'live'), 'status' => Content::status($t),
            'url' => $live ? $this->app->absolute($c->path($id, $lang)) : null, 'edit_url' => $this->app->absolute("/admin/edit?id=$id&lang=$lang")];
    }

    private function undo(int $id): array
    {
        $this->app->content()->undo($id, $this->by);
        return ['undone' => true];
    }

    private function import(string $url, array $alt): array
    {
        if (!$this->app->throttle()->allow("import:{$this->by->userId}", 60, 3600)) {
            throw new InvalidInput('Too many imports. Try again in an hour.');
        }
        $id = $this->app->media()->import($url, $this->by);
        if ($alt) {
            $this->app->media()->setAlt($id, $alt, $this->by);
        }
        return $this->media($this->app->media()->get($id));
    }

    private function settings(array $a): array
    {
        if ($a === []) {
            throw new InvalidInput('Nothing to change.');
        }
        return ['change_id' => $this->app->settings()->update($a, $this->by), 'url' => $this->app->absolute('/')];
    }
}
