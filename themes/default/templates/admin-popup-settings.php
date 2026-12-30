<?php
/**
 * A felugró ablak beállításai a szerkesztő Megjelenés fülén (admin-editor.php tölti be).
 * @var callable $e @var callable $attr @var array $part @var array $pageOptions @var string $popupTz @var array $langOptions
 */
use Flow\Content\Popups;
$pp = Popups::sanitize($part['style']['popup'] ?? []);
$n = static fn(string $k) => 'style[popup][' . $k . ']';
$sel = static function (string $k, array $list) use ($pp, $n, $attr): string {
    $h = '<select name="' . $n($k) . '" data-pp="' . $k . '">';
    foreach ($list as $v => $l) $h .= '<option value="' . $attr((string)$v) . '"' . ((string)$pp[$k] === (string)$v ? ' selected' : '') . '>' . htmlspecialchars($l) . '</option>';
    return $h . '</select>';
};
?>
<div class="pp-settings" data-popup-settings>
  <fieldset class="plain pp-on-box">
    <input type="hidden" name="<?= $n('on') ?>" value="0">
    <label class="radio pp-switch"><input type="checkbox" name="<?= $n('on') ?>" value="1" <?= $pp['on'] ? 'checked' : '' ?>> <b>Bekapcsolva</b> – a beállított szabályok szerint megjelenik</label>
    <p class="muted small">Megnyitás linkkel vagy gombbal: <code>#popup-<?= (int)$part['id'] ?></code> <button type="button" class="link small" data-copy="#popup-<?= (int)$part['id'] ?>">Másolás</button><br>
      Bezárás egy gombbal az ablakon belül: <code>#bezar</code></p>
  </fieldset>

  <fieldset class="plain">
    <legend>Elhelyezés és kinézet</legend>
    <label>Hol jelenjen meg a képernyőn<?= $sel('pos', Popups::POS) ?></label>
    <label>Szélesség <span class="muted small" data-pp-out="width"><?= (int)$pp['width'] ?> px</span>
      <input type="range" min="240" max="1400" step="10" name="<?= $n('width') ?>" value="<?= (int)$pp['width'] ?>" data-pp-var="--fp-w" data-unit="px"></label>
    <label>Sarkok kerekítése <span class="muted small" data-pp-out="radius"><?= (int)$pp['radius'] ?> px</span>
      <input type="range" min="0" max="40" step="1" name="<?= $n('radius') ?>" value="<?= (int)$pp['radius'] ?>" data-pp-var="--fp-r" data-unit="px"></label>
    <label>Animáció<?= $sel('anim', ['zoom' => 'Nagyítás', 'fade' => 'Áttűnés', 'slide-up' => 'Beúszás alulról', 'slide-down' => 'Beúszás felülről', 'slide-left' => 'Beúszás jobbról', 'slide-right' => 'Beúszás balról', 'none' => 'Nincs']) ?></label>
    <button type="button" class="secondary small-btn" data-pp-play>▶ Megnyitás lejátszása</button>
    <label>Háttér az ablak mögött<?= $sel('backdrop', ['dim' => 'Elsötétítve', 'blur' => 'Elsötétítve és elmosva', 'none' => 'Nincs (az oldal használható marad)']) ?></label>
    <div class="color-row<?= $pp['overlay'] === '' ? ' is-default' : '' ?>" data-pp-color="overlay" data-fallback="#0f172a99">
      <input type="hidden" name="<?= $n('overlay') ?>" value="<?= $attr($pp['overlay']) ?>"><span>Az elsötétítés színe</span>
      <button type="button" class="icon-btn" data-pp-clear title="Alapértelmezett">✕</button></div>
    <label>Bezáró gomb<?= $sel('closeBtn', ['in' => 'Az ablakon belül (jobbra fent)', 'out' => 'Az ablakon kívül (a sarkán)', 'none' => 'Nincs (csak #bezar gombbal vagy Esc-cel)']) ?></label>
    <input type="hidden" name="<?= $n('closeOverlay') ?>" value="0">
    <label class="radio"><input type="checkbox" name="<?= $n('closeOverlay') ?>" value="1" <?= $pp['closeOverlay'] ? 'checked' : '' ?>> Bezárul, ha mellé kattintanak</label>
    <label>Automatikus bezárás (mp, 0 = nem zárul be magától)<input type="number" min="0" max="600" name="<?= $n('autoClose') ?>" value="<?= (int)$pp['autoClose'] ?>"></label>
    <p class="muted small">Az ablak háttérszínét és szövegszínét lent, a <b>Színek</b> résznél állíthatod.</p>
  </fieldset>

  <fieldset class="plain">
    <legend>Mikor nyíljon meg?</legend>
    <label>Esemény<?= $sel('trigger', Popups::TRIGGERS) ?></label>
    <label data-pp-when="trigger=delay">Késleltetés (másodperc)<input type="number" min="0" max="3600" name="<?= $n('delay') ?>" value="<?= (int)$pp['delay'] ?>"></label>
    <label data-pp-when="trigger=scroll">Az oldal hány százalékánál<input type="number" min="1" max="100" name="<?= $n('scroll') ?>" value="<?= (int)$pp['scroll'] ?>"></label>
    <label data-pp-when="trigger=idle">Tétlenség (másodperc)<input type="number" min="5" max="3600" name="<?= $n('idle') ?>" value="<?= (int)$pp['idle'] ?>"></label>
    <p class="muted small" data-pp-when="trigger=exit">Asztali gépen akkor nyílik meg, amikor az egér elhagyja az ablakot felfelé (a fülek vagy a bezárás felé). Mobilon, ahol ez nem érzékelhető, egy gyors visszagörgetés váltja ki.</p>
    <p class="muted small" data-pp-when="trigger=click">Magától nem nyílik meg: tegyél az oldalra egy gombot vagy linket, amelynek a címe <code>#popup-<?= (int)$part['id'] ?></code>.</p>
  </fieldset>

  <fieldset class="plain">
    <legend>Időzítés</legend>
    <div class="pp-two">
      <label>Megjelenés kezdete<input type="datetime-local" name="<?= $n('from') ?>" value="<?= $attr($pp['from']) ?>"></label>
      <label>Megjelenés vége<input type="datetime-local" name="<?= $n('to') ?>" value="<?= $attr($pp['to']) ?>"></label>
    </div>
    <div class="pp-days" role="group" aria-label="A hét napjai">
      <span class="small">A hét napjai</span>
      <?php foreach (Popups::DAYS as $d => $l): ?><label class="pp-day"><input type="checkbox" name="<?= $n('days') ?>[]" value="<?= $d ?>" <?= in_array($d, $pp['days'], true) ? 'checked' : '' ?>><span><?= $l ?></span></label><?php endforeach ?>
    </div>
    <div class="pp-two pp-two--time">
      <label>Naponta ettől<input type="time" name="<?= $n('tFrom') ?>" value="<?= $attr($pp['tFrom']) ?>"></label>
      <label>eddig<input type="time" name="<?= $n('tTo') ?>" value="<?= $attr($pp['tTo']) ?>"></label>
    </div>
    <p class="muted small">Üresen hagyva nincs korlát (ha egy napot sem jelölsz be, minden nap megjelenik). Az időpontok a webhely időzónájában értendők: <b><?= $e($popupTz) ?></b>. Az éjfélen átnyúló idősáv is működik (pl. 22:00–02:00).</p>
  </fieldset>

  <fieldset class="plain">
    <legend>Milyen gyakran?</legend>
    <label>Ugyanannak a látogatónak<?= $sel('freq', Popups::FREQ) ?></label>
    <label data-pp-when="freq=days">Hány naponta<input type="number" min="1" max="365" name="<?= $n('freqDays') ?>" value="<?= (int)$pp['freqDays'] ?>"></label>
    <p class="muted small">A számlálás a látogató böngészőjében történik, sütit nem használ. Linkre kattintva a gyakoriságtól függetlenül mindig megnyílik.</p>
  </fieldset>

  <fieldset class="plain sb-where">
    <legend>Hol jelenjen meg?</legend>
    <label>Oldalak<?= $sel('where', ['all' => 'Minden oldalon és bejegyzésben', 'except' => 'Mindenhol, kivéve a kijelölteket', 'only' => 'Csak a kijelölt oldalakon']) ?></label>
    <div class="sb-pages" data-pp-when="where=except,only">
      <input type="search" placeholder="Keresés…" data-pp-filter aria-label="Oldalak szűrése">
      <div class="sb-page-list">
        <?php $chosen = array_flip($pp['pages']); foreach ($pageOptions ?? [] as $o): ?>
          <label class="radio"><input type="checkbox" name="<?= $n('pages') ?>[]" value="<?= (int)$o['id'] ?>" <?= isset($chosen[(int)$o['id']]) ? 'checked' : '' ?>>
            <span><?= $e((string)$o['title']) ?> <small class="muted"><?= $o['type'] === 'post' ? 'bejegyzés' : 'oldal' ?><?= ($o['lang'] ?? '') !== '' ? ' · ' . $e(strtoupper((string)$o['lang'])) : '' ?></small></span></label>
        <?php endforeach ?>
      </div>
    </div>
    <label>Eszköz<?= $sel('device', ['all' => 'Minden eszközön', 'desktop' => 'Csak asztali gépen és tableten', 'mobile' => 'Csak mobilon']) ?></label>
    <?php if (!empty($langOptions)): ?>
    <label>Nyelv<?= $sel('lang', ['' => 'Minden nyelven'] + $langOptions) ?></label>
    <?php endif ?>
  </fieldset>
</div>
