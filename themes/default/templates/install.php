<?php
/** @var callable $e @var callable $attr @var int $step @var ?string $error @var array $checks @var bool $canGo @var array $drivers @var array $old @var string $url */
use Flow\Security\Csrf;
$db   = $old['db'] ?? [];
$site = $old['site'] ?? [];
$steps = [1 => 'Követelmények', 2 => 'Adatbázis', 3 => 'Oldal és admin', 4 => 'Kész'];
?>
<!doctype html>
<html lang="hu">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>FlowCMS telepítése</title><link rel="stylesheet" href="<?= $asset('/assets/admin.css') ?>"><link rel="icon" type="image/svg+xml" href="<?= $asset('/assets/brand/favicon.svg') ?>"><link rel="apple-touch-icon" href="<?= $asset('/assets/brand/apple-touch-icon.png') ?>"></head>
<body class="center">
<div class="card wizard">
  <h1 class="auth-logo"><img src="<?= $asset('/assets/brand/logo-light.svg') ?>" alt="FlowCMS" width="210" height="54"><span>telepítése</span></h1>
  <ol class="steps">
    <?php foreach ($steps as $n => $label): ?>
      <li class="<?= $n === $step ? 'active' : ($n < $step ? 'done' : '') ?>"><?= $n ?>. <?= $e($label) ?></li>
    <?php endforeach ?>
  </ol>
  <?php if ($error): ?><p class="alert"><?= $e($error) ?></p><?php endif ?>

  <?php if ($step === 1): ?>
    <p>Ellenőrizzük, hogy a szerver alkalmas-e a FlowCMS futtatására.</p>
    <ul class="checks">
      <?php foreach ($checks as $c): ?>
        <li class="<?= $c['ok'] ? 'ok' : 'bad' ?>"><?= $c['ok'] ? '✔' : '✖' ?> <?= $e($c['label']) ?>
          <?php if (!$c['ok']): ?><small><?= $e($c['hint']) ?></small><?php endif ?></li>
      <?php endforeach ?>
    </ul>
    <form method="post" action="/install"><?= Csrf::field() ?>
      <button type="submit" <?= $canGo ? '' : 'disabled' ?>>Tovább</button>
    </form>

  <?php elseif ($step === 2): ?>
    <form method="post" action="/install"><?= Csrf::field() ?>
      <fieldset>
        <legend>Adatbázis típusa</legend>
        <?php if (in_array('sqlite', $drivers, true)): ?>
          <label class="radio"><input type="radio" name="driver" value="sqlite" <?= ($db['driver'] ?? 'sqlite') === 'sqlite' ? 'checked' : '' ?>>
            SQLite – egyetlen fájl, nincs mit beállítani. Kisebb oldalakhoz ideális.</label>
        <?php endif ?>
        <?php if (in_array('mysql', $drivers, true)): ?>
          <label class="radio"><input type="radio" name="driver" value="mysql" <?= ($db['driver'] ?? '') === 'mysql' ? 'checked' : '' ?>>
            MySQL / MariaDB – a legtöbb tárhelyen elérhető, nagy forgalomhoz.</label>
        <?php endif ?>
      </fieldset>
      <fieldset>
        <legend>SQLite</legend>
        <label>Fájlnév (a storage/ mappába kerül)<input name="sqlite_file" value="<?= $attr(basename((string)($db['path'] ?? 'flowcms.sqlite'))) ?>"></label>
      </fieldset>
      <fieldset>
        <legend>MySQL / MariaDB</legend>
        <div class="row">
          <label>Szerver<input name="host" value="<?= $attr($db['host'] ?? 'localhost') ?>"></label>
          <label class="narrow">Port<input name="port" inputmode="numeric" value="<?= $attr((string)($db['port'] ?? 3306)) ?>"></label>
        </div>
        <label>Adatbázis neve<input name="database" value="<?= $attr($db['database'] ?? '') ?>"></label>
        <label>Felhasználó<input name="username" value="<?= $attr($db['username'] ?? '') ?>" autocomplete="off"></label>
        <label>Jelszó<input type="password" name="password" autocomplete="new-password"></label>
      </fieldset>
      <div class="actions"><button type="submit">Kapcsolat tesztelése és tovább</button><button name="back" value="1" class="secondary" formnovalidate>Vissza</button></div>
    </form>

  <?php elseif ($step === 3): ?>
    <form method="post" action="/install"><?= Csrf::field() ?>
      <fieldset>
        <legend>Weboldal</legend>
        <label>Oldal neve<input name="site_name" required value="<?= $attr($site['site_name'] ?? '') ?>"></label>
        <label>Webcím<input name="url" type="url" required value="<?= $attr($site['url'] ?? $url) ?>"></label>
        <label>Admin útvonal <small>(egyedi útvonal nehezebben kitalálható)</small>
          <input name="admin_path" required pattern="[a-z0-9-]{3,40}" value="<?= $attr($site['admin_path'] ?? 'admin') ?>"></label>
      </fieldset>
      <fieldset>
        <legend>Adminisztrátor fiók</legend>
        <label>Név<input name="name" required value="<?= $attr($site['name'] ?? '') ?>" autocomplete="name"></label>
        <label>E-mail<input name="email" type="email" required value="<?= $attr($site['email'] ?? '') ?>" autocomplete="username"></label>
        <label>Jelszó <small>(legalább 12 karakter)</small><input name="password" type="password" minlength="12" required autocomplete="new-password"></label>
        <label>Jelszó újra<input name="password_confirm" type="password" minlength="12" required autocomplete="new-password"></label>
      </fieldset>
      <div class="actions"><button type="submit">Telepítés</button><button name="back" value="1" class="secondary" formnovalidate>Vissza</button></div>
    </form>

  <?php else: ?>
    <p class="success">A FlowCMS telepítése sikeres! 🎉</p>
    <p>A telepítő mostantól le van zárva. Az admin felületet itt éred el:</p>
    <p><a class="button" href="<?= $attr(($old['admin_path'] ?? '/admin') . '/login') ?>"><?= $e(($old['admin_path'] ?? '/admin') . '/login') ?></a></p>
    <p><a href="/">Megnézem az oldalt</a></p>
  <?php endif ?>
</div>
</body>
</html>
