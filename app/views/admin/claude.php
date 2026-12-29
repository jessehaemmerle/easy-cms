<?php use EasyCms\Ui; $name = $site_name ?>
<header class="head"><h1><?= e(t('Mit Claude arbeiten')) ?></h1></header>
<p class="lead"><?= e(t('Verbinde dein Claude-Konto und sag im Chat, was sich auf der Website ändern soll. Claude erledigt es sofort, und du kannst jede Änderung hier zurücknehmen.')) ?></p>
<?php if ($connections): ?>
<section aria-labelledby="conn"><h2 id="conn"><?= e(t('Verbundene Zugänge')) ?></h2><ul class="rows"><?php foreach ($connections as $c): $host = parse_url(json_decode($c['redirect_uris'], true)[0], PHP_URL_HOST) ?>
  <li><span><strong><?= e($c['name']) ?></strong> <span class="muted"><?= e($host) ?><?php if ($by->isAdmin()): ?>, <?= e(t('für %s', $c['user_name'])) ?><?php endif ?>, <?= e(t('verbunden: %s, zuletzt benutzt: %s', Ui::date($c['created_at']), Ui::date($c['used_at']))) ?></span></span>
  <?= Ui::action($app->url('/admin/claude/revoke'), $csrf, ['id' => $c['id']], t('Trennen'), 'danger', t('Claude verliert sofort den Zugang zu dieser Website. Du kannst dich jederzeit neu verbinden.')) ?></li>
<?php endforeach ?></ul></section>
<?php endif ?>
<section aria-labelledby="how"><h2 id="how"><?= e($connections ? t('Weiteres Konto verbinden') : t('So verbindest du Claude')) ?></h2>
<ol class="how">
  <li><p><?= e(t('Kopiere diese Adresse:')) ?></p><div class="copy"><input readonly value="<?= e($url) ?>" id="mcp-url" aria-label="<?= e(t('Adresse für Claude')) ?>"><button type="button" class="button is-plain" data-copy="mcp-url"><?= e(t('Kopieren')) ?></button></div></li>
  <li><p><?= t('Öffne in Claude die <a href="https://claude.ai/customize/connectors" target="_blank" rel="noopener">Einstellungen für Konnektoren</a>, klicke auf „Hinzufügen“ und dann auf „Benutzerdefinierten Konnektor hinzufügen“.') ?></p></li>
  <li><p><?= e(t('Füge die Adresse ein, bestätige mit „Hinzufügen“ und klicke auf „Verbinden“. Es öffnet sich diese Website; dort stimmst du zu.')) ?></p></li>
  <li><p><?= e(t('Schreib Claude im Chat zum Beispiel:')) ?></p><ul class="say">
    <li><?= e(t('„Ändere auf %s die Öffnungszeiten: samstags jetzt bis 14 Uhr.“', $name)) ?></li>
    <li><?= e(t('„Schreib auf %s einen Beitrag über unser Sommerfest am 12. Juli.“', $name)) ?></li>
    <li><?= e(t('„Gestalte mir ein eigenes Thema in Dunkelgrün und Creme.“')) ?></li>
    <li><?= e(t('„Bau einen Baustein für unsere Öffnungszeiten.“')) ?></li>
    <li><?= e(t('„Mach die letzte Änderung auf %s rückgängig.“', $name)) ?></li></ul></li>
</ol>
<p class="help"><?= e(t('Im kostenlosen Claude-Tarif ist ein eigener Konnektor möglich. In Team- und Enterprise-Tarifen fügt ihn zuerst ein Inhaber der Organisation hinzu.')) ?></p></section>
<section aria-labelledby="test"><h2 id="test"><?= e(t('Klappt die Verbindung?')) ?></h2>
<p><?= e(t('Der Test prüft, ob dein Webspace alles durchlässt, was Claude braucht.')) ?></p>
<p><button type="button" class="button is-plain" data-selftest="<?= e($app->settings()->baseUrl()) ?>"><?= e(t('Verbindung testen')) ?></button></p><div role="status"><ul class="checks"></ul></div>
<?php if ($sub): ?><p class="help"><?= e(t('Deine Website liegt in einem Unterordner. Meist klappt die Verbindung trotzdem; wenn nicht, richte für die Website eine eigene Subdomain ein.')) ?></p><?php endif ?></section>
<section aria-labelledby="log"><h2 id="log"><?= e(t('Was Claude geändert hat')) ?></h2>
<?php if (!$changes): ?><p class="muted"><?= e(t('Noch nichts.')) ?></p><?php else: ?><ul class="rows"><?php foreach ($changes as $c): ?>
  <li><span><strong><?= e($c['what']) ?></strong><?php if ($c['title'] !== ''): ?>: <?php if ($c['kind'] === 'text'): ?><a href="<?= e($app->url("/admin/edit?id={$c['entry_id']}&lang={$c['lang']}")) ?>"><?= e($c['title']) ?></a><?php else: ?><?= e($c['title']) ?><?php endif; endif ?>
  <span class="muted"><?php if ($by->isAdmin()): ?><?= e(t('für %s', $c['user_name'] ?? '–')) ?>, <?php endif ?><?= e(Ui::date($c['created_at'])) ?></span></span>
  <?php if ($c['undone_at']): ?><span class="muted"><?= e(t('zurückgenommen')) ?></span><?php elseif ($c['undoable']): ?><?= Ui::action($app->url('/admin/undo'), $csrf, ['id' => $c['id'], 'from' => 'claude'], t('Rückgängig'), 'button is-plain', '', t('Rückgängig: %s', trim($c['what'] . ' ' . $c['title']))) ?><?php endif ?></li>
<?php endforeach ?></ul><?php endif ?></section>
