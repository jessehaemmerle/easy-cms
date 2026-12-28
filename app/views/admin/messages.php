<?php use EasyCms\Ui; ?>
<header class="head"><h1><?= e(t('Nachrichten')) ?></h1></header>
<?php if (!$items): ?><p><?= e(t('Noch keine Nachrichten. Hier landet, was Besucher über das Kontaktformular schreiben.')) ?></p><?php endif ?>
<?php foreach ($items as $m): ?>
<article class="message<?= $m['read_at'] ? '' : ' is-new' ?>"><header><h2><?= e($m['name']) ?><?php if (!$m['read_at']): ?> <span class="tag is-draft"><?= e(t('Neu')) ?></span><?php endif ?></h2>
<p class="muted"><a href="mailto:<?= e(rawurlencode($m['email'])) ?>"><?= e($m['email']) ?></a><?php if ($m['phone'] !== ''): ?>, <?= e($m['phone']) ?><?php endif ?>, <?= e(Ui::date($m['created_at'])) ?></p></header>
<p><?= nl2br(e($m['message']), false) ?></p>
<footer><?php if (!$m['mailed']): ?><p class="muted"><?= e(t('Nicht per E-Mail weitergeleitet, nur hier gespeichert.')) ?></p><?php endif ?>
<?= Ui::action($app->url('/admin/messages/delete'), $csrf, ['id' => $m['id']], t('Löschen'), 'danger', t('Die Nachricht von %s endgültig löschen?', $m['name']), t('Nachricht von %s löschen', $m['name'])) ?></footer></article>
<?php endforeach ?>
<?php if ($page > 1 || $more): ?><nav class="pager" aria-label="<?= e(t('Blättern')) ?>"><?php if ($page > 1): ?><a href="<?= e($app->url('/admin/messages?page=' . ($page - 1))) ?>"><?= e(t('Neuere')) ?></a><?php endif ?> <?php if ($more): ?><a href="<?= e($app->url('/admin/messages?page=' . ($page + 1))) ?>"><?= e(t('Ältere')) ?></a><?php endif ?></nav><?php endif ?>
