<?php use EasyCms\{I18n, Ui} ?>
<header class="head"><h1><?= e(t('Eigene Bausteine')) ?></h1></header>
<p class="lead"><?= e(t('Bausteine, die Claude für diese Website gebaut hat. Im Editor stehen sie neben den mitgelieferten zur Auswahl.')) ?></p>
<?php if (!$types): ?>
<section><h2><?= e(t('So bekommst du einen eigenen Baustein')) ?></h2>
<p><?= t('Verbinde <a href="%s">Claude</a> und schreib im Chat zum Beispiel:', e($app->url('/admin/claude'))) ?></p>
<ul class="say"><li><?= e(t('„Bau einen Baustein für Öffnungszeiten, in dem der heutige Tag hervorgehoben ist.“')) ?></li><li><?= e(t('„Ich brauche einen Baustein für Preislisten mit Leistung, Dauer und Preis.“')) ?></li></ul></section>
<?php endif ?>
<?php foreach ($types as $key => $b): $url = $app->url("/admin/blocks/preview?type=$key"); $title = t('Vorschau: %s', $b['name']) ?>
<article class="own-block"><header><h2><?= e($b['name']) ?></h2><?php if ($b['js'] !== ''): ?><span class="tag"><?= e(t('mit Skript')) ?></span><?php endif ?></header>
<?php if ($b['description'] !== ''): ?><p class="muted"><?= e($b['description']) ?></p><?php endif ?>
<?php if ($b['js'] !== ''): ?><div class="sample" data-sample="<?= e($url) ?>" data-title="<?= e($title) ?>"><button type="button" class="button is-plain"><?= e(t('Vorschau starten')) ?></button><p class="help"><?= e(t('Das Skript läuft in einem abgeschlossenen Rahmen ohne Zugriff auf die Website, auf Anmeldungen und auf das Internet.')) ?></p></div>
<?php else: ?><iframe class="sample" loading="lazy" title="<?= e($title) ?>" src="<?= e($url) ?>"></iframe><?php endif ?>
<p><?php if ($b['used']): ?><?= e(t('Benutzt auf:')) ?> <?php foreach ($b['used'] as $i => $u): ?><?= $i ? ', ' : '' ?><a href="<?= e($app->url("/admin/edit?id={$u['id']}&lang={$u['lang']}")) ?>"><?= e($u['title']) ?></a><?php if (count($langs) > 1): ?> (<?= e(I18n::SITE_LANGS[$u['lang']] ?? $u['lang']) ?>)<?php endif ?><?php endforeach ?><?php else: ?><span class="muted"><?= e(t('Noch auf keiner Seite benutzt.')) ?></span><?php endif ?></p>
<details><summary><?= e(t('Code ansehen')) ?></summary><?php foreach (['HTML' => $b['html'], 'CSS' => $b['css'], 'JavaScript' => $b['js']] as $l => $code): if ($code !== ''): ?><h3><?= $l ?></h3><pre class="code" tabindex="0"><?= e($code) ?></pre><?php endif; endforeach ?></details>
<?php if (!$b['used']): ?><?= Ui::action($app->url('/admin/blocks/delete'), $csrf, ['type' => $key], t('Baustein löschen'), 'danger', t('Der Baustein verschwindet aus der Auswahl im Editor.'), t('Baustein löschen: %s', $b['name'])) ?><?php endif ?>
</article>
<?php endforeach ?>
