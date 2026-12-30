<?php
/** @var callable $e @var callable $attr @var View $view @var string $admin @var array $u @var string $roleName @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Profilom']) ?>
<main class="wrap narrow-wrap">
  <h1>Profilom</h1>
  <p class="muted">Szerepkör: <b><?= $e($roleName) ?></b></p>
  <form class="card wide-card" method="post" action="<?= $attr($admin . '/profile') ?>">
    <?= Csrf::field() ?>
    <div class="row">
      <label>Név<input name="name" maxlength="190" required value="<?= $attr($u['name']) ?>" autocomplete="name"></label>
      <label>E-mail<input type="email" name="email" maxlength="190" required value="<?= $attr($u['email']) ?>" autocomplete="email"></label>
    </div>
    <fieldset>
      <legend>Jelszó módosítása</legend>
      <div class="row">
        <label>Új jelszó <small>(legalább 12 karakter)</small><input type="password" name="new_password" minlength="12" autocomplete="new-password"></label>
        <label>Új jelszó még egyszer<input type="password" name="new_password_confirm" minlength="12" autocomplete="new-password"></label>
      </div>
    </fieldset>
    <label>Jelenlegi jelszó <small>(az e-mail cím vagy a jelszó módosításához kell)</small><input type="password" name="current_password" autocomplete="current-password"></label>
    <button type="submit">Mentés</button>
  </form>
  <form class="card wide-card scheme-form" method="post" action="<?= $attr($admin . '/prefs') ?>">
    <?= Csrf::field() ?><input type="hidden" name="back" value="<?= $attr($admin . '/profile') ?>">
    <h2>Az admin felület színsémája</h2>
    <p class="muted small">Csak neked érvényes. A felső sáv menüjéből (a neved alatt) is gyorsan válthatsz.</p>
    <div class="scheme-grid">
      <?php foreach (\Flow\Users\AdminPrefs::SCHEMES as $k => [$label]): ?>
        <label class="scheme-card"><input type="radio" name="scheme" value="<?= $attr($k) ?>"<?= isset($me) && $me->scheme() === $k ? ' checked' : '' ?>>
          <span class="scheme-prev scheme-prev--<?= $attr($k) ?>" aria-hidden="true"><i></i><span><b></b><b></b></span></span><?= $e($label) ?></label>
      <?php endforeach ?>
    </div>
    <p><button type="submit">Színséma mentése</button></p>
  </form>
</main>
<?= $view->render('admin-footer', ['version' => $version]) ?>
