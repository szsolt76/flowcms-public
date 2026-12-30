<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $theme @var list<array> $themes @var string $active @var array $samples @var string $sample @var string $page @var list<array> $pages @var string $previewUrl @var string $chrome @var bool $chromeOn @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
$on = $theme['id'] === $active;
$ids = array_column($themes, 'id');
$pos = (int)array_search($theme['id'], $ids, true);
$prev = $ids[($pos - 1 + count($ids)) % count($ids)];
$next = $ids[($pos + 1) % count($ids)];
$cur = $sample !== '' ? 'sample:' . $sample : $page;
$q = ($sample !== '' ? '?sample=' . rawurlencode($sample) : '?page=' . rawurlencode($page)) . ($chrome === 'site' ? '&chrome=site' : '');
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Előnézet: ' . $theme['name']]) ?>
<main class="theme-view" data-view-base="<?= $attr($admin . '/themes/view/') ?>" data-preview-base="<?= $attr($admin . '/themes/preview/' . $theme['id']) ?>">
  <div class="tv-bar">
    <a class="tv-back" href="<?= $attr($admin . '/themes') ?>">← Témák</a>
    <div class="tv-theme">
      <a class="button secondary small-btn" href="<?= $attr($admin . '/themes/view/' . $prev . $q) ?>" data-keep title="Előző téma" aria-label="Előző téma">‹</a>
      <label class="tv-lbl">Téma
        <select id="tv-theme">
          <?php foreach ($themes as $t): ?><option value="<?= $attr($t['id']) ?>"<?= $t['id'] === $theme['id'] ? ' selected' : '' ?>><?= $e($t['name']) ?><?= $t['id'] === $active ? ' (aktív)' : '' ?></option><?php endforeach ?>
        </select>
      </label>
      <a class="button secondary small-btn" href="<?= $attr($admin . '/themes/view/' . $next . $q) ?>" data-keep title="Következő téma" aria-label="Következő téma">›</a>
    </div>
    <label class="tv-lbl">Oldal
      <select id="tv-page">
        <optgroup label="Mintaoldalak"><?php foreach ($samples as $sid => [$stitle, $sdesc]): ?><option value="sample:<?= $attr($sid) ?>" title="<?= $attr($sdesc) ?>"<?= $cur === 'sample:' . $sid ? ' selected' : '' ?>><?= $e($stitle) ?></option><?php endforeach ?></optgroup>
        <?php if ($pages): ?><optgroup label="A weboldal oldalai"><?php foreach ($pages as $pg): ?><option value="<?= $attr($pg['slug']) ?>"<?= $cur === $pg['slug'] ? ' selected' : '' ?>><?= $e($pg['title']) ?></option><?php endforeach ?></optgroup><?php endif ?>
      </select>
    </label>
    <div class="site-devices" role="group" aria-label="Nézet">
      <button type="button" class="on" data-device="desktop" title="Asztali">🖥</button><button type="button" data-device="tablet" title="Tablet">▭</button><button type="button" data-device="mobile" title="Mobil">📱</button>
    </div>
    <div class="tv-actions">
      <?php if ($on): ?>
        <span class="badge badge--ok">Ez az aktív téma</span>
      <?php else: ?>
        <form method="post" action="<?= $attr($admin . '/themes/activate') ?>" class="js-confirm" data-confirm-title="Téma bekapcsolása" data-confirm-ok="Bekapcsolás" data-confirm="A(z) „<?= $attr($theme['name']) ?>” téma lesz a weboldal témája: a színek, betűk, elemek, a fejléc, a lábléc és a menü is ezt követi (kivéve azokon az oldalakon, amelyek saját témát kaptak). Utólag minden szerkeszthető. Bekapcsolod?"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= $attr($theme['id']) ?>"><button type="submit" class="small-btn">Bekapcsolás</button></form>
      <?php endif ?>
      <a class="button secondary small-btn" href="<?= $attr($admin . '/themes/edit/' . $theme['id']) ?>"><?= $theme['preset'] ? 'Másolat szerkesztése' : 'Szerkesztés' ?></a>
    </div>
  </div>
  <?php if ($theme['desc'] !== ''): ?><p class="tv-desc muted small"><b><?= $e($theme['name']) ?>:</b> <?= $e($theme['desc']) ?> <span>Csak előnézet – a weboldal látogatói továbbra is az aktív témát látják. A mintaoldalakon egy kitalált minta-cég adataival, a saját oldalakon a weboldal menüivel látszik a téma fejléce, menüje és lábléce.</span></p><?php endif ?>
  <div class="site-frame tv-frame" data-device="desktop"><iframe id="tv-preview" src="<?= $attr($previewUrl) ?>" title="Téma előnézete"></iframe></div>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/theme-view.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
