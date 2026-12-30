<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $events @var string $filter @var array $feeds @var array $imported @var ?array $feedEvents @var string $feedId @var array $freqs @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
$fmt = static function (array $ev): string {
    $s = strtotime((string)$ev['starts_at']); $en = strtotime((string)$ev['ends_at']);
    $day = date('Y.m.d.', $s);
    if ((int)$ev['all_day'] === 1) return $day . (date('Y-m-d', $s) !== date('Y-m-d', $en) ? ' – ' . date('m.d.', $en) : '') . ' (egész nap)';
    return $day . ' ' . date('H:i', $s) . '–' . (date('Y-m-d', $s) !== date('Y-m-d', $en) ? date('m.d. ', $en) : '') . date('H:i', $en);
};
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Események']) ?>
<main class="wrap">
  <div class="heading-row">
    <h1>Események</h1>
    <a class="button" href="<?= $attr($admin . '/events/new') ?>">+ Új esemény</a>
  </div>
  <p class="muted">Az eseményeket az <b>Eseménynaptár</b> elemmel jelenítheted meg bármelyik oldalon: havi naptárként, listaként vagy kártyákon. Külső naptárat (pl. Google Naptár) lent, a <a href="#naptarak">Külső naptárak</a> résznél kapcsolhatsz be.</p>
  <nav class="seg-tabs ev-tabs">
    <a class="<?= $filter === 'upcoming' ? 'on' : '' ?>" href="<?= $attr($admin . '/events') ?>">Közelgő és ismétlődő</a>
    <a class="<?= $filter === 'past' ? 'on' : '' ?>" href="<?= $attr($admin . '/events?show=past') ?>">Elmúlt</a>
  </nav>
  <?php if (!$events): ?>
    <p class="muted"><?= $filter === 'past' ? 'Nincs elmúlt esemény.' : 'Még nincs közelgő esemény.' ?></p>
  <?php else: ?>
  <table class="table">
    <thead><tr><th>Esemény</th><th>Időpont</th><th>Kategória</th><th>Állapot</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($events as $ev): ?>
      <tr>
        <td><?php if ($ev['color'] !== ''): ?><span class="ev-dot" data-c="<?= $attr($ev['color']) ?>"></span><?php endif ?><a href="<?= $attr($admin . '/events/edit/' . $ev['id']) ?>"><strong><?= $e($ev['title']) ?></strong></a>
          <?php if ($ev['location'] !== ''): ?><br><small class="muted"><?= $e($ev['location']) ?></small><?php endif ?></td>
        <td><?= $e($fmt($ev)) ?><?php if ($ev['repeat_freq'] !== ''): ?><br><small class="muted">↻ <?= $e(($freqs[$ev['repeat_freq']] ?? '') . ((int)$ev['repeat_interval'] > 1 ? ' (' . (int)$ev['repeat_interval'] . '.)' : '') . ($ev['repeat_until'] !== '' ? ', ' . str_replace('-', '.', $ev['repeat_until']) . '.-ig' : '')) ?></small><?php endif ?></td>
        <td><?= $e($ev['category'] ?: '–') ?></td>
        <td><span class="badge badge--<?= $attr($ev['status']) ?>"><?= $ev['status'] === 'published' ? 'Közzétéve' : 'Piszkozat' ?></span></td>
        <td class="right row-actions">
          <form method="post" action="<?= $attr($admin . '/events/duplicate') ?>"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$ev['id'] ?>"><button class="link small">Másolat</button></form>
          <form method="post" action="<?= $attr($admin . '/events/delete') ?>" class="js-confirm" data-confirm="Biztosan törlöd: <?= $attr($ev['title']) ?>?"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$ev['id'] ?>"><button class="link danger">Törlés</button></form>
        </td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>

  <section class="ev-feeds" id="naptarak">
    <h2>Külső naptárak (iCal)</h2>
    <p class="muted small">Google Naptárban: a naptár <b>Beállítások és megosztás</b> → <b>Naptár integrálása</b> → <b>Nyilvános cím iCal formátumban</b> (vagy a titkos cím). Outlookban: <b>Naptár közzététele</b> → ICS hivatkozás.
      Az események 6 óránként frissülnek (ha be van állítva a cron), vagy a <b>Szinkronizálás most</b> gombbal. Az átvett eseményeket a forrásnaptárban szerkeszd.</p>
    <form method="post" action="<?= $attr($admin . '/events/feeds') ?>" class="card wide ev-feed-form" data-feeds>
      <?= Csrf::field() ?>
      <div class="ev-feed-rows" data-feed-rows>
        <?php foreach ([...$feeds['feeds'], ['id' => '', 'name' => '', 'url' => '', 'color' => '', 'category' => '']] as $i => $f): ?>
        <fieldset class="plain ev-feed-row"<?= $f['url'] === '' ? ' data-feed-blank' : '' ?>>
          <input type="hidden" name="feeds[<?= $i ?>][id]" value="<?= $attr($f['id']) ?>">
          <label>Név<input name="feeds[<?= $i ?>][name]" maxlength="80" value="<?= $attr($f['name']) ?>" placeholder="pl. Rendezvények"></label>
          <label class="ev-feed-url">iCal cím (https://… vagy webcal://…)<input name="feeds[<?= $i ?>][url]" maxlength="1000" value="<?= $attr($f['url']) ?>" placeholder="https://calendar.google.com/calendar/ical/…/basic.ics"></label>
          <label>Kategória<input name="feeds[<?= $i ?>][category]" maxlength="80" value="<?= $attr($f['category']) ?>" placeholder="nem kötelező"></label>
          <label>Szín<input type="color" name="feeds[<?= $i ?>][color]" value="<?= $attr($f['color'] ?: '#5b5bd6') ?>"></label>
          <?php if ($f['url'] !== ''): ?>
          <p class="small ev-feed-status"><?= (int)($imported[$f['id']] ?? 0) ?> esemény · <a href="<?= $attr($admin . '/events?feed=' . $f['id'] . '#naptarak') ?>">megtekintés</a>
            <?php if (isset($feeds['results'][$f['id']])): ?><br><span class="<?= str_starts_with($feeds['results'][$f['id']], 'Hiba') ? 'danger' : 'muted' ?>"><?= $e($feeds['results'][$f['id']]) ?></span><?php endif ?>
            <br><button type="button" class="link danger small" data-feed-remove>Eltávolítás</button></p>
          <?php endif ?>
        </fieldset>
        <?php endforeach ?>
      </div>
      <div class="ev-feed-actions">
        <button type="submit">Mentés és szinkronizálás</button>
        <?php if ($feeds['feeds']): ?><button type="submit" class="secondary" formaction="<?= $attr($admin . '/events/sync') ?>">↻ Szinkronizálás most</button>
          <span class="muted small">Utoljára: <?= $feeds['lastSync'] ? $e(date('Y.m.d. H:i', $feeds['lastSync'])) : 'még soha' ?></span><?php endif ?>
      </div>
    </form>
    <?php if ($feedEvents !== null): ?>
      <h3>Átvett közelgő események</h3>
      <?php if (!$feedEvents): ?><p class="muted">Nincs közelgő esemény ebben a naptárban.</p><?php else: ?>
      <table class="table"><thead><tr><th>Esemény</th><th>Időpont</th><th>Helyszín</th></tr></thead><tbody>
        <?php foreach ($feedEvents as $ev): ?><tr><td><?= $e($ev['title']) ?></td><td><?= $e($fmt($ev)) ?></td><td><?= $e($ev['location'] ?: '–') ?></td></tr><?php endforeach ?>
      </tbody></table>
      <?php endif ?>
    <?php endif ?>
  </section>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/events.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
