<?php
declare(strict_types=1);

namespace EasyCms;

/** Macht aus Bausteinen HTML. Vorschau und öffentliche Website benutzen dieselben Funktionen. */
final class Renderer
{
    use DesignBlocks;

    private string $lang = 'de';
    private bool $preview = false;
    /** @var array<int,array<string,mixed>|null> */
    private array $media = [];
    /** @var array<int,string|null> */
    private array $targets = [];
    /** @var array<string,mixed> */
    private array $extra = [];
    /** Marken zum Schreiben auf der Seite setzen und leere Felder zeigen */
    private bool $edit = false;
    /** @var array<string,array<string,mixed>> Felder des Bausteins, der gerade entsteht */
    private array $fields = [];
    /** @var array<string,true> eigene Baustein-Arten auf dieser Seite */
    private array $used = [];

    public function __construct(private App $app)
    {
    }

    private function begin(string $lang, bool $preview = false, array $extra = []): void
    {
        [$this->lang, $this->preview, $this->extra] = [$lang, $preview, $extra];
        $this->targets = $this->media = $this->used = [];
        $this->edit = false;
    }

    /** @param array<string,mixed> $extra form, form_error, sent; Vorschau: style, version */
    public function page(array $entry, string $lang, array $doc, array $extra = [], int $status = 200, bool $preview = false): Response
    {
        $this->begin($lang, $preview, $extra + ['entry' => $entry['id']]);
        $c = $this->app->content();
        $alternates = [];
        foreach ($this->app->settings()->langs() as $l) {
            if (($c->text($entry['id'], $l)['published'] ?? null) !== null) {
                $alternates[$l] = $c->path($entry, $l);
            }
        }
        $image = $doc['image'] ? $this->image($doc['image']) : null;
        return $this->layout([
            'title' => $doc['title'], 'is_home' => (bool) $entry['is_home'], 'description' => $doc['description'], 'main' => $this->main($entry, $doc),
            'path' => $c->path($entry, $lang), 'alternates' => $alternates, 'og_image' => $image ? $this->app->absolute('/uploads/' . $image['file']) : null, 'entry' => $entry['id'],
        ], $status);
    }

    /** Nur der Inhaltsbereich, für die Live-Vorschau. */
    public function fragment(array $entry, string $lang, array $doc): string
    {
        $this->begin($lang, true, ['entry' => $entry['id']]);
        return $this->main($entry, $doc);
    }

    private function main(array $entry, array $doc): string
    {
        $first = $doc['blocks'][0] ?? null;
        $title = $this->preview ? ' data-edit="title" data-kind="text" data-label="' . e(t('Titel')) . '"' : '';
        $out = '';
        if ($entry['type'] === 'post') {
            $out .= '<header class="page-head post-head"><time datetime="' . e($doc['date']) . '">' . e($this->date($doc['date'])) . "</time><h1$title>" . e($doc['title']) . '</h1>'
                . ($doc['image'] ? $this->img($doc['image'], '(min-width: 72rem) 68rem, 100vw', false) : '') . '</header>';
        } elseif (!($first && $first['type'] === 'hero' && $first['heading'] !== '')) {
            $out .= "<header class=\"page-head\"><h1$title>" . e($doc['title']) . '</h1></header>';
        }
        foreach ($doc['blocks'] as $i => $b) {
            $out .= $this->block($b, $i === 0);
        }
        return $out;
    }

    private function block(array $b, bool $first = false): string
    {
        $schema = Blocks::schema()[$b['type']] ?? null;
        if (!$schema) {
            return '';
        }
        $own = !empty($schema['own']);
        $this->fields = $schema['fields'];
        $draw = fn() => $own ? $this->own($b, $schema) : $this->{'block' . str_replace('_', '', ucwords($b['type'], '_'))}($b, $first);
        $inner = $draw();
        $empty = $inner === '';
        if ($this->preview && $b['type'] !== 'columns') {
            // Noch einmal mit Marken. Leere Felder zeigt der Editor erst, wenn der Baustein ausgewählt oder ganz leer ist.
            [$this->edit, $this->fields] = [true, $schema['fields']];
            $inner = $draw() ?: ($own ? '' : $this->filled($b)) . '<p class="empty-hint">' . e($this->missing($b, $schema['label'])) . '</p>';
            $this->edit = false;
        }
        if ($inner === '') {
            return '';
        }
        $tone = $this->tone($b, $schema['fields']);
        $class = ($own ? 'block block-own ' . self::ownClass($b['type'])
            : 'block block-' . strtr($b['type'], '_', '-') . (isset($b['layout']) ? ' is-' . $b['layout'] : '') . (isset($b['width']) ? ' is-' . $b['width'] : '') . (isset($b['image_side']) ? ' image-' . $b['image_side'] : '') . (in_array($b['view'] ?? 'grid', ['grid', 'plain'], true) ? '' : ' view-' . $b['view'])
                . ($b['type'] === 'columns' ? ' cols-' . count($b['columns']) : '')) . $this->section($b, $schema['fields'], $tone);
        $inner = ($tone === 'image' ? $this->backdrop($b, $first) : '') . $inner;
        return '<section class="' . e($class) . ($this->preview && $empty ? ' is-empty' : '') . '"' . ($b['type'] === 'contact' ? ' id="contact"' : '')
            . ($this->preview ? ' data-block="' . e($b['id']) . '" data-type="' . e($b['type']) . '" aria-label="' . e($schema['label']) . '"' : '') . ">$inner</section>";
    }

    // ---- Marken für den Editor --------------------------------------------------------------

    /** Was in einem Baustein schon steht, der noch nicht erscheinen kann: Geschriebenes verschwindet nie. */
    private function filled(array $b): string
    {
        return (isset($b['heading']) ? $this->heading($b) : '') . ($b['type'] === 'video' ? ($b['title'] === '' ? '' : '<h3>' . e($b['title']) . '</h3>') . $this->img($b['image'], '(min-width: 72rem) 68rem, 100vw') : '');
    }

    private function missing(array $b, string $label): string
    {
        return match ($b['type']) {
            'video' => t('Trag bei „Adresse des Videos“ einen Link von YouTube oder Vimeo ein.'),
            'news' => t('Hier stehen deine Beiträge, sobald einer veröffentlicht ist.'),
            default => $label . ': ' . t('noch leer'),
        };
    }

    /** Kennzeichnet ein Element, dessen Text man auf der Seite schreiben kann. */
    private function mark(string $path): string
    {
        if (!$this->edit) {
            return '';
        }
        $fields = $this->fields;
        foreach (explode('.', $path) as $p) {
            $def = $fields[$p] ?? $def ?? [];
            $fields = $def['fields'] ?? $fields;
        }
        return ' data-edit="' . e($path) . '" data-kind="' . (['textarea' => 'area', 'richtext' => 'rich'][$def['type']] ?? 'text') . '" data-label="' . e($def['label']) . '"';
    }

    /** Macht ein Bild anklickbar; ohne Bild erscheint ein Platzhalter. */
    private function pick(string $path, string $img, string $kind = 'image'): string
    {
        if (!$this->edit) {
            return $img;
        }
        return $img === '' ? '<button type="button" class="ghost ghost-image" data-pick="' . e($path) . '"' . ($kind === 'pdf' ? ' data-kind="pdf"' : '') . '>' . e($kind === 'pdf' ? t('PDF auswählen') : t('Bild wählen')) . '</button>' : '<img data-pick="' . e($path) . '"' . substr($img, 4);
    }

    // ---- Eigene Bausteine -------------------------------------------------------------------

    private static function ownClass(string $type): string
    {
        return strtr($type, '_', '-');
    }

    private function own(array $b, array $schema): string
    {
        $this->used[$b['type']] = true;
        if (!$schema['script']) {
            return trim(Template::render($schema['html'], $schema['fields'], $b, false, $this->how()));
        }
        $links = [];
        $this->template($b, $schema, $links);
        $entry = (int) ($this->extra['entry'] ?? 0);
        $src = isset($this->extra['sample']) ? '/admin/frame?type=' . $b['type'] : ($this->preview
            ? '/admin/frame?' . http_build_query(['id' => $entry, 'lang' => $this->lang, 'block' => $b['id']] + array_filter(['version' => $this->extra['version'] ?? '', 'design' => $this->extra['style'] ?? ''])
                + ['v' => substr(md5(Util::json([$b, $schema])), 0, 8)])
            : "/block-frame/$entry/{$this->lang}/{$b['id']}");
        return '<iframe sandbox="allow-scripts" class="own-frame" title="' . e($schema['label']) . '" data-links="' . e(Util::json(isset($this->extra['sample']) ? [] : array_keys($links))) . '" src="' . e($this->app->url($src)) . '"></iframe>';
    }

    /** @param array<string,true> $links sammelt alle Ziele, die der Baustein öffnen darf */
    private function template(array $b, array $schema, array &$links): string
    {
        $how = ['edit' => null] + $this->how();
        $how['href'] = function (string $l) use (&$links): ?string {
            $to = $this->href($l);
            if ($to !== null) {
                $links[$to] = true;
            }
            return $to;
        };
        return Template::render($schema['html'], $schema['fields'], $b, true, $how);
    }

    /** @return array<string,callable|null> */
    private function how(): array
    {
        return [
            'image' => fn(?int $id, string $class, string $path) => $this->pick($path, $this->img($id, '(min-width: 72rem) 68rem, 100vw', true, $class)),
            'href' => fn(string $l) => $this->href($l),
            'rich' => fn(string $h) => $this->rich(Html::clean($h)),
            'file' => function (?int $id): ?array {
                $m = $id ? $this->load($id) : null;
                return $m ? ['name' => $m['name'], 'url' => $this->file($m['file'])] : null;
            },
            'video' => fn(string $u) => $this->blockVideo(['url' => $u, 'title' => '', 'image' => null]),
            'edit' => $this->edit ? fn(string $path) => $this->mark($path) : null,
        ];
    }

    /** CSS der benutzten eigenen Bausteine; in der Vorschau aller, weil dort neue dazukommen. */
    private function ownCss(): string
    {
        $css = '';
        foreach (Blocks::schema() as $type => $s) {
            if (!empty($s['own']) && !$s['script'] && (isset($this->used[$type]) || $this->preview)) {
                $css .= Css::scope($s['css'], '.' . self::ownClass($type));
            }
        }
        return $css;
    }

    /**
     * Ein Baustein mit eigenem Skript als abgeschlossenes Dokument. Es läuft ohne Herkunft (sandbox), kommt also weder an
     * die Seite noch an Cookies oder den Admin-Bereich, und seine Richtlinie erlaubt keinerlei Verbindungen nach außen.
     */
    public function frame(array $entry, string $lang, array $doc, string $id, bool $preview, array $extra = []): Response
    {
        $this->begin($lang, $preview, $extra + ['entry' => $entry['id']]);
        $b = array_column(Blocks::flat($doc['blocks']), null, 'id')[$id] ?? null;
        $schema = $b ? Blocks::schema()[$b['type']] ?? null : null;
        if (!$schema || empty($schema['script'])) {
            throw new NotFound('');
        }
        $links = [];
        $root = '.' . self::ownClass($b['type']);
        // Der Rahmen erbt keine Farben: die der Fläche mitgeben, auf der der Baustein steht.
        $look = $this->app->custom()->look($extra['style'] ?? null);
        $at = Blocks::find($doc['blocks'], $id);
        $tone = $this->tone($b, $schema['fields']) ?: ($at && $at[0] ? $this->tone($doc['blocks'][$at[0][0]], Blocks::schema()['columns']['fields']) : '');
        foreach ($tone === '' ? [] : ['bg', 'soft', 'text', 'muted', 'line', 'accent', 'on-accent', 'link'] as $k) {
            $look['vars'][$k] = $look['vars']["$tone-$k"];
        }
        $html = View::render('block-frame', [
            'lang' => $lang, 'title' => $schema['label'], 'look' => $look, 'css' => Css::scope($schema['css'], $root), 'class' => substr($root, 1), 'html' => $this->template($b, $schema, $links),
            'data' => ['data' => $this->values($schema['fields'], $b), 'lang' => $lang, 'code' => $schema['js']],
            'fonts' => (string) preg_replace('~url\(fonts/~', 'url(' . $this->app->url('/block-frame/font/'), (string) file_get_contents($this->app->root . '/assets/fonts.css')),
        ]);
        return (new Response($html))->with('Cache-Control', $preview ? 'no-store' : 'no-cache')->with('X-DNS-Prefetch-Control', 'off')->with('X-Robots-Tag', 'noindex')->with('Referrer-Policy', 'no-referrer')
            ->with('Content-Security-Policy', "sandbox allow-scripts; default-src 'none'; script-src 'unsafe-inline'; worker-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; font-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'; require-trusted-types-for 'script'; trusted-types default");
    }

    /** Eine Baustein-Art mit Beispielinhalt, für die Übersicht im Admin-Bereich. */
    public function sample(string $type, string $lang, bool $frame): Response
    {
        $schema = Blocks::schema()[$type] ?? throw new NotFound('');
        $fill = static function (array $defs) use (&$fill): array {
            $out = [];
            foreach ($defs as $name => $d) {
                $out[$name] = match ($d['type']) {
                    'text' => $d['label'], 'textarea' => t('Hier steht ein kurzer Beispieltext.'), 'richtext' => '<p>' . e(t('Hier steht ein kurzer Beispieltext.')) . '</p>',
                    'link' => '/', 'icon' => 'star', 'bool' => true, 'select' => $d['default'], 'images' => [], 'items' => array_fill(0, 3, $fill($d['fields'])), 'video' => '', default => null,
                };
            }
            return $out;
        };
        $b = ['id' => 'b00000000', 'type' => $type] + $fill($schema['fields']);
        if ($frame) {
            return $this->frame(['id' => 0], $lang, ['blocks' => [$b]], $b['id'], true, ['sample' => true]);
        }
        $this->begin($lang, false, ['sample' => true]);
        return $this->layout(['title' => $schema['label'], 'main' => $this->block($b), 'bare' => true]);
    }

    /** Feldwerte für Skripte: Bilder, Dateien und Verweise mit fertigen Adressen. */
    private function values(array $defs, array $data): array
    {
        $image = function (?int $id): ?array {
            $m = $id ? $this->image($id) : null;
            return $m ? ['url' => $this->file($m['file']), 'width' => $m['width'], 'height' => $m['height'], 'alt' => $this->alt($m)] : null;
        };
        $out = [];
        foreach ($defs as $name => $def) {
            $v = $data[$name] ?? null;
            $out[$name] = match ($def['type']) {
                'image' => $image($v),
                'images' => array_values(array_filter(array_map($image, $v ?? []))),
                'file' => $this->how()['file']($v),
                'link' => $this->href(Util::link((string) $v)),
                'richtext' => $this->rich(Html::clean((string) $v)),
                'items' => array_map(fn($x) => $this->values($def['fields'], $x), $v ?? []),
                default => $v,
            };
        }
        return $out;
    }

    // ---- Bausteine --------------------------------------------------------------------------

    private function blockText(array $b): string
    {
        return $this->prose($b['text'], 'text');
    }

    private function blockImage(array $b): string
    {
        $img = $this->pick('image', $this->img($b['image'], $b['width'] === 'full' ? '100vw' : '(min-width: 72rem) 68rem, 100vw'));
        return $img === '' ? '' : "<figure>$img" . $this->el('figcaption', $b['caption'], 'caption') . '</figure>';
    }

    private function blockImageText(array $b): string
    {
        $img = $this->pick('image', $this->img($b['image'], '(min-width: 60rem) 34rem, 100vw'));
        $text = $this->heading($b) . $this->prose($b['text'], 'text') . $this->button($b);
        return $img . $text === '' ? '' : "$img<div>$text</div>";
    }

    private function blockGallery(array $b): string
    {
        $out = '';
        foreach ($b['images'] as $i => $id) {
            if (($m = $this->image($id)) !== null) {
                $out .= '<li><a href="' . e($this->file($m['file'])) . '">' . $this->pick("images.$i", $this->img($id, '(min-width: 60rem) 22rem, 50vw')) . '</a></li>';
            }
        }
        $out .= $this->edit ? '<li class="ghost">' . $this->pick('images.' . count($b['images']), '') . '</li>' : '';
        return $out === '' ? '' : $this->heading($b) . "<ul class=\"gallery\">$out</ul>";
    }

    private function blockCards(array $b): string
    {
        $out = '';
        foreach ($b['items'] as $i => $c) {
            $img = $this->img($c['image'], '(min-width: 60rem) 22rem, 100vw');
            $link = $this->link($c['link_label'], $c['link'], "items.$i.link_label");
            if ($img . $c['title'] . $c['text'] !== '' || $this->edit) {
                $out .= '<li>' . $this->pick("items.$i.image", $img) . $this->el('h3', $c['title'], "items.$i.title") . $this->para($c['text'], "items.$i.text")
                    . ($link === '' ? '' : '<p' . ($c['link_label'] === '' ? ' class="ghost"' : '') . ">$link</p>") . '</li>';
            }
        }
        return $out === '' ? '' : $this->heading($b) . "<ul class=\"cards\">$out</ul>";
    }

    private function blockQuote(array $b): string
    {
        return $b['text'] === '' && !$this->edit ? '' : '<figure><blockquote>' . $this->para($b['text'], 'text') . '</blockquote>' . $this->el('figcaption', $b['author'], 'author') . '</figure>';
    }

    private function blockFaq(array $b): string
    {
        $out = '';
        foreach ($b['items'] as $i => $q) {
            if ($q['question'] !== '' || $this->edit) {
                $out .= '<details>' . ($this->edit ? '<summary>' . $this->el('span', $q['question'], "items.$i.question") . '</summary>' : '<summary>' . e($q['question']) . '</summary>')
                    . ($this->prose($q['answer'], "items.$i.answer") ?: '<div class="prose"></div>') . '</details>';
            }
        }
        return $out === '' ? '' : $this->heading($b) . $out;
    }

    private function blockCta(array $b): string
    {
        $in = $this->heading($b) . $this->para($b['text'], 'text') . $this->button($b);
        return $in === '' ? '' : "<div class=\"cta-inner\">$in</div>";
    }

    private function blockVideo(array $b): string
    {
        $v = Blocks::video($b['url']);
        if (!$v) {
            return '';
        }
        $src = $v[0] === 'youtube' ? "https://www.youtube-nocookie.com/embed/{$v[1]}?autoplay=1" : "https://player.vimeo.com/video/{$v[1]}?autoplay=1&dnt=1";
        $s = fn(string $k) => I18n::site($this->lang, $k);
        return '<div class="video" data-src="' . e($src) . '" data-title="' . e($b['title'] ?: 'Video') . '">' . $this->img($b['image'], '(min-width: 72rem) 68rem, 100vw')
            . '<div class="video-ask">' . ($b['title'] !== '' ? '<h3>' . e($b['title']) . '</h3>' : '') . '<a class="button" href="' . e($b['url']) . '">' . e($s('play')) . '</a><p>'
            . e(sprintf($s('video_note'), $v[0] === 'youtube' ? 'YouTube' : 'Vimeo')) . '</p></div></div>';
    }

    private function blockFiles(array $b): string
    {
        $out = '';
        foreach ($b['items'] as $i => $f) {
            $m = $f['file'] ? $this->load($f['file']) : null;
            if (!$m && $this->edit) {
                $out .= '<li>' . $this->el('span', $f['label'], "items.$i.label") . $this->pick("items.$i.file", '', 'pdf') . '</li>';
            } elseif ($m) {
                $out .= '<li><a href="' . e($this->file($m['file'])) . '"' . ($f['label'] !== '' ? $this->mark("items.$i.label") : '') . '>' . e($f['label'] ?: $m['name']) . '</a> <span>PDF, ' . e(self::size($m['size'])) . '</span></li>';
            }
        }
        return $out === '' ? '' : $this->heading($b) . "<ul class=\"files\">$out</ul>";
    }

    private function blockContact(array $b): string
    {
        $s = fn(string $k) => e(I18n::site($this->lang, $k));
        $out = $this->heading($b) . $this->para($b['text'], 'text');
        if (!empty($this->extra['sent'])) {
            return $out . '<p class="notice ok" role="status">' . $s('sent') . '</p>';
        }
        $form = ($this->extra['form'] ?? []) + ['name' => '', 'email' => '', 'phone' => '', 'message' => ''];
        $field = static fn(string $name, string $label, string $attr) => '<label>' . $label . '<input name="' . $name . '" value="' . e($form[$name]) . '" ' . $attr . '></label>';
        $error = $this->extra['form_error'] ?? '';
        $privacy = $this->app->settings()->get('privacy_page');
        $online = fn(string $l) => ($this->app->content()->text((int) $privacy, $l)['published'] ?? null) !== null;
        $link = $privacy && ($online($this->lang) || $online($this->app->settings()->defaultLang())) ? $this->target((int) $privacy) : null; // die Vorschau verspricht nicht mehr als die Website
        return $out . ($error !== '' ? '<p class="notice error" role="alert">' . e($error) . '</p>' : '')
            . '<form method="post" action="' . e($this->app->url('/contact-send')) . '"><input type="hidden" name="page" value="' . (int) ($this->extra['entry'] ?? 0) . '"><input type="hidden" name="lang" value="' . e($this->lang) . '">'
            . '<input type="hidden" name="ts" value="' . e($this->app->contact()->stamp($error !== '' ? time() - 5 : null)) . '"><label class="hp" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>'
            . $field('name', $s('name'), 'required maxlength="120" autocomplete="name"') . $field('email', $s('email'), 'type="email" required maxlength="254" autocomplete="email"')
            . ($b['phone'] ? $field('phone', $s('phone'), 'type="tel" maxlength="60" autocomplete="tel"') : '')
            . '<label>' . $s('message') . '<textarea name="message" rows="6" required maxlength="8000">' . e($form['message']) . '</textarea></label>'
            . ($link !== null ? '<p class="small">' . $s('privacy') . ' <a href="' . e($link) . '">' . e($this->title((int) $privacy)) . '</a></p>' : '')
            . '<button class="button">' . $s('send') . '</button></form>';
    }

    private function blockNews(array $b): string
    {
        $posts = array_slice($this->posts(), 0, (int) $b['count']);
        return $posts === [] ? '' : $this->heading($b) . $this->postList($posts, 'h3') . '<p><a href="' . e($this->app->url($this->newsPath())) . '">' . e(I18n::site($this->lang, 'all_news')) . '</a></p>';
    }

    private function blockDivider(): string
    {
        return '<hr>';
    }

    private function blockColumns(array $b): string
    {
        $out = '';
        $any = $this->preview;
        foreach ($b['columns'] as $n => $blocks) {
            $in = implode('', array_map(fn($x) => $this->block($x), $blocks));
            $any = $any || $in !== '';
            $out .= '<div class="col"' . ($this->preview ? " data-col=\"$n\"" : '') . ">$in" . ($this->preview && $in === '' ? '<p class="empty-hint">' . e(t('Hierher ziehen')) . '</p>' : '') . '</div>';
        }
        return $any ? $out : '';
    }

    // ---- Beiträge ---------------------------------------------------------------------------

    /** @return list<array{id:int,doc:array,path:string}> veröffentlichte Beiträge der aktuellen Sprache */
    private function posts(): array
    {
        $out = [];
        foreach ($this->app->content()->list('post') as $e) {
            $t = $e['texts'][$this->lang] ?? null;
            if ($t && $t['published'] !== null) {
                $out[] = ['id' => $e['id'], 'doc' => $t['published'], 'path' => $this->app->content()->path($e, $this->lang, $t['slug'])];
            }
        }
        usort($out, static fn($a, $b) => [$b['doc']['date'], $b['id']] <=> [$a['doc']['date'], $a['id']]);
        return $out;
    }

    private function newsPath(): string
    {
        return $this->prefix() . '/news';
    }

    private function prefix(): string
    {
        return $this->lang === $this->app->settings()->defaultLang() ? '' : '/' . $this->lang;
    }

    private function postList(array $posts, string $h): string
    {
        $out = '';
        foreach ($posts as $p) {
            $text = self::teaser($p['doc']);
            $out .= '<li>' . $this->img($p['doc']['image'], '(min-width: 60rem) 22rem, 100vw') . '<time datetime="' . e($p['doc']['date']) . '">' . e($this->date($p['doc']['date'])) . "</time><$h><a href=\"" . e($this->app->url($p['path'])) . '">' . e($p['doc']['title']) . "</a></$h>" . ($text === '' ? '' : '<p>' . e($text) . '</p>') . '</li>';
        }
        return "<ul class=\"posts\">$out</ul>";
    }

    /** Kurzbeschreibung, sonst der Anfang des Textes. */
    private static function teaser(array $doc): string
    {
        foreach ($doc['description'] !== '' ? [] : Blocks::flat($doc['blocks']) as $b) {
            if (is_string($b['text'] ?? null) && $b['text'] !== '') {
                return Util::plain($b['text'], 180);
            }
        }
        return $doc['description'];
    }

    public function news(string $lang, int $page): Response
    {
        $this->begin($lang);
        $posts = $this->posts();
        $pages = max(1, (int) ceil(count($posts) / 10));
        if ($page < 1 || $page > $pages) {
            throw new NotFound('');
        }
        $url = $this->app->url($this->newsPath());
        $nav = ($page > 1 ? '<a rel="prev" href="' . e($url . ($page > 2 ? '?page=' . ($page - 1) : '')) . '">' . e(I18n::site($lang, 'newer')) . '</a>' : '')
            . ($page < $pages ? '<a rel="next" href="' . e("$url?page=" . ($page + 1)) . '">' . e(I18n::site($lang, 'older')) . '</a>' : '');
        $title = $this->newsTitle();
        $alternates = [];
        foreach ($this->app->settings()->langs() as $l) {
            foreach ($this->app->content()->list('post') as $e) {
                if (($e['texts'][$l]['published'] ?? null) !== null) {
                    $alternates[$l] = ($l === $this->app->settings()->defaultLang() ? '' : "/$l") . '/news';
                    break;
                }
            }
        }
        return $this->layout([
            'title' => $title, 'path' => $this->newsPath(), 'alternates' => $page === 1 ? $alternates : [],
            'main' => '<header class="page-head"><h1>' . e($title) . '</h1></header><section class="block block-news">'
                . ($posts ? $this->postList(array_slice($posts, ($page - 1) * 10, 10), 'h2') : '<p>' . e(I18n::site($lang, 'no_news')) . '</p>') . ($nav !== '' ? "<nav class=\"pager\">$nav</nav>" : '') . '</section>',
        ]);
    }

    private function newsTitle(): string
    {
        $v = (array) $this->app->settings()->get('news_title');
        return ($v[$this->lang] ?? '') ?: I18n::site($this->lang, 'news');
    }

    public function feed(string $lang): Response
    {
        $this->begin($lang);
        $x = static fn(string $s) => htmlspecialchars((string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $items = '';
        foreach (array_slice($this->posts(), 0, 30) as $p) {
            $url = $x($this->app->absolute($p['path']));
            $items .= '<item><title>' . $x($p['doc']['title']) . "</title><link>$url</link><guid>$url</guid><pubDate>" . date(DATE_RSS, (int) strtotime($p['doc']['date'])) . '</pubDate><description>' . $x(self::teaser($p['doc'])) . '</description></item>';
        }
        $s = $this->app->settings();
        return new Response('<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>' . $x($s->text('site_name', $lang)) . '</title><link>' . $x($this->app->absolute($this->newsPath())) . '</link><description>' . $x($s->text('tagline', $lang)) . "</description><language>$lang</language>$items</channel></rss>", 200, 'application/rss+xml; charset=utf-8');
    }

    // ---- Teile ------------------------------------------------------------------------------

    private function heading(array $b): string
    {
        return $this->el('h2', $b['heading'], 'heading');
    }

    /** Element mit einer Zeile Text; ohne Text entfällt es, im Editor bleibt ein Platzhalter. */
    private function el(string $tag, string $s, string $path): string
    {
        return $s === '' && !$this->edit ? '' : "<$tag{$this->mark($path)}" . ($s === '' ? ' class="ghost"' : '') . '>' . e($s) . "</$tag>";
    }

    private function para(string $s, string $path, string $class = ''): string
    {
        $class = trim($class . ($s === '' ? ' ghost' : ''));
        return $s === '' && !$this->edit ? '' : '<p' . $this->mark($path) . ($class !== '' ? " class=\"$class\"" : '') . '>' . nl2br(e($s), false) . '</p>';
    }

    private function prose(string $s, string $path): string
    {
        return $s === '' && !$this->edit ? '' : '<div class="prose' . ($s === '' ? ' ghost' : '') . "\"{$this->mark($path)}>" . $this->rich($s) . '</div>';
    }

    private function button(array $b): string
    {
        return $this->buttonRow([[$b['button_label'], $b['button_link'], 'button_label', '']]);
    }

    /** Verweise auf eigene Seiten (page:12) werden zur aktuellen Adresse, tote Verweise zu Text. */
    private function rich(string $html): string
    {
        return (string) preg_replace_callback('~<a href="((?:page|file):\d+|/[^"]*)">(.*?)</a>~s', function ($m) {
            $href = $this->href(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
            if ($this->edit) {
                // Der Editor schreibt den Verweis so zurück, wie er gespeichert ist.
                return "<a data-href=\"$m[1]\" href=\"" . e($href ?? '#') . "\">$m[2]</a>";
            }
            return $href === null ? $m[2] : '<a href="' . e($href) . "\">$m[2]</a>";
        }, $html);
    }

    private function href(string $link): ?string
    {
        if ($link === '') {
            return null;
        }
        if (preg_match('/^page:(\d+)$/', $link, $m)) {
            return $this->target((int) $m[1]);
        }
        if (preg_match('/^file:(\d+)$/', $link, $m)) {
            $f = $this->load((int) $m[1]);
            return $f ? $this->file($f['file']) : null;
        }
        return $link[0] === '/' ? $this->app->url($link) : $link;
    }

    /** Adresse einer eigenen Seite, in der Vorschau auch wenn sie noch nicht online ist. */
    private function target(int $id): ?string
    {
        if (array_key_exists($id, $this->targets)) {
            return $this->targets[$id];
        }
        $c = $this->app->content();
        $e = $c->entry($id);
        $url = null;
        foreach ($e && $e['trashed_at'] === null ? array_unique([$this->lang, $this->app->settings()->defaultLang()]) : [] as $l) {
            $t = $c->text($id, $l);
            if ($t && ($t['published'] !== null || $this->preview)) {
                $url = $this->app->url($c->path($e, $l, $t['slug']));
                break;
            }
        }
        return $this->targets[$id] = $url;
    }

    /** Zeigt der Verweis auf eine andere eigene Seite, die noch ein Entwurf ist? Online gäbe es ihn dann nicht. */
    private function waits(string $link): bool
    {
        if (!preg_match('/^page:(\d+)$/', $link, $m) || (int) $m[1] === (int) ($this->extra['entry'] ?? 0)) {
            return false;
        }
        foreach ([$this->lang, $this->app->settings()->defaultLang()] as $l) {
            if (($this->app->content()->text((int) $m[1], $l)['published'] ?? null) !== null) {
                return false;
            }
        }
        return true;
    }

    private function title(int $id): string
    {
        $c = $this->app->content();
        $t = $c->text($id, $this->lang) ?? $c->text($id, $this->app->settings()->defaultLang());
        return ($t['published'] ?? $t['draft'])['title'];
    }

    private function load(int $id): ?array
    {
        return $this->media[$id] ??= $this->app->media()->get($id);
    }

    private function image(int $id): ?array
    {
        $m = $this->load($id);
        return $m && $m['kind'] === 'image' ? $m : null;
    }

    private function file(string $file): string
    {
        return $this->app->url('/uploads/' . $file);
    }

    private function alt(array $m): string
    {
        return ($m['alt'][$this->lang] ?? '') ?: ($m['alt'][$this->app->settings()->defaultLang()] ?? '');
    }

    private function img(?int $id, string $sizes, bool $lazy = true, string $class = ''): string
    {
        $m = $id ? $this->image($id) : null;
        if (!$m) {
            return '';
        }
        $set = [];
        foreach ($m['variants'] as $w => $f) {
            $set[] = $this->file($f) . " {$w}w";
        }
        $set[] = $this->file($m['file']) . " {$m['width']}w";
        return '<img' . ($class !== '' ? ' class="' . e($class) . '"' : '') . ' src="' . e($this->file($m['variants'][960] ?? $m['file'])) . '" srcset="' . e(implode(', ', $set)) . '" sizes="' . e($sizes) . "\" width=\"{$m['width']}\" height=\"{$m['height']}\" alt=\"" . e($this->alt($m)) . '"' . ($lazy ? ' loading="lazy"' : ' fetchpriority="high"') . ' decoding="async">';
    }

    private function date(string $d): string
    {
        return date(I18n::site($this->lang, 'date'), (int) strtotime($d));
    }

    public static function size(int $bytes): string
    {
        return $bytes >= 1 << 20 ? round($bytes / (1 << 20), 1) . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB';
    }

    // ---- Rahmen -----------------------------------------------------------------------------

    /** @return list<array{label:string,url:string,current:bool,children:list<array>}> */
    private function nav(string $where, int $current): array
    {
        $c = $this->app->content();
        $items = [];
        foreach ($c->list('page') as $e) {
            $t = $e['texts'][$this->lang] ?? null;
            if ($e['nav'] !== $where || !$t || $t['published'] === null) {
                continue;
            }
            $item = ['label' => $t['published']['title'], 'url' => $this->app->url($c->path($e, $this->lang, $t['slug'])), 'current' => $e['id'] === $current, 'children' => []];
            if ($e['parent_id'] !== null && isset($items[$e['parent_id']])) {
                $items[$e['parent_id']]['children'][] = $item;
            } else {
                $items[$e['id']] = $item;
            }
        }
        return array_values($items);
    }

    private function layout(array $v, int $status = 200): Response
    {
        $s = $this->app->settings();
        $nonce = Util::token(16);
        $design = $s->get('design');
        $look = $this->app->custom()->look($this->extra['style'] ?? null);
        $main = $this->nav('main', $v['entry'] ?? 0);
        if ($s->get('news_nav') && $this->posts()) {
            $main[] = ['label' => $this->newsTitle(), 'url' => $this->app->url($this->newsPath()), 'current' => ($v['path'] ?? '') === $this->newsPath(), 'children' => []];
        }
        $langs = [];
        $home = $this->app->content()->home();
        foreach ($s->langs() as $l) {
            $to = $v['alternates'][$l] ?? (($this->app->content()->text($home, $l)['published'] ?? null) !== null ? $this->app->content()->path($home, $l) : null);
            if ($to !== null) {
                $langs[$l] = $this->app->url($to);
            }
        }
        $html = View::render('site', $v + [
            'app' => $this->app, 'lang' => $this->lang, 'nonce' => $nonce, 'css' => Theme::css($look['vars']), 'after' => $look['css'] . $this->ownCss(), 'look' => $look,
            'site_name' => $s->text('site_name', $this->lang), 'tagline' => $s->text('tagline', $this->lang), 'footer' => $s->text('footer', $this->lang),
            'header' => $this->extra['header'] ?? $design['header'], 'logo' => $design['logo'] ? $this->img($design['logo'], '14rem', false) : '', 'nav' => $main, 'footer_nav' => $this->nav('footer', $v['entry'] ?? 0),
            'langs' => count($langs) > 1 ? $langs : [], 'home' => $this->app->url(($this->app->content()->text($home, $this->lang)['published'] ?? null) !== null ? $this->prefix() . '/' : '/'), 'preview' => $this->preview,
            'description' => '', 'og_image' => null, 'is_home' => false, 'path' => null, 'alternates' => [], 'has_news' => $this->posts() !== [], 'feed' => $this->app->url($this->newsPath() . '/feed.xml'),
        ]);
        return (new Response($html, $status))->with('Content-Security-Policy', "default-src 'self'; img-src 'self' data:; style-src 'self' 'nonce-$nonce'; script-src 'self'; frame-src 'self' https://www.youtube-nocookie.com https://player.vimeo.com; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'self'");
    }

    /** Fehlerseite in der Sprache, die am Anfang der Adresse steht. */
    public function error(int $status, string $path = ''): Response
    {
        $lang = explode('/', $path)[1] ?? '';
        $this->begin(in_array($lang, $this->app->settings()->langs(), true) ? $lang : $this->app->settings()->defaultLang());
        $k = $status === 404 ? '404' : 'error';
        $s = fn(string $x) => e(I18n::site($this->lang, $x));
        return $this->layout(['title' => I18n::site($this->lang, "{$k}_title"), 'main' => '<header class="page-head"><h1>' . $s("{$k}_title") . '</h1><p>' . $s("{$k}_text") . '</p><p><a class="button" href="' . e($this->app->url('/')) . '">' . $s('home') . '</a></p></header>'], $status);
    }
}
