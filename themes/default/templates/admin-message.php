<?php /** @var callable $e @var callable $attr @var View $view @var string $title @var string $message @var string $home */ use Flow\Core\View; ?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => $title]) ?>
<main class="wrap">
  <div class="card msg-card">
    <h1><?= $e($title) ?></h1>
    <p><?= $e($message) ?></p>
    <a class="button" href="<?= $attr($home) ?>">Vissza a kezdőoldaladra</a>
  </div>
</main>
<?= $view->render('admin-footer', ['version' => $version]) ?>
