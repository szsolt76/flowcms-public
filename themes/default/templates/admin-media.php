<?php /** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $nonce @var array $config @var string $version */ use Flow\Core\View; ?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Médiatár']) ?>
<main class="wrap wrap--wide">
  <h1>Médiatár</h1>
  <div id="media-root"></div>
</main>
<script type="application/json" id="media-config"><?= json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/media.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/media-page.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
