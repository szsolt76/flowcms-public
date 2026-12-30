<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $cfg @var array $log @var array $fonts @var array $pages @var ?array $policy @var bool $policyLive @var array $features @var mixed $sampleExists @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf; use Flow\Consent\ConsentSettings; use Flow\Consent\ConsentLog;
$n = static fn(string $k) => 'consent[' . $k . ']';
$text = static fn(string $k, string $label, int $max = 200) => '<label>' . htmlspecialchars($label) . '<input name="consent[' . $k . ']" maxlength="' . $max . '" value="' . htmlspecialchars((string)$cfg[$k], ENT_QUOTES) . '"></label>';
$sel = static function (string $k, string $label, array $opts) use ($cfg): string {
    $h = '<label>' . htmlspecialchars($label) . '<select name="consent[' . $k . ']">';
    foreach ($opts as $v => $l) $h .= '<option value="' . htmlspecialchars((string)$v, ENT_QUOTES) . '"' . ((string)$cfg[$k] === (string)$v ? ' selected' : '') . '>' . htmlspecialchars($l) . '</option>';
    return $h . '</select></label>';
};
$color = static fn(string $k, string $label) => '<div class="color-row" data-consent-color data-fallback="' . htmlspecialchars((string)ConsentSettings::defaults()[$k]) . '"><span>' . htmlspecialchars($label) . '</span>'
    . '<input type="hidden" name="consent[' . $k . ']" value="' . htmlspecialchars((string)$cfg[$k], ENT_QUOTES) . '"></div>';
$range = static fn(string $k, string $label, int $min, int $max, string $unit) => '<label class="range-field"><span class="range-head">' . htmlspecialchars($label) . '<span class="range-val" data-val-for="' . $k . '">' . (int)$cfg[$k] . $unit . '</span></span>'
    . '<input type="range" name="consent[' . $k . ']" min="' . $min . '" max="' . $max . '" value="' . (int)$cfg[$k] . '" data-unit="' . $unit . '"></label>';
$check = static fn(string $k, string $label) => '<label class="radio"><input type="checkbox" name="consent[' . $k . ']" value="1"' . ($cfg[$k] ? ' checked' : '') . '> ' . htmlspecialchars($label) . '</label>';
$fontOpts = [];
foreach ($fonts as [$slug, $label]) $fontOpts[$slug] = $label;
$scripts = $cfg['scripts'];
$scripts[] = ['type' => 'ga4', 'id' => '', 'cat' => 'statistics'];
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Süti-kezelés', 'extraCss' => ['/assets/consent.css']]) ?>
<main class="consent-editor">
  <form id="consent-form" class="consent-panel" method="post" action="<?= $attr($admin . '/consent') ?>">
    <?= Csrf::field() ?>
    <div class="heading-row"><h1>Süti-kezelés</h1><button type="submit">Mentés</button></div>
    <?= $check('enabled', 'Süti-tájékoztató bekapcsolása a weboldalon') ?>

    <details open><summary>Szövegek</summary>
      <?= $text('title', 'Cím') ?>
      <label>Üzenet<textarea name="consent[message]" rows="4" maxlength="1500"><?= $e($cfg['message']) ?></textarea></label>
      <div class="consent-policy">
        <div class="row">
          <label>Adatkezelési tájékoztató oldala<select name="consent[policyPage]" id="policy-page">
            <option value="0" <?= $cfg['policyPage'] ? '' : 'selected' ?>>– Egyéni cím megadása –</option>
            <?php foreach ($pages as $p): ?><option value="<?= (int)$p['id'] ?>" <?= (int)$cfg['policyPage'] === (int)$p['id'] ? 'selected' : '' ?>><?= $e($p['title']) ?> (/<?= $e($p['slug']) ?><?= $p['status'] !== 'published' ? ', piszkozat' : '' ?>)</option><?php endforeach ?>
          </select></label>
          <?= $text('policyLabel', 'A link szövege') ?>
        </div>
        <div class="policy-url" <?= $cfg['policyPage'] ? 'hidden' : '' ?>><?= $text('policyUrl', 'Tájékoztató címe (/oldal vagy https://…)', 500) ?></div>
        <?php if ($policy): ?>
          <p class="small <?= $policyLive ? 'muted' : 'consent-warn' ?>">
            <?= $policyLive ? 'A süti-ablakban a(z) „' . $e($policy['title']) . '” oldalra mutat a link; más nyelvű oldalon a lefordított változatra.' : '⚠ A(z) „' . $e($policy['title']) . '” oldal még nincs közzétéve, ezért a link addig nem jelenik meg a süti-ablakban.' ?>
            <a href="<?= $attr($admin . '/content/edit/' . (int)$policy['id']) ?>">Oldal szerkesztése</a></p>
        <?php endif ?>
        <?= $check('policyNewTab', 'A tájékoztató új lapon nyíljon meg') ?>
        <p class="muted small">Az adatkezelési oldalon a süti-ablak középső ablak helyett dobozként jelenik meg, hogy ne takarja el a szöveget.</p>
      </div>
      <div class="row"><?= $text('btnAccept', 'Elfogadás gomb') ?><?= $text('btnReject', 'Elutasítás gomb') ?></div>
      <div class="row"><?= $text('btnSettings', 'Beállítások gomb') ?><?= $text('btnSave', 'Mentés gomb') ?></div>
    </details>

    <details class="privacy-sample" <?= $cfg['policyPage'] || $cfg['policyUrl'] !== '' ? '' : 'open' ?>><summary>Minta adatkezelési tájékoztató</summary>
      <p class="muted small">Elkészítünk egy általános, GDPR-szerkezetű adatkezelési tájékoztatót <b>piszkozat</b> oldalként (adatkezelő, kezelt adatok és célok, sütik, adatfeldolgozók, érintetti jogok, jogorvoslat), és a süti-ablak erre hivatkozik.
        A szöveg kiindulópont, <b>nem jogi tanács</b>: közzététel előtt ellenőrizd. Amit most nem adsz meg, [szögletes zárójelben] marad a szövegben, és a szerkesztőben pótolhatod.</p>
      <?php if ($sampleExists): ?><p class="small consent-warn">Már van ilyen oldal (<a href="<?= $attr($admin . '/content/edit/' . (int)$sampleExists) ?>">megnyitás</a>); egy újabb minta külön oldalként, sorszámozott címmel jön létre.</p><?php endif ?>
      <div class="row-wrap">
        <?php foreach (\Flow\Consent\PrivacyTemplate::FIELDS as $k => [$label, $ph]): ?>
          <label><?= $e($label) ?><input form="privacy-form" name="co[<?= $attr($k) ?>]" maxlength="200" placeholder="<?= $attr($ph ?: 'nincs') ?>"></label>
        <?php endforeach ?>
      </div>
      <p class="small"><b>Szerepeljen benne:</b></p>
      <?php foreach (['stats' => 'Beépített látogatásmérés (süti nélkül)', 'forms' => 'Kapcsolatfelvétel, űrlapok', 'members' => 'Regisztráció, felhasználói fiók', 'booking' => 'Időpontfoglalás'] as $k => $l): ?>
        <label class="radio"><input form="privacy-form" type="checkbox" name="f_<?= $k ?>" value="1" <?= !empty($features[$k]) ? 'checked' : '' ?>> <?= $e($l) ?></label>
      <?php endforeach ?>
      <p class="muted small">A sütikről szóló rész a fenti kategóriákból és szkriptekből készül (a jelenleg mentett beállítások szerint).</p>
      <button type="submit" form="privacy-form" class="secondary">Minta oldal létrehozása</button>
    </details>

    <details><summary>Kategóriák</summary>
      <div class="consent-cat"><b>Szükséges</b> <small class="muted">(mindig be van kapcsolva)</small>
        <?= $text('necessaryLabel', 'Név') ?>
        <label>Leírás<textarea name="consent[necessaryDesc]" rows="2" maxlength="400"><?= $e($cfg['necessaryDesc']) ?></textarea></label></div>
      <?php foreach ($cfg['cats'] as $k => $c): ?>
        <div class="consent-cat">
          <label class="radio"><input type="checkbox" name="consent[cats][<?= $attr($k) ?>][on]" value="1" <?= $c['on'] ? 'checked' : '' ?>> <b><?= $e(ConsentSettings::CATS[$k]) ?></b> kategória használata</label>
          <label>Név<input name="consent[cats][<?= $attr($k) ?>][label]" maxlength="60" value="<?= $attr($c['label']) ?>"></label>
          <label>Leírás<textarea name="consent[cats][<?= $attr($k) ?>][desc]" rows="2" maxlength="400"><?= $e($c['desc']) ?></textarea></label>
        </div>
      <?php endforeach ?>
    </details>

    <details open><summary>Megjelenés</summary>
      <?= $sel('layout', 'Elhelyezés', ConsentSettings::LAYOUTS) ?>
      <?= $sel('btnStyle', 'Gombok stílusa', ['filled' => 'Kitöltött', 'outline' => 'Körvonalas', 'pill' => 'Kapszula']) ?>
      <?= $check('equalButtons', 'Az elutasítás gomb ugyanolyan hangsúlyos, mint az elfogadás (ajánlott, GDPR)') ?>
      <?= $sel('font', 'Betűtípus', $fontOpts) ?>
      <div class="color-rows">
        <?= $color('bg', 'Háttér') ?><?= $color('fg', 'Szöveg') ?><?= $color('accent', 'Fő gomb háttere') ?><?= $color('accentFg', 'Fő gomb szövege') ?>
        <?= $color('btn2Bg', 'Másodlagos gomb háttere') ?><?= $color('btn2Fg', 'Másodlagos gomb szövege') ?><?= $color('overlay', 'Elsötétítés (ablaknál)') ?>
      </div>
      <?= $range('radius', 'Lekerekítés', 0, 40, 'px') ?>
      <?= $range('btnRadius', 'Gombok lekerekítése', 0, 40, 'px') ?>
      <?= $range('width', 'Szélesség (doboz, ablak)', 300, 720, 'px') ?>
      <?= $sel('shadow', 'Árnyék', ['none' => 'Nincs', 's' => 'Enyhe', 'm' => 'Közepes', 'l' => 'Erős']) ?>
      <?= $sel('anim', 'Megjelenési animáció', ConsentSettings::ANIMS) ?>
      <?= $range('animDur', 'Animáció hossza', 150, 1500, ' ms') ?>
      <?= $range('animDelay', 'Megjelenés késleltetése az oldal betöltése után', 0, 10, ' mp') ?>
      <?= $check('animOut', 'Döntés után animálva tűnjön el') ?>
      <p class="muted small">Ha a látogató a rendszerében kikapcsolta az animációkat (mozgáscsökkentés), a süti-ablak animáció nélkül jelenik meg.</p>
      <?= $sel('reopen', 'Újranyitó gomb', ['left' => 'Bal alul', 'right' => 'Jobb alul', 'none' => 'Nincs (link: #suti-beallitasok)']) ?>
      <?= $text('reopenLabel', 'Újranyitó gomb felirata (képernyőolvasónak)') ?>
    </details>

    <details><summary>Szkriptek (csak hozzájárulás után töltődnek be)</summary>
      <p class="muted small">Google Analytics és Tag Manager esetén a Google Consent Mode v2 is működik. Üres sort mentéskor kihagyunk.</p>
      <div class="consent-scripts">
        <?php foreach ($scripts as $i => $s): ?>
          <div class="row consent-script">
            <label>Típus<select name="consent[scripts][<?= $i ?>][type]"><?php foreach (ConsentSettings::SCRIPT_TYPES as $t => $l): ?><option value="<?= $attr($t) ?>" <?= $t === $s['type'] ? 'selected' : '' ?>><?= $e($l) ?></option><?php endforeach ?></select></label>
            <label>Azonosító / cím<input name="consent[scripts][<?= $i ?>][id]" value="<?= $attr($s['id']) ?>" placeholder="G-XXXXXXX, GTM-XXXX, pixel szám vagy https://…"></label>
            <label>Kategória<select name="consent[scripts][<?= $i ?>][cat]"><?php foreach (ConsentSettings::CATS as $c => $l): ?><option value="<?= $attr($c) ?>" <?= $c === $s['cat'] ? 'selected' : '' ?>><?= $e($l) ?></option><?php endforeach ?></select></label>
          </div>
        <?php endforeach ?>
      </div>
    </details>

    <details><summary>Egyéb</summary>
      <?= $range('expiryDays', 'A döntés érvényessége', 30, 395, ' nap') ?>
      <?= $check('statsNeedConsent', 'A beépített látogatásmérés is csak „Statisztika” hozzájárulással fusson (alapból süti nélküli, ezért nem kell)') ?>
      <label class="radio"><input type="checkbox" name="ask_again" value="1"> Mentéskor mindenkitől kérjünk újra hozzájárulást (pl. új szkript esetén)</label>
      <p class="muted small">Az oldalon bárhol elhelyezhetsz egy linket a beállítások újranyitásához: <code>#suti-beallitasok</code> címmel (pl. a lábléc menüjében).</p>
    </details>
  </form>
  <form id="privacy-form" method="post" action="<?= $attr($admin . '/consent/privacy-page') ?>" hidden><?= Csrf::field() ?></form>

  <section class="consent-side">
    <div class="consent-preview-head"><b>Élő előnézet</b>
      <span class="seg"><a href="#" data-pv="banner" aria-current="page">Első megjelenés</a><a href="#" data-pv="prefs">Beállítások</a></span>
      <button type="button" class="secondary small" id="consent-replay" title="Animáció lejátszása">▶ Animáció</button></div>
    <div class="consent-stage" id="consent-stage"><div class="stage-page"><span></span><span></span><span></span><span></span></div></div>

    <section class="card wide-card consent-log">
      <div class="heading-row"><h2>Hozzájárulások (30 nap)</h2><a class="small" href="<?= $attr($admin . '/consent/export') ?>">CSV letöltése</a></div>
      <?php if (!$log['total']): ?><p class="muted small">Még nincs naplózott döntés.</p><?php else: ?>
      <div class="consent-sum">
        <?php foreach (ConsentLog::ACTIONS as $k => $l): ?><div><b><?= (int)$log['actions'][$k] ?></b><span><?= $e($l) ?></span><small class="muted"><?= round($log['actions'][$k] / max(1, $log['total']) * 100) ?>%</small></div><?php endforeach ?>
      </div>
      <table class="table small">
        <thead><tr><th>Időpont</th><th>Azonosító</th><th>Döntés</th><th>Kategóriák</th></tr></thead>
        <tbody><?php foreach (array_slice($log['recent'], 0, 12) as $r): ?>
          <tr><td><?= $e(date('Y.m.d. H:i', (int)$r['ts'])) ?></td><td><code><?= $e(substr((string)$r['consent_id'], 0, 8)) ?>…</code></td><td><?= $e(ConsentLog::ACTIONS[$r['action']] ?? $r['action']) ?></td><td><?= $e($r['categories'] ?: '–') ?></td></tr>
        <?php endforeach ?></tbody>
      </table>
      <?php endif ?>
      <p class="muted small">A napló nem tartalmaz személyes adatot: csak a látogató böngészőjében tárolt véletlen azonosítót, a döntést, a beállítások verzióját (most: <?= (int)$cfg['version'] ?>) és az oldalt.</p>
    </section>
  </section>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/color.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/consent.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/consent-admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
