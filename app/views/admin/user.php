<?php use EasyCms\Ui; $new = !$edit['id'] ?>
<header class="head"><h1><?= e($title) ?></h1></header>
<?php if ($error !== ''): ?><p class="notice is-error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" action="<?= e($app->url('/admin/users/save')) ?>" class="stack narrow"><input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><input type="hidden" name="id" value="<?= $edit['id'] ?>">
<label><?= e(t('Name')) ?><input name="name" value="<?= e($edit['name']) ?>" required maxlength="100"></label>
<label><?= e(t('E-Mail-Adresse')) ?><input type="email" name="email" value="<?= e($edit['email']) ?>" required autocomplete="off"></label>
<fieldset><legend><?= e(t('Rolle')) ?></legend>
<label class="check"><input type="radio" name="role" value="editor"<?= $edit['role'] !== 'admin' ? ' checked' : '' ?>> <span><strong><?= e(t('Redakteur')) ?></strong> <?= e(t('bearbeitet Seiten, Beiträge, Bilder und Nachrichten und kann das eigene Claude-Konto verbinden')) ?></span></label>
<label class="check"><input type="radio" name="role" value="admin"<?= $edit['role'] === 'admin' ? ' checked' : '' ?>> <span><strong><?= e(t('Administrator')) ?></strong> <?= e(t('darf zusätzlich Design, Einstellungen und Benutzer ändern')) ?></span></label></fieldset>
<label><?= e($new ? t('Passwort') : t('Neues Passwort (leer lassen, um es zu behalten)')) ?><input type="password" name="password" minlength="10" autocomplete="new-password"<?= $new ? ' required' : '' ?> aria-describedby="pw-help"></label><p class="help" id="pw-help"><?= e(t('Mindestens 10 Zeichen. Gib es der Person persönlich weiter; sie kann es unter ihrem Namen ändern.')) ?></p>
<?php if ($new): ?><input type="hidden" name="active" value="1"><?php else: ?><label class="check"><input type="checkbox" name="active" value="1"<?= $edit['active'] ? ' checked' : '' ?>> <?= e(t('Darf sich anmelden')) ?></label><?php endif ?>
<button class="button"><?= e(t('Speichern')) ?></button></form>
<?php if (!$new): ?><?= Ui::action($app->url('/admin/users/delete'), $csrf, ['id' => $edit['id']], t('Benutzer löschen'), 'danger', t('%s verliert sofort den Zugang, auch über Claude. Die Inhalte bleiben erhalten.', $edit['name'])) ?><?php endif ?>
<p><a href="<?= e($app->url('/admin/users')) ?>"><?= e(t('Zurück')) ?></a></p>
