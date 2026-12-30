<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $role @var array $permissions @var array $modes @var array $menuCatalog @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
$isAdminRole = $role['slug'] === 'admin';
$groups = [];
foreach ($permissions as $key => [$label, $group]) $groups[$group][$key] = $label;
$json = static fn($v) => json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => $role['name']]) ?>
<main class="wrap">
  <p><a href="<?= $attr($admin . '/roles') ?>">← Szerepkörök</a></p>
  <form method="post" action="<?= $attr($admin . '/roles/save') ?>" id="role-form">
    <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$role['id'] ?>">
    <input type="hidden" name="menu" id="role-menu" value="<?= $attr($json($role['menu'])) ?>">
    <div class="heading-row">
      <label class="role-name">Szerepkör neve<input name="name" maxlength="120" required value="<?= $attr($role['name']) ?>"></label>
      <button type="submit">Mentés</button>
    </div>

    <div class="role-grid">
      <section class="card wide-card">
        <h2>Jogosultságok</h2>
        <?php if ($isAdminRole): ?>
          <p class="muted">Az adminisztrátor mindenhez hozzáfér; ez nem módosítható. A menüje viszont igen.</p>
        <?php else: ?>
          <?php foreach (array_diff($role['permissions'], array_keys($permissions)) as $key): // a nem telepített Pro kiegészítőé: megmarad ?><input type="hidden" name="permissions[]" value="<?= $attr($key) ?>"><?php endforeach ?>
          <?php foreach ($groups as $group => $items): ?>
            <fieldset class="perm-group"><legend><?= $e($group) ?></legend>
            <?php foreach ($items as $key => $label): ?>
              <label class="radio"><input type="checkbox" name="permissions[]" value="<?= $attr($key) ?>" data-perm="<?= $attr($key) ?>" <?= in_array($key, $role['permissions'], true) ? 'checked' : '' ?>> <?= $e($label) ?></label>
            <?php endforeach ?>
            </fieldset>
          <?php endforeach ?>
          <p class="muted small">„Belépés az admin felületre” nélkül a felhasználó csak a nyilvános oldalra léphet be (pl. tagoknak szóló tartalomhoz).</p>
        <?php endif ?>
      </section>

      <section class="card wide-card">
        <h2>Admin menü</h2>
        <fieldset class="plain">
          <?php foreach ($modes as $k => $label): ?>
            <label class="radio"><input type="radio" name="menu_mode" value="<?= $attr($k) ?>" <?= $role['menu']['mode'] === $k ? 'checked' : '' ?>> <?= $e($label) ?></label>
          <?php endforeach ?>
        </fieldset>
        <label>Kezdőoldal belépés után
          <select id="menu-home">
            <?php foreach ($menuCatalog as $c): if ($c['off'] && $role['menu']['home'] !== $c['key']) continue; ?><option value="<?= $attr($c['key']) ?>" <?= $role['menu']['home'] === $c['key'] ? 'selected' : '' ?>><?= $e($c['label']) ?></option><?php endforeach ?>
          </select>
        </label>
        <div id="menu-builder" class="menu-builder" hidden>
          <h3>Egyedi menü elemei</h3>
          <p class="muted small">Sorrend a nyilakkal, a <b>⇥</b> gomb az elemet az előtte lévő főmenüpont vagy csoport <b>almenüjébe</b> teszi. A címke átírható. Ha a szerepkörnek nincs joga egy elemhez, az nem jelenik meg.</p>
          <ol id="menu-items" class="role-menu-items"></ol>
          <div class="menu-add">
            <select id="menu-add-key">
              <?php foreach ($menuCatalog as $c): if ($c['off']) continue; ?><option value="<?= $attr($c['key']) ?>"><?= $e($c['label']) ?></option><?php endforeach ?>
              <option value="link">Egyedi hivatkozás…</option>
              <option value="group">Csoport (almenü fejléce)…</option>
            </select>
            <button type="button" class="secondary" id="menu-add">+ Hozzáadás</button>
          </div>
        </div>
        <div class="role-preview">
          <h3>Előnézet</h3>
          <div class="role-preview-bar" id="menu-preview"></div>
        </div>
      </section>
    </div>
  </form>
</main>
<script type="application/json" id="menu-catalog"><?= $json(['items' => $menuCatalog, 'admin' => $isAdminRole, 'auto' => \Flow\Users\Permissions::AUTO,
  'groups' => array_map(static fn($g) => ['label' => $g[0], 'items' => $g[2]], \Flow\Users\Permissions::GROUPS)]) ?></script>
<script src="<?= $asset('/assets/roles.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
