<?php $title = t('Neues Passwort festlegen'); ob_start() ?>
<p class="site-of"><?= e($site_name) ?></p>
<h1><?= e($title) ?></h1>
<?php if ($error !== ''): ?><p class="notice is-error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" action="<?= e($app->url('/admin/reset')) ?>" class="stack">
  <input type="hidden" name="token" value="<?= e($token) ?>">
  <label><?= e(t('Neues Passwort')) ?><input type="password" name="password" required minlength="10" autocomplete="new-password" aria-describedby="pw-help" autofocus></label>
  <p class="help" id="pw-help"><?= e(t('Mindestens 10 Zeichen. Mehrere Wörter hintereinander sind sicher und leicht zu merken.')) ?></p>
  <button class="button"><?= e(t('Passwort speichern')) ?></button>
</form>
<?php $body = ob_get_clean(); require __DIR__ . '/frame.php';
