<?php
use EasyCms\{I18n, Ui};
$val = static fn(string $k, string $l) => (string) (is_array($old[$k] ?? null) && is_string($old[$k][$l] ?? null) ? $old[$k][$l] : ($s->get($k)[$l] ?? ''));
$fields = ['site_name' => [t('Name der Website'), 80, false], 'tagline' => [t('Untertitel'), 160, false], 'footer' => [t('Text in der Fußzeile'), 1000, true], 'news_title' => [t('Überschrift der Beitragsseite'), 80, false]];
$privacy = $old['privacy_page'] ?? $s->get('privacy_page');
?>
<header class="head"><h1><?= e(t('Einstellungen')) ?></h1></header>
<?php if ($error !== ''): ?><p class="notice is-error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" action="<?= e($app->url('/admin/settings')) ?>" class="stack narrow"><input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
<?php foreach ($langs as $i => $l): ?>
<fieldset><legend><?= e(count($langs) > 1 ? t('Texte auf %s', I18n::SITE_LANGS[$l]) : t('Allgemeines')) ?></legend>
<?php foreach ($fields as $k => [$label, $max, $area]): ?><label><?= e($label) ?><?php if ($area): ?><textarea name="<?= "{$k}[$l]" ?>" rows="3" maxlength="<?= $max ?>"><?= e($val($k, $l)) ?></textarea><?php else: ?><input name="<?= "{$k}[$l]" ?>" value="<?= e($val($k, $l)) ?>" maxlength="<?= $max ?>"<?= $k === 'site_name' && $i === 0 ? ' required' : '' ?><?= $k === 'news_title' ? ' placeholder="' . e(I18n::site($l, 'news')) . '"' : '' ?>><?php endif ?></label><?php endforeach ?>
<?php if ($i > 0): ?><p class="help"><?= e(t('Leere Felder übernehmen den Text auf %s.', I18n::SITE_LANGS[$langs[0]])) ?></p><?php endif ?></fieldset>
<?php endforeach ?>
<fieldset><legend><?= e(t('Sprachen der Website')) ?></legend><p class="help"><?= e(t('Die Hauptsprache %s bleibt fest. Nimmst du eine Sprache heraus, sind ihre Seiten offline, aber nicht gelöscht.', I18n::SITE_LANGS[$langs[0]])) ?></p>
<div class="checks-grid"><?php foreach (I18n::SITE_LANGS as $l => $n): if ($l !== $langs[0]): ?><label class="check"><input type="checkbox" name="langs[]" value="<?= $l ?>"<?= in_array($l, $langs, true) ? ' checked' : '' ?>> <?= e($n) ?></label><?php endif; endforeach ?></div></fieldset>
<fieldset><legend><?= e(t('Kontaktformular')) ?></legend>
<label><?= e(t('Nachrichten gehen an diese E-Mail-Adresse')) ?><input type="email" name="contact_email" value="<?= e($old['contact_email'] ?? $s->get('contact_email')) ?>" aria-describedby="ce-help"></label><p class="help" id="ce-help"><?= e(t('Leer lassen, wenn du sie nur hier im Admin-Bereich lesen möchtest.')) ?></p>
<label><?= e(t('Datenschutzseite, auf die das Formular verweist')) ?><select name="privacy_page"><option value=""><?= e(t('Keine')) ?></option><?php foreach ($pages as $p): $t = $p['texts'][$langs[0]] ?? reset($p['texts']); if ($t): ?><option value="<?= $p['id'] ?>"<?= (int) $privacy === $p['id'] ? ' selected' : '' ?>><?= e($t['draft']['title']) ?></option><?php endif; endforeach ?></select></label></fieldset>
<fieldset><legend><?= e(t('Beiträge')) ?></legend><label class="check"><input type="checkbox" name="news_nav" value="1"<?= ($old ? isset($old['news_nav']) : $s->get('news_nav')) ? ' checked' : '' ?>> <?= e(t('Im Hauptmenü zeigen, sobald es Beiträge gibt')) ?></label></fieldset>
<button class="button"><?= e(t('Einstellungen speichern')) ?></button></form>
<section aria-labelledby="backup"><h2 id="backup"><?= e(t('Sicherung')) ?></h2><p><?= e(t('Die Datei enthält alle Inhalte, Bilder, Nachrichten und Benutzer. Bewahre sie so sorgfältig auf wie ein Passwort.')) ?></p>
<?php if ($zip): ?><?= Ui::action($app->url('/admin/backup'), $csrf, [], t('Sicherung herunterladen'), 'button is-plain') ?><?php else: ?><p><?= e(t('Auf diesem Webspace fehlt die PHP-Erweiterung „zip“. Kopiere stattdessen die Ordner data/ und uploads/ per FTP.')) ?></p><?php endif ?>
<p class="help"><?= e(t('Zurückspielen: Datei entpacken und die Ordner data und uploads per FTP über die vorhandenen kopieren.')) ?></p></section>
<p class="muted"><?= e(t('Easy CMS %s, Adresse der Website: %s', EASYCMS_VERSION, $s->baseUrl())) ?></p>
