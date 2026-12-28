<?php use EasyCms\{I18n, Renderer, Ui}; ?>
<header class="head"><h1><?= e(t('Bilder und Dateien')) ?></h1>
<form method="post" action="<?= e($app->url('/admin/media/upload')) ?>" enctype="multipart/form-data" class="upload" data-upload data-max="<?= $max ?>"><input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
<label><?= e(t('Bilder oder PDF-Dateien hochladen')) ?><input type="file" name="file" accept="image/jpeg,image/png,image/webp,image/gif,application/pdf" multiple required aria-describedby="up-help"></label><button class="button"><?= e(t('Hochladen')) ?></button>
<p class="help" id="up-help"><?= e(t('Höchstens %s je Datei. Bilder werden automatisch passend verkleinert.', Renderer::size($max))) ?></p><p class="upload-state" role="status"></p></form></header>
<form method="get" action="<?= e($app->url('/admin/media')) ?>" class="search" role="search"><label><?= e(t('Suchen')) ?><input type="search" name="search" value="<?= e($search) ?>"></label><button class="button is-plain"><?= e(t('Suchen')) ?></button></form>
<?php if (!$items): ?><p><?= e($search !== '' ? t('Dazu gibt es keine Dateien.') : t('Noch keine Dateien. Lade oben dein erstes Bild hoch.')) ?></p><?php endif ?>
<ul class="media"><?php foreach ($items as $m): $url = $app->url('/uploads/' . $m['file']) ?>
  <li><a class="thumb" href="<?= e($url) ?>" target="_blank" rel="noopener"><?php if ($m['kind'] === 'image'): ?><img src="<?= e($app->url('/uploads/' . ($m['variants'][480] ?? $m['file']))) ?>" alt="<?= e($m['alt'][$langs[0]] ?? '') ?>" loading="lazy"><?php else: ?><span>PDF</span><?php endif ?></a>
  <div><p class="media-name"><?= e($m['name']) ?> <?php if ($m['source'] === 'claude'): ?><?= Ui::who('claude', null) ?><?php endif ?></p>
  <p class="muted"><?= e(Renderer::size($m['size'])) ?><?php if ($m['width']): ?>, <?= $m['width'] ?> × <?= $m['height'] ?><?php endif ?></p>
  <p class="muted"><?= e($m['used'] ? t('Benutzt in: %s', implode(', ', $m['used'])) : t('Wird auf keiner Seite benutzt.')) ?></p>
  <?php if ($m['kind'] === 'image'): ?><form method="post" action="<?= e($app->url('/admin/media/alt')) ?>" class="stack"><input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><input type="hidden" name="id" value="<?= $m['id'] ?>">
  <?php foreach ($langs as $l): ?><label><?= e(count($langs) > 1 ? t('Bildbeschreibung (%s)', I18n::SITE_LANGS[$l]) : t('Bildbeschreibung')) ?><input name="alt[<?= e($l) ?>]" value="<?= e($m['alt'][$l] ?? '') ?>" maxlength="300" placeholder="<?= e(t('Was ist zu sehen?')) ?>"></label><?php endforeach ?>
  <button class="button is-plain"><?= e(t('Beschreibung speichern')) ?></button></form><?php endif ?>
  <?= Ui::action($app->url('/admin/media/delete'), $csrf, ['id' => $m['id']], t('Löschen'), 'danger', $m['used'] ? t('Diese Datei wird noch benutzt (%s) und verschwindet dort. Wirklich endgültig löschen?', implode(', ', $m['used'])) : t('„%s“ endgültig löschen? Das lässt sich nicht zurücknehmen.', $m['name']), t('„%s“ löschen', $m['name'])) ?></div></li>
<?php endforeach ?></ul>
<?php $q = $search !== '' ? '&search=' . rawurlencode($search) : ''; if ($page > 1 || $more): ?><nav class="pager" aria-label="<?= e(t('Blättern')) ?>"><?php if ($page > 1): ?><a href="<?= e($app->url('/admin/media?page=' . ($page - 1) . $q)) ?>"><?= e(t('Neuere')) ?></a><?php endif ?> <?php if ($more): ?><a href="<?= e($app->url('/admin/media?page=' . ($page + 1) . $q)) ?>"><?= e(t('Ältere')) ?></a><?php endif ?></nav><?php endif ?>
