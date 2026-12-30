<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var Licence $lic @var array $state @var ?string $host @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Licence\Licence; use Flow\Licence\LicenceClient; use Flow\Security\Csrf;
$d = $state['licence'];
$status = $state['status'];
$badge = match ($status) {
    LicenceClient::VALID => ['is-ok', 'Érvényes'],
    LicenceClient::MISSING => ['is-free', 'Nincs licenckulcs'],
    LicenceClient::EXPIRED => ['is-bad', 'Lejárt'],
    LicenceClient::OTHER_DOMAIN => ['is-bad', 'Más domainhez tartozik'],
    default => ['is-bad', 'Érvénytelen kulcs'],
};
$date = static fn(?string $s) => $s === null ? 'örökös' : str_replace('-', '. ', $s) . '.';
$left = $lic->daysLeft();
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Licenc']) ?>
<main class="wrap licence-page">
  <h1>Licenc</h1>
  <div class="card lic-status">
    <div class="lic-head">
      <div><span class="muted small">Jelenlegi szint</span><b class="lic-tier"><?= $e($lic->label()) ?></b></div>
      <span class="lic-badge <?= $attr($badge[0]) ?>"><?= $e($badge[1]) ?></span>
    </div>
    <?php if ($problem = $lic->problem()): ?><p class="update-warn">⚠ <?= $e($problem) ?></p><?php endif ?>
    <?php if ($d): ?>
      <dl class="lic-data">
        <dt>Licenc</dt><dd><?= $e($tierName = Licence::TIERS[Licence::tierOf($d)]) ?><?= $d['edition'] !== '' && mb_strtolower($d['edition']) !== mb_strtolower($tierName) ? ' · ' . $e($d['edition']) : '' ?></dd>
        <dt>Tulajdonos</dt><dd><?= $e($d['customer']) ?><?= $d['company'] !== '' ? ' · ' . $e($d['company']) : '' ?></dd>
        <?php if ($d['domains'] && !in_array('*', $d['domains'], true)): ?>
          <dt>Domain</dt><dd><?= $e(implode(', ', $d['domains'])) ?> <span class="muted small">(+ www., localhost, 127.0.0.1)</span></dd>
        <?php elseif (!$d['supporter']): ?>
          <dt>Domain</dt><dd>bármely domain</dd>
        <?php endif ?>
        <dt>Érvényes</dt><dd><?= $e($date($d['expires'])) ?><?= $left !== null && $left >= 0 ? ' <span class="muted small">(' . $left . ' nap)</span>' : '' ?></dd>
        <?php if ($d['features']): ?><dt>Funkciók</dt><dd><?= $e(implode(', ', $d['features'])) ?></dd><?php endif ?>
        <dt>Azonosító</dt><dd><code><?= $e($d['id']) ?></code></dd>
      </dl>
    <?php else: ?>
      <p class="muted">A FlowCMS licenckulcs nélkül is használható (ingyenes mód). A webáruházhoz, az időpontfoglalóhoz és a tudásbázishoz 1 domain vagy Korlátlan licenc kell.</p>
    <?php endif ?>
    <?php if ($host !== null): ?><p class="muted small">Ennek a webhelynek a domainje: <code><?= $e(LicenceClient::normalizeDomain($host)) ?></code><?= LicenceClient::isLoopback($host) ? ' – helyi gépen minden licenc működik.' : '' ?></p><?php endif ?>
  </div>

  <div class="card lic-pro">
    <div class="lic-head">
      <div><span class="muted small">Pro kiegészítő</span><b class="lic-tier"><?= $pro ? $e($pro['version']) : 'Nincs telepítve' ?></b></div>
    </div>
    <?php if ($proOutdated): ?><p class="update-warn">⚠ A telepített Pro kiegészítő nem ehhez a FlowCMS-verzióhoz való, ezért a funkciói szünetelnek. Az adatok megmaradtak; másold fel a kiegészítő új verzióját.</p><?php endif ?>
    <p class="muted">Webáruház, időpontfoglaló és tudásbázis egy csomagban, 1 domain vagy Korlátlan licenccel. A csomagot (flowcms-pro-….zip) a FlowSofttól kapod.</p>
    <?php if (!$lic->isPaid()): ?>
      <p class="muted small">A telepítéshez előbb add meg a licenckulcsot.</p>
    <?php elseif (isset($me) && $me->isAdmin()): ?>
      <?php foreach ($proProblems as $p): ?><p class="update-warn">⚠ <?= $e($p) ?></p><?php endforeach ?>
      <form class="lic-form lic-upload" method="post" action="<?= $attr($admin . '/licence/pro') ?>" enctype="multipart/form-data">
        <?= Csrf::field() ?>
        <label><?= $pro ? 'Új verzió csomagja' : 'Pro csomag' ?><input type="file" name="package" accept=".zip,application/zip" required></label>
        <button type="submit"<?= $proProblems ? ' disabled' : '' ?>><?= $pro ? 'Feltöltés és frissítés' : 'Pro csomag feltöltése' ?></button>
      </form>
      <p class="muted small">Az eredeti ZIP-fájlt válaszd ki, kicsomagolás nélkül (feltöltési korlát: <?= $e($proMax) ?>). A FlowCMS ellenőrzi, hogy a FlowSoft kiadott csomagja-e, majd telepíti. Az adataid megmaradnak.</p>
    <?php else: ?>
      <p class="muted small">A Pro kiegészítőt adminisztrátor telepítheti.</p>
    <?php endif ?>
  </div>

  <div class="lic-grid">
    <form class="card lic-form" method="post" action="<?= $attr($admin . '/licence/save') ?>">
      <?= Csrf::field() ?>
      <h2><?= $lic->key() === '' ? 'Licenckulcs megadása' : 'Licenckulcs cseréje' ?></h2>
      <label>Licenckulcs<textarea name="key" rows="4" required spellcheck="false" autocomplete="off" placeholder="FLCM-…"></textarea></label>
      <p class="muted small">A kulcsot e-mailben vagy .lic fájlban kapod; a fájl teljes tartalma is beilleszthető. Az ellenőrzés a szerveren, internetkapcsolat nélkül történik.</p>
      <button type="submit">Mentés</button>
    </form>

    <div class="card lic-tiers">
      <h2>Licencszintek</h2>
      <ul class="lic-list">
        <li><b>Ingyenes</b> – kulcs nélkül.</li>
        <li><b>Támogatói</b> – a FlowCMS támogatóinak; bármely domainen érvényes.</li>
        <li><b>1 domain</b> – egy nyilvános domain (pl. pelda.hu) és a helyi párja (pelda.local); 1 évre vagy örökre.</li>
        <li><b>Korlátlan domain</b> – fejlesztőknek, bármennyi webhelyhez; 1 évre vagy örökre.</li>
      </ul>
      <p class="muted small">A <code>localhost</code> és a <code>127.0.0.1</code> címen minden licenc a szintjének megfelelően működik. Lejárt vagy más domainhez tartozó kulcsnál a webhely ingyenes módban fut tovább – semmi nem vész el.</p>
      <?php if ($lic->key() !== ''): ?>
        <form method="post" action="<?= $attr($admin . '/licence/remove') ?>" class="js-confirm" data-confirm="Eltávolítod a licenckulcsot? A FlowCMS ingyenes módban fut tovább; a kulccsal később újra aktiválhatod.">
          <?= Csrf::field() ?><button type="submit" class="secondary">Licenckulcs eltávolítása</button>
        </form>
      <?php endif ?>
    </div>
  </div>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version, 'admin' => $admin]) ?>
