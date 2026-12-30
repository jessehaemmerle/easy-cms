<?php
declare(strict_types=1);

namespace EasyCms;

/** Titelbereich, Abschnitte und die Bausteine, die eine Seite gestalten. Teil von Renderer. */
trait DesignBlocks
{
    /** Fläche eines Bausteins: '', soft, accent, dark oder image. */
    private function tone(array $b, array $fields): string
    {
        if ($b['type'] === 'hero' && in_array($b['layout'], Blocks::FULL_HEROES, true)) {
            return ['cover' => '', 'full' => $b['image'] && $this->image($b['image']) ? 'image' : 'dark', 'panel' => 'accent'][$b['layout']];
        }
        $tone = empty($fields['background']['section']) || ($b['background'] ?? 'none') === 'none' ? '' : $b['background'];
        return $tone === 'image' && !($b['background_image'] && $this->image($b['background_image'])) ? 'dark' : $tone;
    }

    /** Klassen für Fläche, Abstand und Ausrichtung. */
    private function section(array $b, array $fields, string $tone): string
    {
        $out = $tone === '' ? '' : " e-tone e-tone-$tone";
        if (empty($fields['space']['section']) || ($b['type'] === 'hero' && in_array($b['layout'], Blocks::FULL_HEROES, true))) {
            return $out;
        }
        return $out . (($b['space'] ?? 'normal') === 'normal' ? '' : " e-space-{$b['space']}") . (($b['align'] ?? 'left') === 'center' ? ' e-align-center' : '');
    }

    /** Bild hinter dem Abschnitt. Es schmückt nur, deshalb ohne Beschreibung. */
    private function backdrop(array $b, bool $first): string
    {
        $img = $this->img($b['type'] === 'hero' && $b['layout'] === 'full' ? $b['image'] : $b['background_image'], '(max-aspect-ratio: 1/1) 180vw, 100vw', !$first, 'e-tone-img');
        return (string) preg_replace('/ alt="[^"]*"/', ' alt=""', $img);
    }

    private function blockHero(array $b, bool $first): string
    {
        if ($b['heading'] . $b['text'] === '' && !array_filter($b['layout'] === 'collage' ? [$b['image'], $b['image2'], $b['image3']] : [$b['image']]) && !$this->edit) {
            return '';
        }
        $layout = $b['layout'];
        $text = '<div class="hero-text">' . $this->el($first ? 'h1' : 'h2', $b['heading'], 'heading') . $this->para($b['text'], 'text', 'lead')
            . $this->buttonRow([[$b['button_label'], $b['button_link'], 'button_label', ''], [$b['button2_label'], $b['button2_link'], 'button2_label', 'e-outline']]) . '</div>';
        if ($layout === 'full') {
            return '<div class="hero-inner">' . $text . '</div>' . ($b['image'] ? '' : $this->pick('image', ''));
        }
        $sizes = ['cover' => '100vw', 'center' => '(min-width: 72rem) 68rem, 100vw'][$layout] ?? '(min-width: 60rem) 50vw, 100vw';
        if ($layout === 'collage') {
            $imgs = [];
            foreach (['image', 'image2', 'image3'] as $k) {
                $imgs[] = $this->pick($k, $this->img($b[$k], '(min-width: 60rem) 30vw, 60vw', !$first));
            }
            $imgs = array_filter($imgs);
            return '<div class="hero-inner' . ($imgs ? '' : ' no-image') . '">' . $text . ($imgs ? '<div class="e-collage has-' . count($imgs) . '">' . implode('', $imgs) . '</div>' : '') . '</div>';
        }
        $img = $this->img($b['image'], $sizes, !$first);
        return '<div class="hero-inner' . ($img === '' ? ' no-image' : '') . '">' . $text . $this->pick('image', $img) . '</div>';
    }

    /** @param list<array{0:string,1:string,2:string,3:string}> $buttons Beschriftung, Ziel, Feld, Klasse */
    private function buttonRow(array $buttons): string
    {
        $out = [];
        foreach ($buttons as [$label, $link, $path, $class]) {
            $out[] = $this->link($label, $link, $path, $class === 'is-plain' ? 'e-more' : trim("button $class"));
        }
        $out = array_filter($out);
        $class = trim((count($out) > 1 ? 'e-buttons' : '') . (implode('', array_column($buttons, 0)) === '' ? ' ghost' : ''));
        return $out === [] ? '' : '<p' . ($class !== '' ? " class=\"$class\"" : '') . '>' . implode(' ', $out) . '</p>';
    }

    /** Beschrifteter Verweis. Ohne Ziel oder Beschriftung gibt es ihn nur im Editor, dort mit dem Hinweis, was fehlt. */
    private function link(string $label, string $link, string $path, string $class = ''): string
    {
        $href = $this->href($link);
        if (!$this->edit && ($label === '' || $href === null)) {
            return '';
        }
        $missing = !$this->edit ? '' : ($href === null ? t('Ziel fehlt') : ($this->waits($link) ? t('Zielseite ist noch nicht online') : ''));
        $class = trim($class . ($label === '' ? ' ghost' : ''));
        return '<a' . ($class !== '' ? " class=\"$class\"" : '') . ' href="' . e($href ?? '#') . '"' . $this->mark($path) . ($missing !== '' ? ' data-missing="' . e($missing) . '"' : '') . '>' . e($label) . '</a>';
    }

    private function blockButtons(array $b): string
    {
        $row = [];
        foreach ($b['items'] as $i => $x) {
            $row[] = [$x['label'], $x['link'], "items.$i.label", ['fill' => '', 'outline' => 'e-outline', 'plain' => 'is-plain'][$x['look']]];
        }
        return $this->buttonRow($row);
    }

    /**
     * Überschrift, Text und eine Liste aus Einträgen. Leere Einträge zeigt nur der Editor.
     * @param callable(array,int):string $draw
     */
    private function listing(array $b, string $tag, string $class, callable $draw): string
    {
        $out = '';
        foreach ($b['items'] as $i => $x) {
            $filled = array_filter(array_diff_key($x, ['highlight' => 1, 'icon' => 1, 'look' => 1]), static fn($v) => $v !== '' && $v !== null);
            $out .= $filled || $this->edit ? $draw($x, $i) : '';
        }
        return $out === '' ? '' : $this->intro($b) . "<$tag class=\"$class\">$out</$tag>";
    }

    private function intro(array $b): string
    {
        return (isset($b['heading']) ? $this->heading($b) : '') . (isset($b['text']) ? $this->para($b['text'], 'text', 'e-intro') : '');
    }

    private function blockCarousel(array $b): string
    {
        $stage = $b['view'] === 'stage';
        $list = $this->listing(['items' => $b['items']], 'ul', 'e-slide-list', fn($x, $i) => '<li class="e-slide' . ($stage ? ' e-tone-image' : '') . '">'
            . $this->pick("items.$i.image", $this->img($x['image'], $stage ? '(min-width: 72rem) 68rem, (max-aspect-ratio: 1/1) 150vw, 100vw' : '(min-width: 60rem) 22rem, 80vw')) . '<div class="e-slide-text">' . $this->el('h3', $x['title'], "items.$i.title") . $this->para($x['text'], "items.$i.text")
            . $this->buttonRow([[$x['button_label'], $x['button_link'], "items.$i.button_label", $stage ? '' : 'is-plain']]) . '</div></li>');
        if ($list === '') {
            return '';
        }
        $s = fn(string $k) => e(I18n::site($this->lang, $k));
        $arrow = static fn(string $d) => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $d . '"/></svg>';
        return $this->heading($b) . '<div class="e-carousel"><div class="e-slides" role="region" tabindex="0" aria-label="' . ($b['heading'] !== '' ? e($b['heading']) : $s('slides')) . '">' . $list . '</div>'
            . (($n = substr_count($list, '<li class="e-slide')) > 1 ? '<p class="e-slide-nav"><span class="e-slide-at" aria-hidden="true">1 / ' . $n . '</span><button type="button" data-slide="-1" aria-label="' . $s('prev') . '">' . $arrow('m15 5-7 7 7 7') . '</button><button type="button" data-slide="1" aria-label="' . $s('next') . '">' . $arrow('m9 5 7 7-7 7') . '</button></p>' : '') . '</div>';
    }

    private function blockFeatures(array $b): string
    {
        return $this->listing($b, 'ul', 'e-features', fn($x, $i) => '<li>' . Icons::svg($x['icon']) . '<div>' . $this->el('h3', $x['title'], "items.$i.title") . $this->para($x['text'], "items.$i.text") . '</div></li>');
    }

    private function blockStats(array $b): string
    {
        return $this->listing($b, 'ul', 'e-stats', fn($x, $i) => '<li>' . $this->el('strong', $x['value'], "items.$i.value") . $this->el('span', $x['label'], "items.$i.label") . '</li>');
    }

    private function blockTestimonials(array $b): string
    {
        return $this->listing($b, 'ul', 'e-voices', fn($x, $i) => '<li><figure><blockquote>' . $this->para($x['text'], "items.$i.text") . '</blockquote><figcaption>' . ($x['image'] ? $this->pick("items.$i.image", $this->img($x['image'], '4rem')) : '')
            . '<span>' . $this->el('strong', $x['name'], "items.$i.name") . $this->el('span', $x['role'], "items.$i.role") . '</span></figcaption></figure></li>');
    }

    private function blockPrices(array $b): string
    {
        return $this->listing($b, 'ul', 'e-prices', function ($x, $i) {
            $points = array_filter(array_map('trim', preg_split('/\R/u', $x['features']) ?: []), static fn($l) => $l !== '');
            return '<li' . ($x['highlight'] ? ' class="e-tone-accent"' : '') . '>' . $this->el('h3', $x['title'], "items.$i.title")
                . '<p class="e-price">' . $this->el('strong', $x['price'], "items.$i.price") . ' ' . $this->el('span', $x['note'], "items.$i.note") . '</p>' . $this->para($x['text'], "items.$i.text")
                . ($points ? '<ul>' . implode('', array_map(static fn($l) => '<li>' . e($l) . '</li>', $points)) . '</ul>' : '')
                . $this->buttonRow([[$x['button_label'], $x['button_link'], "items.$i.button_label", $x['highlight'] ? '' : 'e-outline']]) . '</li>';
        });
    }

    private function blockSteps(array $b): string
    {
        return $this->listing($b, 'ol', 'e-steps', fn($x, $i) => '<li>' . $this->el('h3', $x['title'], "items.$i.title") . $this->para($x['text'], "items.$i.text") . '</li>');
    }

    private function blockTeam(array $b): string
    {
        return $this->listing($b, 'ul', 'e-team', fn($x, $i) => '<li>' . $this->pick("items.$i.image", $this->img($x['image'], '(min-width: 60rem) 17rem, 50vw')) . $this->el('h3', $x['name'], "items.$i.name")
            . $this->el('p', $x['role'], "items.$i.role") . $this->para($x['text'], "items.$i.text", 'e-about') . '</li>');
    }

    private function blockLogos(array $b): string
    {
        $out = '';
        foreach ($b['images'] as $i => $id) {
            $img = $this->img($id, '12rem');
            $out .= $img === '' ? '' : '<li>' . $this->pick("images.$i", $img) . '</li>';
        }
        $out .= $this->edit ? '<li class="ghost">' . $this->pick('images.' . count($b['images']), '') . '</li>' : '';
        return $out === '' ? '' : $this->heading($b) . '<ul class="e-logos' . ($b['gray'] ? ' is-gray' : '') . "\">$out</ul>";
    }
}
