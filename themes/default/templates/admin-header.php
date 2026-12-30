<?php /** @var callable $e @var callable $attr @var string $admin @var ?array $user @var ?array $flash @var string $pageTitle */
use Flow\Security\Csrf; use Flow\Content\Icons; use Flow\Users\AdminPrefs;
$scheme = isset($me) ? $me->scheme() : 'light';
$navItems = $adminNav ?? [];
$hereFull = (string)($_SERVER['REQUEST_URI'] ?? '');
$herePath = (string)parse_url($hereFull, PHP_URL_PATH);
$leaves = [];
foreach ($navItems as $n) { $leaves[] = $n; foreach ($n['children'] ?? [] as $c) $leaves[] = $c; }
$exact = in_array($hereFull, array_column($leaves, 'href'), true);
$prefixOk = static fn(array $n): bool => $n['href'] !== '' && !$n['external'] && !str_contains($n['href'], '?') && ($n['href'] === $herePath || ($n['href'] !== $admin && str_starts_with($herePath, $n['href'] . '/')));
// több illeszkedő menüpontnál (pl. /bookings és /bookings/services) a leghosszabb nyer
$best = '';
foreach ($leaves as $l) if ($prefixOk($l) && strlen($l['href']) > strlen($best)) $best = $l['href'];
$isCur = static fn(array $n): bool => $n['href'] !== '' && ($exact ? $n['href'] === $hereFull : ($prefixOk($n) && $n['href'] === $best));
$icon = static fn(string $name): string => Icons::svg($name, 'adm-ico');
$link = static fn(array $n, string $cls) => '<a class="' . $cls . '" href="' . $attr($n['href']) . '"' . ($isCur($n) ? ' aria-current="page"' : '')
    . ($n['external'] ? ' target="_blank" rel="noopener"' : '') . '>';
?>
<!doctype html>
<html lang="hu" data-scheme="<?= $attr($scheme) ?>">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= $e($pageTitle) ?> – FlowCMS</title><link rel="stylesheet" href="<?= $asset('/assets/admin.css') ?>"><?php if ($hasAsset('/assets/pro/pro-admin.css')): ?><link rel="stylesheet" href="<?= $asset('/assets/pro/pro-admin.css') ?>"><?php endif ?><link rel="icon" type="image/svg+xml" href="<?= $asset('/assets/brand/favicon.svg') ?>"><link rel="apple-touch-icon" href="<?= $asset('/assets/brand/apple-touch-icon.png') ?>">
<?php foreach (($extraCss ?? []) as $css): ?><link rel="stylesheet" href="<?= $asset($css) ?>"><?php endforeach ?></head>
<body class="admin<?= $navItems ? '' : ' no-nav' ?>">
<input type="checkbox" id="adm-nav-toggle" class="adm-nav-toggle" aria-hidden="true" tabindex="-1">
<div class="adm">
<?php if ($navItems): ?>
<aside class="adm-side" aria-label="Admin menü"><div class="adm-side-in">
  <a class="adm-brand" href="<?= $attr(isset($me) ? $me->home($admin) : $admin) ?>"><img class="adm-logo" src="<?= $asset('/assets/brand/favicon.svg') ?>" alt="" width="30" height="30"><span class="adm-wordmark">Flow<b>CMS</b></span><span class="adm-ver" title="FlowCMS verzió">v<?= $e($version ?? \Flow\Core\App::version()) ?></span></a>
  <nav class="adm-nav">
    <?php foreach ($navItems as $n): ?>
      <?php if (!empty($n['children'])):
        $open = $isCur($n) || array_filter($n['children'], $isCur) !== []; ?>
        <details class="adm-group"<?= $open ? ' open' : '' ?>>
          <summary class="adm-link<?= $open ? ' is-active' : '' ?>"><?= $icon($n['icon']) ?><span><?= $e($n['label']) ?></span><svg class="adm-chev" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></summary>
          <ul>
            <?php if ($n['key'] !== 'group' && !str_starts_with($n['key'], '@')): ?><li><?= $link($n, 'adm-sublink') ?><?= $e($n['label']) ?></a></li><?php endif ?>
            <?php foreach ($n['children'] as $c): ?><li><?= $link($c, 'adm-sublink') ?><?= $e($c['label']) ?></a></li><?php endforeach ?>
          </ul>
        </details>
      <?php else: ?>
        <?= $link($n, 'adm-link') ?><?= $icon($n['icon']) ?><span><?= $e($n['label']) ?></span></a>
      <?php endif ?>
    <?php endforeach ?>
  </nav>
</div></aside>
<label for="adm-nav-toggle" class="adm-scrim" aria-hidden="true"></label>
<?php endif ?>
<div class="adm-body">
<header class="adm-top">
  <?php if ($navItems): ?><label for="adm-nav-toggle" class="adm-burger" title="Menü"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg><span class="sr">Menü</span></label><?php endif ?>
  <?php if (!$navItems): ?><a class="adm-brand adm-brand--top" href="<?= $attr(isset($me) ? $me->home($admin) : $admin) ?>"><img class="adm-logo" src="<?= $asset('/assets/brand/favicon.svg') ?>" alt="" width="30" height="30"><span class="adm-wordmark">Flow<b>CMS</b></span><span class="adm-ver" title="FlowCMS verzió">v<?= $e($version ?? \Flow\Core\App::version()) ?></span></a><?php endif ?>
  <span class="adm-top-title"><?= $e($pageTitle) ?></span>
  <span class="spacer"></span>
  <a class="adm-top-btn" href="/" target="_blank" rel="noopener" title="Weboldal megtekintése"><?= $icon('globe') ?><span class="sr">Weboldal megtekintése</span></a>
  <?php if (isset($me)): ?>
  <details class="adm-user">
    <summary><span class="adm-avatar" aria-hidden="true"><?= $e(mb_strtoupper(mb_substr($me->name, 0, 1))) ?></span><span class="adm-user-name"><?= $e($me->name) ?><small><?= $e($me->roleName) ?></small></span></summary>
    <div class="adm-user-menu">
      <a href="<?= $attr($admin . '/profile') ?>"><?= $icon('user') ?>Profilom</a>
      <form method="post" action="<?= $attr($admin . '/prefs') ?>" class="adm-scheme-pick">
        <?= Csrf::field() ?><input type="hidden" name="back" value="<?= $attr($hereFull) ?>">
        <span class="adm-menu-label">Színséma</span>
        <div class="scheme-dots">
        <?php foreach (AdminPrefs::SCHEMES as $k => [$label, $sw]): ?>
          <button name="scheme" value="<?= $attr($k) ?>" class="scheme-dot scheme-dot--<?= $attr($k) ?><?= $k === $scheme ? ' is-on' : '' ?>" title="<?= $attr($label) ?>" aria-label="<?= $attr($label) ?>"<?= $k === $scheme ? ' aria-pressed="true"' : '' ?>></button>
        <?php endforeach ?>
        </div>
      </form>
      <form method="post" action="<?= $attr($admin . '/logout') ?>"><?= Csrf::field() ?><button class="adm-menu-btn"><?= $icon('arrow-right') ?>Kilépés</button></form>
    </div>
  </details>
  <?php else: ?>
  <span class="muted"><?= $e($user['name'] ?? '') ?></span>
  <form method="post" action="<?= $attr($admin . '/logout') ?>"><?= Csrf::field() ?><button class="link">Kilépés</button></form>
  <?php endif ?>
</header>
<?php if (!empty($maintenanceOn)): ?><div class="adm-maint" role="status">Karbantartás mód bekapcsolva: a látogatók a karbantartási oldalt látják.<?php if (isset($me) && $me->can('appearance')): ?> <a href="<?= $attr($admin . '/special') ?>">Kikapcsolás</a><?php endif ?></div><?php endif ?>
<?php if (isset($me) && $me->can('settings') && \Flow\Core\Pro::outdated()): ?><div class="adm-maint" role="status">A Pro kiegészítő nem ehhez a FlowCMS-verzióhoz való, a funkciói szünetelnek. <a href="<?= $attr($admin . '/licence') ?>">Frissítés</a></div><?php endif ?>
<?php if (!empty($flash)): ?><div class="flash flash--<?= $attr($flash['kind']) ?>" role="status"><?= $e($flash['msg']) ?></div><?php endif ?>
