<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var ?array $ev @var ?array $old @var array $categories @var array $freqs @var array $mediaConfig @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
// mezőértékek: hibás beküldés után a beírt adat, különben a tárolt esemény, új eseménynél ésszerű alapértékek
$tomorrow = date('Y-m-d', strtotime('+1 day'));
$v = $old ?? ($ev ? [
    'title' => $ev['title'], 'description' => $ev['description'], 'location' => $ev['location'], 'url' => $ev['url'], 'image' => $ev['image'],
    'color' => $ev['color'], 'category' => $ev['category'], 'startDate' => substr($ev['starts_at'], 0, 10), 'startTime' => substr($ev['starts_at'], 11, 5),
    'endDate' => substr($ev['ends_at'], 0, 10), 'endTime' => substr($ev['ends_at'], 11, 5), 'allDay' => (int)$ev['all_day'] === 1 ? '1' : '',
    'repeat' => $ev['repeat_freq'], 'interval' => (string)$ev['repeat_interval'], 'until' => $ev['repeat_until'], 'status' => $ev['status'], 'lang' => $ev['lang'],
] : ['title' => '', 'description' => '', 'location' => '', 'url' => '', 'image' => '', 'color' => '', 'category' => '', 'startDate' => $tomorrow, 'startTime' => '18:00',
    'endDate' => $tomorrow, 'endTime' => '20:00', 'allDay' => '', 'repeat' => '', 'interval' => '1', 'until' => '', 'status' => 'published', 'lang' => '']);
$val = static fn(string $k): string => (string)($v[$k] ?? '');
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => $ev ? $ev['title'] : 'Új esemény']) ?>
<main class="wrap">
  <p><a href="<?= $attr($admin . '/events') ?>">← Események</a></p>
  <h1><?= $ev ? $e($ev['title']) : 'Új esemény' ?></h1>
  <form method="post" action="<?= $attr($admin . '/events/save') ?>" class="card wide ev-form" data-event-form>
    <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)($ev['id'] ?? 0) ?>">
    <label>Cím<input name="title" maxlength="200" required value="<?= $attr($val('title')) ?>" placeholder="pl. Nyílt nap"></label>
    <fieldset class="plain ev-when">
      <legend>Időpont</legend>
      <label class="radio"><input type="checkbox" name="allDay" value="1" data-all-day <?= $val('allDay') !== '' ? 'checked' : '' ?>> Egész napos</label>
      <div class="ev-dt">
        <label>Kezdés<input type="date" name="startDate" required value="<?= $attr($val('startDate')) ?>"></label>
        <label data-time>időpont<input type="time" name="startTime" value="<?= $attr($val('startTime')) ?>"></label>
        <label>Befejezés<input type="date" name="endDate" value="<?= $attr($val('endDate')) ?>"></label>
        <label data-time>időpont<input type="time" name="endTime" value="<?= $attr($val('endTime')) ?>"></label>
      </div>
      <div class="ev-dt">
        <label>Ismétlődés<select name="repeat" data-repeat><?php foreach ($freqs as $k => $l): ?><option value="<?= $attr($k) ?>" <?= $val('repeat') === $k ? 'selected' : '' ?>><?= $e($l) ?></option><?php endforeach ?></select></label>
        <label data-rep>Gyakoriság (minden …-ik)<input type="number" name="interval" min="1" max="99" value="<?= $attr($val('interval') ?: '1') ?>"></label>
        <label data-rep>Eddig (üresen: nincs vége)<input type="date" name="until" value="<?= $attr($val('until')) ?>"></label>
      </div>
      <p class="muted small">Az időpontok a webhely időzónájában értendők (<?= $e(date_default_timezone_get()) ?>).</p>
    </fieldset>
    <div class="grid2">
      <label>Helyszín<input name="location" maxlength="200" value="<?= $attr($val('location')) ?>" placeholder="pl. Budapest, Fő utca 1."></label>
      <label>Kategória<input name="category" maxlength="80" list="ev-cats" value="<?= $attr($val('category')) ?>" placeholder="pl. Koncert, Képzés">
        <datalist id="ev-cats"><?php foreach ($categories as $c): ?><option value="<?= $attr($c) ?>"><?php endforeach ?></datalist></label>
      <label>Hivatkozás (részletek, jegyvásárlás)<input name="url" maxlength="500" value="<?= $attr($val('url')) ?>" placeholder="https://… vagy /oldal"></label>
      <div class="ev-color">
        <label>Szín a naptárban<input type="color" name="color" value="<?= $attr($val('color') ?: '#5b5bd6') ?>" data-color <?= $val('color') === '' ? 'disabled' : '' ?>></label>
        <label class="radio"><input type="checkbox" data-color-default <?= $val('color') === '' ? 'checked' : '' ?>> az elem kiemelő színe</label>
      </div>
    </div>
    <label>Kép (kártyás nézetben)
      <span class="ev-image"><input name="image" maxlength="500" value="<?= $attr($val('image')) ?>" placeholder="/uploads/…"><button type="button" class="secondary" data-pick>Médiatár…</button></span></label>
    <label>Leírás (sima szöveg; a sortörések megmaradnak)<textarea name="description" rows="6"><?= $e(preg_match('/<[a-z]/i', $val('description')) ? \Flow\Events\Ics::plain($val('description')) : $val('description')) ?></textarea></label>
    <div class="grid2">
      <label>Állapot<select name="status"><option value="published" <?= $val('status') !== 'draft' ? 'selected' : '' ?>>Közzétéve</option><option value="draft" <?= $val('status') === 'draft' ? 'selected' : '' ?>>Piszkozat (nem látszik)</option></select></label>
      <?php if (\Flow\I18n\Languages::enabled()): ?>
      <label>Nyelv<select name="lang"><option value="">Minden nyelven</option><?php foreach (\Flow\I18n\Languages::all() as $code => $name): $n = \Flow\I18n\Languages::norm($code); if ($n === '') continue; ?><option value="<?= $attr($code) ?>" <?= $val('lang') === $n ? 'selected' : '' ?>>Csak: <?= $e($name) ?></option><?php endforeach ?></select></label>
      <?php endif ?>
    </div>
    <div class="ev-actions"><button type="submit">Mentés</button><?php if ($ev && $ev['status'] === 'published'): ?> <a class="small" href="/_events/<?= (int)$ev['id'] ?>.ics">.ics letöltése</a><?php endif ?></div>
  </form>
</main>
<script type="application/json" id="media-config"><?= json_encode($mediaConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/media.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/events.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
