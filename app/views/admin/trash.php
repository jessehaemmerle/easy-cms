<?php use EasyCms\Ui; ?>
<header class="head"><h1><?= e(t('Papierkorb')) ?></h1></header>
<?php if (!$entries): ?><p><?= e(t('Der Papierkorb ist leer.')) ?></p><?php else: ?>
<ul class="rows entries"><?php foreach ($entries as $e): $t = ($e['texts'][$langs[0]] ?? reset($e['texts']))['draft']['title'] ?? '–' ?>
  <li><div class="entry-main"><strong><?= e($t) ?></strong> <span class="muted"><?= e($e['type'] === 'post' ? t('Beitrag') : t('Seite')) ?>, <?= e(t('gelöscht: %s', Ui::date($e['trashed_at']))) ?></span></div>
  <div class="entry-actions"><?= Ui::action($app->url('/admin/untrash'), $csrf, ['id' => $e['id']], t('Zurückholen'), 'button is-plain', '', t('„%s“ zurückholen', $t)) ?>
  <?= Ui::action($app->url('/admin/destroy'), $csrf, ['id' => $e['id']], t('Endgültig löschen'), 'danger', t('„%s“ mit allen Sprachen und Versionen endgültig löschen? Das lässt sich nicht zurücknehmen.', $t), t('„%s“ endgültig löschen', $t)) ?></div></li>
<?php endforeach ?></ul><?php endif ?>
<p><a href="<?= e($app->url('/admin/pages')) ?>"><?= e(t('Zurück zu den Seiten')) ?></a></p>
