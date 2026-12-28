<?php use EasyCms\Ui; $open = array_filter($steps, static fn($s) => !$s[3]) ?>
<header class="head"><h1><?= e($welcome ? t('Willkommen, %s. Deine Website ist online.', $user['name']) : t('Hallo %s', $user['name'])) ?></h1>
<p class="head-actions"><a class="button" href="<?= e($app->url("/admin/edit?id=$home")) ?>"><?= e(t('Startseite bearbeiten')) ?></a></p></header>
<?php if ($open): ?>
<section aria-labelledby="steps"><h2 id="steps"><?= e(t('Erste Schritte')) ?></h2>
<ul class="steps"><?php foreach ($steps as [$name, $text, $to, $done]): ?>
  <li<?= $done ? ' class="is-done"' : '' ?>><span class="mark" aria-hidden="true"><?= $done ? '✓' : '' ?></span><div><a href="<?= e($app->url("/admin$to")) ?>"><?= e($name) ?></a><?php if ($done): ?> <span class="vh"><?= e(t('erledigt')) ?></span><?php endif ?><p><?= e($text) ?></p></div></li>
<?php endforeach ?></ul></section>
<?php endif ?>
<?php if ($drafts): ?>
<section aria-labelledby="open"><h2 id="open"><?= e(t('Noch nicht veröffentlicht')) ?></h2>
<ul class="rows"><?php foreach ($drafts as $d): ?>
  <li><a href="<?= e($app->url("/admin/edit?id={$d['id']}&lang={$d['lang']}")) ?>"><?= e($d['title']) ?></a><?php if (count($langs) > 1): ?> <span class="muted"><?= e(\EasyCms\I18n::SITE_LANGS[$d['lang']]) ?></span><?php endif ?> <?= Ui::status($d['status']) ?><?php if ($d['claude']): ?> <?= Ui::who('claude', null) ?><?php endif ?></li>
<?php endforeach ?></ul></section>
<?php endif ?>
<section aria-labelledby="recent"><h2 id="recent"><?= e(t('Letzte Änderungen')) ?></h2>
<ul class="rows"><?php foreach ($recent as $c): ?>
  <li><span><strong><?= e($c['what']) ?></strong><?= $c['title'] !== '' ? ': ' . e($c['title']) : '' ?></span> <span class="muted"><?= Ui::who($c['source'], $c['user_name']) ?>, <?= e(Ui::date($c['created_at'])) ?></span></li>
<?php endforeach ?></ul></section>
