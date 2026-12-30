<?php
/**
 * @var callable $e @var callable $attr @var callable $asset @var callable $hasAsset @var string $nonce
 * @var string $siteName @var string $title @var string $body @var ?string $head @var ?string $styles
 * @var string $header @var string $footer @var string $sidebar @var string $sidebarSide @var bool $editContent
 */
?>
<!doctype html>
<html lang="<?= $attr($lang ?? 'hu') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $e($title) ?> – <?= $e($siteName) ?></title>
<link rel="icon" type="image/svg+xml" href="<?= $asset('/assets/brand/favicon.svg') ?>"><link rel="apple-touch-icon" href="<?= $asset('/assets/brand/apple-touch-icon.png') ?>">
<link rel="stylesheet" href="<?= $asset('/assets/theme.css') ?>">
<?php if ($hasAsset('/assets/pro/pro.css')): ?><link rel="stylesheet" href="<?= $asset('/assets/pro/pro.css') ?>"><?php endif ?>
<link rel="stylesheet" href="<?= $asset('/assets/menu.css') ?>">
<?php if ($hasAsset('/fonts/fonts.css')): ?><link rel="stylesheet" href="<?= $asset('/fonts/fonts.css') ?>"><?php endif /* helyben kiszolgált betűtípusok */ ?>
<script src="<?= $asset('/assets/fx-init.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?php if (!empty($styles)): ?><style nonce="<?= $attr($nonce) ?>"><?= $styles /* csak ellenőrzött értékekből generált CSS */ ?></style><?php endif ?>
<?php if (!empty($consent)): ?><link rel="stylesheet" href="<?= $asset('/assets/consent.css') ?>"><?php endif ?>
<?= $head ?? '' /* csak a rendszer adhat át (pl. szerkesztő-vászon stíluslap), felhasználói adat soha */ ?>
</head>
<body class="<?= $attr($bodyClass ?? 'site-full') ?>">
<div class="site-box">
<?= $header ?? '' /* SiteLayout: blokkokból renderelt, tisztított HTML */ ?>
<div class="site-body<?= ($sidebarSide ?? '') !== '' ? ' has-sidebar sidebar-' . $attr($sidebarSide) : '' ?>">
<main class="content"<?= ($editContent ?? true) ? ' id="content"' : '' ?>>
<?= $body /* a BlockRenderer már tisztított HTML-t ad */ ?>
</main>
<?= $sidebar ?? '' ?>
</div>
<?= $footer ?? '' ?>
</div>
<?= $popups ?? '' /* Popups: blokkokból renderelt, tisztított HTML; a szabályok data-popup JSON-ban */ ?>
<?php if (!empty($consent)): ?>
<script type="application/json" id="flow-consent"><?= $consent /* ellenőrzött beállításokból, JSON_HEX_* kódolással */ ?></script>
<script src="<?= $asset('/assets/consent.js') ?>" defer nonce="<?= $attr($nonce) ?>"></script>
<?php endif ?>
<script src="<?= $asset('/assets/theme.js') ?>"<?php if ($hasAsset('/assets/pro/pro.css')): ?> data-lazy-shop="<?= $asset('/assets/pro/shop.js') ?>" data-lazy-booking="<?= $asset('/assets/pro/booking.js') ?>" data-lazy-kb="<?= $asset('/assets/pro/kb.js') ?>"<?php endif ?> defer nonce="<?= $attr($nonce) ?>"></script>
<?php if (!empty($popups) && str_contains($popups, 'data-popup=')): ?><script src="<?= $asset('/assets/popup.js') ?>" defer nonce="<?= $attr($nonce) ?>"></script><?php endif ?>
</body>
</html>
