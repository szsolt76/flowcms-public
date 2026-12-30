<?php /** @var callable $e @var callable $attr @var string $action @var ?string $error @var ?string $notice */ use Flow\Security\Csrf; ?>
<!doctype html>
<html lang="hu">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Belépés – FlowCMS</title><link rel="stylesheet" href="<?= $asset('/assets/admin.css') ?>"><link rel="icon" type="image/svg+xml" href="<?= $asset('/assets/brand/favicon.svg') ?>"><link rel="apple-touch-icon" href="<?= $asset('/assets/brand/apple-touch-icon.png') ?>"></head>
<body class="center">
<form class="card" method="post" action="<?= $attr($action) ?>" autocomplete="on">
  <h1 class="auth-logo"><img src="<?= $asset('/assets/brand/logo-light.svg') ?>" alt="FlowCMS" width="210" height="54"></h1>
  <?php if ($error): ?><p class="alert"><?= $e($error) ?></p><?php endif ?>
  <?php if (!empty($notice)): ?><p class="login-notice"><?= $e($notice) ?></p><?php endif ?>
  <?= Csrf::field() ?>
  <label>E-mail<input type="email" name="email" required autocomplete="username"></label>
  <label>Jelszó<input type="password" name="password" required autocomplete="current-password"></label>
  <button type="submit">Belépés</button>
</form>
</body>
</html>
