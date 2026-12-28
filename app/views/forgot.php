<?php $title = t('Neues Passwort anfordern'); ob_start() ?>
<p class="site-of"><?= e($site_name) ?></p>
<h1><?= e($title) ?></h1>
<?php if ($error !== ''): ?><p class="notice is-error" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if ($sent): ?>
<p class="notice is-ok" role="status"><?= e(t('Falls es ein Konto mit der Adresse %s gibt, ist eine E-Mail mit einem Link unterwegs. Er gilt eine Stunde.', $email)) ?></p>
<?php endif ?>
<form method="post" action="<?= e($app->url('/admin/forgot')) ?>" class="stack">
  <label><?= e(t('E-Mail-Adresse')) ?><input type="email" name="email" value="<?= e($email) ?>" required autocomplete="username"></label>
  <button class="button"><?= e($sent ? t('Noch einmal anfordern') : t('Link anfordern')) ?></button>
</form>
<details<?= $sent ? ' open' : '' ?>><summary><?= e(t('Es kommt keine E-Mail an')) ?></summary>
<ol>
  <li><?= e(t('Sieh im Spam-Ordner nach.')) ?></li>
  <li><?= e(t('Oder lege per FTP im Ordner „data“ eine Textdatei mit dem Namen %s an. Hinein kommt nur dieser Code:', \EasyCms\Auth::RESET_FILE)) ?> <code><?= e($code) ?></code></li>
  <li><?= e(t('Fordere den Link dann in diesem Browser noch einmal an. Du kannst dann sofort ein neues Passwort festlegen.')) ?></li>
</ol></details>
<p><a href="<?= e($app->url('/admin/login')) ?>"><?= e(t('Zurück zur Anmeldung')) ?></a></p>
<?php $body = ob_get_clean(); require __DIR__ . '/frame.php';
