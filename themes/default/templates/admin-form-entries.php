<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $form @var array $entries @var int $total @var int $pageNo @var int $pages @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
$cols = array_values(array_filter($form['fields'], static fn($f) => $f['type'] !== 'heading'));
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Kitöltések – ' . $form['name']]) ?>
<main class="wrap">
  <p class="small"><a href="<?= $attr($admin . '/forms') ?>">← Űrlapok</a></p>
  <div class="heading-row">
    <h1><?= $e($form['name']) ?> <small class="muted">– <?= (int)$total ?> kitöltés</small></h1>
    <div class="row-actions">
      <a class="button secondary" href="<?= $attr($admin . '/forms/edit/' . $form['id']) ?>">Szerkesztés</a>
      <?php if ($total): ?><a class="button" href="<?= $attr($admin . '/forms/export/' . $form['id']) ?>">Letöltés (CSV, Excel)</a><?php endif ?>
    </div>
  </div>
  <?php if (!$form['settings']['store']): ?><p class="notice small">Ennél az űrlapnál a kitöltések mentése ki van kapcsolva (csak e-mail értesítés megy).</p><?php endif ?>
  <?php if (!$entries): ?>
    <div class="card empty-state"><p>Még nem érkezett kitöltés.</p></div>
  <?php else: ?>
  <div class="entry-list">
    <?php foreach ($entries as $en): ?>
      <article class="card entry<?= $en['is_read'] ? '' : ' is-new' ?>">
        <header><b><?= $e(date('Y.m.d. H:i', $en['created_at'])) ?></b><?php if (!$en['is_read']): ?> <span class="badge badge--new">új</span><?php endif ?>
          <?php if ($en['page'] !== ''): ?><span class="muted small"> · <?= $e($en['page']) ?></span><?php endif ?>
          <form method="post" action="<?= $attr($admin . '/forms/entry-delete') ?>" class="js-confirm" data-confirm="Törlöd ezt a kitöltést?">
            <?= Csrf::field() ?><input type="hidden" name="form" value="<?= (int)$form['id'] ?>"><input type="hidden" name="id" value="<?= (int)$en['id'] ?>"><button class="link danger small">Törlés</button></form>
        </header>
        <dl>
          <?php foreach ($cols as $c): $v = (string)($en['data'][$c['id']] ?? ''); ?>
            <dt><?= $e($c['label']) ?></dt>
            <dd><?php if ($v === ''): ?><span class="muted">–</span><?php elseif ($c['type'] === 'email'): ?><a href="mailto:<?= $attr($v) ?>"><?= $e($v) ?></a><?php else: ?><?= nl2br($e($v)) ?><?php endif ?></dd>
          <?php endforeach ?>
        </dl>
      </article>
    <?php endforeach ?>
  </div>
  <?php if ($pages > 1): ?><nav class="pager"><?php for ($i = 1; $i <= $pages; $i++): ?><a class="<?= $i === $pageNo ? 'is-current' : '' ?>" href="?p=<?= $i ?>"><?= $i ?></a><?php endfor ?></nav><?php endif ?>
  <form method="post" action="<?= $attr($admin . '/forms/entry-delete') ?>" class="js-confirm" data-confirm="Törlöd mind a <?= (int)$total ?> kitöltést? Ez nem vonható vissza.">
    <?= Csrf::field() ?><input type="hidden" name="form" value="<?= (int)$form['id'] ?>"><input type="hidden" name="all" value="1"><button class="danger-btn small-btn">Összes kitöltés törlése</button></form>
  <?php endif ?>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
