<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $o @var bool $hasPass @var array $list @var string $cronUrl @var string $nonce @var bool $zip @var int $chunk @var string $version */
use Flow\Backup\BackupManager; use Flow\Core\View; use Flow\Security\Csrf;
$date = static fn(int $t) => date('Y. m. d. H:i', $t);
$size = static function (int $b): string {
    foreach (['B', 'KB', 'MB', 'GB'] as $u) { if ($b < 1024 || $u === 'GB') return ($u === 'B' ? $b : number_format($b, 1, ',', ' ')) . ' ' . $u; $b /= 1024; }
    return '';
};
$isAdmin = isset($me) && $me->isAdmin();
$d = $o['dav'];
$last = $o['last'];
$partNames = ['db' => 'Adatbázis (oldalak, beállítások, felhasználók)', 'uploads' => 'Feltöltött fájlok (médiatár)', 'fonts' => 'Letöltött betűtípusok', 'config' => 'Beállításfájl (config.php – adatbázis-jelszót tartalmaz!)'];
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Biztonsági mentés']) ?>
<main class="wrap backup-page">
  <h1>Biztonsági mentés</h1>
  <?php if (!$zip): ?><p class="update-warn">⚠ A szerveren nincs PHP zip kiterjesztés, ezért mentés nem készíthető. Kérd a tárhelyszolgáltatót, hogy kapcsolja be.</p><?php endif ?>

  <div class="card backup-now">
    <div class="backup-now-head">
      <div>
        <h2>Mentés most</h2>
        <p class="muted small">A mentés egyetlen ZIP fájl, amely a beállított részeket tartalmazza.</p>
      </div>
      <div class="update-actions">
        <form method="post" action="<?= $attr($admin . '/backup/run') ?>" data-busy="Mentés készül…"><?= Csrf::field() ?>
          <button type="submit"<?= $zip ? '' : ' disabled' ?>>⤓ Mentés most</button></form>
        <?php if ($d['enabled']): ?>
          <form method="post" action="<?= $attr($admin . '/backup/run') ?>" data-busy="Mentés és feltöltés…"><?= Csrf::field() ?><input type="hidden" name="dav" value="1">
            <button type="submit" class="secondary"<?= $zip ? '' : ' disabled' ?>>☁ Mentés + feltöltés WebDAV-ra</button></form>
        <?php endif ?>
      </div>
    </div>
    <?php if ($last): ?>
      <p class="<?= $last['ok'] ? 'update-done' : 'update-warn' ?>">Utolsó mentés (<?= $e((string)($last['kind'] ?? '')) ?>, <?= $e($date((int)$last['ts'])) ?>): <?= $e((string)$last['msg']) ?></p>
    <?php endif ?>

    <h3>Helyi mentések <span class="muted small">(storage/site-backups – kívülről nem elérhető)</span></h3>
    <?php if (!$list): ?><p class="muted">Még nincs mentés.</p><?php else: ?>
      <ul class="backup-list">
        <?php foreach ($list as $b): ?>
          <li>
            <div><b><?= $e($date($b['created'])) ?></b><span class="muted small"><?= $e($b['name']) ?> · <?= $e($size($b['size'])) ?></span></div>
            <div class="backup-row-actions">
              <a class="button secondary small-btn" href="<?= $attr($admin . '/backup/download?f=' . rawurlencode($b['name'])) ?>">⤓ Letöltés</a>
              <?php if ($isAdmin): ?><a class="button secondary small-btn" href="<?= $attr($admin . '/backup/restore?f=' . rawurlencode($b['name'])) ?>">↶ Visszaállítás…</a><?php endif ?>
              <form method="post" action="<?= $attr($admin . '/backup/delete') ?>" class="js-confirm" data-confirm-title="Mentés törlése" data-confirm="Törlöd ezt a mentést? (<?= $attr($b['name']) ?>)">
                <?= Csrf::field() ?><input type="hidden" name="f" value="<?= $attr($b['name']) ?>"><button type="submit" class="secondary small-btn danger-text" aria-label="Törlés">✕</button>
              </form>
            </div>
          </li>
        <?php endforeach ?>
      </ul>
    <?php endif ?>
  </div>

  <form method="post" action="<?= $attr($admin . '/backup/save') ?>" class="backup-grid" id="backup-form" data-browse="<?= $attr($admin . '/backup/browse') ?>">
    <?= Csrf::field() ?>
    <div class="card backup-settings">
      <h2>Mit mentsen?</h2>
      <?php foreach ($partNames as $k => $label): ?>
        <label class="radio"><input type="checkbox" name="part_<?= $k ?>" value="1" <?= $o['parts'][$k] ? 'checked' : '' ?>> <span><?= $e($label) ?></span></label>
      <?php endforeach ?>

      <h2>Ütemezés</h2>
      <div class="backup-row">
        <label>Gyakoriság<select name="freq" id="bk-freq"><?php foreach (BackupManager::FREQS as $k => $l): ?><option value="<?= $k ?>"<?= $o['freq'] === $k ? ' selected' : '' ?>><?= $e($l) ?></option><?php endforeach ?></select></label>
        <label class="bk-when" data-for="weekly">Nap<select name="weekday"><?php foreach (BackupManager::DAYS as $k => $l): ?><option value="<?= $k ?>"<?= $o['weekday'] === $k ? ' selected' : '' ?>><?= $e($l) ?></option><?php endforeach ?></select></label>
        <label class="bk-when" data-for="daily weekly monthly">Időpont<select name="hour"><?php for ($h = 0; $h < 24; $h++): ?><option value="<?= $h ?>"<?= $o['hour'] === $h ? ' selected' : '' ?>><?= sprintf('%02d:00', $h) ?></option><?php endfor ?></select></label>
      </div>
      <p class="muted small bk-when" data-for="monthly">Havonta: minden hónap 1-jén.</p>
      <label>Ennyi helyi mentés maradjon meg<input type="number" name="keep_local" min="1" max="100" value="<?= (int)$o['keepLocal'] ?>"></label>
      <?php if ($o['freq'] !== 'off' && $o['next']): ?><p class="muted small">Következő ütemezett mentés: <b><?= $e($date($o['next'])) ?></b></p><?php endif ?>
      <details class="backup-cron">
        <summary>Hogyan indul el az ütemezett mentés?</summary>
        <p class="small">Magától elindul az esedékes időpont utáni első látogatáskor (a látogató ezt nem érzékeli), de megbízhatóbb, ha a tárhelyen beállítasz egy ütemezett feladatot (cron), pl. 15 percenként:</p>
        <code class="backup-code">php <?= $e(dirname(__DIR__, 3)) ?>/bin/cron.php</code>
        <p class="small">Ha a tárhelyen nincs cron, egy külső szolgáltatás (pl. cron-job.org) is hívhatja ezt a titkos címet:</p>
        <code class="backup-code"><?= $e($cronUrl) ?></code>
      </details>
    </div>

    <div class="card backup-dav">
      <h2>WebDAV szerver</h2>
      <p class="muted small">Pl. Nextcloud, ownCloud, Synology vagy bármely WebDAV tárhely. A mentés egy példánya ide is felkerül.</p>
      <label class="radio"><input type="checkbox" name="dav_enabled" value="1" <?= $d['enabled'] ? 'checked' : '' ?>> <span><b>Feltöltés a WebDAV szerverre</b> (az ütemezett mentéseknél is)</span></label>
      <div class="backup-row">
        <label class="grow">Szerver címe<input name="dav_address" id="dav-address" value="<?= $attr($d['address']) ?>" placeholder="https://felho.example.hu/remote.php/dav/files/nev" autocomplete="off"></label>
        <label class="port">Port<input type="number" name="dav_port" id="dav-port" min="0" max="65535" value="<?= $d['port'] ?: '' ?>" placeholder="alap"></label>
      </div>
      <p class="update-warn small" id="dav-http"<?= str_starts_with(strtolower($d['address']), 'http://') ? '' : ' hidden' ?>>⚠ Titkosítatlan (http://) kapcsolat: a jelszó és a mentés is olvashatóan utazik. Ha lehet, használj https-t.</p>
      <div class="backup-row">
        <label class="grow">Felhasználónév<input name="dav_user" id="dav-user" value="<?= $attr($d['user']) ?>" autocomplete="off"></label>
        <label class="grow">Jelszó<input type="password" name="dav_pass" id="dav-pass" autocomplete="new-password" placeholder="<?= $hasPass ? '•••••••• (mentve – üresen hagyva marad)' : '' ?>"></label>
      </div>
      <?php if ($hasPass): ?><label class="radio"><input type="checkbox" name="dav_clear" value="1"> <span>Mentett jelszó törlése</span></label><?php endif ?>
      <p class="muted small">A jelszót titkosítva tároljuk (a kulcs a storage/secret.key fájlban van, nem az adatbázisban). Alkalmazásjelszót érdemes használni.</p>
      <label>Mappa
        <span class="backup-folder">
          <input name="dav_folder" id="dav-folder" value="<?= $attr($d['folder'] ?: '/') ?>" placeholder="/">
          <button type="button" class="secondary" id="dav-browse">📁 Tallózás…</button>
        </span>
      </label>
      <label>Ennyi mentés maradjon meg a WebDAV-on<input type="number" name="dav_keep" min="1" max="365" value="<?= (int)$d['keep'] ?>"></label>
      <p class="small" id="dav-status" role="status"></p>
    </div>
    <div class="backup-save"><button type="submit">Beállítások mentése</button></div>
  </form>

  <?php if ($isAdmin): ?>
  <div class="card backup-restore" id="restore" data-upload="<?= $attr($admin . '/backup/upload') ?>" data-chunk="<?= (int)$chunk ?>" data-dav-files="<?= $attr($admin . '/backup/dav-files') ?>">
    <h2>Visszaállítás és költöztetés</h2>
    <p class="small">Egy mentésből visszaállítható ez az oldal, vagy <b>átköltöztethető egy másik tárhelyre</b>: a célhelyen telepíts egy friss FlowCMS-t (ugyanilyen vagy újabb verziót), lépj be, és itt töltsd fel a mentést. Az adatbázis típusa eltérhet (SQLite ↔ MySQL), a régi webcímet pedig a rendszer kicseréli az újra.</p>
    <div class="backup-restore-src">
      <div>
        <h3>Feltöltés a gépedről</h3>
        <form id="restore-upload">
          <input type="file" id="restore-file" accept=".zip,application/zip" required>
          <button type="submit" class="secondary">⇪ Feltöltés</button>
        </form>
        <div class="bk-progress" id="restore-progress" hidden><span></span></div>
        <p class="muted small">Darabokban tölti fel, így a szerver feltöltési korlátja (pl. 2 MB) sem akadály.</p>
      </div>
      <?php if ($d['address'] !== ''): ?>
      <div>
        <h3>A WebDAV szerverről</h3>
        <button type="button" class="secondary" id="restore-dav">☁ Mentések listázása</button>
        <form method="post" action="<?= $attr($admin . '/backup/dav-fetch') ?>" id="restore-dav-form" data-busy="Letöltés…" hidden>
          <?= Csrf::field() ?>
          <ul class="backup-list" id="restore-dav-list"></ul>
        </form>
      </div>
      <?php endif ?>
    </div>
    <p class="muted small">A helyi mentéseknél a „Visszaállítás…” gombbal indíthatod. Visszaállítás előtt mindig készül egy mentés a mostani állapotról.</p>
  </div>
  <?php endif ?>
</main>

<dialog class="dav-browser" id="dav-dialog" aria-labelledby="dav-dialog-title">
  <div class="dav-browser-head">
    <h2 id="dav-dialog-title">Mappa kiválasztása</h2>
    <button type="button" class="secondary small-btn" id="dav-close" aria-label="Bezárás">✕</button>
  </div>
  <nav class="dav-crumbs" id="dav-crumbs" aria-label="Útvonal"></nav>
  <ul class="dav-dirs" id="dav-dirs"></ul>
  <p class="small" id="dav-msg" role="status"></p>
  <div class="dav-new">
    <input id="dav-newname" placeholder="Új mappa neve" maxlength="120">
    <button type="button" class="secondary small-btn" id="dav-mkdir">+ Létrehozás</button>
  </div>
  <div class="fconfirm-actions">
    <button type="button" class="secondary" id="dav-cancel">Mégse</button>
    <button type="button" id="dav-pick">Ezt a mappát választom</button>
  </div>
</dialog>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/backup.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
