<?php
/** @var callable $e @var callable $attr @var callable $asset @var callable $hasAsset @var View $view @var string $admin @var list<array> $themes @var string $active @var array $usage @var array $installed @var bool $chromeOn @var array $info @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf; use Flow\Theme\ThemeManager;
// a kártyák mintaképe a téma saját változóival (CSP: nonce-os <style>, nincs inline style attribútum)
$css = '';
foreach ($themes as $t) {
    $v = ThemeManager::vars($t['tokens'], $installed);
    $css .= '.thc-' . $t['id'] . '{';
    foreach ($v as $k => $val) $css .= '--p' . substr($k, 1) . ':' . $val . ';';
    $css .= "}\n";
}
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Témák', 'extraCss' => $hasAsset('/fonts/fonts.css') ? ['/fonts/fonts.css'] : []]) ?>
<style nonce="<?= $attr($nonce) ?>"><?= $css ?></style>
<main class="wrap themes-page">
  <div class="th-top">
    <div>
      <h1>Témák</h1>
      <p class="muted">A téma a weboldal egészének színeit, betűit, címsorait, gombjait, fejlécét és láblécét adja. Egy kattintással cserélhető; egy-egy oldal a szerkesztő <b>Oldal</b> fülén saját témát is kaphat. A beépített témákról másolatot készítve saját témát szerkeszthetsz, és ki is exportálhatod.</p>
    </div>
    <details class="th-import card">
      <summary>⇪ Téma importálása</summary>
      <form method="post" action="<?= $attr($admin . '/themes/import') ?>" enctype="multipart/form-data">
        <?= Csrf::field() ?>
        <label>Témafájl (.json) <input type="file" name="file" accept=".json,application/json"></label>
        <label>…vagy illeszd be a tartalmát <textarea name="json" rows="3" class="mono" placeholder='{"flowcms_theme": 1, …}'></textarea></label>
        <button type="submit">Importálás</button>
      </form>
    </details>
  </div>

  <section class="card th-chrome-card">
    <div class="th-chrome-row">
      <p class="muted small">A kiválasztott téma <b>mindent</b> megad: színeket, betűket, elemeket, a fejléc és a lábléc elrendezését és a menü stílusát. Utólag minden szerkeszthető: a fejléc és a lábléc az <a href="<?= $attr($admin . '/parts') ?>">Elrendezés</a> oldalon (a téma stílusával, elemként), a téma színei, elrendezése és menüstílusa a téma <b>Szerkesztés</b> gombjával, a menüpontok a <a href="<?= $attr($admin . '/menus') ?>">Menük</a> oldalon.<?php if (!$chromeOn): ?> <b>Most saját összeállítású fejléc és lábléc látszik.</b><?php endif ?></p>
      <?php if (!$chromeOn): ?><form method="post" action="<?= $attr($admin . '/themes/chrome') ?>"><?= Csrf::field() ?><input type="hidden" name="chrome" value="1"><button type="submit" class="small-btn">A téma fejlécének és láblécének használata</button></form><?php endif ?>
    </div>
    <details>
      <summary>Alapadatok a fejléchez és a lábléchez (elérhetőségek, bemutatkozás, gomb)</summary>
      <form method="post" action="<?= $attr($admin . '/themes/chrome') ?>">
        <?= Csrf::field() ?><input type="hidden" name="info" value="1">
        <div class="th-chrome-grid">
          <?php foreach (['tagline' => 'Szlogen (felső sáv, lábléc)', 'phone' => 'Telefon', 'email' => 'E-mail', 'address' => 'Cím', 'hours' => 'Nyitvatartás', 'btn' => 'Fejléc gombjának felirata', 'btnUrl' => 'A gomb hivatkozása', 'ctaTitle' => 'A lábléc felhívásának címe'] as $k => $label): ?>
            <label><?= $e($label) ?> <input name="ti[<?= $attr($k) ?>]" value="<?= $attr($info[$k] ?? '') ?>" maxlength="<?= \Flow\Theme\ThemeChrome::INFO[$k] ?>"></label>
          <?php endforeach ?>
          <label class="wide">Rövid bemutatkozás (lábléc) <textarea name="ti[about]" rows="2" maxlength="300"><?= $e($info['about'] ?? '') ?></textarea></label>
        </div>
        <p class="muted small">Ezeket a Téma fejléc és Téma lábléc elem használja, ha a saját mezője üres. Ami sehol nincs megadva, az nem jelenik meg. A témák fejléc-elrendezése (klasszikus, gombos, középre zárt, felső sávos, hírportál, középső menüs) és lábléce (egysoros, középre zárt, oszlopos, felhívásos) a témaszerkesztőben állítható.</p>
        <button type="submit" class="small-btn">Mentés</button>
      </form>
    </details>
  </section>

  <div class="th-grid">
    <?php foreach ($themes as $t): $on = $t['id'] === $active; $n = $usage[$t['id']] ?? 0; ?>
      <article class="th-card<?= $on ? ' is-active' : '' ?>">
        <?php $tk = $t['tokens']; $mc = 'thm-hd-' . $tk['hdStyle'] . ' thm-ft-' . $tk['ftStyle'] . ' thm-fx-' . $tk['mEffect'] . ($tk['bgImg'] !== '' ? ' thm-bg-' . $tk['bgMode'] : '') . ($tk['hdImg'] !== '' ? ' thm-hd-img' : '') . ($tk['ftImg'] !== '' ? ' thm-ft-img' : ''); ?>
        <a class="th-mock-link" href="<?= $attr($admin . '/themes/view/' . $t['id']) ?>" tabindex="-1" aria-hidden="true" title="Előnézet"><div class="th-mock thc-<?= $attr($t['id']) ?> <?= $attr($mc) ?>">
          <div class="thm-head"><i class="thm-logo"></i><span class="on"></span><span></span><span></span></div>
          <div class="thm-body">
            <b class="thm-h">Aa</b>
            <p class="thm-p">Gyors oldalak, <u>szép</u> betűkkel.</p>
            <div class="thm-row"><span class="thm-btn">Gomb</span><span class="thm-btn2">Másik</span></div>
            <div class="thm-box"><i></i><i></i></div>
          </div>
          <div class="thm-foot"><span></span><span></span></div>
        </div></a>
        <div class="th-info">
          <h2><?= $e($t['name']) ?><?php if ($on): ?> <span class="badge badge--ok">Aktív</span><?php endif ?><?php if ($t['preset']): ?> <span class="badge">Beépített</span><?php endif ?></h2>
          <?php if ($t['desc'] !== ''): ?><p class="muted small"><?= $e($t['desc']) ?></p><?php endif ?>
          <?php if ($n): ?><p class="muted small"><?= $n ?> oldal használja saját témaként.</p><?php endif ?>
          <div class="th-actions">
            <?php if (!$on): ?>
              <form method="post" action="<?= $attr($admin . '/themes/activate') ?>"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= $attr($t['id']) ?>"><button type="submit" class="small-btn">Bekapcsolás</button></form>
            <?php endif ?>
            <a class="button secondary small-btn" href="<?= $attr($admin . '/themes/view/' . $t['id']) ?>" title="Megtekintés mintaoldalakon és a weboldal saját oldalain, bekapcsolás nélkül">Előnézet</a>
            <a class="button secondary small-btn" href="<?= $attr($admin . '/themes/edit/' . $t['id']) ?>"><?= $t['preset'] ? 'Másolat szerkesztése' : 'Szerkesztés' ?></a>
            <?php if (!$t['preset']): ?>
              <form method="post" action="<?= $attr($admin . '/themes/duplicate') ?>"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= $attr($t['id']) ?>"><button type="submit" class="secondary small-btn">Másolat</button></form>
            <?php endif ?>
            <a class="button secondary small-btn" href="<?= $attr($admin . '/themes/export/' . $t['id']) ?>" download>Exportálás</a>
            <?php if (!$t['preset']): ?>
              <form method="post" action="<?= $attr($admin . '/themes/delete') ?>" class="js-confirm" data-confirm-danger="1" data-confirm-title="Téma törlése" data-confirm-ok="Törlés" data-confirm="Biztosan törlöd a(z) „<?= $attr($t['name']) ?>” témát?<?= $n ? ' ' . $n . ' oldal az aktív témára vált.' : '' ?>"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= $attr($t['id']) ?>"><button type="submit" class="secondary small-btn th-del">Törlés</button></form>
            <?php endif ?>
          </div>
        </div>
      </article>
    <?php endforeach ?>
  </div>
  <p class="muted small">Tipp: a weboldal szélességét, a dobozos elrendezést és a hátteret a <a href="<?= $attr($admin . '/site') ?>">Weboldal</a> oldalon, a fejléc és a lábléc tartalmát az <a href="<?= $attr($admin . '/parts') ?>">Elrendezés</a> oldalon állítod. Ott megadott színek felülírják a témáét.</p>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
