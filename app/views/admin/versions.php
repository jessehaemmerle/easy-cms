<?php use EasyCms\Ui; ?>
<header class="head"><h1><?= e(t('Versionen von „%s“', $text['draft']['title'])) ?></h1>
<p class="head-actions"><a class="button is-plain" href="<?= e($app->url("/admin/edit?id=$id&lang=$lang")) ?>"><?= e(t('Zurück zum Bearbeiten')) ?></a></p></header>
<?php if (!$versions): ?><p><?= e(t('Diese Seite war noch nie veröffentlicht. Ab dem ersten Veröffentlichen wird jede Version hier aufgehoben.')) ?></p><?php else: ?>
<div class="versions">
<ol class="rows"><?php foreach ($versions as $i => $v): $on = $v['id'] === $show ?>
  <li<?= $on ? ' class="is-on"' : '' ?>><a href="<?= e($app->url("/admin/versions?id=$id&lang=$lang&show={$v['id']}")) ?>"<?= $on ? ' aria-current="true"' : '' ?>><?= e(Ui::date($v['created_at'])) ?></a> <span class="muted"><?= Ui::who($v['source'], $v['user_name']) ?></span>
  <?php if ($v['doc'] === $text['published']): ?><span class="tag is-live"><?= e(t('Jetzt online')) ?></span>
  <?php elseif ($v['draft']): ?><span class="tag"><?= e(t('Entwurf, von Claude ersetzt')) ?></span>
  <?php endif; if ($on && $v['draft']): ?><?= Ui::action($app->url('/admin/restore'), $csrf, ['id' => $id, 'lang' => $lang, 'version' => $v['id']], t('Diesen Entwurf zurückholen'), 'button', $text['published'] !== $text['draft'] ? t('Es gibt einen unveröffentlichten Entwurf. Er wird durch diesen ersetzt.') : '') ?>
  <?php elseif ($on && $v['doc'] !== $text['published']): ?><?= Ui::action($app->url('/admin/restore'), $csrf, ['id' => $id, 'lang' => $lang, 'version' => $v['id']], t('Diese Version wieder online stellen'), 'button', $text['published'] !== $text['draft'] ? t('Es gibt einen unveröffentlichten Entwurf. Er wird durch diese Version ersetzt.') : '') ?><?php endif ?></li>
<?php endforeach ?></ol>
<iframe class="preview-frame" title="<?= e(t('Vorschau der gewählten Version')) ?>" src="<?= e($app->url("/admin/preview?id=$id&lang=$lang&version=$show")) ?>"></iframe>
</div><?php endif ?>
