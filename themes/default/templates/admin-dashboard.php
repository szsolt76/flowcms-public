<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var array $user @var string $admin @var array $layout @var array $dash @var array $available @var bool $customized @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Content\Icons; use Flow\Users\DashboardWidgets; use Flow\Users\AdminPrefs; use Flow\Security\Csrf;
$can = static fn(string ...$p): bool => !isset($me) || $me->can(...$p);
$fmt = static fn($n) => number_format((int)$n, 0, ',', ' ');
$ico = static fn(string $n) => Icons::svg($n, 'adm-ico');
$ago = static function (int $ts): string {
    $d = time() - $ts;
    return match (true) { $d < 90 => 'most', $d < 3600 => intdiv($d, 60) . ' perce', $d < 86400 => intdiv($d, 3600) . ' órája', $d < 172800 => 'tegnap', default => date('Y.m.d.', $ts) };
};
$typeName = ['page' => 'Oldal', 'post' => 'Bejegyzés'];
$json = static fn($v) => json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$h = (int)date('G');
$greet = $h >= 5 && $h < 9 ? 'Jó reggelt' : ($h >= 9 && $h < 18 ? 'Szép napot' : 'Jó estét');
?>
<?= $view->render('admin-header', ['admin' => $admin, 'user' => $user, 'flash' => null, 'pageTitle' => 'Vezérlőpult']) ?>
<main class="wrap wrap--dash">
  <div class="heading-row dash-heading">
    <h1>Vezérlőpult</h1>
    <div class="dash-actions">
      <span class="dash-edit-only muted small">Húzd a fogantyúnál fogva, vagy használd a nyilakat.</span>
      <button type="button" class="secondary dash-edit-only" id="dash-reset"<?= $customized ? '' : ' disabled' ?>>Alaphelyzet</button>
      <button type="button" class="secondary dash-edit-only" id="dash-add-btn">+ Elem hozzáadása</button>
      <button type="button" class="secondary" id="dash-edit" aria-pressed="false"><?= $ico('cog') ?><span>Testreszabás</span></button>
    </div>
  </div>

  <div class="dash-add card" id="dash-add" hidden>
    <h2>Elem hozzáadása</h2>
    <div class="dash-add-grid" id="dash-add-list"></div>
  </div>

  <div class="dash-grid" id="dash-grid">
  <?php if (!$layout): ?>
    <div class="dash-empty">A vezérlőpult üres. Kattints a <b>Testreszabás</b>, majd az <b>Elem hozzáadása</b> gombra.</div>
  <?php endif ?>
  <?php foreach ($layout as $w): $t = $w['type']; $def = DashboardWidgets::CATALOG[$t]; $title = $w['title'] ?? $def['label']; ?>
    <section class="dw dw--<?= $attr($t) ?> dw--s<?= (int)$w['size'] ?>" data-id="<?= $attr($w['id']) ?>" aria-label="<?= $attr($title) ?>">
      <header class="dw-head">
        <button type="button" class="dw-handle dash-edit-only" title="Áthelyezés (húzd)" aria-label="Áthelyezés"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01"/></svg></button>
        <h2><?= $e($title) ?></h2>
        <div class="dw-tools dash-edit-only">
          <span class="dw-sizes" role="group" aria-label="Szélesség">
            <?php foreach (AdminPrefs::SIZES as $s => $sl): ?><button type="button" data-size="<?= $s ?>" title="<?= $attr($sl) ?>"<?= (int)$w['size'] === $s ? ' class="on"' : '' ?>><?= ['', '⅓', '⅔', '1/1'][$s] ?></button><?php endforeach ?>
          </span>
          <button type="button" data-move="-1" title="Előre">↑</button><button type="button" data-move="1" title="Hátra">↓</button>
          <button type="button" data-remove title="Elrejtés a vezérlőpultról">✕</button>
        </div>
      </header>
      <div class="dw-body">
      <?php switch ($t):
        case 'welcome': ?>
          <p class="dw-greet"><?= $e($greet) ?>, <b><?= $e((string)($me->name ?? $user['name'] ?? '')) ?></b>!</p>
          <div class="dw-quick">
            <?php if ($can('pages.edit')): ?><a class="button" href="<?= $attr($admin . '/content/page/new') ?>">+ Új oldal</a><?php endif ?>
            <?php if ($can('posts.edit', 'posts.own')): ?><a class="button secondary" href="<?= $attr($admin . '/content/post/new') ?>">+ Új bejegyzés</a><?php endif ?>
            <?php if ($can('media')): ?><a class="button secondary" href="<?= $attr($admin . '/media') ?>">Médiatár</a><?php endif ?>
            <?php if ($can('appearance')): ?><a class="button secondary" href="<?= $attr($admin . '/parts') ?>">Megjelenés</a><?php endif ?>
          </div>
        <?php break; case 'update': $u = $dash['update'] ?? null; $sys = $dash['system'] ?? []; ?>
          <?php if (!empty($u['available']) && $can('update')): ?>
            <div class="dw-alert"><span>Új verzió: <b><?= $e((string)$u['label']) ?></b></span><a class="button small-btn" href="<?= $attr($admin . '/update') ?>">Frissítés</a></div>
          <?php endif ?>
          <dl class="dw-dl">
            <dt>FlowCMS</dt><dd>v<?= $e($version) ?></dd>
            <dt>PHP</dt><dd><?= $e((string)($sys['php'] ?? '')) ?></dd>
            <dt>Adatbázis</dt><dd><?= $e(($sys['db'] ?? '') === 'mysql' ? 'MySQL / MariaDB' : 'SQLite') ?></dd>
            <dt>Feltöltési korlát</dt><dd><?= $e((string)($sys['upload'] ?? '')) ?></dd>
            <dt>Utolsó ellenőrzés</dt><dd><?= !empty($u['checked']) ? $e($ago((int)$u['checked'])) : '–' ?></dd>
          </dl>
          <?php if ($can('update')): ?><a class="dw-more" href="<?= $attr($admin . '/update') ?>">Frissítés kezelése →</a><?php endif ?>
        <?php break; case 'stats': $s = $dash['stats'] ?? null; if ($s): ?>
          <div class="dash-stats-head">
            <div><span><b><?= $fmt($s['views']) ?></b> megtekintés</span><span><b><?= $fmt($s['visitors']) ?></b> látogató</span><span><b><?= $fmt($s['online']) ?></b> most az oldalon</span></div>
            <a class="dw-more" href="<?= $attr($admin . '/stats') ?>">Részletes statisztika →</a>
          </div>
          <?= $view->render('admin-stats-chart', ['report' => $s, 'compact' => true]) ?>
        <?php endif; break; case 'top': $top = $dash['top'] ?? []; $mx = max(1, ...array_map(static fn($r) => (int)$r['v'], $top ?: [['v' => 1]])); ?>
          <?php if (!$top): ?><p class="muted">Még nincs adat az elmúlt 7 napból.</p><?php else: ?>
          <ol class="dw-rank">
            <?php foreach ($top as $row): ?><li><span class="dw-rank-k"><?= $e((string)$row['k']) ?></span><b><?= $fmt($row['v']) ?></b>
              <svg class="dw-rank-bar" viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true"><rect width="<?= round((int)$row['v'] / $mx * 100, 1) ?>" height="4" rx="2"/></svg></li><?php endforeach ?>
          </ol><?php endif ?>
        <?php break; case 'counts': $c = $dash['counts'] ?? []; ?>
          <div class="dw-tiles">
            <?php if ($can('pages.edit')): ?><a href="<?= $attr($admin . '/content/page') ?>"><b><?= $fmt($c['pages'] ?? 0) ?></b>oldal</a><?php endif ?>
            <?php if ($can('posts.edit', 'posts.own')): ?><a href="<?= $attr($admin . '/content/post') ?>"><b><?= $fmt($c['posts'] ?? 0) ?></b>bejegyzés</a><?php endif ?>
            <?php if ($can('pages.edit', 'posts.edit', 'posts.own')): ?><span><b><?= $fmt($c['drafts'] ?? 0) ?></b>piszkozat</span><?php endif ?>
            <?php if ($can('media')): ?><a href="<?= $attr($admin . '/media') ?>"><b><?= $fmt($c['media'] ?? 0) ?></b>médiafájl</a><?php endif ?>
          </div>
        <?php break; case 'recent': case 'drafts': $rows = $dash[$t] ?? []; ?>
          <?php if (!$rows): ?><p class="muted"><?= $t === 'drafts' ? 'Nincs piszkozat.' : 'Még nincs tartalom.' ?></p><?php else: ?>
          <ul class="dw-list">
            <?php foreach ($rows as $row): ?>
              <li><a href="<?= $attr($admin . '/content/edit/' . (int)$row['id']) ?>"><?= $e((string)$row['title']) ?></a>
                <small class="muted"><?= $e($typeName[$row['type']] ?? '') ?> · <?= $e($ago((int)$row['updated_at'])) ?><?php if ($t === 'recent' && $row['status'] === 'draft'): ?> · <span class="badge badge--draft">piszkozat</span><?php elseif ($t === 'recent' && (int)($row['published_at'] ?? 0) > time()): ?> · <span class="badge badge--scheduled">időzítve</span><?php endif ?></small></li>
            <?php endforeach ?>
          </ul><?php endif ?>
        <?php break; case 'scheduled': $rows = $dash['scheduled'] ?? []; ?>
          <?php if (!$rows): ?><p class="muted">Nincs időzített tartalom. A szerkesztőben a „Közzététel ideje” mezővel időzíthetsz.</p><?php else: ?>
          <ul class="dw-list">
            <?php foreach ($rows as $row): ?>
              <li><a href="<?= $attr($admin . '/content/edit/' . (int)$row['id']) ?>"><?= $e((string)$row['title']) ?></a>
                <small class="muted"><?= $e($typeName[$row['type']] ?? '') ?> · <span class="badge badge--scheduled"><?= $e(date('Y.m.d. H:i', (int)$row['published_at'])) ?></span></small></li>
            <?php endforeach ?>
          </ul><?php endif ?>
        <?php break; case 'shortcuts': ?>
          <div class="dw-shortcuts">
            <?php foreach (($adminNav ?? []) as $n): foreach (array_merge($n['children'] ? [] : [$n], $n['children']) as $l):
              if (in_array($l['key'], ['dashboard', 'site'], true)) continue; ?>
              <a href="<?= $attr($l['href']) ?>"<?= $l['external'] ? ' target="_blank" rel="noopener"' : '' ?>><?= $ico($l['icon']) ?><span><?= $e($l['label']) ?></span></a>
            <?php endforeach; endforeach ?>
          </div>
        <?php break; case 'consent': $cs = $dash['consent'] ?? null; ?>
          <?php if (!$cs || !$cs['total']): ?><p class="muted">Az elmúlt 30 napban nem volt döntés.</p><?php else: ?>
          <ul class="dw-shares">
            <?php foreach (\Flow\Consent\ConsentLog::ACTIONS as $k => $lab): $pct = round($cs['actions'][$k] / $cs['total'] * 100); ?>
              <li><span><?= $e($lab) ?></span><b><?= $pct ?>%</b><svg viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true"><rect width="<?= $pct ?>" height="4" rx="2"/></svg></li>
            <?php endforeach ?>
          </ul>
          <p class="muted small"><?= $fmt($cs['total']) ?> döntés</p><?php endif ?>
          <a class="dw-more" href="<?= $attr($admin . '/consent') ?>">Süti-kezelés →</a>
        <?php break; case 'shop': $sh = $dash['shop'] ?? null; ?>
          <?= \Flow\Core\Pro::module() ? $view->render('admin-shop-widget', ['sh' => $sh, 'admin' => $admin]) : '' ?>
        <?php break; case 'note': ?>
          <div class="dw-note"><?= ($w['text'] ?? '') !== '' ? nl2br($e($w['text'])) : '<span class="muted">Üres jegyzet. Testreszabás módban írhatsz bele.</span>' ?></div>
          <div class="dw-form dash-edit-only">
            <label>Cím<input data-f="title" maxlength="80" value="<?= $attr($w['title'] ?? '') ?>" placeholder="Jegyzet"></label>
            <label>Szöveg<textarea data-f="text" rows="5" maxlength="3000"><?= $e($w['text'] ?? '') ?></textarea></label>
          </div>
        <?php break; case 'links': ?>
          <?php if (empty($w['links'])): ?><p class="muted">Még nincs hivatkozás. Testreszabás módban adhatsz hozzá.</p><?php else: ?>
          <ul class="dw-links"><?php foreach ($w['links'] as $l): $ext = str_starts_with($l['url'], 'https://'); ?>
            <li><a href="<?= $attr($l['url']) ?>"<?= $ext ? ' target="_blank" rel="noopener"' : '' ?>><?= $ico($ext ? 'globe' : 'arrow-right') ?><?= $e($l['label']) ?></a></li>
          <?php endforeach ?></ul><?php endif ?>
          <div class="dw-form dash-edit-only">
            <label>Cím<input data-f="title" maxlength="80" value="<?= $attr($w['title'] ?? '') ?>" placeholder="Hivatkozások"></label>
            <label>Hivatkozások <small>(soronként: Felirat | /útvonal vagy https://…)</small>
              <textarea data-f="links" rows="5"><?= $e(implode("\n", array_map(static fn($l) => $l['label'] . ' | ' . $l['url'], $w['links'] ?? []))) ?></textarea></label>
          </div>
      <?php endswitch ?>
      </div>
    </section>
  <?php endforeach ?>
  </div>
</main>
<script type="application/json" id="dash-config"><?= $json(['layout' => $layout, 'available' => $available, 'csrf' => Csrf::token(), 'url' => $admin . '/dashboard/layout']) ?></script>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/dashboard.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
