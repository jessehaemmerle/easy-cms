<?php use EasyCms\{I18n, Ui}; $list = $entry['type'] === 'post' ? ['/admin/posts', t('Beiträge')] : ['/admin/pages', t('Seiten')] ?>
<div class="editor" data-editor>
<header class="bar">
  <a class="back" href="<?= e($app->url($list[0])) ?>">← <?= e($list[1]) ?></a>
  <h1 class="vh"><?= e(t('Bearbeiten: %s', $title)) ?></h1>
  <?php if (count($langs) > 1): ?><nav class="tabs" aria-label="<?= e(t('Sprache')) ?>"><?php foreach ($langs as $l): ?><a href="<?= e($app->url("/admin/edit?id={$entry['id']}&lang=$l")) ?>"<?= $l === $lang ? ' aria-current="page"' : '' ?>><?= e(I18n::SITE_LANGS[$l]) ?><?php if ($versions[$l] === 'missing'): ?> <span class="muted">(<?= e(t('fehlt')) ?>)</span><?php endif ?></a><?php endforeach ?></nav><?php endif ?>
  <span class="state"><span class="save-state" role="status"></span><span class="status-slot"></span></span>
  <div class="bar-actions">
    <details class="menu"><summary><?= e(t('Mehr')) ?></summary><div>
      <a class="quiet" href="<?= e($app->url("/admin/versions?id={$entry['id']}&lang=$lang")) ?>"><?= e(t('Versionen')) ?></a>
      <a class="quiet" data-if-live href="<?= e($data['url']) ?>" target="_blank" rel="noopener"><?= e(t('Auf der Website ansehen')) ?></a>
      <div data-if-changed><?= Ui::action($app->url('/admin/discard'), $csrf, ['id' => $entry['id'], 'lang' => $lang], t('Entwurf verwerfen'), 'quiet', t('Alle Änderungen seit dem letzten Veröffentlichen gehen verloren.')) ?></div>
      <?php if (!$entry['is_home'] || $lang !== $langs[0]): ?><div data-if-live><?= Ui::action($app->url('/admin/unpublish'), $csrf, ['id' => $entry['id'], 'lang' => $lang], t('Offline nehmen'), 'quiet') ?></div><?php endif ?>
      <?php if (!$entry['is_home']): ?><?= Ui::action($app->url('/admin/trash'), $csrf, ['id' => $entry['id']], t('In den Papierkorb'), 'danger') ?><?php endif ?>
    </div></details>
    <button type="button" class="button" data-publish><?= e(t('Veröffentlichen')) ?></button>
  </div>
</header>
<div class="conflict notice is-warn" role="alert" hidden></div>
<div class="panes">
  <section class="blocks" aria-label="<?= e(t('Inhalt bearbeiten')) ?>"></section>
  <section class="stage" aria-label="<?= e(t('Vorschau')) ?>">
    <div class="devices" role="group" aria-label="<?= e(t('Größe der Vorschau')) ?>"><button type="button" aria-pressed="true" data-device="desktop"><?= e(t('Computer')) ?></button><button type="button" aria-pressed="false" data-device="phone"><?= e(t('Handy')) ?></button><span class="muted"><?= e(t('Klicke in der Vorschau an, was du ändern willst.')) ?></span></div>
    <div class="screen"><iframe class="preview-frame" title="<?= e(t('Vorschau')) ?>" src="<?= e($data['preview']) ?>"></iframe></div>
  </section>
  <div class="switch" role="group"><button type="button" aria-pressed="true" data-pane="blocks"><?= e(t('Bearbeiten')) ?></button><button type="button" aria-pressed="false" data-pane="stage"><?= e(t('Vorschau')) ?></button></div>
</div>
</div>
<?= Ui::data('data', $data) ?>
