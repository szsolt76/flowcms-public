<?php /** @var callable $e @var callable $attr @var View $view @var string $admin @var string $siteName @var bool $footerEnabled @var string $footerText @var string $version */ use Flow\Core\View; use Flow\Security\Csrf; ?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Beállítások']) ?>
<main class="wrap">
  <h1>Beállítások</h1>
  <form class="card settings-card" method="post" action="<?= $attr($admin . '/settings') ?>">
    <?= Csrf::field() ?>
    <label>Az oldal neve<input name="site_name" required maxlength="120" value="<?= $attr($siteName) ?>"></label>
    <label>Időzóna <small>(a dátumokhoz és az időzített közzétételhez)</small>
      <select name="timezone" class="full-select"><?php foreach ($timezones as $tz): ?><option<?= $tz === $timezone ? ' selected' : '' ?>><?= $e($tz) ?></option><?php endforeach ?></select></label>
    <p class="muted small">A fejléc és a lábléc (szövege, menüje, színei) a <a href="<?= $attr($admin . '/parts') ?>">Megjelenés</a> oldalon szerkeszthető élőben.</p>
    <button type="submit">Mentés</button>
  </form>
</main>
<?= $view->render('admin-footer', ['version' => $version]) ?>
