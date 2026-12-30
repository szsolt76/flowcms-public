<?php
/** @var callable $e @var callable $attr @var callable $asset @var callable $hasAsset @var View $view @var string $admin @var array $menus @var ?array $current @var array $locations @var ?array $config @var string $siteName @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
$css = ['/assets/menu.css'];
if ($hasAsset('/fonts/fonts.css')) $css[] = '/fonts/fonts.css';
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Menük', 'extraCss' => $css]) ?>
<main class="wrap wrap--wide">
  <div class="heading-row"><h1>Menük</h1></div>

  <div class="menu-list" role="list">
    <?php foreach ($menus as $m): ?>
      <a role="listitem" class="menu-chip<?= $current && $current['id'] === $m['id'] ? ' on' : '' ?>" href="<?= $attr($admin . '/menus?menu=' . $m['id']) ?>">
        <b><?= $e($m['name']) ?></b>
        <small><?php if (\Flow\I18n\Languages::enabled()): ?><span class="lang-badge"><?= $e(strtoupper($m['lang'] !== '' ? $m['lang'] : 'minden')) ?></span> <?php endif ?><?= $m['location'] !== '' ? $e(explode(' (', $locations[$m['location']] ?? '')[0]) : 'blokkként' ?> · <?= (int)$m['count'] ?> pont</small>
      </a>
    <?php endforeach ?>
    <form class="menu-new" method="post" action="<?= $attr($admin . '/menus/create') ?>">
      <?= Csrf::field() ?>
      <input name="name" maxlength="120" placeholder="Új menü neve…" required aria-label="Új menü neve">
      <button type="submit" class="secondary">+ Új menü</button>
    </form>
  </div>

  <?php if ($current === null): ?>
    <div class="card menu-empty-state">
      <h2>Még nincs menüd</h2>
      <p class="muted">Hozz létre annyi menüt, amennyit szeretnél (pl. „Fő menü”, „Lábléc”, „Szolgáltatások oldalsáv”). Mindegyiknek saját stílusa lehet,
        és megjelenhet a fejlécben, a láblécben, vagy a <b>Menü</b> blokkal bárhol az oldalakon.</p>
    </div>
  <?php else: ?>
  <form id="menu-form" method="post" action="<?= $attr($admin . '/menus/save') ?>">
    <?= Csrf::field() ?>
    <input type="hidden" name="id" value="<?= (int)$current['id'] ?>">
    <input type="hidden" name="items" id="menu-items">
    <input type="hidden" name="style" id="menu-style">
    <div class="card menu-head">
      <label>Menü neve<input name="name" maxlength="120" required value="<?= $attr($current['name']) ?>"></label>
      <label>Megjelenítési hely
        <select name="location" id="menu-location">
          <option value="">Csak blokkként (az oldalszerkesztő „Menü” elemével bárhová)</option>
          <?php foreach ($locations as $key => $label): ?>
            <option value="<?= $attr($key) ?>" <?= $current['location'] === $key ? 'selected' : '' ?>><?= $e($label) ?></option>
          <?php endforeach ?>
        </select>
      </label>
      <?php if (\Flow\I18n\Languages::enabled()): ?>
      <label>Nyelv
        <select name="lang">
          <option value="">Alapnyelv (<?= $e(\Flow\I18n\Languages::all()[\Flow\I18n\Languages::default()]) ?>) – és tartalék, ha egy nyelvnek nincs saját menüje</option>
          <?php foreach (\Flow\I18n\Languages::all() as $code => $lname): if ($code === \Flow\I18n\Languages::default()) continue; ?>
            <option value="<?= $attr($code) ?>" <?= ($current['lang'] ?? '') === $code ? 'selected' : '' ?>><?= $e($lname) ?></option>
          <?php endforeach ?>
        </select>
      </label>
      <?php endif ?>
      <div class="menu-head-actions">
        <span class="muted small" id="menu-dirty" hidden>Nem mentett változások</span>
        <button type="submit">Menü mentése</button>
      </div>
    </div>
    <p class="muted small menu-loc-hint">A fejlécben és a láblécben egyszerre egy menü lehet – ha ide teszed ezt, a korábbi onnan lekerül (blokkként továbbra is használható).
      A <b>Menü</b> blokkal bármelyik menü bármelyik oldalon, akár többször is megjeleníthető.</p>
  </form>

  <section class="card menu-preview-card" aria-label="Élő előnézet">
    <div class="menu-preview-bar">
      <b>Élő előnézet</b>
      <div class="seg" role="group" aria-label="Háttér">
        <button type="button" data-bg="light" class="on">Világos</button><button type="button" data-bg="dark">Sötét</button>
      </div>
      <div class="seg" role="group" aria-label="Állapot">
        <button type="button" data-state="" class="on" title="Vidd az egeret a menüpontok fölé">Normál</button>
        <button type="button" data-state="hover">Hover</button>
        <button type="button" data-state="active">Aktív oldal</button>
        <button type="button" data-state="open">Almenü nyitva</button>
      </div>
    </div>
    <div class="menu-preview" id="menu-preview" data-site="<?= $attr($siteName) ?>"></div>
  </section>

  <div class="menu-editor">
    <aside class="menu-side">
      <nav class="tabs" role="tablist">
        <button type="button" role="tab" data-tab="add" class="on">Menüpontok</button>
        <button type="button" role="tab" data-tab="style">Stílus</button>
      </nav>
      <div id="menu-add" data-pane="add"></div>
      <div id="menu-styles" data-pane="style" hidden></div>
    </aside>
    <section class="card menu-structure">
      <h2>Szerkezet</h2>
      <p class="muted small">Húzd a menüpontokat a sorrend megváltoztatásához. Jobbra húzva (vagy a → gombbal) az előző pont <b>almenüjébe</b> kerül; legfeljebb <?= (int)$config['maxDepth'] ?> szint.
        <b>Mega menü:</b> a főmenüpontok sorában a <b>▦ Mega menü</b> gombbal kapcsolhatod be (oszlopok az almenüből, vagy a Megjelenés oldalon épített saját panel).</p>
      <ol class="menu-tree" id="menu-tree"></ol>
      <form method="post" action="<?= $attr($admin . '/menus/delete') ?>" class="js-confirm menu-delete" data-confirm="Biztosan törlöd a(z) „<?= $attr($current['name']) ?>” menüt?">
        <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$current['id'] ?>">
        <button class="danger-btn small-btn">Menü törlése</button>
      </form>
    </section>
  </div>
  <script type="application/json" id="menu-config"><?= json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
  <script src="<?= $asset('/assets/color.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
  <script src="<?= $asset('/assets/menus.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
  <?php endif ?>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
