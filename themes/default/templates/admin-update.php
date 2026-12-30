<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var ?array $last @var string $current @var array $backups @var array $problems @var bool $git @var ?array $result @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
$date = static fn(int $t) => date('Y. m. d. H:i', $t);
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Frissítés']) ?>
<main class="wrap update-page">
  <h1>Frissítés</h1>
  <div class="card update-status">
    <div class="update-versions">
      <div><span class="muted small">Telepített verzió</span><b><?= $e($current) ?></b></div>
      <?php if ($last): ?>
        <div><span class="muted small">Legújabb kiadás</span><b><?= $e((string)$last['label']) ?></b></div>
      <?php endif ?>
      <span class="update-badge <?= $last && $last['available'] ? 'is-new' : 'is-ok' ?>"><?= $last ? ($last['available'] ? 'Új verzió érhető el' : 'Naprakész') : 'Még nem ellenőrizted' ?></span>
    </div>
    <?php if ($last): ?><p class="muted small">Utoljára ellenőrizve: <?= $e($date((int)$last['checked'])) ?><?php if (!empty($last['url'])): ?> · <a href="<?= $attr((string)$last['url']) ?>" target="_blank" rel="noopener">megnyitás a GitHubon ↗</a><?php endif ?></p><?php endif ?>
    <?php if ($last && $last['available'] && trim((string)$last['notes']) !== ''): ?>
      <details class="update-notes" open><summary>Újdonságok</summary><div><?= nl2br($e((string)$last['notes'])) ?></div></details>
    <?php endif ?>
    <?php if ($result): ?>
      <p class="update-done">✓ <?= $e($result['from']) ?> → <?= $e($result['to']) ?>: <?= (int)$result['changed'] ?> fájl frissült, <?= (int)$result['removed'] ?> törölve. A korábbi fájlok mentése: <code><?= $e($result['backup']) ?></code>.</p>
    <?php endif ?>
    <?php if ($git): ?>
      <p class="update-warn is-dismissible" data-dismiss="update-git"><span>Ez a telepítés git-mappában fut (fejlesztői gép?). Itt a beépített frissítés is működik, de felülírja a fájlokat; fejlesztéshez inkább a <code>git pull</code> való.</span><button type="button" class="js-dismiss dismiss-x" aria-label="Bezárás" title="Bezárás (nem jelenik meg többet)">✕</button></p>
    <?php endif ?>
    <?php foreach ($problems as $p): ?><p class="update-warn">⚠ <?= $e($p) ?></p><?php endforeach ?>
    <div class="update-actions">
      <form method="post" action="<?= $attr($admin . '/update/check') ?>"><?= Csrf::field() ?><button type="submit" class="secondary">↻ Frissítések keresése</button></form>
      <?php if ($last && $last['available']): ?>
        <form method="post" action="<?= $attr($admin . '/update/run') ?>" class="js-confirm" data-confirm-title="Frissítés telepítése" data-confirm-ok="Frissítés indítása" data-busy="Frissítés folyamatban… (ne zárd be az oldalt)"
              data-confirm="Frissíted a FlowCMS-t erre: <?= $attr((string)$last['label']) ?>? A jelenlegi fájlokról mentés készül, és hiba esetén automatikusan visszaállnak.">
          <?= Csrf::field() ?><button type="submit"<?= $problems ? ' disabled' : '' ?>>⇪ Frissítés most: <?= $e((string)$last['label']) ?></button>
        </form>
      <?php endif ?>
    </div>
    <p class="muted small">A frissítés letölti az új verziót, ellenőrzi, elmenti a lecserélt fájlokat, majd kicseréli őket. A beállításaidhoz, a feltöltött képekhez, a betűtípusokhoz és az adatbázis tartalmához nem nyúl; az adatbázis-módosítások (migrációk) maguktól lefutnak.</p>
  </div>

  <div class="update-grid">
    <div class="card update-backups">
      <h2>Mentések</h2>
      <?php if (!$backups): ?><p class="muted">Még nincs mentés. Minden frissítés előtt automatikusan készül egy (az utolsó 5 marad meg).</p><?php endif ?>
      <ul>
        <?php foreach ($backups as $b): ?>
          <li>
            <div><b><?= $e($b['from']) ?> → <?= $e($b['to']) ?></b><span class="muted small"><?= $e($date($b['created'])) ?> · <?= (int)$b['files'] ?> fájl<?= $b['database'] ? ' · adatbázis-másolat is' : '' ?></span></div>
            <form method="post" action="<?= $attr($admin . '/update/rollback') ?>" class="js-confirm" data-confirm-title="Visszaállítás" data-confirm-ok="Visszaállítás" data-confirm="Visszaállítod a(z) <?= $attr($b['from']) ?> verzió fájljait? Az adatbázis tartalma nem változik.">
              <?= Csrf::field() ?><input type="hidden" name="id" value="<?= $attr($b['id']) ?>"><button type="submit" class="secondary small-btn">↶ Visszaállítás (<?= $e($b['from']) ?>)</button>
            </form>
          </li>
        <?php endforeach ?>
      </ul>
    </div>
  </div>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
