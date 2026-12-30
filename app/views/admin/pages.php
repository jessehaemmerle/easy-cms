<?php
use EasyCms\{Content, I18n, Ui};
$groups = ['main' => t('Im Hauptmenü'), 'footer' => t('In der Fußzeile'), 'none' => t('In keinem Menü')];
$templates = ['' => [t('Leere Seite'), 'xt'], 'home' => [t('Startseite'), 'p3sqd'], 'services' => [t('Leistungen'), 'c3nqs'], 'about' => [t('Über uns'), 'ht3s'], 'prices' => [t('Preise'), 'c3qs'], 'portfolio' => [t('Arbeiten zeigen'), 'fg3s'], 'event' => [t('Veranstaltung'), 'ft3q']];
$def = $langs[0];
$name = static fn(array $e) => ($e['texts'][$def] ?? reset($e['texts']))['draft']['title'] ?? '–';
$tops = array_filter($entries, static fn($e) => $e['parent_id'] === null && !$e['is_home']);
?>
<header class="head"><h1><?= e(t('Seiten')) ?></h1>
<form method="post" action="<?= e($app->url('/admin/pages/new')) ?>" class="inline-new"><input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><input type="hidden" name="type" value="page">
<label><?= e(t('Titel der neuen Seite')) ?><input name="title" required maxlength="200"></label><label><?= e(t('Wo steht die Seite?')) ?><select name="nav"><?php foreach ($groups as $g => $gl): ?><option value="<?= $g ?>"><?= e($gl) ?></option><?php endforeach ?></select></label><button class="button"><?= e(t('Seite anlegen')) ?></button>
<fieldset class="templates"><legend><?= e(t('Vorlage')) ?></legend><div><?php foreach ($templates as $k => [$n, $rows]): ?><label class="choice"><input type="radio" name="template" value="<?= $k ?>"<?= $k === '' ? ' checked' : '' ?>><span class="mini" aria-hidden="true"><?php foreach (str_split($rows) as $r): ?><i class="m-<?= $r ?>"></i><?php endforeach ?></span><span><?= e($n) ?></span></label><?php endforeach ?></div></fieldset></form></header>
<?php foreach ($groups as $nav => $label): $in = array_values(array_filter($entries, static fn($e) => $e['nav'] === $nav)); ?>
<section aria-labelledby="g-<?= $nav ?>"><h2 id="g-<?= $nav ?>"><?= e($label) ?></h2>
<?php if (!$in): ?><p class="muted"><?= e(t('Hier ist noch keine Seite.')) ?></p><?php else: ?>
<ul class="rows entries"><?php foreach ($in as $e): $title = $name($e); $child = $e['parent_id'] !== null; $hasKids = in_array($e['id'], array_column($entries, 'parent_id'), true); ?>
  <li class="<?= $child ? 'is-child' : '' ?>">
    <div class="entry-main"><a class="entry-title" href="<?= e($app->url("/admin/edit?id={$e['id']}&lang=" . (array_values(array_intersect($langs, array_keys($e['texts'])))[0] ?? $def))) ?>"><?= e($title) ?></a>
    <?php if ($e['is_home']): ?><span class="tag"><?= e(t('Startseite')) ?></span><?php endif ?>
    <span class="entry-langs"><?php foreach ($langs as $l): $st = Content::status($e['texts'][$l] ?? null); if (count($langs) > 1): ?><a href="<?= e($app->url("/admin/edit?id={$e['id']}&lang=$l")) ?>"><?= e(I18n::SITE_LANGS[$l]) ?></a> <?php endif ?><?= Ui::status($st) ?> <?php endforeach ?></span></div>
    <div class="entry-actions">
    <?php if (!$e['is_home']): ?>
      <?= Ui::action($app->url('/admin/arrange'), $csrf, ['id' => $e['id'], 'move' => 'up'], '↑', 'icon', '', t('„%s“ nach oben', $title)) ?>
      <?= Ui::action($app->url('/admin/arrange'), $csrf, ['id' => $e['id'], 'move' => 'down'], '↓', 'icon', '', t('„%s“ nach unten', $title)) ?>
      <details class="menu"><summary aria-label="<?= e(t('Mehr zu „%s“', $title)) ?>"><?= e(t('Mehr')) ?></summary><div>
        <form method="post" action="<?= e($app->url('/admin/arrange')) ?>" class="stack"><input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><input type="hidden" name="id" value="<?= $e['id'] ?>">
          <label><?= e(t('Wo steht die Seite?')) ?><select name="nav"><?php foreach ($groups as $g => $gl): ?><option value="<?= $g ?>"<?= $g === $nav ? ' selected' : '' ?>><?= e($gl) ?></option><?php endforeach ?></select></label>
          <?php if (!$hasKids): ?><label><?= e(t('Unterseite von')) ?><select name="parent_id"><option value="0"><?= e(t('eigene Hauptseite')) ?></option><?php foreach ($tops as $p): if ($p['id'] !== $e['id']): ?><option value="<?= $p['id'] ?>"<?= $p['id'] === $e['parent_id'] ? ' selected' : '' ?>><?= e($name($p)) ?></option><?php endif; endforeach ?></select></label><?php endif ?>
          <button class="button is-plain"><?= e(t('Verschieben')) ?></button></form>
        <?= Ui::action($app->url('/admin/trash'), $csrf, ['id' => $e['id']], t('In den Papierkorb'), 'danger') ?>
      </div></details>
    <?php endif ?>
    </div>
  </li>
<?php endforeach ?></ul><?php endif ?></section>
<?php endforeach ?>
<p><a href="<?= e($app->url('/admin/trash')) ?>"><?= e(t('Papierkorb öffnen')) ?></a></p>
