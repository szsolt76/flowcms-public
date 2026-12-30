<?php
/** Elem-előnézet az elemválasztóhoz. @var callable $attr @var callable $asset @var callable $hasAsset @var string $nonce @var string $body @var string $styles */
?>
<!doctype html>
<html lang="<?= $attr($lang ?? 'hu') ?>">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex">
<link rel="stylesheet" href="<?= $asset('/assets/theme.css') ?>">
<?php if ($hasAsset('/assets/pro/pro.css')): ?><link rel="stylesheet" href="<?= $asset('/assets/pro/pro.css') ?>"><?php endif ?>
<link rel="stylesheet" href="<?= $asset('/assets/menu.css') ?>">
<?php if ($hasAsset('/fonts/fonts.css')): ?><link rel="stylesheet" href="<?= $asset('/fonts/fonts.css') ?>"><?php endif ?>
<link rel="stylesheet" href="<?= $asset('/assets/block-preview.css') ?>">
<?php if (!empty($styles)): ?><style nonce="<?= $attr($nonce) ?>"><?= $styles /* ellenőrzött értékekből */ ?></style><?php endif ?>
</head>
<body class="block-preview">
<main class="content"><?= $body /* a BlockRenderer tisztított HTML-je */ ?></main>
<script src="<?= $asset('/assets/theme.js') ?>"<?php if ($hasAsset('/assets/pro/pro.css')): ?> data-lazy-shop="<?= $asset('/assets/pro/shop.js') ?>" data-lazy-booking="<?= $asset('/assets/pro/booking.js') ?>" data-lazy-kb="<?= $asset('/assets/pro/kb.js') ?>"<?php endif ?> defer nonce="<?= $attr($nonce) ?>"></script>
</body>
</html>
