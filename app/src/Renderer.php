<?php
declare(strict_types=1);

namespace EasyCms;

/** Macht aus Bausteinen HTML. Vorschau und öffentliche Website benutzen dieselben Funktionen. */
final class Renderer
{
    private string $lang = 'de';
    private bool $preview = false;
    /** @var array<int,array<string,mixed>|null> */
    private array $media = [];
    /** @var array<int,string|null> */
    private array $targets = [];
    /** @var array<string,mixed> */
    private array $extra = [];

    public function __construct(private App $app)
    {
    }

    private function begin(string $lang, bool $preview = false, array $extra = []): void
    {
        [$this->lang, $this->preview, $this->extra] = [$lang, $preview, $extra];
        $this->targets = $this->media = [];
    }

    /** @param array<string,mixed> $extra form, form_error, sent */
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
        $out = '';
        if ($entry['type'] === 'post') {
            $out .= '<header class="page-head post-head"><time datetime="' . e($doc['date']) . '">' . e($this->date($doc['date'])) . '</time><h1>' . e($doc['title']) . '</h1>'
                . ($doc['image'] ? $this->img($doc['image'], '(min-width: 72rem) 68rem, 100vw', false) : '') . '</header>';
        } elseif (!($first && $first['type'] === 'hero' && $first['heading'] !== '')) {
            $out .= '<header class="page-head"><h1>' . e($doc['title']) . '</h1></header>';
        }
        foreach ($doc['blocks'] as $i => $b) {
            $inner = $this->{'block' . str_replace('_', '', ucwords($b['type'], '_'))}($b, $i === 0);
            if ($inner === '' && $this->preview) {
                $inner = '<p class="empty-hint">' . e(Blocks::schema()[$b['type']]['label'] . ': ' . t('noch leer')) . '</p>';
            }
            if ($inner !== '') {
                $class = 'block block-' . strtr($b['type'], '_', '-') . (isset($b['layout']) ? ' is-' . $b['layout'] : '') . (isset($b['width']) ? ' is-' . $b['width'] : '') . (isset($b['image_side']) ? ' image-' . $b['image_side'] : '');
                $out .= '<section class="' . e($class) . '"' . ($b['type'] === 'contact' ? ' id="contact"' : '') . ($this->preview ? ' data-block="' . e($b['id']) . '"' : '') . ">$inner</section>";
            }
        }
        return $out;
    }

    // ---- Bausteine --------------------------------------------------------------------------

    private function blockHero(array $b, bool $first): string
    {
        if ($b['heading'] . $b['text'] === '' && !$b['image']) {
            return '';
        }
        $h = $first ? 'h1' : 'h2';
        $img = $this->img($b['image'], $b['layout'] === 'cover' ? '100vw' : '(min-width: 60rem) 50vw, 100vw', !$first);
        return '<div class="hero-inner' . ($img === '' ? ' no-image' : '') . '"><div class="hero-text">' . ($b['heading'] !== '' ? "<$h>" . e($b['heading']) . "</$h>" : '')
            . $this->para($b['text'], 'lead') . $this->button($b) . '</div>' . $img . '</div>';
    }

    private function blockText(array $b): string
    {
        return $b['text'] === '' ? '' : '<div class="prose">' . $this->rich($b['text']) . '</div>';
    }

    private function blockImage(array $b): string
    {
        $img = $this->img($b['image'], $b['width'] === 'full' ? '100vw' : '(min-width: 72rem) 68rem, 100vw');
        return $img === '' ? '' : "<figure>$img" . ($b['caption'] !== '' ? '<figcaption>' . e($b['caption']) . '</figcaption>' : '') . '</figure>';
    }

    private function blockImageText(array $b): string
    {
        $img = $this->img($b['image'], '(min-width: 60rem) 34rem, 100vw');
        $text = $this->heading($b) . ($b['text'] !== '' ? '<div class="prose">' . $this->rich($b['text']) . '</div>' : '') . $this->button($b);
        return $img . $text === '' ? '' : "$img<div>$text</div>";
    }

    private function blockGallery(array $b): string
    {
        $out = '';
        foreach ($b['images'] as $id) {
            if (($m = $this->image($id)) !== null) {
                $out .= '<li><a href="' . e($this->file($m['file'])) . '">' . $this->img($id, '(min-width: 60rem) 22rem, 50vw') . '</a></li>';
            }
        }
        return $out === '' ? '' : $this->heading($b) . "<ul class=\"gallery\">$out</ul>";
    }

    private function blockCards(array $b): string
    {
        $out = '';
        foreach ($b['items'] as $c) {
            $img = $this->img($c['image'], '(min-width: 60rem) 22rem, 100vw');
            $link = $this->href($c['link']);
            if ($img . $c['title'] . $c['text'] !== '') {
                $out .= '<li>' . $img . ($c['title'] !== '' ? '<h3>' . e($c['title']) . '</h3>' : '') . $this->para($c['text'])
                    . ($link !== null && $c['link_label'] !== '' ? '<p><a href="' . e($link) . '">' . e($c['link_label']) . '</a></p>' : '') . '</li>';
            }
        }
        return $out === '' ? '' : $this->heading($b) . "<ul class=\"cards\">$out</ul>";
    }

    private function blockQuote(array $b): string
    {
        return $b['text'] === '' ? '' : '<figure><blockquote>' . $this->para($b['text']) . '</blockquote>' . ($b['author'] !== '' ? '<figcaption>' . e($b['author']) . '</figcaption>' : '') . '</figure>';
    }

    private function blockFaq(array $b): string
    {
        $out = '';
        foreach ($b['items'] as $q) {
            if ($q['question'] !== '') {
                $out .= '<details><summary>' . e($q['question']) . '</summary><div class="prose">' . $this->rich($q['answer']) . '</div></details>';
            }
        }
        return $out === '' ? '' : $this->heading($b) . $out;
    }

    private function blockCta(array $b): string
    {
        $in = $this->heading($b) . $this->para($b['text']) . $this->button($b);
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
        foreach ($b['items'] as $f) {
            $m = $f['file'] ? $this->load($f['file']) : null;
            if ($m) {
                $out .= '<li><a href="' . e($this->file($m['file'])) . '">' . e($f['label'] ?: $m['name']) . '</a> <span>PDF, ' . e(self::size($m['size'])) . '</span></li>';
            }
        }
        return $out === '' ? '' : $this->heading($b) . "<ul class=\"files\">$out</ul>";
    }

    private function blockContact(array $b): string
    {
        $s = fn(string $k) => e(I18n::site($this->lang, $k));
        $out = $this->heading($b) . $this->para($b['text']);
        if (!empty($this->extra['sent'])) {
            return $out . '<p class="notice ok" role="status">' . $s('sent') . '</p>';
        }
        $form = ($this->extra['form'] ?? []) + ['name' => '', 'email' => '', 'phone' => '', 'message' => ''];
        $field = static fn(string $name, string $label, string $attr) => '<label>' . $label . '<input name="' . $name . '" value="' . e($form[$name]) . '" ' . $attr . '></label>';
        $error = $this->extra['form_error'] ?? '';
        $privacy = $this->app->settings()->get('privacy_page');
        $link = $privacy ? $this->target((int) $privacy) : null;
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
            $out .= '<li>' . $this->img($p['doc']['image'], '(min-width: 60rem) 22rem, 100vw') . '<time datetime="' . e($p['doc']['date']) . '">' . e($this->date($p['doc']['date'])) . "</time><$h><a href=\"" . e($this->app->url($p['path'])) . '">' . e($p['doc']['title']) . "</a></$h>" . $this->para($text) . '</li>';
        }
        return "<ul class=\"posts\">$out</ul>";
    }

    /** Kurzbeschreibung, sonst der Anfang des Textes. */
    private static function teaser(array $doc): string
    {
        return $doc['description'] ?: Util::plain($doc['blocks'][0]['text'] ?? '', 180);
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
        return $b['heading'] === '' ? '' : '<h2>' . e($b['heading']) . '</h2>';
    }

    private function para(string $s, string $class = ''): string
    {
        return $s === '' ? '' : '<p' . ($class !== '' ? " class=\"$class\"" : '') . '>' . nl2br(e($s), false) . '</p>';
    }

    private function button(array $b): string
    {
        $href = $this->href($b['button_link']);
        return $b['button_label'] === '' || $href === null ? '' : '<p><a class="button" href="' . e($href) . '">' . e($b['button_label']) . '</a></p>';
    }

    /** Verweise auf eigene Seiten (page:12) werden zur aktuellen Adresse, tote Verweise zu Text. */
    private function rich(string $html): string
    {
        return (string) preg_replace_callback('~<a href="((?:page|file):\d+|/[^"]*)">(.*?)</a>~s', function ($m) {
            $href = $this->href(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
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

    private function img(?int $id, string $sizes, bool $lazy = true): string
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
        $alt = ($m['alt'][$this->lang] ?? '') ?: ($m['alt'][$this->app->settings()->defaultLang()] ?? '');
        return '<img src="' . e($this->file($m['variants'][960] ?? $m['file'])) . '" srcset="' . e(implode(', ', $set)) . '" sizes="' . e($sizes) . "\" width=\"{$m['width']}\" height=\"{$m['height']}\" alt=\"" . e($alt) . '"' . ($lazy ? ' loading="lazy"' : ' fetchpriority="high"') . ' decoding="async">';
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
            'app' => $this->app, 'lang' => $this->lang, 'nonce' => $nonce, 'css' => Theme::css($design['style'], $design['accent']), 'design' => $design,
            'site_name' => $s->text('site_name', $this->lang), 'tagline' => $s->text('tagline', $this->lang), 'footer' => $s->text('footer', $this->lang),
            'logo' => $design['logo'] ? $this->img($design['logo'], '14rem', false) : '', 'nav' => $main, 'footer_nav' => $this->nav('footer', $v['entry'] ?? 0),
            'langs' => count($langs) > 1 ? $langs : [], 'home' => $this->app->url(($this->app->content()->text($home, $this->lang)['published'] ?? null) !== null ? $this->prefix() . '/' : '/'), 'preview' => $this->preview,
            'description' => '', 'og_image' => null, 'is_home' => false, 'path' => null, 'alternates' => [], 'has_news' => $this->posts() !== [], 'feed' => $this->app->url($this->newsPath() . '/feed.xml'),
        ]);
        return (new Response($html, $status))->with('Content-Security-Policy', "default-src 'self'; img-src 'self' data:; style-src 'self' 'nonce-$nonce'; script-src 'self'; frame-src https://www.youtube-nocookie.com https://player.vimeo.com; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'self'");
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
