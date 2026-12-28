<header class="head"><h1><?= e(t('Mein Konto')) ?></h1></header>
<?php if ($error !== ''): ?><p class="notice is-error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" action="<?= e($app->url('/admin/profile')) ?>" class="stack narrow"><input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
<label><?= e(t('Name')) ?><input name="name" value="<?= e($user['name']) ?>" required maxlength="100" autocomplete="name"></label>
<label><?= e(t('E-Mail-Adresse')) ?><input type="email" name="email" value="<?= e($user['email']) ?>" required autocomplete="email"></label>
<label><?= e(t('Aktuelles Passwort (nur nötig, wenn du die E-Mail-Adresse änderst)')) ?><input type="password" name="current" autocomplete="current-password"></label>
<label><?= e(t('Sprache des Admin-Bereichs')) ?><select name="locale"><?php foreach (\EasyCms\I18n::LOCALES as $l => $n): ?><option value="<?= $l ?>"<?= $user['locale'] === $l ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach ?></select></label>
<button class="button"><?= e(t('Speichern')) ?></button></form>
<section aria-labelledby="pw"><h2 id="pw"><?= e(t('Passwort ändern')) ?></h2>
<form method="post" action="<?= e($app->url('/admin/profile/password')) ?>" class="stack narrow"><input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
<label><?= e(t('Aktuelles Passwort')) ?><input type="password" name="current" required autocomplete="current-password"></label>
<label><?= e(t('Neues Passwort')) ?><input type="password" name="password" required minlength="10" autocomplete="new-password" aria-describedby="pw-help"></label>
<p class="help" id="pw-help"><?= e(t('Mindestens 10 Zeichen. Danach werden alle anderen Geräte abgemeldet und deine Claude-Verbindungen getrennt.')) ?></p>
<button class="button"><?= e(t('Passwort ändern')) ?></button></form></section>
