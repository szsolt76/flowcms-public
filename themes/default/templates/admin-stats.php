<?php
/** @var callable $e @var callable $attr @var View $view @var string $admin @var array $report @var array $totals @var array $offsets @var array $ranges @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
$fmt = static fn($n) => number_format((int)$n, 0, ',', ' ');
$delta = static function (int $cur, int $prev): string {
    if ($prev === 0) return '';
    $p = (int)round(($cur - $prev) / $prev * 100);
    return ($p >= 0 ? '▲ +' : '▼ ') . $p . '% az előző időszakhoz képest';
};
$list = static function (array $rows, string $title, string $empty, callable $label) use ($e, $fmt): string {
    $total = max(1, (int)array_sum(array_column($rows, 'v')));
    $max = max(1, (int)($rows[0]['v'] ?? 1));
    $h = '<section class="card stat-list"><h2>' . $e($title) . '</h2>';
    if (!$rows) return $h . '<p class="muted small">' . $e($empty) . '</p></section>';
    $h .= '<table><tbody>';
    foreach ($rows as $r) {
        $w = round((int)$r['v'] / $max * 100, 1);
        $h .= '<tr><td class="stat-k">' . $label((string)$r['k']) . '<svg class="stat-bar" viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true"><rect width="' . $w . '" height="4" rx="2"/></svg></td>'
            . '<td class="right">' . $fmt($r['v']) . '</td><td class="right muted small">' . round((int)$r['v'] / $total * 100) . '%</td></tr>';
    }
    return $h . '</tbody></table></section>';
};
$devices = ['desktop' => 'Asztali gép', 'mobile' => 'Mobil', 'tablet' => 'Tablet'];
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Statisztika']) ?>
<main class="wrap stats-wrap">
  <div class="heading-row">
    <h1>Látogatottság</h1>
    <nav class="seg" aria-label="Időszak">
      <?php foreach ($ranges as $d => $label): ?><a href="<?= $attr($admin . '/stats?d=' . $d) ?>"<?= $d === $report['days'] ? ' aria-current="page"' : '' ?>><?= $e($label) ?></a><?php endforeach ?>
    </nav>
  </div>
  <div class="stat-tiles">
    <div class="card stat-tile"><span>Megtekintés</span><b><?= $fmt($report['views']) ?></b><small class="muted"><?= $e($delta($report['views'], $report['prevViews'])) ?></small></div>
    <div class="card stat-tile"><span>Látogató <small class="muted">(napi egyedi)</small></span><b><?= $fmt($report['visitors']) ?></b><small class="muted"><?= $e($delta($report['visitors'], $report['prevVisitors'])) ?></small></div>
    <div class="card stat-tile"><span>Oldal / látogató</span><b><?= $report['visitors'] ? number_format($report['views'] / $report['visitors'], 1, ',', ' ') : '–' ?></b></div>
    <div class="card stat-tile"><span>Most az oldalon</span><b><?= $fmt($report['online']) ?></b><small class="muted">az elmúlt 5 percben</small></div>
  </div>
  <section class="card wide-card"><?= $view->render('admin-stats-chart', ['report' => $report, 'compact' => false]) ?></section>
  <div class="stat-grid">
    <?= $list($report['pages'], 'Legnézettebb oldalak', 'Még nincs adat.', static fn($k) => '<a href="' . $attr($k) . '" target="_blank" rel="noopener">' . $e($k) . '</a>') ?>
    <?= $list($report['referrers'], 'Honnan érkeztek', 'Nincs külső hivatkozó (közvetlen látogatás vagy keresés nélküli forgalom).', static fn($k) => $e($k)) ?>
    <?= $list($report['devices'], 'Eszközök', 'Még nincs adat.', static fn($k) => $e($devices[$k] ?? $k)) ?>
    <?= $list($report['browsers'], 'Böngészők', 'Még nincs adat.', static fn($k) => $e($k)) ?>
  </div>
  <section class="card wide-card">
    <h2>Összesítő számlálók</h2>
    <p class="muted small">A Látogatószámláló elem ezeket mutatja: összesen <b><?= $fmt($totals['views']) ?></b> megtekintés és <b><?= $fmt($totals['visitors']) ?></b> látogató.
      Ha egy régi oldalról hozol át számokat, itt megadhatsz kezdőértéket, ami hozzáadódik.</p>
    <form method="post" action="<?= $attr($admin . '/stats/settings') ?>" class="row stat-offsets">
      <?= Csrf::field() ?>
      <label>Kezdő megtekintésszám<input type="number" min="0" name="offset_views" value="<?= (int)$offsets['views'] ?>"></label>
      <label>Kezdő látogatószám<input type="number" min="0" name="offset_visitors" value="<?= (int)$offsets['visitors'] ?>"></label>
      <button type="submit" class="secondary">Mentés</button>
    </form>
    <p class="muted small">Adatvédelem: a mérés nem használ sütit és nem tárol IP-címet. A látogatót naponta cserélt, visszafejthetetlen kód azonosítja, így napokon át nem követhető. A robotokat nem számoljuk. A részletes adatok 400 nap után törlődnek.</p>
  </section>
</main>
<?= $view->render('admin-footer', ['version' => $version]) ?>
