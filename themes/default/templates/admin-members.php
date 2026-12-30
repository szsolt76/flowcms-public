<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $cfg @var array $roles @var array $adminRoles @var array $approvals @var array $mailCfg @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Regisztráció']) ?>
<main class="wrap">
  <h1>Regisztráció és belépés</h1>
  <p class="muted">A látogatók a <b>Regisztráció</b> elemmel hozhatnak létre fiókot, és a <b>Belépés</b> elemmel léphetnek be (a szerkesztőben: Elemek → Űrlapok és fiókok). Tegyél mindkettőt egy-egy oldalra, pl. <code>/regisztracio</code> és <code>/belepes</code>.</p>
  <?php if ($mailCfg['from'] === '' && $mailCfg['transport'] === 'mail'): ?>
    <p class="notice small">A megerősítő és jelszó-visszaállító levelekhez állítsd be a feladót (és ha kell, SMTP-t): <a href="<?= $attr($admin . '/mail') ?>">E-mail küldés</a>.</p>
  <?php endif ?>
  <form method="post" action="<?= $attr($admin . '/members') ?>" class="card mail-form members-form">
    <?= Csrf::field() ?>
    <label class="radio switch-row"><input type="checkbox" name="register" value="1" <?= $cfg['register'] ? 'checked' : '' ?>> <span><b>A látogatók regisztrálhatnak</b><br><small>Kikapcsolva a Regisztráció elem csak egy rövid tájékoztatást mutat; a meglévő fiókokkal továbbra is be lehet lépni.</small></span></label>

    <fieldset class="plain"><legend>Mikor lesz aktív az új fiók?</legend>
      <?php foreach ($approvals as $k => $label): ?>
        <label class="radio"><input type="radio" name="approval" value="<?= $attr($k) ?>" <?= $cfg['approval'] === $k ? 'checked' : '' ?>> <span><?= $e($label) ?></span></label>
      <?php endforeach ?>
      <p class="small muted">Jóváhagyásnál értesítést kapsz, és a <a href="<?= $attr($admin . '/users?status=pending') ?>">Felhasználók</a> listán egy kattintással engedélyezheted a fiókot.</p>
    </fieldset>

    <div class="grid2">
      <label>Az új fiókok szerepköre<select name="role">
        <?php foreach ($roles as $slug => $name): ?><option value="<?= $attr($slug) ?>" <?= $cfg['role'] === $slug ? 'selected' : '' ?>><?= $e($name) ?><?= in_array($slug, $adminRoles, true) ? ' (admin felülethez is hozzáfér)' : '' ?></option><?php endforeach ?>
      </select><small>Admin felülethez hozzáférő szerepkörnél mindig kötelező a jóváhagyás. Adminisztrátor szerepkört regisztrációval nem lehet kapni.</small></label>
      <label>Belépés után ide kerül<input name="redirect" value="<?= $attr($cfg['redirect']) ?>" maxlength="300" placeholder="/"></label>
      <label>Értesítés új regisztrációról <small>(vesszővel elválasztva; üresen: minden adminisztrátor)</small><input name="notify" value="<?= $attr($cfg['notify']) ?>" maxlength="500" placeholder="info@cegem.hu"></label>
    </div>

    <fieldset class="plain"><legend>Elfogadandó feltételek</legend>
      <div class="grid2">
        <label>Jelölőnégyzet szövege <small>(üresen: nincs)</small><input name="terms" value="<?= $attr($cfg['terms']) ?>" maxlength="300" placeholder="Elfogadom az adatkezelési tájékoztatót"></label>
        <label>A tájékoztató oldal címe<input name="termsUrl" value="<?= $attr($cfg['termsUrl']) ?>" maxlength="300" placeholder="/adatkezeles"></label>
      </div>
    </fieldset>
    <div><button type="submit" data-busy="Mentés…">Mentés</button></div>
  </form>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
