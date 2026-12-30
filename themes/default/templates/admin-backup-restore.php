<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var string $name @var array $info @var string $here @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
$created = $info['created'] !== '' && ($t = strtotime($info['created'])) ? date('Y. m. d. H:i', $t) : '–';
$driver = ['sqlite' => 'SQLite', 'mysql' => 'MySQL / MariaDB'][$info['driver']] ?? $info['driver'];
$moving = $info['url'] !== '' && rtrim($info['url'], '/') !== rtrim($here, '/');
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Visszaállítás']) ?>
<main class="wrap backup-page">
  <p><a href="<?= $attr($admin . '/backup') ?>">← Biztonsági mentés</a></p>
  <h1>Visszaállítás mentésből</h1>
  <div class="card backup-restore">
    <dl class="backup-facts">
      <dt>Fájl</dt><dd><?= $e($name) ?></dd>
      <dt>Készült</dt><dd><?= $e($created) ?> · FlowCMS <?= $e($info['version'] ?: '?') ?></dd>
      <dt>Honnan</dt><dd><?= $e($info['url'] ?: 'ismeretlen cím') ?> · <?= $e($driver ?: '?') ?></dd>
      <dt>Tartalom</dt><dd><?= $info['hasDb'] ? $e($info['tables'] . ' adatbázistábla') : 'adatbázis nélkül' ?><?= $info['files'] ? ' · ' . (int)$info['files'] . ' fájl' : '' ?></dd>
    </dl>
    <?php if (!$info['ok']): ?>
      <p class="update-warn">⚠ <?= $e($info['error']) ?></p>
    <?php else: ?>
      <form method="post" action="<?= $attr($admin . '/backup/restore') ?>" class="backup-settings js-confirm" data-confirm-danger="1" data-confirm-title="Visszaállítás" data-confirm-ok="Visszaállítás"
            data-confirm="A kijelölt részek a mentés tartalmára cserélődnek. Előtte mentés készül a mostani állapotról. Folytatod?" data-busy="Visszaállítás folyamatban… (ne zárd be az oldalt)">
        <?= Csrf::field() ?><input type="hidden" name="f" value="<?= $attr($name) ?>">
        <?php if ($info['hasDb']): ?>
          <label class="radio"><input type="checkbox" name="restore_db" value="1" checked> <span><b>Adatbázis</b>: oldalak, bejegyzések, menük, beállítások, felhasználók. <span class="danger-text">A mostani adatbázis tartalma teljesen lecserélődik</span>, és utána a mentésben szereplő fiókkal kell belépni.</span></label>
        <?php endif ?>
        <?php if ($info['files']): ?>
          <label class="radio"><input type="checkbox" name="restore_files" value="1" checked> <span><b>Fájlok</b>: <?= $info['hasUploads'] ? 'médiatár' : '' ?><?= $info['hasUploads'] && $info['hasFonts'] ? ' és ' : '' ?><?= $info['hasFonts'] ? 'betűtípusok' : '' ?> (a mostaniak helyére).</span></label>
        <?php endif ?>
        <?php if ($info['hasDb']): ?>
          <fieldset class="plain">
            <legend>Webcím cseréje <?= $moving ? '(költöztetés)' : '' ?></legend>
            <p class="muted small">A tartalomban a régi címre mutató hivatkozások az újra cserélődnek (http és https változat is). Ha nem kell csere, hagyd üresen a régi címet.</p>
            <div class="backup-row">
              <label class="grow">Régi cím<input name="from_url" value="<?= $attr($moving ? $info['url'] : '') ?>" placeholder="https://regi-cim.hu"></label>
              <label class="grow">Új cím<input name="to_url" value="<?= $attr($here) ?>"></label>
            </div>
          </fieldset>
        <?php endif ?>
        <p class="muted small">A config/config.php (adatbázis-elérés) nem változik. A WebDAV/ütemezési beállítások is a mostaniak maradnak.</p>
        <div><button type="submit" class="danger-btn">↶ Visszaállítás indítása</button></div>
      </form>
    <?php endif ?>
  </div>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
