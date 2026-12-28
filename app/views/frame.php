<?php /** Rahmen für Seiten außerhalb des Admin-Menüs. Erwartet $title und $body. */ ?>
<!DOCTYPE html>
<html lang="<?= e(\EasyCms\I18n::locale()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<link rel="stylesheet" href="<?= e($app->url('/assets/admin.css?v=' . EASYCMS_VERSION)) ?>">
<script src="<?= e($app->url('/assets/admin.js?v=' . EASYCMS_VERSION)) ?>" defer></script>
</head>
<body class="outside">
<main class="sheet<?= !empty($wide) ? ' is-wide' : '' ?>"><?= $body ?></main>
</body>
</html>
