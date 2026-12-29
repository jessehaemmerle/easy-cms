<?php
$editor = $section === 'edit';
$item = static function (string $path, string $label, array $on, int $count = 0) use ($app, $section): string {
    return '<li><a href="' . e($app->url("/admin$path")) . '"' . (in_array($section, $on, true) ? ' aria-current="page"' : '') . '>' . e($label) . ($count ? ' <span class="count">' . $count . '<span class="vh"> ' . e(t('ungelesen')) . '</span></span>' : '') . '</a></li>';
};
?>
<!DOCTYPE html>
<html lang="<?= e(\EasyCms\I18n::locale()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e("$title – $site_name") ?></title>
<link rel="stylesheet" href="<?= e($app->url('/assets/admin.css?v=' . EASYCMS_VERSION)) ?>">
<script src="<?= e($app->url('/assets/admin.js?v=' . EASYCMS_VERSION)) ?>" defer></script>
<?php if ($editor): ?><script src="<?= e($app->url('/assets/admin-editor.js?v=' . EASYCMS_VERSION)) ?>" defer></script>
<script src="<?= e($app->url('/assets/admin-page.js?v=' . EASYCMS_VERSION)) ?>" defer></script><?php endif ?>
</head>
<body class="<?= $editor ? 'in-editor' : 'in-admin' ?>" data-csrf="<?= e($csrf) ?>" data-user="<?= (int) $user['id'] ?>">
<a class="skip" href="#content"><?= e(t('Zum Inhalt')) ?></a>
<?= \EasyCms\Ui::data('texts', (object) \EasyCms\Ui::scriptTexts($app->root)) ?>
<?php if (!$editor): ?>
<header class="rail">
  <div class="rail-top"><strong><?= e($site_name) ?></strong><a href="<?= e($app->url('/')) ?>" target="_blank" rel="noopener"><?= e(t('Website ansehen')) ?></a>
  <button type="button" class="rail-toggle" aria-expanded="false" aria-controls="rail-nav"><?= e(t('Menü')) ?></button></div>
  <nav id="rail-nav" aria-label="<?= e(t('Admin-Bereich')) ?>">
    <ul>
      <?= $item('', t('Übersicht'), ['dashboard']) ?>
      <?= $item('/pages', t('Seiten'), ['pages', 'translate', 'versions', 'trash']) ?>
      <?= $item('/posts', t('Beiträge'), ['posts']) ?>
      <?= $item('/media', t('Bilder und Dateien'), ['media']) ?>
      <?= $item('/messages', t('Nachrichten'), ['messages'], $section === 'messages' ? 0 : $unread) ?>
    </ul>
    <ul>
      <?= $item('/claude', t('Claude'), ['claude']) ?>
      <?php if ($by->isAdmin()): ?><?= $item('/design', t('Design'), ['design', 'theme']) ?><?= $item('/blocks', t('Eigene Bausteine'), ['blocks']) ?><?= $item('/settings', t('Einstellungen'), ['settings']) ?><?= $item('/users', t('Benutzer'), ['users', 'user']) ?><?php endif ?>
    </ul>
    <ul>
      <?= $item('/profile', $user['name'], ['profile']) ?>
      <li><?= \EasyCms\Ui::action($app->url('/admin/logout'), $csrf, [], t('Abmelden'), 'rail-link') ?></li>
    </ul>
  </nav>
</header>
<?php endif ?>
<main id="content" tabindex="-1">
<?php if ($moved): ?>
<div class="notice is-warn"><p><?= e(t('Du bist gerade auf %s, eingestellt ist aber %s. Ist die Website umgezogen?', $moved, $app->settings()->baseUrl())) ?></p>
<?= \EasyCms\Ui::action($app->url('/admin/adopt-address'), $csrf, [], t('Neue Adresse übernehmen'), 'button') ?></div>
<?php endif ?>
<?php if ($flash): ?><p class="notice is-<?= e($flash[0]) ?>" role="<?= $flash[0] === 'error' ? 'alert' : 'status' ?>"><?= e($flash[1]) ?></p><?php endif ?>
<?= $content ?>
</main>
</body>
</html>
