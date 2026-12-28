<?php use EasyCms\{Content, I18n, Ui}; $def = $langs[0] ?>
<header class="head"><h1><?= e(t('Beiträge')) ?></h1>
<form method="post" action="<?= e($app->url('/admin/pages/new')) ?>" class="inline-new"><input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><input type="hidden" name="type" value="post">
<label><?= e(t('Titel des neuen Beitrags')) ?><input name="title" required maxlength="200"></label><button class="button"><?= e(t('Beitrag anlegen')) ?></button></form></header>
<?php if (!$entries): ?>
<p><?= e(t('Noch keine Beiträge. Sobald der erste veröffentlicht ist, erscheint im Hauptmenü deiner Website ein Punkt für Neuigkeiten.')) ?></p>
<?php else: ?>
<ul class="rows entries"><?php foreach ($entries as $e): $first = $e['texts'][$def] ?? reset($e['texts']); ?>
  <li><div class="entry-main"><a class="entry-title" href="<?= e($app->url("/admin/edit?id={$e['id']}&lang=" . (array_values(array_intersect($langs, array_keys($e['texts'])))[0] ?? $def))) ?>"><?= e($first['draft']['title']) ?></a>
    <span class="muted"><?= e(date(I18n::locale() === 'de' ? 'd.m.Y' : 'j M Y', (int) strtotime($first['draft']['date']))) ?></span>
    <span class="entry-langs"><?php foreach ($langs as $l): if (count($langs) > 1): ?><a href="<?= e($app->url("/admin/edit?id={$e['id']}&lang=$l")) ?>"><?= e(I18n::SITE_LANGS[$l]) ?></a> <?php endif ?><?= Ui::status(Content::status($e['texts'][$l] ?? null)) ?> <?php endforeach ?></span></div>
    <div class="entry-actions"><?= Ui::action($app->url('/admin/trash'), $csrf, ['id' => $e['id']], t('In den Papierkorb'), 'danger', '', t('„%s“ in den Papierkorb', $first['draft']['title'])) ?></div></li>
<?php endforeach ?></ul><?php endif ?>
<p><a href="<?= e($app->url('/admin/trash')) ?>"><?= e(t('Papierkorb öffnen')) ?></a></p>
