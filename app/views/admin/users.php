<?php use EasyCms\Ui; ?>
<header class="head"><h1><?= e(t('Benutzer')) ?></h1><p class="head-actions"><a class="button" href="<?= e($app->url('/admin/users/edit')) ?>"><?= e(t('Benutzer anlegen')) ?></a></p></header>
<ul class="rows"><?php foreach ($users as $u): ?>
  <li><span><a href="<?= e($app->url("/admin/users/edit?id={$u['id']}")) ?>"><?= e($u['name']) ?></a> <span class="muted"><?= e($u['email']) ?></span></span>
  <span><span class="tag"><?= e($u['role'] === 'admin' ? t('Administrator') : t('Redakteur')) ?></span><?php if (!$u['active']): ?> <span class="tag is-draft"><?= e(t('Gesperrt')) ?></span><?php endif ?> <span class="muted"><?= e(t('zuletzt angemeldet: %s', Ui::date($u['last_login_at']))) ?></span></span></li>
<?php endforeach ?></ul>
