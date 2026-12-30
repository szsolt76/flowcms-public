<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $popups @var array $titles @var string $tz @var string $nonce @var string $version */
use Flow\Content\Popups; use Flow\Core\View; use Flow\Security\Csrf;
$badge = ['on' => ['Aktív', 'badge--active'], 'off' => ['Kikapcsolva', 'badge--role'], 'scheduled' => ['Időzítve', 'badge--scheduled'], 'ended' => ['Lejárt', 'badge--disabled'], 'empty' => ['Üres (nincs tartalma)', 'badge--draft']];
$fmt = static fn(string $v) => $v === '' ? '' : str_replace(['-', 'T'], ['.', '. '], $v);
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Felugró ablakok']) ?>
<main class="wrap">
  <div class="heading-row">
    <h1>Felugró ablakok</h1>
    <form method="post" action="<?= $attr($admin . '/popups/create') ?>" class="inline-new">
      <?= Csrf::field() ?><input name="name" maxlength="120" required placeholder="Új ablak neve, pl. Karácsonyi akció" aria-label="Új felugró ablak neve"><button type="submit">+ Új felugró ablak</button>
    </form>
  </div>
  <p class="muted">A felugró ablakot ugyanabban az élő szerkesztőben rakod össze, mint az oldalakat (szöveg, kép, gomb, űrlap, visszaszámláló…). A szerkesztő <b>Megjelenés</b> fülén állíthatod be, hol és mikor jelenjen meg: késleltetés, görgetés, távozási szándék, kezdő és záró időpont, a hét napjai, napi idősáv és gyakoriság.</p>
  <?php if (!$popups): ?>
    <div class="card empty-state"><p>Még nincs felugró ablak. Adj nevet fent, és kattints az <b>Új felugró ablak</b> gombra.</p></div>
  <?php else: ?>
  <table class="table pp-table">
    <thead><tr><th>Név</th><th>Állapot</th><th>Mikor nyílik meg</th><th>Időzítés</th><th>Hol</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($popups as $pp): $p = $pp['style']['popup']; [$bl, $bc] = $badge[$pp['status']]; ?>
        <tr>
          <td><a href="<?= $attr($admin . '/parts/edit/' . $pp['id']) ?>"><strong><?= $e($pp['name']) ?></strong></a><br><small class="muted">Link a megnyitáshoz: <code>#popup-<?= (int)$pp['id'] ?></code></small></td>
          <td><span class="badge <?= $bc ?>"><?= $bl ?></span></td>
          <td class="small"><?= $e(match ($p['trigger']) {
              'delay' => $p['delay'] . ' mp után', 'load' => 'Azonnal', 'scroll' => $p['scroll'] . '% görgetésnél', 'exit' => 'Távozási szándéknál',
              'idle' => $p['idle'] . ' mp tétlenség után', default => 'Csak linkre / gombra' }) ?><br><span class="muted"><?= $e(Popups::FREQ[$p['freq']] === Popups::FREQ['days'] ? 'Legfeljebb ' . $p['freqDays'] . ' naponta' : Popups::FREQ[$p['freq']]) ?></span></td>
          <td class="small">
            <?php if ($p['from'] === '' && $p['to'] === '' && !$p['days'] && $p['tFrom'] === '' && $p['tTo'] === ''): ?><span class="muted">Folyamatosan</span><?php endif ?>
            <?php if ($p['from'] !== '' || $p['to'] !== ''): ?><?= $e(($p['from'] !== '' ? $fmt($p['from']) : '…') . ' – ' . ($p['to'] !== '' ? $fmt($p['to']) : '…')) ?><br><?php endif ?>
            <?php if ($p['days']): ?><?= $e(implode(', ', array_map(static fn($d) => Popups::DAYS[$d], $p['days']))) ?> <?php endif ?>
            <?php if ($p['tFrom'] !== '' || $p['tTo'] !== ''): ?><?= $e(($p['tFrom'] ?: '00:00') . '–' . ($p['tTo'] ?: '24:00')) ?><?php endif ?>
          </td>
          <td class="small"><?= $e(match ($p['where']) { 'all' => 'Minden oldalon', 'except' => 'Mindenhol, kivéve ' . count($p['pages']) . ' oldalt', default => count($p['pages']) === 1 ? (string)($titles[$p['pages'][0]] ?? '1 oldalon') : count($p['pages']) . ' oldalon' }) ?>
            <?php if ($p['device'] !== 'all'): ?><br><span class="muted"><?= $p['device'] === 'mobile' ? 'csak mobilon' : 'csak asztali gépen' ?></span><?php endif ?></td>
          <td class="right row-actions">
            <a class="link small" href="<?= $attr($admin . '/parts/edit/' . $pp['id']) ?>">Szerkesztés</a>
            <form method="post" action="<?= $attr($admin . '/popups/toggle') ?>"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$pp['id'] ?>"><input type="hidden" name="on" value="<?= $p['on'] ? '0' : '1' ?>"><button class="link small"><?= $p['on'] ? 'Kikapcsolás' : 'Bekapcsolás' ?></button></form>
            <form method="post" action="<?= $attr($admin . '/popups/duplicate') ?>"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$pp['id'] ?>"><button class="link small">Másolat</button></form>
            <form method="post" action="<?= $attr($admin . '/popups/delete') ?>" class="js-confirm" data-confirm="Törlöd a(z) „<?= $attr($pp['name']) ?>” felugró ablakot?">
              <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$pp['id'] ?>"><button class="link danger small">Törlés</button></form>
          </td>
        </tr>
      <?php endforeach ?>
    </tbody>
  </table>
  <p class="muted small">Az időpontok a webhely időzónájában értendők (<?= $e($tz) ?>, Beállítások → Általános). Bármelyik gomb vagy link megnyithat egy ablakot, ha a címe <code>#popup-</code> és az ablak száma; az ablakon belül a <code>#bezar</code> című gomb bezárja.</p>
  <?php endif ?>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
