<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $cfg @var array $pages @var array $current @var array $roles @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
$status = ['published' => 'közzétett', 'draft' => 'piszkozat', 'scheduled' => 'időzített'];
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Különleges oldalak']) ?>
<main class="wrap">
  <h1>Különleges oldalak</h1>
  <p class="muted">Ezeket az oldalakat is a szerkesztőben építed fel, mint bármelyik másikat. Itt csak azt állítod be, melyik oldal melyik szerepet tölti be. Egy kattintással kész mintából is indulhatsz.</p>

  <form method="post" action="<?= $attr($admin . '/special') ?>" id="special-form">
    <?= Csrf::field() ?>
    <section class="card sp-card sp-maint<?= $cfg['maintenanceOn'] ? ' is-on' : '' ?>">
      <div class="sp-head">
        <div><h2>Karbantartás mód</h2><p class="muted small"><?= $e($roles['maintenance'][1]) ?></p></div>
        <label class="sp-switch"><input type="checkbox" name="maintenanceOn" value="1" <?= $cfg['maintenanceOn'] ? 'checked' : '' ?>><span class="sp-track" aria-hidden="true"></span><span class="sp-state sp-state--on">Bekapcsolva</span><span class="sp-state sp-state--off">Kikapcsolva</span></label>
      </div>
      <div class="grid2">
        <label>Várható befejezés <small>(nem kötelező; a keresők ennyi idő múlva próbálkoznak újra, a mintában visszaszámláló lesz)</small><input type="datetime-local" name="until" value="<?= $attr($cfg['until']) ?>"></label>
        <label class="radio sp-bare"><input type="checkbox" name="bare" value="1" <?= $cfg['bare'] ? 'checked' : '' ?>> <span>Fejléc és lábléc nélkül (csak a karbantartási oldal tartalma)</span></label>
      </div>
    </section>

    <div class="sp-grid">
      <?php foreach ($roles as $role => [$label, $help]): $cur = $current[$role]; ?>
        <section class="card sp-card">
          <h2><?= $e($label) ?></h2>
          <p class="muted small"><?= $e($help) ?></p>
          <label>Melyik oldal?<select name="<?= $attr($role) ?>">
            <option value="0"><?= $role === 'login' ? '– Nincs –' : '– Beépített egyszerű oldal –' ?></option>
            <?php foreach ($pages as $p): ?><option value="<?= (int)$p['id'] ?>" <?= (int)$cfg[$role] === (int)$p['id'] ? 'selected' : '' ?>><?= $e($p['title']) ?> (/<?= $e($p['slug']) ?>, <?= $e($status[$p['status']] ?? $p['status']) ?>)</option><?php endforeach ?>
          </select></label>
          <div class="sp-actions">
            <?php if ($cur): ?>
              <a class="button secondary small-btn" href="<?= $attr($admin . '/content/edit/' . $cur['id']) ?>">Szerkesztés</a>
              <a class="small" href="<?= $attr($admin . '/content/preview/' . $cur['id']) ?>" target="_blank" rel="noopener">Előnézet ↗</a>
            <?php endif ?>
            <button type="submit" class="link small" form="sp-create-<?= $attr($role) ?>">+ Új oldal mintából</button>
          </div>
        </section>
      <?php endforeach ?>
    </div>
    <div class="sp-save"><button type="submit" data-busy="Mentés…">Mentés</button></div>
  </form>
  <?php foreach (array_keys($roles) as $role): ?>
    <form method="post" action="<?= $attr($admin . '/special/create') ?>" id="sp-create-<?= $attr($role) ?>" hidden><?= Csrf::field() ?><input type="hidden" name="role" value="<?= $attr($role) ?>"></form>
  <?php endforeach ?>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
