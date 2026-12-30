<?php
/**
 * Napi látogatottság oszlopdiagram (SVG, szerver oldalon rajzolva, CSP-barát).
 * Oszlop = megtekintés, vonal = egyedi látogató. Rámutatáskor a <title> mutatja a pontos értéket.
 * @var callable $e @var array $report @var bool $compact
 */
$daily = $report['daily'];
$n = count($daily);
$W = 760; $H = $compact ? 150 : 240; $padL = 38; $padB = 24; $padT = 10;
$max = max(1, ...array_map(static fn($d) => $d['views'], $daily));
// „szép” felső határ
$mag = 10 ** max(0, (int)floor(log10($max)));
$top = $mag;
foreach ([1, 2, 4, 6, 8, 10] as $m) { if ($m * $mag >= $max) { $top = $m * $mag; break; } }
if ($top === 1) $top = 2; // a felező rácsvonal is egész szám legyen
$plotW = $W - $padL - 6; $plotH = $H - $padB - $padT;
$slot = $plotW / $n; $bw = max(2, min(26, $slot - 2));
$y = static fn(float $v) => $padT + $plotH - $v / $top * $plotH;
$pts = [];
$i = 0;
$hu = static fn(int $day) => substr((string)$day, 4, 2) . '.' . substr((string)$day, 6, 2) . '.';
?>
<figure class="stat-chart<?= $compact ? ' is-compact' : '' ?>">
  <svg viewBox="0 0 <?= $W ?> <?= $H ?>" role="img" aria-label="Napi megtekintések és látogatók">
    <?php foreach ([0, 0.5, 1] as $g): $gy = round($y($top * $g), 1); ?>
      <line class="grid" x1="<?= $padL ?>" x2="<?= $W - 4 ?>" y1="<?= $gy ?>" y2="<?= $gy ?>"/>
      <text class="axis" x="<?= $padL - 6 ?>" y="<?= $gy + 4 ?>" text-anchor="end"><?= $e(number_format($top * $g, 0, ',', ' ')) ?></text>
    <?php endforeach ?>
    <?php foreach ($daily as $day => $d):
      $x = $padL + $i * $slot + ($slot - $bw) / 2; $bh = max(0, $plotH - ($y($d['views']) - $padT));
      $pts[] = round($padL + $i * $slot + $slot / 2, 1) . ',' . round($y($d['visitors']), 1); ?>
      <g class="bar-g">
        <rect class="hit" x="<?= round($padL + $i * $slot, 1) ?>" y="<?= $padT ?>" width="<?= round($slot, 1) ?>" height="<?= $plotH ?>"/>
        <?php if ($d['views'] > 0): ?><rect class="bar" x="<?= round($x, 1) ?>" y="<?= round($y($d['views']), 1) ?>" width="<?= round($bw, 1) ?>" height="<?= round($bh, 1) ?>" rx="<?= min(4, $bw / 2) ?>"/><?php endif ?>
        <title><?= $e($hu((int)$day) . ': ' . $d['views'] . ' megtekintés, ' . $d['visitors'] . ' látogató') ?></title>
      </g>
      <?php if ($n <= 31 ? ($i % max(1, (int)ceil($n / 10)) === 0) : ($i % (int)ceil($n / 8) === 0)): ?>
        <text class="axis" x="<?= round($padL + $i * $slot + $slot / 2, 1) ?>" y="<?= $H - 6 ?>" text-anchor="middle"><?= $e($hu((int)$day)) ?></text>
      <?php endif ?>
    <?php $i++; endforeach ?>
    <polyline class="line" points="<?= implode(' ', $pts) ?>"/>
    <line class="base" x1="<?= $padL ?>" x2="<?= $W - 4 ?>" y1="<?= $padT + $plotH ?>" y2="<?= $padT + $plotH ?>"/>
  </svg>
  <figcaption class="stat-legend"><span class="lg lg-bar"></span> Megtekintés <span class="lg lg-line"></span> Egyedi látogató</figcaption>
</figure>
