<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $users @var array $roles @var array $assignable @var array $statuses @var string $q @var string $roleFilter @var string $statusFilter @var int $pending @var bool $canRoles @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Felhasználók']) ?>
<main class="wrap">
  <div class="heading-row">
    <h1>Felhasználók</h1>
    <?php if ($canRoles): ?><a class="button secondary" href="<?= $attr($admin . '/roles') ?>">Szerepkörök és jogosultságok →</a><?php endif ?>
  </div>

  <details class="card user-new" <?= $users ? '' : 'open' ?>>
    <summary><b>+ Új felhasználó</b></summary>
    <form method="post" action="<?= $attr($admin . '/users/create') ?>" class="user-new-form">
      <?= Csrf::field() ?>
      <label>Név<input name="name" maxlength="190" required autocomplete="off"></label>
      <label>E-mail<input type="email" name="email" maxlength="190" required autocomplete="off"></label>
      <label>Jelszó <small>(legalább 12 karakter)</small><input type="password" name="password" minlength="12" required autocomplete="new-password"></label>
      <label>Szerepkör<select name="role">
        <?php foreach ($assignable as $slug => $name): ?><option value="<?= $attr($slug) ?>" <?= $slug === 'author' ? 'selected' : '' ?>><?= $e($name) ?></option><?php endforeach ?>
      </select></label>
      <button type="submit">Létrehozás</button>
    </form>
  </details>

  <?php if ($pending && $statusFilter !== 'pending'): ?>
    <p class="notice small"><span><b><?= (int)$pending ?> fiók</b> vár jóváhagyásra vagy e-mail megerősítésre.</span> <a href="<?= $attr($admin . '/users?status=pending') ?>">Megnézem →</a></p>
  <?php endif ?>
  <form class="user-filter" method="get" action="<?= $attr($admin . '/users') ?>">
    <input name="q" value="<?= $attr($q) ?>" placeholder="Keresés név vagy e-mail szerint">
    <select name="role"><option value="">Minden szerepkör</option>
      <?php foreach ($roles as $slug => $name): ?><option value="<?= $attr($slug) ?>" <?= $slug === $roleFilter ? 'selected' : '' ?>><?= $e($name) ?></option><?php endforeach ?>
    </select>
    <select name="status"><option value="">Minden állapot</option>
      <?php foreach ($statuses as $k => $name): ?><option value="<?= $attr($k) ?>" <?= $k === $statusFilter ? 'selected' : '' ?>><?= $e($name) ?></option><?php endforeach ?>
    </select>
    <button type="submit" class="secondary">Szűrés</button>
  </form>

  <?php if (!$users): ?>
    <p class="muted">Nincs találat.</p>
  <?php else: ?>
  <table class="table">
    <thead><tr><th>Név</th><th>Szerepkör</th><th>Állapot</th><th>Tartalmak</th><th>Utolsó belépés</th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
      <tr>
        <td><a href="<?= $attr($admin . '/users/edit/' . $u['id']) ?>"><strong><?= $e($u['name']) ?></strong></a><br><small class="muted"><?= $e($u['email']) ?></small></td>
        <td><span class="badge badge--role"><?= $e($u['role_name'] ?? $u['role']) ?></span></td>
        <td><span class="badge badge--<?= $attr($u['status']) ?>"><?= $e($statuses[$u['status']] ?? $u['status']) ?></span>
          <?php if ($u['status'] === 'pending'): ?>
            <?php if ($u['email_verified_at'] === null): ?><br><small class="muted">e-mail még nincs megerősítve</small><?php endif ?>
            <form method="post" action="<?= $attr($admin . '/users/approve') ?>" class="inline-approve"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="small-btn">Jóváhagyás</button></form>
          <?php endif ?></td>
        <td><?= (int)$u['posts'] ?></td>
        <td><?= $u['last_login_at'] ? $e(date('Y.m.d. H:i', (int)$u['last_login_at'])) : '<span class="muted">még nem lépett be</span>' ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</main>
<?= $view->render('admin-footer', ['version' => $version]) ?>
