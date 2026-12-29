<?php
use EasyCms\{Settings, Theme, Ui};
$names = ['klar' => t('Klar'), 'warm' => t('Warm'), 'magazin' => t('Magazin'), 'nacht' => t('Nacht'), 'figtree' => 'Figtree', 'source-serif' => 'Source Serif', 'bricolage' => 'Bricolage Grotesque', 'atkinson' => 'Atkinson Hyperlegible'];
$colors = ['bg' => t('Hintergrund'), 'soft' => t('Flächen'), 'text' => t('Text'), 'muted' => t('Nebentext'), 'line' => t('Linien')];
$sizes = [
    'corners' => [t('Ecken'), ['none' => t('Eckig'), 'small' => t('Leicht gerundet'), 'large' => t('Gerundet'), 'round' => t('Rund')]],
    'spacing' => [t('Abstände'), ['tight' => t('Eng'), 'normal' => t('Normal'), 'airy' => t('Luftig')]],
    'heading_size' => [t('Überschriften'), ['small' => t('Klein'), 'normal' => t('Normal'), 'large' => t('Groß'), 'huge' => t('Sehr groß')]],
    'text_size' => [t('Textgröße'), ['small' => t('Klein'), 'normal' => t('Normal'), 'large' => t('Groß')]],
];
$select = static function (string $name, string $label, array $options) use ($theme): string {
    $h = '<label>' . e($label) . '<select name="' . $name . '">';
    foreach ($options as $k => $l) {
        $h .= '<option value="' . e($k) . '"' . ($theme[$name] === $k ? ' selected' : '') . '>' . e($l) . '</option>';
    }
    return $h . '</select></label>';
};
$pick = static fn(array $keys) => array_combine($keys, array_map(static fn($k) => $names[$k], $keys));
?>
<header class="head"><div><p><a href="<?= e($app->url('/admin/design')) ?>">← <?= e(t('Design')) ?></a></p><h1><?= e($theme['name']) ?></h1></div><?php if ($active): ?><span class="tag is-live"><?= e(t('Online')) ?></span><?php endif ?></header>
<div class="design">
<div class="stack">
<form method="post" action="<?= e($app->url('/admin/theme')) ?>" class="stack" data-theme><input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><input type="hidden" name="theme" value="<?= e($key) ?>">
<p class="notice is-error" role="alert" data-theme-error<?= $error === '' ? ' hidden' : '' ?>><?= e($error) ?></p>
<?php if ($active): ?><p class="help"><?= e(t('Dieses Thema ist online. Was du speicherst, ist sofort zu sehen.')) ?></p><?php endif ?>
<label><?= e(t('Name')) ?><input name="name" value="<?= e($theme['name']) ?>" maxlength="60" required></label>
<?= $select('base', t('Baut auf diesem Stil auf'), $pick(Settings::STYLES)) ?>
<fieldset><legend><?= e(t('Farben')) ?></legend><div class="colors"><label><?= e(t('Akzent')) ?><input type="color" name="accent" value="<?= e($theme['accent']) ?>"></label><?php foreach ($colors as $k => $l): ?><label><?= e($l) ?><input type="color" name="colors[<?= $k ?>]" value="<?= e($theme['colors'][$k] ?? '#000000') ?>"></label><?php endforeach ?></div></fieldset>
<fieldset><legend><?= e(t('Schrift')) ?></legend><?= $select('font', t('Texte'), $pick(Settings::FONTS)) . $select('heading_font', t('Überschriften'), $pick(Settings::FONTS)) ?></fieldset>
<fieldset><legend><?= e(t('Form und Größe')) ?></legend><?php foreach ($sizes as $k => [$l, $o]): ?><?= $select($k, $l, $o) ?><?php endforeach ?></fieldset>
<?php if (($theme['css'] ?? '') !== ''): ?><details><summary><?= e(t('Zusätzliches CSS')) ?></summary><pre class="code" tabindex="0"><?= e($theme['css']) ?></pre><label class="check"><input type="checkbox" name="drop_css" value="1"><?= e(t('Beim Speichern entfernen')) ?></label></details><?php endif ?>
<div class="row"><button class="button"><?= e(t('Speichern')) ?></button><?php if (!$active): ?><button class="button is-plain" name="apply" value="1"><?= e(t('Speichern und online stellen')) ?></button><?php endif ?></div></form>
<?php if (!$active): ?><?= Ui::action($app->url('/admin/theme/delete'), $csrf, ['theme' => $key], t('Thema löschen'), 'danger', t('Das Thema verschwindet aus der Auswahl.')) ?><?php endif ?>
</div>
<iframe class="preview-frame" id="theme-preview" title="<?= e(t('Vorschau der Startseite')) ?>" src="<?= e($app->url("/admin/preview?id=$home&design=$key")) ?>"></iframe>
</div>
<?= Ui::data('data', $data) ?>
