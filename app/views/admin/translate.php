<?php use EasyCms\{I18n, Ui}; $name = I18n::SITE_LANGS[$lang] ?>
<header class="head"><h1><?= e($title) ?></h1></header>
<p><?= e(t('Auf %s gibt es diese Seite noch nicht. Besucher sehen sie in dieser Sprache nicht.', $name)) ?></p>
<?= Ui::action($app->url('/admin/translate'), $csrf, ['id' => $entry['id'], 'lang' => $lang, 'from' => (string) array_key_first(array_filter($versions, static fn($s) => $s !== 'missing'))], t('Fassung auf %s anlegen', $name), 'button') ?>
<p class="help"><?= e(t('Du bekommst eine Kopie zum Übersetzen. Online geht sie erst, wenn du sie veröffentlichst. Oder bitte Claude: „Übersetze die Seite %s auf %s.“', $title, $name)) ?></p>
<p><a href="<?= e($app->url($entry['type'] === 'post' ? '/admin/posts' : '/admin/pages')) ?>"><?= e(t('Zurück')) ?></a></p>
