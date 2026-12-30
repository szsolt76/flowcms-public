<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $u @var array $roles @var array $statuses @var bool $isSelf @var int $posts @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => $u['name']]) ?>
<main class="wrap narrow-wrap">
  <p><a href="<?= $attr($admin . '/users') ?>">← Felhasználók</a></p>
  <h1><?= $e($u['name']) ?></h1>
  <p class="muted small">Regisztrált: <?= $e(date('Y.m.d.', (int)$u['created_at'])) ?> · Utolsó belépés: <?= $u['last_login_at'] ? $e(date('Y.m.d. H:i', (int)$u['last_login_at'])) : 'még nem lépett be' ?> · <?= $posts ?> tartalom</p>
  <form class="card wide-card" method="post" action="<?= $attr($admin . '/users/save') ?>">
    <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
    <div class="row">
      <label>Név<input name="name" maxlength="190" required value="<?= $attr($u['name']) ?>"></label>
      <label>E-mail<input type="email" name="email" maxlength="190" required value="<?= $attr($u['email']) ?>"></label>
    </div>
    <div class="row">
      <label>Szerepkör
        <select name="role" <?= $isSelf ? 'disabled' : '' ?>>
          <?php if (!isset($roles[$u['role']])): ?><option value="<?= $attr($u['role']) ?>" selected><?= $e($u['role']) ?></option><?php endif ?>
          <?php foreach ($roles as $slug => $name): ?><option value="<?= $attr($slug) ?>" <?= $slug === $u['role'] ? 'selected' : '' ?>><?= $e($name) ?></option><?php endforeach ?>
        </select>
        <?php if ($isSelf): ?><input type="hidden" name="role" value="<?= $attr($u['role']) ?>"><?php endif ?>
      </label>
      <label>Állapot
        <select name="status" <?= $isSelf ? 'disabled' : '' ?>>
          <?php foreach ($statuses as $k => $name): ?><option value="<?= $attr($k) ?>" <?= $k === $u['status'] ? 'selected' : '' ?>><?= $e($name) ?></option><?php endforeach ?>
        </select>
        <?php if ($isSelf): ?><input type="hidden" name="status" value="<?= $attr($u['status']) ?>"><?php endif ?>
      </label>
    </div>
    <label>Új jelszó <small>(üresen hagyva marad a régi; legalább 12 karakter)</small><input type="password" name="password" minlength="12" autocomplete="new-password"></label>
    <?php if ($isSelf): ?><p class="muted small">Ez a te fiókod: a szerepköröd és az állapotod itt nem módosítható.</p><?php endif ?>
    <button type="submit">Mentés</button>
  </form>
  <?php if (!$isSelf): ?>
  <form method="post" action="<?= $attr($admin . '/users/delete') ?>" class="js-confirm danger-zone" data-confirm="Biztosan törlöd: <?= $attr($u['name']) ?>? A tartalmai megmaradnak, szerző nélkül.">
    <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
    <button type="submit" class="danger-btn">Felhasználó törlése</button>
  </form>
  <?php endif ?>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
