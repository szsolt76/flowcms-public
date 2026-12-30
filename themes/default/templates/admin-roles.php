<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $roles @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf; use Flow\Users\Permissions;
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Szerepkörök']) ?>
<main class="wrap">
  <p><a href="<?= $attr($admin . '/users') ?>">← Felhasználók</a></p>
  <h1>Szerepkörök</h1>
  <p class="muted">A szerepkör határozza meg, mit érhet el a felhasználó, látja-e az admin menüt, és ha igen, milyen menüt (akár teljesen egyedit, pl. csak „Profilom” és „Saját bejegyzéseim”).</p>

  <form class="card cat-new" method="post" action="<?= $attr($admin . '/roles/create') ?>">
    <?= Csrf::field() ?>
    <label>Új szerepkör neve<input name="name" maxlength="120" required placeholder="pl. Vendégszerző, Moderátor"></label>
    <label>Kiindulás<select name="copy"><option value="">Üres (csak profil)</option>
      <?php foreach ($roles as $r): if ($r['slug'] === 'admin') continue; ?><option value="<?= $attr($r['slug']) ?>">Másolat: <?= $e($r['name']) ?></option><?php endforeach ?>
    </select></label>
    <button type="submit">+ Létrehozás</button>
  </form>

  <table class="table">
    <thead><tr><th>Szerepkör</th><th>Jogosultságok</th><th>Admin menü</th><th>Felhasználók</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($roles as $r): ?>
      <tr>
        <td><a href="<?= $attr($admin . '/roles/edit/' . $r['id']) ?>"><strong><?= $e($r['name']) ?></strong></a><?= $r['builtin'] ? ' <small class="muted">(beépített)</small>' : '' ?></td>
        <td class="small"><?= $r['slug'] === 'admin' ? 'Minden' : (count($r['permissions']) ? count($r['permissions']) . ' / ' . count(Permissions::ALL) : '<span class="muted">nincs (csak nyilvános oldal)</span>') ?></td>
        <td class="small"><?= $e(Permissions::MODES[$r['menu']['mode']]) ?></td>
        <td><a href="<?= $attr($admin . '/users?role=' . rawurlencode($r['slug'])) ?>"><?= (int)$r['users'] ?></a></td>
        <td class="right">
          <?php if (!$r['builtin']): ?>
          <form method="post" action="<?= $attr($admin . '/roles/delete') ?>" class="js-confirm" data-confirm="Törlöd a(z) „<?= $attr($r['name']) ?>” szerepkört?">
            <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="link danger">Törlés</button>
          </form>
          <?php endif ?>
        </td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
