<?php $title = t('Claude mit deiner Website verbinden'); $s = $app->settings(); $local = in_array($host, ['localhost', '127.0.0.1'], true); ob_start() ?>
<p class="site-of"><?= e($s->text('site_name', $s->defaultLang())) ?></p>
<h1><?= e($title) ?></h1>
<p><?= e(t('„%s“ möchte diese Website in deinem Namen bearbeiten.', $client)) ?></p>
<div class="consent">
  <div><h2><?= e(t('Claude kann dann')) ?></h2><ul>
    <li><?= e(t('Seiten und Beiträge lesen, anlegen, ändern und direkt veröffentlichen')) ?></li>
    <li><?= e(t('Bilder übernehmen und beschreiben')) ?></li>
    <?php if ($user['role'] === 'admin'): ?><li><?= e(t('Name, Fußzeile und Design ändern')) ?></li><li><?= e(t('eigene Themen gestalten und eigene Bausteine bauen, auch mit Skripten')) ?></li><?php endif ?>
  </ul></div>
  <div><h2><?= e(t('Claude kann nicht')) ?></h2><ul>
    <li><?= e(t('Nachrichten aus dem Kontaktformular lesen')) ?></li>
    <li><?= e(t('Benutzer oder Passwörter sehen oder ändern')) ?></li>
    <li><?= e(t('etwas endgültig löschen: Jede Änderung lässt sich zurücknehmen')) ?></li>
  </ul></div>
</div>
<p class="notice"><?= e($local ? t('Die Verbindung geht an ein Programm auf diesem Computer (%s). Stimme nur zu, wenn du sie gerade selbst in Claude Code gestartet hast.', $host) : t('Die Verbindung geht an %s. Stimme nur zu, wenn du sie gerade selbst in Claude gestartet hast.', $host)) ?></p>
<form method="post" action="<?= e($app->url('/oauth/authorize')) ?>" class="row">
  <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
  <?php foreach ($fields as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach ?>
  <button class="button" name="decision" value="allow"><?= e(t('Verbinden')) ?></button>
  <button class="button is-plain" name="decision" value="deny"><?= e(t('Ablehnen')) ?></button>
</form>
<p class="help"><?= e(t('Angemeldet als %s. Trennen kannst du die Verbindung jederzeit unter „Claude“.', $user['name'])) ?></p>
<?php $body = ob_get_clean(); $wide = true; require __DIR__ . '/frame.php';
