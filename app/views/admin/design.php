<?php
use EasyCms\{Settings, Ui};
$styles = ['klar' => [t('Klar'), t('Viel Weiß, ruhige Flächen')], 'warm' => [t('Warm'), t('Weiche Formen, freundlicher Ton')], 'magazin' => [t('Magazin'), t('Große Überschriften, kräftige Linien')], 'nacht' => [t('Nacht'), t('Heller Text auf dunklem Grund')]];
$fonts = ['figtree' => 'Figtree', 'source-serif' => 'Source Serif', 'bricolage' => 'Bricolage Grotesque', 'atkinson' => 'Atkinson Hyperlegible'];
?>
<header class="head"><h1><?= e(t('Design')) ?></h1></header>
<div class="design">
<form method="post" action="<?= e($app->url('/admin/design')) ?>" class="stack" data-design><input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
<fieldset><legend><?= e(t('Stil')) ?></legend><div class="choices"><?php foreach ($styles as $k => [$n, $h]): ?><label class="choice"><input type="radio" name="style" value="<?= $k ?>"<?= $design['style'] === $k ? ' checked' : '' ?>><span class="swatch is-<?= $k ?>" aria-hidden="true"><i></i><i></i><i></i></span><strong><?= e($n) ?></strong><span class="muted"><?= e($h) ?></span></label><?php endforeach ?></div></fieldset>
<label><?= e(t('Akzentfarbe')) ?><input type="color" name="accent" value="<?= e($design['accent']) ?>" aria-describedby="acc-help"></label><p class="help" id="acc-help"><?= e(t('Für Buttons und Links. Helle Farben werden für Text automatisch abgedunkelt, damit alles lesbar bleibt.')) ?></p>
<fieldset><legend><?= e(t('Schrift')) ?></legend><div class="choices is-fonts"><?php foreach ($fonts as $k => $n): ?><label class="choice font-<?= $k ?>"><input type="radio" name="font" value="<?= $k ?>"<?= $design['font'] === $k ? ' checked' : '' ?>><span><?= e($n) ?></span></label><?php endforeach ?></div></fieldset>
<div data-logo><span class="label"><?= e(t('Logo')) ?></span><input type="hidden" name="logo" value="<?= e($design['logo']) ?>"><div class="image-field"></div><p class="help"><?= e(t('Ohne Logo steht oben der Name der Website.')) ?></p></div>
<button class="button"><?= e(t('Design übernehmen')) ?></button></form>
<iframe class="preview-frame" id="design-preview" title="<?= e(t('Vorschau der Startseite')) ?>" src="<?= e($app->url("/admin/preview?id=$home")) ?>"></iframe>
</div>
<?= Ui::data('data', $data) ?>
