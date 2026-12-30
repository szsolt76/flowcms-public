<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $ov @var array $o @var bool $zip @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Http\Controllers\Admin\CleanupController; use Flow\Maintenance\Cleanup; use Flow\Security\Csrf;
$date = static fn(?int $t) => $t ? date('Y. m. d.', $t) : '–';
$num = static fn(int $n) => number_format($n, 0, ',', ' ');
$days = static function (string $name, array $opts = Cleanup::DAYS, int $sel = 0) use ($attr, $e): string {
    $h = '<select name="' . $attr($name) . '">';
    foreach ($opts as $v => $l) $h .= '<option value="' . (int)$v . '"' . ((int)$v === $sel ? ' selected' : '') . '>' . $e($l) . '</option>';
    return $h . '</select>';
};
// „előtte mentés” jelölő minden törlő űrlapon (ha van zip)
$pre = $zip ? '<label class="radio cl-pre"><input type="checkbox" name="backup" value="1" checked> <span>Előtte biztonsági mentés</span></label>' : '';
$rev = $ov['revisions'];
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Adatbázis tisztítása']) ?>
<main class="wrap cleanup-page">
  <h1>Adatbázis tisztítása</h1>
  <p class="muted">Itt törölheted a feleslegesen felgyűlt adatokat. Az oldalak, bejegyzések, beállítások és a médiatár <b>nem</b> érintettek. A törlés nem vonható vissza, ezért alapból előtte biztonsági mentés készül.</p>

  <div class="stat-tiles cl-tiles">
    <div class="card stat-tile"><span>Adatbázis mérete</span><b><?= $ov['size'] !== null ? $e(CleanupController::size($ov['size'])) : '–' ?></b></div>
    <div class="card stat-tile"><span>Előzmények</span><b><?= $num($rev['total']) ?></b></div>
    <div class="card stat-tile"><span>Űrlap-bejegyzések</span><b><?= $num($ov['entries']) ?></b></div>
    <div class="card stat-tile"><span>Látogatási napló</span><b><?= $num($ov['visits']['total']) ?></b></div>
  </div>

  <div class="cl-grid">
    <section class="card cl-card">
      <h2>Előzmények</h2>
      <p class="muted small">Minden mentés eltárol egy korábbi változatot (Szerkesztő → Előzmények). <?= $num($rev['total']) ?> változat, <?= $num($rev['contents']) ?> oldalhoz/bejegyzéshez<?= $rev['orphans'] ? ', ebből ' . $num($rev['orphans']) . ' már törölt tartalomé' : '' ?>. Legrégebbi: <?= $e($date($rev['oldest'])) ?></p>
      <form method="post" action="<?= $attr($admin . '/cleanup/run') ?>" class="js-confirm cl-form" data-confirm="Biztosan törlöd a kiválasztott előzményeket? Az oldalak jelenlegi állapota megmarad, de a törölt változatokra nem tudsz visszaállni." data-busy="Törlés…">
        <?= Csrf::field() ?><input type="hidden" name="what" value="revisions">
        <label class="radio"><input type="radio" name="mode" value="keep" checked> <span>Oldalanként csak a legutóbbi <select name="keep"><?php foreach ([1, 3, 5, 10, 20] as $k): ?><option value="<?= $k ?>"<?= $k === 5 ? ' selected' : '' ?>><?= $k ?></option><?php endforeach ?></select> változat maradjon</span></label>
        <label class="radio"><input type="radio" name="mode" value="older"> <span>Törlés: <?= $days('days', array_diff_key(Cleanup::DAYS, [0 => 1])) ?></span></label>
        <label class="radio"><input type="radio" name="mode" value="all"> <span>Az összes előzmény törlése</span></label>
        <div class="cl-actions"><?= $pre ?><button type="submit" class="danger-btn"<?= $rev['total'] ? '' : ' disabled' ?>>Előzmények törlése</button></div>
      </form>
    </section>

    <section class="card cl-card">
      <h2>Űrlapok beérkezett adatai</h2>
      <?php if (!$ov['forms']): ?>
        <p class="muted small">Még nincs űrlap.</p>
      <?php else: ?>
        <table class="cl-table">
          <thead><tr><th>Űrlap</th><th>Bejegyzés</th><th>Olvasott</th><th>Legrégebbi</th></tr></thead>
          <tbody><?php foreach ($ov['forms'] as $f): ?>
            <tr><td><?= $e($f['name']) ?></td><td><?= $num($f['total']) ?></td><td><?= $num($f['seen']) ?></td><td><?= $e($date($f['oldest'])) ?></td></tr>
          <?php endforeach ?></tbody>
        </table>
        <form method="post" action="<?= $attr($admin . '/cleanup/run') ?>" class="js-confirm cl-form" data-confirm="Biztosan törlöd a kiválasztott űrlap-bejegyzéseket? Ha kellenek, előbb töltsd le őket CSV-ben az Űrlapok oldalon." data-busy="Törlés…">
          <?= Csrf::field() ?><input type="hidden" name="what" value="entries">
          <div class="cl-row">
            <label>Űrlap<select name="form"><option value="0">Minden űrlap</option><?php foreach ($ov['forms'] as $f): ?><option value="<?= (int)$f['id'] ?>"><?= $e($f['name']) ?> (<?= $num($f['total']) ?>)</option><?php endforeach ?></select></label>
            <label>Mit?<?= $days('days') ?></label>
          </div>
          <label class="radio"><input type="checkbox" name="onlyRead" value="1"> <span>Csak a már elolvasottakat</span></label>
          <div class="cl-actions"><?= $pre ?><button type="submit" class="danger-btn"<?= $ov['entries'] ? '' : ' disabled' ?>>Bejegyzések törlése</button></div>
        </form>
      <?php endif ?>
    </section>

    <section class="card cl-card">
      <h2>Látogatási napló</h2>
      <p class="muted small">A Statisztika oldal részletes adatai (oldalak, források, eszközök). <?= $num($ov['visits']['total']) ?> sor, legrégebbi: <?= $e($date($ov['visits']['oldest'])) ?> Az összesített számlálók (Számláló elem) megmaradnak.</p>
      <form method="post" action="<?= $attr($admin . '/cleanup/run') ?>" class="js-confirm cl-form" data-confirm="Biztosan törlöd a látogatási napló kiválasztott részét? A statisztika grafikonjai ezekre a napokra üresek lesznek." data-busy="Törlés…">
        <?= Csrf::field() ?><input type="hidden" name="what" value="visits">
        <label>Mit?<?= $days('days', Cleanup::DAYS, 365) ?></label>
        <div class="cl-actions"><?= $pre ?><button type="submit" class="danger-btn"<?= $ov['visits']['total'] ? '' : ' disabled' ?>>Napló törlése</button></div>
      </form>
    </section>

    <section class="card cl-card">
      <h2>Süti-hozzájárulási napló</h2>
      <p class="muted small">A látogatók süti-döntéseinek naplója. <?= $num($ov['consent']['total']) ?> sor, legrégebbi: <?= $e($date($ov['consent']['oldest'])) ?> Tipp: a hozzájárulás igazolásához érdemes legalább egy évig megőrizni.</p>
      <form method="post" action="<?= $attr($admin . '/cleanup/run') ?>" class="js-confirm cl-form" data-confirm="Biztosan törlöd a süti-hozzájárulási napló kiválasztott részét?" data-busy="Törlés…">
        <?= Csrf::field() ?><input type="hidden" name="what" value="consent">
        <label>Mit?<?= $days('days', Cleanup::DAYS, 365) ?></label>
        <div class="cl-actions"><?= $pre ?><button type="submit" class="danger-btn"<?= $ov['consent']['total'] ? '' : ' disabled' ?>>Napló törlése</button></div>
      </form>
    </section>

    <section class="card cl-card">
      <h2>Technikai maradékok</h2>
      <p class="muted small">Lejárt e-mail-megerősítő és jelszó-visszaállító linkek (<?= $num($ov['junk']['tokens']) ?>), valamint egy napnál régebbi belépési kísérletek (<?= $num($ov['junk']['attempts']) ?>). Biztonságosan törölhetők.</p>
      <form method="post" action="<?= $attr($admin . '/cleanup/run') ?>" class="cl-form" data-busy="Törlés…">
        <?= Csrf::field() ?><input type="hidden" name="what" value="junk">
        <div class="cl-actions"><button type="submit" class="secondary"<?= array_sum($ov['junk']) ? '' : ' disabled' ?>>Maradékok törlése</button></div>
      </form>
    </section>

    <section class="card cl-card">
      <h2>Tömörítés</h2>
      <p class="muted small">Törlés után az adatbázis fájl mérete nem csökken magától. A tömörítés visszaadja a felszabadult helyet és rendezi a táblákat. Nagy adatbázisnál pár másodpercig tarthat.</p>
      <form method="post" action="<?= $attr($admin . '/cleanup/run') ?>" class="cl-form" data-busy="Tömörítés…">
        <?= Csrf::field() ?><input type="hidden" name="what" value="optimize">
        <div class="cl-actions"><button type="submit" class="secondary">Adatbázis tömörítése</button></div>
      </form>
    </section>
  </div>

  <section class="card cl-card cl-auto">
    <h2>Automatikus takarítás</h2>
    <p class="muted small">Naponta egyszer fut (a látogatások vagy az ütemezett feladat indítják). Mentés előtte nem készül, ezért óvatosan állítsd be.</p>
    <form method="post" action="<?= $attr($admin . '/cleanup/save') ?>" class="cl-form">
      <?= Csrf::field() ?>
      <div class="cl-row cl-row--4">
        <label>Előzmények oldalanként<?= $days('keepRevisions', Cleanup::KEEP, $o['keepRevisions']) ?><small class="muted">Mentéskor a régebbiek törlődnek.</small></label>
        <label>Űrlap-bejegyzések törlése<?= $days('formsDays', Cleanup::AUTO_DAYS, $o['formsDays']) ?></label>
        <label>Látogatási napló törlése<?= $days('statsDays', Cleanup::AUTO_DAYS, $o['statsDays']) ?></label>
        <label>Süti-napló törlése<?= $days('consentDays', Cleanup::AUTO_DAYS, $o['consentDays']) ?></label>
      </div>
      <div class="cl-actions"><?php if ($o['last']): ?><span class="muted small">Legutóbb: <?= $e(date('Y. m. d. H:i', $o['last'])) ?></span><?php endif ?><button type="submit">Mentés</button></div>
    </form>
  </section>

  <section class="card cl-card fr-card" id="gyari-visszaallitas">
    <h2>Gyári visszaállítás</h2>
    <p>A teljes weboldalt visszaállítja egy <b>friss telepítés állapotára</b>. Törlődik minden: <?= $num($reset['pages']) ?> oldal, <?= $num($reset['posts']) ?> bejegyzés, <?= $num($reset['menus']) ?> menü, <?= $num($reset['forms']) ?> űrlap, <?= $num(max(0, $reset['users'] - 1)) ?> másik felhasználó, a médiatár és a letöltött betűtípusok (<?= $num($reset['files']) ?> fájl), a fejléc, lábléc, témák, nyelvek, statisztika és minden beállítás.</p>
    <ul class="fr-keep muted small">
      <li><b>Megmarad:</b> a te adminisztrátori fiókod (e-mail, jelszó), a szerver beállításai (config.php), a biztonsági mentések és a mentési beállítások.</li>
      <li><b>Előtte mindig teljes mentés készül</b> (adatbázis, médiatár, betűtípusok, config) – ebből a Biztonsági mentés oldalon bármikor visszaállíthatod az egészet.</li>
    </ul>
    <?php if (!$zip): ?>
      <p class="notice error">A szerveren nincs ZIP támogatás (PHP zip kiterjesztés), ezért nem készülhet mentés – a gyári visszaállítás nem indítható.</p>
    <?php else: ?>
    <form method="post" action="<?= $attr($admin . '/cleanup/factory-reset') ?>" class="js-confirm cl-form fr-form" data-confirm-danger="1" data-confirm-title="Gyári visszaállítás" data-confirm-ok="Igen, mindent visszaállítok"
          data-confirm="Utolsó figyelmeztetés: a weboldal minden tartalma és beállítása törlődik, és olyan lesz, mint egy új telepítés. Előtte teljes biztonsági mentés készül. Folytatod?" data-busy="Mentés és visszaállítás…">
      <?= Csrf::field() ?>
      <label class="radio"><input type="checkbox" name="keepName" value="1" checked> <span>A weboldal neve maradjon meg („<?= $e($siteName) ?>”)</span></label>
      <div class="cl-row">
        <label><span>Megerősítésként írd be: <b><?= $e(\Flow\Maintenance\FactoryReset::PHRASE) ?></b></span>
          <input name="phrase" autocomplete="off" spellcheck="false" data-phrase="<?= $attr(\Flow\Maintenance\FactoryReset::PHRASE) ?>" required></label>
        <label><span>A jelszavad</span>
          <input type="password" name="password" autocomplete="current-password" required></label>
      </div>
      <div class="cl-actions"><button type="submit" class="danger-btn" data-phrase-btn disabled>Gyári visszaállítás</button></div>
    </form>
    <?php endif ?>
  </section>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
