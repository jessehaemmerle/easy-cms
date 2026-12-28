<?php ob_start() ?>
<h1><?= e($title) ?></h1>
<p><?= e($text) ?></p>
<p><a class="button" href="<?= e($app->url($app->installed() ? '/admin' : '/')) ?>"><?= e(t('Zur Übersicht')) ?></a></p>
<?php $body = ob_get_clean(); require __DIR__ . '/frame.php';
