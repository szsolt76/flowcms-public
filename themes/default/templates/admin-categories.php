<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $categories @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Kategóriák']) ?>
<main class="wrap">
  <h1>Kategóriák</h1>
  <p class="muted">Az oldalakat és a bejegyzéseket kategóriákba sorolhatod (a szerkesztőben: Oldal fül → Kategóriák). Minden kategóriának saját oldala van
    (<code>/kategoria/…</code>), és a <b>Lista</b> elemmel bármelyik oldalon megjelenítheted a tartalmát.</p>

  <form class="card cat-new" method="post" action="<?= $attr($admin . '/categories/create') ?>">
    <?= Csrf::field() ?>
    <label>Új kategória neve<input name="name" maxlength="120" required placeholder="pl. Hírek, Szolgáltatások, Receptek"></label>
    <label>Leírás (nem kötelező)<input name="description" maxlength="1000" placeholder="A kategória oldalán jelenik meg"></label>
    <button type="submit">+ Létrehozás</button>
  </form>

  <?php if (!$categories): ?>
    <p class="muted">Még nincs kategória.</p>
  <?php else: ?>
  <div class="cat-list">
    <?php foreach ($categories as $c): ?>
      <div class="card cat-row">
        <form method="post" action="<?= $attr($admin . '/categories/save') ?>" class="cat-edit">
          <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
          <label>Név<input name="name" maxlength="120" required value="<?= $attr($c['name']) ?>"></label>
          <label>Webcím<span class="cat-slug">/kategoria/<input name="slug" maxlength="120" value="<?= $attr($c['slug']) ?>"></span></label>
          <label class="cat-desc-field">Leírás<input name="description" maxlength="1000" value="<?= $attr($c['description']) ?>"></label>
          <div class="cat-actions">
            <span class="muted small"><?= (int)$c['count'] ?> tartalom</span>
            <a class="small" href="/kategoria/<?= $attr($c['slug']) ?>" target="_blank" rel="noopener">Megnyitás ↗</a>
            <button type="submit" class="secondary small-btn">Mentés</button>
          </div>
        </form>
        <form method="post" action="<?= $attr($admin . '/categories/delete') ?>" class="js-confirm" data-confirm="Törlöd a(z) „<?= $attr($c['name']) ?>” kategóriát? A tartalmak megmaradnak.">
          <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button type="submit" class="danger-btn small-btn">Törlés</button>
        </form>
      </div>
    <?php endforeach ?>
  </div>
  <?php endif ?>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
