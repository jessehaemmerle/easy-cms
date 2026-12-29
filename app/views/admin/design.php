<?php
use EasyCms\{Settings, Ui};
$styles = ['klar' => [t('Klar'), t('Viel Weiß, ruhige Flächen')], 'warm' => [t('Warm'), t('Weiche Formen, freundlicher Ton')], 'magazin' => [t('Magazin'), t('Große Überschriften, kräftige Linien')], 'nacht' => [t('Nacht'), t('Heller Text auf dunklem Grund')]];
$fonts = ['figtree' => 'Figtree', 'source-serif' => 'Source Serif', 'bricolage' => 'Bricolage Grotesque', 'atkinson' => 'Atkinson Hyperlegible'];
?>
<header class="head"><h1><?= e(t('Design')) ?></h1></header>
<div class="design">
<div>
<form method="post" action="<?= e($app->url('/admin/design')) ?>" class="stack" data-design><input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
<fieldset><legend><?= e(t('Stil')) ?></legend><div class="choices"><?php foreach ($styles as $k => [$n, $h]): ?><label class="choice"><input type="radio" name="style" value="<?= $k ?>"<?= $design['style'] === $k ? ' checked' : '' ?>><span class="swatch is-<?= $k ?>" aria-hidden="true"><i></i><i></i><i></i></span><strong><?= e($n) ?></strong><span class="muted"><?= e($h) ?></span></label><?php endforeach ?><?php foreach ($themes as $k => $theme): ?><label class="choice"><input type="radio" name="style" value="<?= e($k) ?>" data-own<?= $design['style'] === $k ? ' checked' : '' ?>><svg class="swatch-own" viewBox="0 0 120 44" aria-hidden="true"><rect width="120" height="44" rx="4" fill="<?= e($theme['colors']['bg']) ?>"/><rect x="10" y="9" width="64" height="8" fill="<?= e($theme['colors']['text']) ?>"/><rect x="10" y="22" width="88" height="4" fill="<?= e($theme['colors']['muted']) ?>"/><rect x="10" y="31" width="36" height="7" rx="2" fill="<?= e($theme['accent']) ?>"/></svg><strong><?= e($theme['name']) ?></strong><span class="muted"><?= e(t('Eigenes Thema')) ?></span></label><?php endforeach ?></div></fieldset>
<div class="stack" data-builtin><label><?= e(t('Akzentfarbe')) ?><input type="color" name="accent" value="<?= e($design['accent']) ?>" aria-describedby="acc-help"></label><p class="help" id="acc-help"><?= e(t('Für Buttons und Links. Helle Farben werden für Text automatisch abgedunkelt, damit alles lesbar bleibt.')) ?></p>
<fieldset><legend><?= e(t('Schrift')) ?></legend><div class="choices is-fonts"><?php foreach ($fonts as $k => $n): ?><label class="choice font-<?= $k ?>"><input type="radio" name="font" value="<?= $k ?>"<?= $design['font'] === $k ? ' checked' : '' ?>><span><?= e($n) ?></span></label><?php endforeach ?></div></fieldset></div>
<p class="help" data-own-hint hidden><?= e(t('Farben und Schriften gehören zu diesem Thema.')) ?></p>
<div data-logo><span class="label"><?= e(t('Logo')) ?></span><input type="hidden" name="logo" value="<?= e($design['logo']) ?>"><div class="image-field"></div><p class="help"><?= e(t('Ohne Logo steht oben der Name der Website.')) ?></p></div>
<button class="button"><?= e(t('Design übernehmen')) ?></button></form>
<section class="own-themes" aria-labelledby="own-themes"><h2 id="own-themes"><?= e(t('Eigene Themen')) ?></h2>
<?php if ($themes): ?><ul class="rows"><?php foreach ($themes as $k => $theme): ?><li><a href="<?= e($app->url("/admin/theme?theme=$k")) ?>"><?= e($theme['name']) ?></a><?php if ($design['style'] === $k): ?><span class="tag is-live"><?= e(t('Online')) ?></span><?php endif ?></li><?php endforeach ?></ul><?php endif ?>
<p class="help"><?= e(t('Mit eigenen Farben, Schriften, Ecken und Abständen. Claude kann dir auch eines gestalten.')) ?></p>
<?= Ui::action($app->url('/admin/theme/new'), $csrf, [], t('Eigenes Thema anlegen'), 'button is-plain') ?></section>
</div>
<iframe class="preview-frame" id="design-preview" title="<?= e(t('Vorschau der Startseite')) ?>" src="<?= e($app->url("/admin/preview?id=$home&design={$design['style']}")) ?>"></iframe>
</div>
<?= Ui::data('data', $data) ?>
