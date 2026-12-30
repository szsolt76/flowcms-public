<?php
/** @var callable $e @var callable $attr @var View $view @var array $item @var array $label @var array $revisions @var ?string $publicUrl @var string $admin @var string $nonce @var ?array $flash @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
$isNew = $item['id'] === null;
$isProduct = ($item['type'] ?? '') === 'product'; // webáruház: a termék hosszú leírása
$part = $part ?? null; // sablonrész (fejléc / lábléc / oldalsáv) szerkesztése
$partStyle = $part['style'] ?? [];
$colorField = static function (string $k, string $label) use ($partStyle, $attr): string {
    $v = (string)($partStyle[$k] ?? '');
    // a színválasztót (átlátszósággal) a editor.js teszi elé: FlowColor.control
    return '<div class="color-row' . ($v === '' ? ' is-default' : '') . '" data-part-color="' . $attr($k) . '">'
        . '<input type="hidden" name="style[' . $attr($k) . ']" value="' . $attr($v) . '"><span>' . htmlspecialchars($label) . '</span>'
        . '<button type="button" class="icon-btn" data-part-clear title="Alapértelmezett">✕</button></div>';
};
?>
<!doctype html>
<html lang="hu" data-scheme="<?= $attr(isset($me) ? $me->scheme() : 'light') ?>">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= $e($part ? $part['name'] : ($isNew ? 'Új ' . $label[1] : (string)$item['title'])) ?> – FlowCMS szerkesztő</title>
<link rel="stylesheet" href="<?= $asset('/assets/admin.css') ?>"><?php if ($hasAsset('/assets/pro/pro-admin.css')): ?><link rel="stylesheet" href="<?= $asset('/assets/pro/pro-admin.css') ?>"><?php endif ?><link rel="icon" type="image/svg+xml" href="<?= $asset('/assets/brand/favicon.svg') ?>"><link rel="apple-touch-icon" href="<?= $asset('/assets/brand/apple-touch-icon.png') ?>"></head>
<body class="builder">
<form id="editor-form" method="post" action="<?= $attr($admin . ($part ? '/parts/save' : '/content/save')) ?>"<?= $part ? ' data-part-kind="' . $attr($part['kind']) . '"' : '' ?>>
  <?= Csrf::field() ?>
  <input type="hidden" name="id" value="<?= $attr((string)($item['id'] ?? '')) ?>">
  <input type="hidden" name="type" value="<?= $attr($item['type']) ?>">
  <input type="hidden" name="blocks" id="blocks-input">

  <header class="builder-bar">
    <?php if ($part): ?>
    <a class="builder-back" href="<?= $attr($admin . ($part['kind'] === 'popup' ? '/popups' : '/parts')) ?>" title="Vissza: <?= $part['kind'] === 'popup' ? 'Felugró ablakok' : 'Megjelenés' ?>">←</a>
    <input class="builder-title" name="title" required maxlength="120" value="<?= $attr($part['name']) ?>" aria-label="Név">
    <span class="part-badge"><?= $part['kind'] === 'popup' ? 'Felugró ablak – a Megjelenés fülön állítod, hol és mikor' : ($part['kind'] === 'mega' ? 'Mega menü panel – a menüpont alatt nyílik le' : $e(['header' => 'Fejléc', 'footer' => 'Lábléc', 'sidebar' => 'Oldalsáv'][$part['kind']] ?? '') . ' – minden oldalon közös') ?></span>
    <?php else: ?>
    <a class="builder-back" href="<?= $attr($isProduct ? $admin . '/shop/products/edit/' . (int)($productRef['id'] ?? 0) : $admin . '/content/' . $item['type']) ?>" title="<?= $isProduct ? 'Vissza a termékhez' : 'Vissza a listához' ?>">←</a>
    <input class="builder-title" name="title" required maxlength="255"<?= $isProduct ? ' readonly title="A termék neve (a termék adatlapján módosítható)"' : '' ?> placeholder="<?= $item['type'] === 'doc' ? 'A súgócikk címe…' : 'Az oldal címe…' ?>" value="<?= $attr($item['title']) ?>" aria-label="Cím">
    <?php endif ?>
    <div class="device-switch" role="group" aria-label="Nézet">
      <button type="button" data-device="desktop" class="on" title="Asztali nézet">🖥</button>
      <button type="button" data-device="tablet" title="Tablet nézet">▭</button>
      <button type="button" data-device="mobile" title="Mobil nézet">📱</button>
    </div>
    <button type="button" class="nav-toggle" id="nav-toggle" aria-pressed="false" aria-controls="nav-panel" title="Elemtérkép: az elemek fa szerkezetben, húzással átrendezhetők (Ctrl+I)">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h6M4 5v14M4 12h6M4 19h6M13 5h7M13 12h7M13 19h7"/></svg> Elemtérkép</button>
    <span class="spacer"></span>
    <span class="muted small" id="dirty-note" hidden>Nem mentett változások</span>
    <?php if ($publicUrl): ?><a class="button secondary" href="<?= $attr($publicUrl) ?>" target="_blank" rel="noopener">Megtekintés ↗</a><?php endif ?>
    <button type="submit" title="Mentés (Ctrl+S)">Mentés</button>
  </header>

  <aside class="builder-panel">
    <nav class="tabs" role="tablist">
      <button type="button" role="tab" data-tab="elements" class="on">Elemek</button>
      <button type="button" role="tab" data-tab="settings">Beállítások</button>
      <button type="button" role="tab" data-tab="page"><?= $part ? 'Megjelenés' : 'Oldal' ?></button>
    </nav>

    <section class="tab-pane" data-pane="elements">
      <div class="pal-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/></svg>
        <input type="search" id="palette-search" placeholder="Elem keresése…" aria-label="Elem keresése" autocomplete="off"></div>
      <div id="palette" data-preview-url="<?= $attr($admin . '/blocks/preview') ?>" data-fav-url="<?= $attr($admin . '/prefs/favorites') ?>"></div>
      <script type="application/json" id="palette-favs"><?= json_encode(array_values(isset($me) ? ($me->prefs['favorites'] ?? []) : []), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
      <p class="muted small">Húzd az elemet az oldalra, vagy kattints rá. A ☆ csillaggal a Kedvencek közé teheted.</p>
      <p class="muted small hint">Tipp: vidd az egeret egy elem fölé a vásznon, és kattints rá a beállításaihoz. A szövegeket közvetlenül az oldalon írhatod át.</p>
    </section>

    <section class="tab-pane" data-pane="settings" hidden>
      <div id="settings"><p class="muted">Kattints egy elemre az oldalon a beállításaihoz.</p></div>
    </section>

    <section class="tab-pane" data-pane="page" hidden>
      <?php if ($part): ?>
      <p class="muted small">A változások azonnal látszanak a vásznon. Mentés után minden oldalon érvényesek.</p>
      <?php if ($part['kind'] === 'popup'): ?><?= $view->render('admin-popup-settings', get_defined_vars()) ?><?php endif ?>
      <div id="band-styles" class="band-styles"></div>
      <h3 class="band-h">A teljes <?= $part['kind'] === 'header' ? 'fejléc' : ($part['kind'] === 'footer' ? 'lábléc' : ($part['kind'] === 'popup' ? 'ablak' : 'rész')) ?></h3>
      <fieldset class="plain part-style">
        <legend>Színek</legend>
        <?= $colorField('bg', 'Háttér') ?><?= $colorField('color', 'Szöveg') ?><?= $colorField('link', 'Linkek') ?><?= $colorField('border', 'Szegély / elválasztó vonal') ?>
      </fieldset>
      <label>Belső térköz
        <select name="style[padding]" data-part-class="part-pad-">
          <?php foreach (['m' => 'Normál', 's' => 'Kicsi', 'l' => 'Nagy', 'none' => 'Nincs'] as $k => $l): ?><option value="<?= $k ?>" <?= ($partStyle['padding'] ?? 'm') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach ?>
        </select></label>
      <?php if (in_array($part['kind'], ['header', 'footer'], true)): $tlOpts = $part['kind'] === 'header'
          ? ['' => 'Nincs (saját összeállítás)', 'classic' => 'Klasszikus', 'cta' => 'Gombbal', 'center' => 'Középre zárt', 'topbar' => 'Felső sávval', 'news' => 'Hírportál', 'split' => 'Középső menüvel']
          : ['' => 'Nincs (saját összeállítás)', 'simple' => 'Egysoros', 'center' => 'Középre zárt', 'columns' => 'Oszlopos', 'cta' => 'Felhívással']; ?>
      <label>A téma elrendezésének stílusa
        <select name="style[tlayout]" data-part-class="tl-">
          <?php foreach ($tlOpts as $k => $l): ?><option value="<?= $k ?>" <?= ($partStyle['tlayout'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach ?>
        </select></label>
      <p class="muted small">Témaválasztáskor áll be. Az egyes sorok (sávok) színét és stílusát fent, a „Sávok megjelenése” részben állíthatod.</p>
      <?php endif ?>
      <?php if ($part['kind'] === 'popup'): ?>
      <?php elseif ($part['kind'] !== 'sidebar'): ?>
      <label>Tartalom szélessége
        <select name="style[width]" data-part-class="part-w-">
          <option value="contained" <?= ($partStyle['width'] ?? '') !== 'full' ? 'selected' : '' ?>>Az oldal szélességéig</option>
          <option value="full" <?= ($partStyle['width'] ?? '') === 'full' ? 'selected' : '' ?>>Teljes képernyőszélesség</option>
        </select></label>
      <?php else: ?>
      <label>Oldalsáv szélessége
        <select name="style[size]" data-part-class="part-size-">
          <?php foreach (['m' => 'Normál', 's' => 'Keskeny', 'l' => 'Széles'] as $k => $l): ?><option value="<?= $k ?>" <?= ($partStyle['size'] ?? 'm') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach ?>
        </select></label>
      <label>Elhelyezés
        <select name="style[edge]" data-part-class="part-edge-">
          <?php foreach (['content' => 'A tartalom szélességén belül', 'page' => 'A lap széléig érjen'] as $k => $l): ?><option value="<?= $k ?>" <?= ($partStyle['edge'] ?? 'content') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach ?>
        </select></label>
      <label>Magasság
        <select name="style[fill]" data-part-class="part-fill-">
          <?php foreach (['content' => 'A tartalmához igazodik', 'full' => 'Teljes magasságú (a fejléctől a láblécig)'] as $k => $l): ?><option value="<?= $k ?>" <?= ($partStyle['fill'] ?? 'content') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach ?>
        </select></label>
      <fieldset class="plain sb-spacing">
        <legend>Térközök (px, lehet 0 is)</legend>
        <?php foreach (['mTop' => ['Felül', '--sb-mt', 24], 'mBottom' => ['Alul', '--sb-mb', 0], 'mOuter' => ['A lap / tartalom szélétől', '--sb-mo', 0], 'gap' => ['A tartalomtól', '--sb-gap', 40]] as $k => [$l, $var, $def]): ?>
          <label><?= $l ?> <input type="number" min="0" max="200" step="1" name="style[<?= $k ?>]" value="<?= (int)($partStyle[$k] ?? $def) ?>" data-part-var="<?= $var ?>" data-default="<?= $def ?>"></label>
        <?php endforeach ?>
      </fieldset>
      <fieldset class="plain sb-where">
        <legend>Hol jelenjen meg?</legend>
        <label>Oldal
          <select name="style[side]" data-part-side>
            <option value="right" <?= ($partStyle['side'] ?? 'right') === 'right' ? 'selected' : '' ?>>Jobb oldalon</option>
            <option value="left" <?= ($partStyle['side'] ?? 'right') === 'left' ? 'selected' : '' ?>>Bal oldalon</option>
          </select></label>
        <label>Megjelenés
          <select name="style[show]" data-sb-show>
            <?= (static fn($cur) => implode('', array_map(static fn($v, $l) => '<option value="' . $v . '"' . ($cur === $v ? ' selected' : '') . '>' . $l . '</option>',
              ['manual', 'all', 'except', 'only'], ['Csak ahol az oldalnál kiválasztom', 'Minden oldalon és bejegyzésben', 'Mindenhol, kivéve a kijelölteket', 'Csak a kijelölt oldalakon'])))((string)($partStyle['show'] ?? 'manual')) ?>
          </select></label>
        <div class="sb-pages" data-sb-pages <?= in_array($partStyle['show'] ?? 'manual', ['except', 'only'], true) ? '' : 'hidden' ?>>
          <input type="search" placeholder="Keresés…" data-sb-filter aria-label="Oldalak szűrése">
          <div class="sb-page-list">
            <?php $sel = array_flip($partStyle['pages'] ?? []); foreach ($pageOptions ?? [] as $o): ?>
              <label class="radio"><input type="checkbox" name="style[pages][]" value="<?= (int)$o['id'] ?>" <?= isset($sel[(int)$o['id']]) ? 'checked' : '' ?>>
                <span><?= $e((string)$o['title']) ?> <small class="muted"><?= $o['type'] === 'post' ? 'bejegyzés' : 'oldal' ?><?= ($o['lang'] ?? '') !== '' ? ' · ' . $e(strtoupper((string)$o['lang'])) : '' ?></small></span></label>
            <?php endforeach ?>
          </div>
        </div>
        <p class="muted small">Egy oldal szerkesztőjében (Oldal fül → Elrendezés) ez felülbírálható: ott választhatsz másik oldalsávot, vagy kikapcsolhatod.</p>
      </fieldset>
      <?php endif ?>
      <?php $opt = static fn(string $k, array $list, string $def) => implode('', array_map(static fn($v, $l) => '<option value="' . $v . '"' . ((string)($partStyle[$k] ?? $def) === (string)$v ? ' selected' : '') . '>' . $l . '</option>', array_keys($list), $list)); ?>
      <?php if (!in_array($part['kind'], ['sidebar', 'mega', 'popup'], true)): ?>
      <label>Magasság (legalább)
        <select name="style[height]" data-part-class="part-h-">
          <?= $opt('height', ['auto' => 'Automatikus (a tartalomhoz igazodik)', '60' => '60 px', '80' => '80 px', '100' => '100 px', '120' => '120 px', '160' => '160 px', '200' => '200 px', '300' => '300 px'], 'auto') ?>
        </select></label>
      <fieldset class="plain">
        <legend>Animáció</legend>
        <label>Megjelenés
          <select name="style[anim]" data-part-anim="anim">
            <?= $opt('anim', ['none' => 'Nincs', 'fade' => 'Áttűnés', 'slide-up' => 'Beúszás alulról', 'slide-down' => 'Beúszás felülről', 'slide-left' => 'Beúszás jobbról', 'slide-right' => 'Beúszás balról', 'zoom' => 'Nagyítás'], 'none') ?>
          </select></label>
        <label>Időtartam
          <select name="style[animDur]" data-part-anim="dur">
            <?= $opt('animDur', ['300' => 'Gyors (0,3 mp)', '600' => 'Normál (0,6 mp)', '1000' => 'Lassú (1 mp)', '1500' => 'Nagyon lassú (1,5 mp)'], '600') ?>
          </select></label>
        <button type="button" class="secondary small-btn" data-part-play>▶ Lejátszás</button>
      </fieldset>
      <?php endif ?>
      <?php if ($part['kind'] === 'header'): ?>
      <fieldset class="plain part-sticky-box">
        <legend>Ragadós fejléc</legend>
        <label class="radio"><input type="checkbox" name="style[sticky]" value="1" data-part-toggle="part-sticky" <?= !empty($partStyle['sticky']) ? 'checked' : '' ?>> Ragadós fejléc (görgetéskor fent marad)</label>
        <div class="sticky-opts" data-sticky-opts>
          <label>Görgetéskor összemegy
            <select name="style[shrink]" data-part-class="part-shrink-">
              <?= $opt('shrink', ['none' => 'Nem', 's' => 'Kicsit', 'm' => 'Közepesen', 'l' => 'Erősen'], 'none') ?>
            </select></label>
          <?= $colorField('bgScrolled', 'Háttér görgetve') ?><?= $colorField('colorScrolled', 'Szöveg görgetve') ?>
          <p class="muted small">Más logó vagy más menü görgetéskor: tegyél be két logót (menüt), és az elem beállításainál válaszd a <b>Mikor látszik</b> mezőben, hogy „Csak fent” vagy „Csak görgetve”.</p>
          <button type="button" class="secondary small-btn" data-scrolled-preview aria-pressed="false">⇕ Görgetett állapot előnézete</button>
        </div>
      </fieldset>
      <?php endif ?>
      <?php if (($part['lang'] ?? '') !== '' && \Flow\I18n\Languages::enabled()): ?>
      <div class="mt-box" data-mt-url="<?= $attr($admin . '/parts/machine-translate') ?>" data-mt-id="<?= (int)$part['id'] ?>">
        <b class="small">Gépi fordítás</b>
        <div class="mt-row"><button type="button" class="secondary small-btn" data-mt-run>Az alapnyelvi változat fordítása → <?= $e(strtoupper($part['lang'])) ?></button></div>
        <small class="muted">Az elemek szövegei lecserélődnek az alapnyelvi <?= $e(['header' => 'fejléc', 'footer' => 'lábléc'][$part['kind']] ?? '') ?> lefordított szövegeire. Mentés előtt átnézheted.</small>
      </div>
      <?php endif ?>
      <?php if ($part['kind'] === 'mega'): ?><p class="muted small">Tipp: tegyél bele <b>Oszlopok</b> elemet, abba <b>Menü</b> (függőleges elrendezéssel), <b>Kép</b>, <b>Doboz</b> vagy <b>Gomb</b> elemeket. A panelt a <a href="<?= $attr($admin . '/menus') ?>" target="_blank">Menük</a> oldalon kapcsolod egy főmenüponthoz.</p><?php endif ?>
      <p class="muted small">Tipp: a <b>{ev}</b> és <b>{oldal}</b> szöveg helyére az aktuális év és az oldal neve kerül (pl. „© {ev} {oldal}”).</p>
      <?php else: ?>
      <label>Elrendezés
        <select name="layout" id="layout-select">
          <?php [$side, $sid] = \Flow\Content\SiteLayout::parseLayout((string)($item['layout'] ?? '')); ?>
          <option value="">Általános beállítás szerint (Megjelenés → oldalsáv)</option>
          <option value="none" <?= ($item['layout'] ?? '') === 'none' ? 'selected' : '' ?>>Teljes szélesség (oldalsáv nélkül)</option>
          <?php foreach ($sidebars as [$id, $name]): ?>
            <option value="right:<?= (int)$id ?>" <?= $side === 'right' && $sid === $id ? 'selected' : '' ?>>Oldalsáv jobbra: <?= $e($name) ?></option>
            <option value="left:<?= (int)$id ?>" <?= $side === 'left' && $sid === $id ? 'selected' : '' ?>>Oldalsáv balra: <?= $e($name) ?></option>
          <?php endforeach ?>
        </select>
        <?php if (!$sidebars): ?><small class="muted">Oldalsávot a <a href="<?= $attr($admin . '/parts') ?>" target="_blank">Megjelenés</a> oldalon hozhatsz létre.</small><?php endif ?>
      </label>
      <label>Téma
        <select name="theme" id="theme-select">
          <option value="">A weboldal témája szerint</option>
          <?php foreach ($themeOptions ?? [] as [$tid, $tname]): ?><option value="<?= $attr($tid) ?>" <?= ($item['theme'] ?? '') === $tid ? 'selected' : '' ?>><?= $e($tname) ?></option><?php endforeach ?>
        </select>
        <small class="muted">Témákat a <a href="<?= $attr($admin . '/themes') ?>" target="_blank">Megjelenés → Témák</a> oldalon választhatsz és szerkeszthetsz.</small>
      </label>
      <fieldset class="plain page-bg">
        <legend>Háttér</legend>
        <input type="hidden" name="bg_sent" value="1">
        <input type="hidden" name="bg" id="page-bg-input" value="<?= $attr((string)($item['bg'] ?? '')) ?>">
        <div id="page-bg-fields" class="page-bg-fields"></div>
        <small class="muted">Az egész weboldal hátterét a <a href="<?= $attr($admin . '/site') ?>" target="_blank">Megjelenés → Weboldal</a> oldalon állítod; itt ennek az oldalnak adhatsz sajátot.</small>
      </fieldset>
      <fieldset class="plain page-reset">
        <legend>Alapértékek</legend>
        <button type="button" class="secondary small-btn" data-page-reset="page">↺ Az oldal stílusa alapértékre</button>
        <small class="muted">A téma és a háttér újra a weboldal beállítását követi.</small>
        <button type="button" class="secondary small-btn" data-page-reset="blocks">↺ Minden elem stílusa alapértékre</button>
        <small class="muted">Az összes elem „Elrendezés és stílus” beállítása (méret, pozíció, margók, keret, árnyék, háttér) törlődik; a tartalmuk és a saját beállításaik megmaradnak. Mentésig visszavonható: hagyd el az oldalt mentés nélkül.</small>
      </fieldset>
      <?php if (!$isProduct && \Flow\I18n\Languages::enabled()): $L = \Flow\I18n\Languages::class; $myLang = (string)($item['lang'] ?? ''); $byLang = []; foreach ($translations ?? [] as $t) $byLang[(string)$t['lang']] = $t; ?>
      <fieldset class="plain lang-box">
        <legend>Nyelv és fordítások</legend>
        <label>Ennek a tartalomnak a nyelve
          <select name="lang">
            <?php foreach ($L::all() as $code => $lname): $st = $L::norm($code); ?>
              <option value="<?= $attr($code) ?>" <?= $st === $myLang ? 'selected' : '' ?><?= isset($byLang[$st]) && (int)$byLang[$st]['id'] !== (int)$item['id'] ? ' disabled' : '' ?>><?= $e($lname) ?></option>
            <?php endforeach ?>
          </select></label>
        <?php if ($item['id']): ?>
          <ul class="lang-tr">
            <?php foreach ($L::all() as $code => $lname): $st = $L::norm($code); $t = $byLang[$st] ?? null; ?>
              <li class="<?= $t && (int)$t['id'] === (int)$item['id'] ? 'is-self' : '' ?>">
                <span><span class="lang-badge"><?= $e(strtoupper($code)) ?></span> <?= $t ? $e((string)$t['title']) : '<span class="muted">nincs fordítás</span>' ?>
                  <?php if ($t && $t['status'] !== 'published'): ?><small class="muted">(piszkozat)</small><?php endif ?></span>
                <?php if ($t && (int)$t['id'] === (int)$item['id']): ?><small class="muted">ez</small>
                <?php elseif ($t): ?><a class="small" href="<?= $attr($admin . '/content/edit/' . (int)$t['id']) ?>">Szerkesztés →</a>
                <?php else: ?><button type="submit" class="link small" form="translate-<?= $attr($code) ?>">+ Fordítás készítése</button><?php endif ?>
              </li>
            <?php endforeach ?>
          </ul>
          <small class="muted">A fordítás az eredeti másolata lesz (piszkozatként): írd át a szövegeket, majd tedd közzé. Mentetlen változtatásaidat előbb mentsd el.</small>
          <?php $others = array_filter($translations ?? [], static fn($t) => (int)$t['id'] !== (int)$item['id']); if ($others): ?>
          <div class="mt-box" data-mt-url="<?= $attr($admin . '/content/machine-translate') ?>" data-mt-id="<?= (int)$item['id'] ?>">
            <b class="small">Gépi fordítás</b>
            <div class="mt-row">
              <select data-mt-source aria-label="Forrás">
                <?php foreach ($others as $t): ?><option value="<?= (int)$t['id'] ?>"<?= (string)$t['lang'] === '' ? ' selected' : '' ?>>erről: <?= $e(strtoupper($L::code((string)$t['lang']))) ?> – <?= $e(mb_strimwidth((string)$t['title'], 0, 30, '…')) ?></option><?php endforeach ?>
              </select>
              <button type="button" class="secondary small-btn" data-mt-run>Fordítás → <?= $e(strtoupper($L::code($myLang))) ?></button>
            </div>
            <small class="muted">A szövegek lecserélődnek a fordításra, az elrendezés marad. Mentés előtt átnézheted. Szolgáltató: <a href="<?= $attr($admin . '/languages#forditas') ?>">beállítások</a>.</small>
          </div>
          <?php endif ?>
        <?php endif ?>
      </fieldset>
      <?php endif ?>
      <?php if ($isProduct): ?>
      <input type="hidden" name="status" value="published"><input type="hidden" name="slug" value="<?= $attr($item['slug']) ?>">
      <p class="muted small">Ez a(z) <b><?= $e((string)($productRef['name'] ?? '')) ?></b> termék hosszú leírása: a termékoldalon a képek és a vásárlás doboz alatt jelenik meg. Az elrendezés, a téma és a háttér a termékoldalra érvényes. Az árakat, változatokat és képeket a <a href="<?= $attr($admin . '/shop/products/edit/' . (int)($productRef['id'] ?? 0)) ?>">termék adatlapján</a> állítod.</p>
      <?php else: ?>
      <label>Webcím
        <span class="slug-row muted small"><?php if ($item['type'] === 'doc'): ?><?= $e(($kbBase ?? '/tudasbazis') . '/') ?><span data-kb-slugcat>…</span>/<?php else: ?>/<?= $item['type'] === 'post' ? 'blog/' : '' ?><?php endif ?><input name="slug" value="<?= $attr($item['slug']) ?>" placeholder="automatikus" pattern="[a-z0-9\-]*"></span>
      </label>
      <fieldset class="plain">
        <legend>Állapot</legend>
        <label class="radio"><input type="radio" name="status" value="draft" <?= $item['status'] !== 'published' ? 'checked' : '' ?>> Piszkozat</label>
        <?php if ($canPublish ?? true): ?>
        <label class="radio"><input type="radio" name="status" value="published" <?= $item['status'] === 'published' ? 'checked' : '' ?>> Közzétéve</label>
        <?php $pa = (int)($item['published_at'] ?? 0); $future = $pa > time(); ?>
        <div class="publish-at">
          <label>Közzététel ideje
            <input type="datetime-local" name="publish_at" step="60" value="<?= $future ? $attr(date('Y-m-d\TH:i', $pa)) : '' ?>">
          </label>
          <small class="muted"><?= $future
            ? 'Időzítve: ' . $e(date('Y.m.d. H:i', $pa)) . '. Addig a látogatók nem látják, a listákban sem jelenik meg. Üresre állítva mentéskor azonnal megjelenik.'
            : 'Üresen: azonnal. Jövőbeli időpontnál a tartalom addig rejtve marad, és magától jelenik meg.' . ($pa ? ' Közzétéve: ' . $e(date('Y.m.d. H:i', $pa)) . '.' : '') ?></small>
        </div>
        <?php else: ?>
        <small class="muted">Közzétételi jogod nincs: a mentés piszkozatként történik, egy szerkesztő teheti közzé.</small>
        <?php endif ?>
      </fieldset>
      <?php endif /* product */ ?>
      <?php if ($item['type'] === 'doc'): ?>
      <fieldset class="plain kb-ed">
        <legend>Tudásbázis</legend>
        <input type="hidden" name="kb_sent" value="1">
        <label>Téma<select name="kb_cat" data-kb-cat>
          <option value="0" data-slug="cikk">– Téma nélkül –</option>
          <?php foreach ($kbCategories ?? [] as [$kid, $kname]): $kslug = ''; foreach ((\Flow\Core\Pro::module()?->docCategories() ?? []) as $kc) if ($kc['id'] === $kid) $kslug = $kc['slug']; ?>
            <option value="<?= (int)$kid ?>" data-slug="<?= $attr($kslug) ?>" <?= (int)($item['kb_cat'] ?? 0) === (int)$kid ? 'selected' : '' ?>><?= $e($kname) ?></option>
          <?php endforeach ?>
        </select></label>
        <label>Rövid leírás<textarea name="excerpt" maxlength="500" rows="3" placeholder="Egy-két mondat: a témalistában, a keresőben és a keresőmotorok találatai között látszik"><?= $e((string)($item['excerpt'] ?? '')) ?></textarea></label>
        <small class="muted">A cikk H2–H3 címsoraiból automatikusan tartalomjegyzék készül. Sorrend és témák: <a href="<?= $attr($admin . '/kb') ?>" target="_blank">Tudásbázis-építő ↗</a></small>
      </fieldset>
      <?php elseif (!$isProduct): ?>
      <fieldset class="plain">
        <legend>Kategóriák</legend>
        <input type="hidden" name="categories_sent" value="1">
        <?php if (!empty($categories)): ?>
          <div class="cat-box">
            <?php foreach ($categories as [$cid, $cname]): ?>
              <label class="radio"><input type="checkbox" name="categories[]" value="<?= (int)$cid ?>" <?= in_array($cid, $itemCategories ?? [], true) ? 'checked' : '' ?>> <?= $e($cname) ?></label>
            <?php endforeach ?>
          </div>
        <?php endif ?>
        <?php if ($canCategories ?? true): ?>
        <label>Új kategória<input name="new_category" maxlength="120" placeholder="Név – mentéskor létrejön és hozzárendelődik"></label>
        <small class="muted"><a href="<?= $attr($admin . '/categories') ?>" target="_blank">Kategóriák kezelése ↗</a></small>
        <?php endif ?>
      </fieldset>
      <?php endif /* doc */ ?>
      <?php if ($revisions): ?>
        <h3>Korábbi változatok</h3>
        <ol class="revisions">
          <?php foreach ($revisions as $i => $rev): ?>
            <li>
              <span><?= $e(date('Y.m.d. H:i', (int)$rev['created_at'])) ?><br><small class="muted"><?= $e($rev['author'] ?? '') ?><?= $i === 0 ? ' · jelenlegi' : '' ?></small></span>
              <?php if ($i > 0): ?><button type="submit" class="link" form="restore-<?= (int)$rev['id'] ?>">Visszaállítás</button><?php endif ?>
            </li>
          <?php endforeach ?>
        </ol>
      <?php endif ?>
      <?php endif /* tartalom */ ?>
    </section>
    <footer class="builder-version muted small">FlowCMS v<?= $e($version) ?></footer>
  </aside>

  <main class="builder-stage">
    <?php if (!empty($flash)): ?><div class="flash flash--<?= $attr($flash['kind']) ?>" role="status" id="flash"><?= $e($flash['msg']) ?></div><?php endif ?>
    <div class="stage-frame" id="stage-frame">
      <iframe id="canvas-frame" title="Oldal előnézete és szerkesztése" src="<?= $attr($canvasUrl) ?>"></iframe>
    </div>
  </main>
</form>
<?php if (!$part && !empty($item['id']) && \Flow\I18n\Languages::enabled()): foreach (\Flow\I18n\Languages::all() as $code => $lname): ?>
  <form id="translate-<?= $attr($code) ?>" method="post" action="<?= $attr($admin . '/content/translate') ?>"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="lang" value="<?= $attr($code) ?>"></form>
<?php endforeach; endif ?>
<?php foreach (array_slice($revisions, 1) as $rev): ?>
  <form id="restore-<?= (int)$rev['id'] ?>" method="post" class="js-confirm" data-confirm="Visszaállítod ezt a változatot? A jelenlegi tartalom új revízióként megmarad."
        action="<?= $attr("{$admin}/content/restore/{$item['id']}/{$rev['id']}") ?>"><?= Csrf::field() ?></form>
<?php endforeach ?>
<script type="application/json" id="blocks-data"><?= json_encode(json_decode((string)$item['blocks'], true) ?: [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<script type="application/json" id="media-config"><?= json_encode($mediaConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<script type="application/json" id="icon-config"><?= json_encode(\Flow\Content\Icons::forEditor(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<script type="application/json" id="font-config"><?= json_encode($fontOptions, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<script type="application/json" id="content-blocks"><?= json_encode($contentBlocks ?? ['categories' => [], 'items' => [], 'api' => ''], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<script type="application/json" id="lang-config"><?= json_encode(['enabled' => \Flow\I18n\Languages::enabled(), 'list' => \Flow\I18n\Languages::all(), 'flags' => array_map(static fn($c) => \Flow\I18n\Flags::svg(\Flow\I18n\Languages::flag((string)$c), 'b-ls-flag'), array_combine(array_keys(\Flow\I18n\Languages::all()), array_keys(\Flow\I18n\Languages::all()))), 'current' => \Flow\I18n\Languages::code((string)($item['lang'] ?? ($part['lang'] ?? '')))], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<script type="application/json" id="menu-blocks"><?= json_encode($menuBlocks, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/media.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/color.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script type="application/json" id="site-style"><?= json_encode($siteStyle ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?></script>
<script src="<?= $asset('/assets/site-bg.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/editor.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
</body>
</html>
