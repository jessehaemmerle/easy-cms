<?php $title = t('Easy CMS einrichten'); $locale = \EasyCms\I18n::locale(); ob_start() ?>
<nav class="locales" aria-label="Sprache / Language"><?php foreach (\EasyCms\I18n::LOCALES as $l => $n): ?><a href="<?= e($app->url("/install?locale=$l")) ?>" lang="<?= e($l) ?>"<?= $l === $locale ? ' aria-current="true"' : '' ?>><?= e($n) ?></a><?php endforeach ?></nav>
<h1><?= e($title) ?></h1>
<?php if ($problems): ?>
<p><?= e(t('Auf diesem Webspace fehlt noch etwas:')) ?></p>
<ul class="notice is-error"><?php foreach ($problems as $p): ?><li><?= e($p) ?></li><?php endforeach ?></ul>
<p><a class="button" href="<?= e($app->url("/install?locale=$locale")) ?>"><?= e(t('Noch einmal prüfen')) ?></a></p>
<?php else: ?>
<p><?= e(t('Dein Webspace passt. Fünf Angaben, dann ist deine Website online.')) ?></p>
<?php if ($error !== ''): ?><p class="notice is-error" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if (!$https): ?><p class="notice is-warn"><?= e(t('Diese Seite läuft ohne Verschlüsselung (http). Schalte am besten zuerst im Kundenbereich deines Webhosters das kostenlose SSL-Zertifikat ein und öffne die Adresse dann mit https. Claude lässt sich nur über https verbinden.')) ?></p><?php endif ?>
<form method="post" action="<?= e($app->url('/install')) ?>" class="stack">
  <input type="hidden" name="locale" value="<?= e($locale) ?>">
  <label><?= e(t('Name der Website')) ?><input name="site_name" value="<?= e($data['site_name']) ?>" required maxlength="80" placeholder="<?= e(t('z. B. Bäckerei Huber')) ?>"></label>
  <label><?= e(t('Sprache der Website')) ?><select name="lang" aria-describedby="lang-help"><?php foreach (\EasyCms\I18n::SITE_LANGS as $l => $n): ?><option value="<?= e($l) ?>"<?= $l === ($data['lang'] ?: $locale) ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach ?></select></label>
  <p class="help" id="lang-help"><?= e(t('Weitere Sprachen kannst du später ergänzen.')) ?></p>
  <label><?= e(t('Dein Name')) ?><input name="name" value="<?= e($data['name']) ?>" required maxlength="100" autocomplete="name"></label>
  <label><?= e(t('Deine E-Mail-Adresse')) ?><input type="email" name="email" value="<?= e($data['email']) ?>" required autocomplete="username"></label>
  <label><?= e(t('Passwort')) ?><input type="password" name="password" required minlength="10" autocomplete="new-password" aria-describedby="pw-help"></label>
  <p class="help" id="pw-help"><?= e(t('Mindestens 10 Zeichen. Mehrere Wörter hintereinander sind sicher und leicht zu merken.')) ?></p>
  <button class="button"><?= e(t('Website anlegen')) ?></button>
</form>
<?php endif ?>
<?php $body = ob_get_clean(); require __DIR__ . '/frame.php';
