<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $parts @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
$kinds = ['header' => ['Fejléc', 'Az oldal teteje: logó, menü, gombok… Minden oldalon közös.', '▔'],
          'footer' => ['Lábléc', 'Az oldal alja: elérhetőségek, menü, szerzői jog… Minden oldalon közös.', '▁'],
          'sidebar' => ['Oldalsáv', 'Oldalanként bekapcsolható, balra vagy jobbra.', '▐'],
          'mega' => ['Mega menü panel', 'Egy főmenüpont alatt lenyíló, blokkokból épített panel (Menük → menüpont → Mega menü).', '▤']];
?>
<?php $multi = \Flow\I18n\Languages::enabled(); $have = []; foreach ($parts as $p) if ($p['lang'] !== '') $have[$p['kind']][] = $p['lang']; ?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Elrendezés']) ?>
<main class="wrap">
  <h1>Elrendezés</h1>
  <p class="muted">A fejlécet, a láblécet és az oldalsávokat ugyanabban az élő szerkesztőben rakhatod össze, mint az oldalakat: logó, menü, szöveg, gomb, kép, oszlopok… Háttér- és szövegszín, térköz, ragadós fejléc is beállítható.</p>
  <div class="notice th-parts-note">
    <?php if (!empty($themeChrome)): ?>
      <span>A fejléc és a lábléc a <b>kiválasztott téma szerint</b> készült (<a href="<?= $attr($admin . '/themes') ?>">Témák</a>). Nyisd meg a szerkesztőt, és kattints a <b>Téma fejléc</b> / <b>Téma lábléc</b> elemre: az elrendezés, a logó, a menü, az elérhetőségek és a gomb ott állítható, és más elemeket is tehetsz mellé. Újabb témaválasztáskor az elrendezés az új témát követi, a beírt adatok megmaradnak.</span>
      <?php if (!empty($themeBackup)): ?><form method="post" action="<?= $attr($admin . '/themes/chrome') ?>" class="js-confirm" data-confirm="Visszaállítod a témaválasztás előtti saját fejlécet és láblécet? A téma fejléce és lábléce az Elrendezésből kikerül (újabb témaválasztáskor visszakerül)."><?= \Flow\Security\Csrf::field() ?><input type="hidden" name="chrome" value="0"><input type="hidden" name="back" value="parts"><button type="submit" class="secondary small-btn">Az előző saját fejléc és lábléc visszaállítása</button></form><?php endif ?>
    <?php else: ?>
      <span>A fejléc és a lábléc most saját összeállítás. Témaválasztáskor a téma fejléce és lábléce kerül a helyükre (a mostani visszaállítható marad).</span>
      <form method="post" action="<?= $attr($admin . '/themes/chrome') ?>"><?= \Flow\Security\Csrf::field() ?><input type="hidden" name="chrome" value="1"><input type="hidden" name="back" value="parts"><button type="submit" class="small-btn">A téma fejlécének és láblécének használata</button></form>
    <?php endif ?>
  </div>
  <div class="part-grid">
    <div class="card part-card part-card--site">
      <div class="part-thumb" aria-hidden="true"><span></span></div>
      <div>
        <h2>Weboldal</h2>
        <p class="muted small">Az egész oldal kerete</p>
        <p class="small">Szélesség, dobozos elrendezés, háttér (szín, színátmenet vagy kép) és árnyék.</p>
      </div>
      <div class="part-actions"><a class="button" href="<?= $attr($admin . '/site') ?>">✎ Beállítás élőben</a></div>
    </div>
    <?php foreach ($parts as $p): $k = $kinds[$p['kind']] ?? ['', '', '']; ?>
      <div class="card part-card part-card--<?= $attr($p['kind']) ?>">
        <div class="part-thumb" aria-hidden="true"><span></span></div>
        <div>
          <h2><?= $e($p['name']) ?></h2>
          <p class="muted small"><?php if ($multi && !in_array($p['kind'], ['sidebar', 'mega'], true)): ?><span class="lang-badge"><?= $e($p['lang'] !== '' ? strtoupper($p['lang']) : 'ALAP') ?></span> <?php endif ?><?= $e($k[0]) ?> · <?= $p['count'] ? (int)$p['count'] . ' elem' : 'üres' ?></p>
          <p class="small"><?= $e($k[1]) ?></p>
        </div>
        <div class="part-actions">
          <a class="button" href="<?= $attr($admin . '/parts/edit/' . $p['id']) ?>">✎ Szerkesztés élőben</a>
          <?php if ($multi && !in_array($p['kind'], ['sidebar', 'mega'], true) && $p['lang'] === ''): $missing = array_diff(array_keys(\Flow\I18n\Languages::all()), [\Flow\I18n\Languages::default()], $have[$p['kind']] ?? []); ?>
            <?php if ($missing): ?>
            <form method="post" action="<?= $attr($admin . '/parts/translate') ?>" class="part-tr">
              <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <select name="lang" aria-label="Nyelv"><?php foreach ($missing as $code): ?><option value="<?= $attr($code) ?>"><?= $e(\Flow\I18n\Languages::all()[$code]) ?></option><?php endforeach ?></select>
              <button type="submit" class="secondary small-btn">+ nyelvi változat</button>
            </form>
            <?php endif ?>
          <?php endif ?>
          <?php if (in_array($p['kind'], ['sidebar', 'mega'], true) || $p['lang'] !== ''): ?>
            <form method="post" action="<?= $attr($admin . '/parts/delete') ?>" class="js-confirm" data-confirm="Biztosan törlöd: <?= $attr($p['name']) ?>?">
              <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="danger-btn small-btn">Törlés</button>
            </form>
          <?php endif ?>
        </div>
      </div>
    <?php endforeach ?>
    <form class="card part-card part-new" method="post" action="<?= $attr($admin . '/parts/sidebar') ?>">
      <?= Csrf::field() ?>
      <div class="part-thumb part-thumb--new" aria-hidden="true"><span></span></div>
      <div><h2>Új oldalsáv</h2><label>Név<input name="name" maxlength="120" placeholder="pl. Blog oldalsáv" required></label></div>
      <div class="part-actions"><button type="submit">+ Létrehozás</button></div>
    </form>
    <form class="card part-card part-new part-new--mega" method="post" action="<?= $attr($admin . '/parts/mega') ?>">
      <?= Csrf::field() ?>
      <div class="part-thumb part-thumb--new" aria-hidden="true"><span></span></div>
      <div><h2>Új mega menü panel</h2><label>Név<input name="name" maxlength="120" placeholder="pl. Szolgáltatások panel" required></label>
        <p class="muted small">Széles, többoszlopos legördülő egy főmenüponthoz: képek, ikonok, gombok, akár egy kiemelt ajánlat is.</p></div>
      <div class="part-actions"><button type="submit">+ Létrehozás</button></div>
    </form>
  </div>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
