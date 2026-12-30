<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $cfg @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'E-mail küldés']) ?>
<main class="wrap">
  <h1>E-mail küldés</h1>
  <p class="muted">Ezzel küldi a FlowCMS az űrlapok értesítéseit (és később a regisztrációs leveleket). Ha a tárhely saját levelezője nem megbízható, adj meg SMTP-t (pl. a domainhez tartozó postafiókét).</p>
  <form method="post" action="<?= $attr($admin . '/mail') ?>" class="card mail-form">
    <?= Csrf::field() ?>
    <div class="grid2">
      <label>Feladó e-mail címe<input type="email" name="from" value="<?= $attr($cfg['from']) ?>" placeholder="pl. info@cegem.hu" maxlength="190"></label>
      <label>Feladó neve<input name="fromName" value="<?= $attr($cfg['fromName']) ?>" placeholder="pl. Cégem Kft." maxlength="190"></label>
    </div>
    <fieldset class="plain"><legend>Küldés módja</legend>
      <label class="radio"><input type="radio" name="transport" value="mail" <?= $cfg['transport'] === 'mail' ? 'checked' : '' ?>> <span><b>A tárhely levelezője</b> (PHP mail) – beállítás nélkül, de a levelek könnyebben a spambe kerülnek</span></label>
      <label class="radio"><input type="radio" name="transport" value="smtp" <?= $cfg['transport'] === 'smtp' ? 'checked' : '' ?>> <span><b>SMTP szerver</b> – megbízhatóbb kézbesítés</span></label>
    </fieldset>
    <div class="grid2">
      <label>SMTP szerver<input name="host" value="<?= $attr($cfg['host']) ?>" placeholder="pl. mail.cegem.hu" maxlength="190"></label>
      <label>Port<input type="number" name="port" value="<?= (int)$cfg['port'] ?>" min="1" max="65535"></label>
      <label>Titkosítás<select name="secure">
        <?php foreach (['tls' => 'STARTTLS (általában 587-es port)', 'ssl' => 'SSL/TLS (általában 465-ös port)', 'none' => 'Nincs (nem ajánlott)'] as $k => $l): ?><option value="<?= $k ?>" <?= $cfg['secure'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach ?>
      </select></label>
      <label>Felhasználónév<input name="user" value="<?= $attr($cfg['user']) ?>" autocomplete="off" maxlength="190"></label>
      <label>Jelszó <small class="muted"><?= $cfg['hasPass'] ? '(mentve, titkosítva – üresen hagyva megmarad)' : '(titkosítva tárolódik)' ?></small><input type="password" name="pass" autocomplete="new-password" maxlength="300"></label>
      <?php if ($cfg['hasPass']): ?><label class="radio"><input type="checkbox" name="clear_pass" value="1"> <span>Mentett jelszó törlése</span></label><?php endif ?>
    </div>
    <fieldset class="plain"><legend>Próbalevél</legend>
      <label class="radio"><input type="checkbox" name="test" value="1"> <span>Mentés után küldj próbalevelet ide:</span></label>
      <input type="email" name="test_to" placeholder="a te e-mail címed" maxlength="190" aria-label="Próbalevél címzettje">
    </fieldset>
    <div><button type="submit" data-busy="Mentés…">Mentés</button></div>
  </form>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
