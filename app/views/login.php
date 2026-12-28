<?php $title = t('Anmelden'); ob_start() ?>
<p class="site-of"><?= e($site_name) ?></p>
<h1><?= e($title) ?></h1>
<?php if ($reset): ?><p class="notice is-ok" role="status"><?= e(t('Dein neues Passwort gilt ab sofort.')) ?></p><?php endif ?>
<?php if ($error !== ''): ?><p class="notice is-error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" action="<?= e($app->url('/admin/login')) ?>" class="stack">
  <input type="hidden" name="next" value="<?= e($next) ?>">
  <label><?= e(t('E-Mail-Adresse')) ?><input type="email" name="email" value="<?= e($email) ?>" required autocomplete="username"<?= $email === '' ? ' autofocus' : '' ?>></label>
  <label><?= e(t('Passwort')) ?><input type="password" name="password" required autocomplete="current-password"<?= $email !== '' ? ' autofocus' : '' ?>></label>
  <button class="button"><?= e(t('Anmelden')) ?></button>
</form>
<p><a href="<?= e($app->url('/admin/forgot')) ?>"><?= e(t('Passwort vergessen?')) ?></a></p>
<?php $body = ob_get_clean(); require __DIR__ . '/frame.php';
