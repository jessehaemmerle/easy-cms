<?php
/** Rahmen der öffentlichen Website. Alle Werte kommen aus Renderer::layout(). */
$s = static fn(string $k) => e(\EasyCms\I18n::site($lang, $k));
$link = static fn(array $i) => '<a href="' . e($i['url']) . '"' . ($i['current'] ? ' aria-current="page"' : '') . '>' . e($i['label']) . '</a>';
$list = static function (array $items) use ($link): string {
    $h = '<ul>';
    foreach ($items as $i) {
        $h .= '<li>' . $link($i);
        if ($i['children']) {
            $h .= '<ul>' . implode('', array_map(static fn($c) => '<li>' . $link($c) . '</li>', $i['children'])) . '</ul>';
        }
        $h .= '</li>';
    }
    return $h . '</ul>';
};
$pageTitle = $is_home ? $site_name . ($tagline !== '' ? " – $tagline" : '') : "$title – $site_name";
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" class="<?= $preview ? 'is-preview ' : '' ?>style-<?= e($look['base']) ?> font-<?= e($look['font']) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<?php if ($description !== ''): ?><meta name="description" content="<?= e($description) ?>">
<?php endif ?>
<?php if ($path !== null): ?><link rel="canonical" href="<?= e($app->absolute($path)) ?>">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:url" content="<?= e($app->absolute($path)) ?>">
<meta property="og:site_name" content="<?= e($site_name) ?>">
<?php if ($og_image): ?><meta property="og:image" content="<?= e($og_image) ?>">
<?php endif ?>
<?php endif ?>
<?php if (count($alternates) > 1): foreach ($alternates as $l => $p): ?><link rel="alternate" hreflang="<?= e($l) ?>" href="<?= e($app->absolute($p)) ?>">
<?php endforeach; endif ?>
<?php if ($has_news): ?><link rel="alternate" type="application/rss+xml" title="<?= e($site_name) ?>" href="<?= e($feed) ?>">
<?php endif ?>
<style nonce="<?= e($nonce) ?>"><?= $css ?></style>
<link rel="stylesheet" href="<?= e($app->url('/assets/site.css?v=' . EASYCMS_VERSION)) ?>">
<?php if ($after !== ''): ?><style nonce="<?= e($nonce) ?>"><?= $after ?></style>
<?php endif ?>
<?php if ($preview): ?><link rel="stylesheet" href="<?= e($app->url('/assets/admin-frame.css?v=' . EASYCMS_VERSION)) ?>">
<?php endif ?>
<script src="<?= e($app->url('/assets/site.js?v=' . EASYCMS_VERSION)) ?>" defer></script>
</head>
<body<?= $header !== 'normal' ? ' class="head-' . e($header) . '"' : '' ?>>
<a class="skip" href="#main"><?= $s('skip') ?></a>
<?php if (empty($bare)): ?><header class="site-head">
  <a class="brand" href="<?= e($home) ?>"><?php if ($logo !== ''): ?><?= $logo ?><span class="vh"><?= e($site_name) ?></span><?php else: ?><?= e($site_name) ?><?php endif ?></a>
  <?php if ($nav || $langs): ?>
  <button class="menu-button" type="button" aria-expanded="false" aria-controls="menu"><?= $s('menu') ?></button>
  <div class="menu" id="menu">
    <?php if ($nav): ?><nav aria-label="<?= $s('menu') ?>"><?= $list($nav) ?></nav><?php endif ?>
    <?php if ($langs): ?><nav class="langs" aria-label="<?= $s('language') ?>"><ul><?php foreach ($langs as $l => $u): ?><li><a href="<?= e($u) ?>" lang="<?= e($l) ?>" hreflang="<?= e($l) ?>"<?= $l === $lang ? ' aria-current="true"' : '' ?>><?= e(\EasyCms\I18n::SITE_LANGS[$l]) ?></a></li><?php endforeach ?></ul></nav><?php endif ?>
  </div>
  <?php endif ?>
</header><?php endif ?>
<main id="main"><?= $main ?></main>
<?php if (empty($bare)): ?><footer class="site-foot">
  <div class="foot-text"><strong><?= e($site_name) ?></strong><?php if ($footer !== ''): ?><p><?= nl2br(e($footer), false) ?></p><?php endif ?></div>
  <?php if ($footer_nav): ?><nav aria-label="<?= $s('footer_nav') ?>"><?= $list($footer_nav) ?></nav><?php endif ?>
</footer><?php endif ?>
</body>
</html>
