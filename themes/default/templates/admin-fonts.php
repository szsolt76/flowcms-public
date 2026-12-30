<?php
/** @var callable $e @var callable $attr @var callable $asset @var callable $hasAsset @var View $view @var string $admin @var array $fonts @var array $suggestions @var array $weights @var array $fallbacks @var bool $canDownload @var string $version @var string $nonce */
use Flow\Core\View; use Flow\Security\Csrf;
$weightNames = [100 => 'Hajszálvékony', 200 => 'Extra vékony', 300 => 'Vékony', 400 => 'Normál', 500 => 'Közepes', 600 => 'Félkövér', 700 => 'Kövér', 800 => 'Extra kövér', 900 => 'Fekete'];
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Betűtípusok', 'extraCss' => $hasAsset('/fonts/fonts.css') ? ['/fonts/fonts.css'] : []]) ?>
<main class="wrap">
  <h1>Betűtípusok</h1>
  <p class="muted">A Google Fonts betűtípusai letöltődnek a saját szerveredre, és onnan töltődnek be. Az oldalad látogatói így semmilyen kérést nem küldenek a Google felé:
     gyorsabb betöltés, nincs külső süti vagy IP-cím-továbbítás (GDPR), és a biztonsági beállítások is szigorúak maradhatnak.
     Csak a latin és közép-európai (ő, ű) karakterkészlet töltődik le.</p>

  <form class="card font-form" method="post" action="<?= $attr($admin . '/fonts/install') ?>" data-busy="Letöltés folyamatban…">
    <?= Csrf::field() ?>
    <h2>Új betűtípus letöltése</h2>
    <?php if (!$canDownload): ?><p class="flash flash--error">A letöltéshez a PHP curl kiterjesztése szükséges (pl. <code>sudo apt install php-curl</code>).</p><?php endif ?>
    <label>Betűtípus neve <small class="muted">(pontosan úgy, ahogy a <a href="https://fonts.google.com" target="_blank" rel="noopener noreferrer">fonts.google.com</a> oldalon szerepel)</small>
      <input name="family" required maxlength="60" list="font-suggestions" placeholder="pl. Open Sans" pattern="[A-Za-z0-9][A-Za-z0-9 ]*" autocomplete="off"></label>
    <datalist id="font-suggestions">
      <?php foreach ($suggestions as [$name]): ?><option value="<?= $attr($name) ?>"></option><?php endforeach ?>
    </datalist>
    <fieldset>
      <legend>Vastagságok</legend>
      <div class="font-weights">
        <?php foreach ($weights as $w): ?>
          <label class="radio"><input type="checkbox" name="weights[]" value="<?= (int)$w ?>" <?= in_array($w, [400, 700], true) ? 'checked' : '' ?>> <?= (int)$w ?> <small class="muted"><?= $e($weightNames[$w] ?? '') ?></small></label>
        <?php endforeach ?>
      </div>
      <label class="radio"><input type="checkbox" name="italic" value="1"> Dőlt változatok is</label>
      <p class="muted small">Tipp: csak azokat a vastagságokat töltsd le, amelyeket használsz – minden változat külön fájl, ami lassíthatja a betöltést. A nem létező vastagságokat a rendszer kihagyja.</p>
    </fieldset>
    <label>Tartalék betűtípus <small class="muted">(amíg betöltődik, vagy ha nem tölthető be)</small>
      <select name="fallback">
        <?php foreach ($fallbacks as $k => $label): ?><option value="<?= $attr($k) ?>"><?= $e($label) ?></option><?php endforeach ?>
      </select></label>
    <button type="submit" <?= $canDownload ? '' : 'disabled' ?>>⬇ Letöltés</button>
  </form>

  <h2>Letöltött betűtípusok</h2>
  <?php if (!$fonts): ?>
    <p class="muted">Még nincs letöltött betűtípus. A beépített rendszer-betűkészletek (talpatlan, talpas, írógép) mindig választhatók.</p>
  <?php else: ?>
    <div class="font-list">
      <?php foreach ($fonts as $f): ?>
        <div class="card font-item">
          <div class="font-sample ff-<?= $attr($f['slug']) ?>">Árvíztűrő tükörfúrógép – <?= $e($f['family']) ?></div>
          <div class="font-meta muted small">
            <?= $e($f['family']) ?> · <?= $e(implode(', ', array_map(static fn($v) => str_ends_with($v, 'i') ? rtrim($v, 'i') . ' dőlt' : $v, $f['variants']))) ?>
            · <?= count(array_unique(array_column($f['faces'], 'file'))) ?> fájl
          </div>
          <form method="post" action="<?= $attr($admin . '/fonts/remove') ?>" class="js-confirm" data-confirm="Biztosan törlöd: <?= $attr($f['family']) ?>?">
            <?= Csrf::field() ?><input type="hidden" name="slug" value="<?= $attr($f['slug']) ?>">
            <button class="danger-btn small-btn">Törlés</button>
          </form>
        </div>
      <?php endforeach ?>
    </div>
  <?php endif ?>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
