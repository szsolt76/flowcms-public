<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $style @var string $previewUrl @var array $mediaConfig @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
$sel = static function (string $k, array $opts) use ($style, $attr): string {
    $h = '<select name="site[' . $k . ']" data-site="' . $k . '">';
    foreach ($opts as $v => $l) $h .= '<option value="' . $attr((string)$v) . '"' . ((string)$style[$k] === (string)$v ? ' selected' : '') . '>' . htmlspecialchars($l) . '</option>';
    return $h . '</select>';
};
$range = static function (string $k, string $label, int $min, int $max, string $unit) use ($style): string {
    return '<label class="range-row">' . htmlspecialchars($label) . ' <output data-for="' . $k . '" data-unit="' . $unit . '">' . (int)$style[$k] . $unit . '</output>'
        . '<input type="range" name="site[' . $k . ']" min="' . $min . '" max="' . $max . '" value="' . (int)$style[$k] . '"></label>';
};
$color = static function (string $k, string $label, string $fallback) use ($style, $attr): string {
    return '<div class="color-row' . ($style[$k] === '' ? ' is-default' : '') . '" data-site-color="' . $k . '" data-fallback="' . $fallback . '">'
        . '<span>' . htmlspecialchars($label) . '</span><input type="hidden" name="site[' . $k . ']" value="' . $attr($style[$k]) . '">'
        . '<button type="button" class="icon-btn" data-clear title="Alapértelmezett">✕</button></div>';
};
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Weboldal megjelenése']) ?>
<main class="site-editor">
  <form id="site-form" class="site-panel" method="post" action="<?= $attr($admin . '/site/save') ?>">
    <?= Csrf::field() ?>
    <p class="muted small"><a href="<?= $attr($admin . '/parts') ?>">← Megjelenés</a></p>
    <h1>Weboldal</h1>
    <p class="muted small">A változások azonnal látszanak az előnézetben. Mentés után minden oldalon érvényesek.</p>

    <fieldset class="plain">
      <legend>Elrendezés és szélesség <button type="button" class="link small site-reset" data-reset="layout width boxBg shadow radius margin" title="Ennek a résznek az alapértékei">↺ Alapérték</button></legend>
      <div class="seg" role="radiogroup" aria-label="Elrendezés">
        <?php foreach (['full' => ['▭', 'Teljes szélesség', 'A háttér a teljes képernyőn, a tartalom középen.'], 'boxed' => ['▣', 'Dobozos', 'Az oldal egy dobozban, körülötte látszik a háttér.']] as $v => [$i, $l, $d]): ?>
          <label class="seg-opt"><input type="radio" name="site[layout]" value="<?= $v ?>" data-site="layout" <?= $style['layout'] === $v ? 'checked' : '' ?>>
            <span><b><?= $i ?> <?= $l ?></b><small><?= $d ?></small></span></label>
        <?php endforeach ?>
      </div>
      <label>Szélesség <?= $sel('width', ['960' => '960 px – keskeny', '1040' => '1040 px', '1152' => '1152 px – alapértelmezett', '1280' => '1280 px', '1440' => '1440 px – széles', '1600' => '1600 px', '1920' => '1920 px – nagyon széles']) ?></label>
      <div data-boxed-only>
        <?= $color('boxBg', 'A doboz háttere', '#ffffff') ?>
        <label>Árnyék <?= $sel('shadow', ['none' => 'Nincs', 's' => 'Finom', 'm' => 'Közepes', 'l' => 'Erős']) ?></label>
        <label>Sarkok <?= $sel('radius', ['none' => 'Szögletes', 's' => 'Enyhén lekerekített', 'm' => 'Lekerekített', 'l' => 'Erősen lekerekített']) ?></label>
        <label>Távolság fent és lent <?= $sel('margin', ['none' => 'Nincs', 's' => 'Kicsi', 'm' => 'Közepes', 'l' => 'Nagy']) ?></label>
      </div>
    </fieldset>

    <fieldset class="plain">
      <legend>Háttér <button type="button" class="link small site-reset" data-reset="<?= $attr(implode(' ', \Flow\Content\SiteStyle::BG_KEYS)) ?>" title="Ennek a résznek az alapértékei">↺ Alapérték</button></legend>
      <label>Típus <?= $sel('bgType', ['none' => 'A téma alapértelmezése', 'color' => 'Szín', 'gradient' => 'Színátmenet', 'image' => 'Kép']) ?></label>
      <div data-bg="color image"><?= $color('bgColor', 'Háttérszín', '#eef1f6') ?></div>
      <div data-bg="gradient">
        <?= $color('gradFrom', 'Színátmenet: kezdőszín', '#7c3aed') ?><?= $color('gradTo', 'Színátmenet: végszín', '#2f6fed') ?>
        <label>Forma <?= $sel('gradKind', ['linear' => 'Egyenes', 'radial' => 'Kör alakú (középről)']) ?></label>
        <label>Irány <?= $sel('gradAngle', ['180' => '↓ Fentről lefelé', '135' => '↘ Átlósan', '90' => '→ Balról jobbra', '45' => '↗ Átlósan felfelé', '0' => '↑ Lentről felfelé']) ?></label>
      </div>
      <div data-bg="image">
        <label>Kép <input name="site[bgImage]" data-site="bgImage" value="<?= $attr($style['bgImage']) ?>" placeholder="/uploads/… vagy https://…"></label>
        <button type="button" class="secondary small-btn" data-pick>🖼 Kiválasztás a médiatárból</button>
        <label>Méret <?= $sel('bgSize', ['cover' => 'Kitölti a hátteret', 'contain' => 'Teljes kép látszik', 'repeat' => 'Ismétlődő minta', 'auto' => 'Eredeti méret']) ?></label>
        <label>Helyzet <?= $sel('bgPos', ['center' => 'Középen', 'top' => 'Fent', 'bottom' => 'Lent']) ?></label>
        <label class="radio"><input type="checkbox" name="site[bgFixed]" value="1" data-site="bgFixed" <?= $style['bgFixed'] ? 'checked' : '' ?>> Rögzített háttér (görgetéskor nem mozdul)</label>
      </div>
      <div data-bg="image gradient">
        <?= $range('bgOpacity', 'Átlátszóság (fedettség)', 5, 100, '%') ?>
        <?= $range('bgBlur', 'Elmosás', 0, 20, ' px') ?>
        <label>Maszk (a kép elhalványul) <?= $sel('bgMask', ['none' => 'Nincs', 'fade-bottom' => 'Lefelé elhalványul', 'fade-top' => 'Felfelé elhalványul', 'fade-sides' => 'Oldalt elhalványul', 'vignette' => 'Széleken elhalványul (vignetta)', 'diagonal' => 'Átlósan elhalványul']) ?></label>
      </div>
      <div data-bg="color gradient image">
        <?= $range('ovOpacity', 'Sötétítés / színezés', 0, 90, '%') ?>
        <?= $color('ovColor', 'A sötétítés színe', '#000000') ?>
        <label>Minta a háttér fölött <?= $sel('pattern', ['none' => 'Nincs', 'dots' => 'Pöttyök', 'grid' => 'Rács', 'lines' => 'Átlós vonalak']) ?></label>
        <?= $color('patColor', 'A minta színe', '#1d233026') ?>
      </div>
    </fieldset>
    <div class="site-actions"><button type="button" class="secondary site-reset" data-reset="all" title="Minden beállítás vissza a telepítéskori értékre; a Mentéssel lesz végleges">↺ Minden alapértékre</button><span class="muted small" id="site-dirty" hidden>Nem mentett változások</span><button type="submit">Mentés</button></div>
    <p class="muted small site-reset-note" id="site-reset-note" hidden>Az alapértékek betöltve az előnézetbe. A <b>Mentés</b> gombbal lesznek véglegesek; ha mégsem kellenek, hagyd el az oldalt mentés nélkül.</p>
  </form>
  <section class="site-stage">
    <div class="site-devices" role="group" aria-label="Nézet">
      <button type="button" class="on" data-device="desktop" title="Asztali">🖥</button><button type="button" data-device="tablet" title="Tablet">▭</button><button type="button" data-device="mobile" title="Mobil">📱</button>
    </div>
    <div class="site-frame" data-device="desktop"><iframe id="site-preview" src="<?= $attr($previewUrl) ?>" title="Előnézet"></iframe></div>
  </section>
</main>
<script type="application/json" id="site-defaults"><?= json_encode(\Flow\Content\SiteStyle::sanitize([]), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?></script>
<script type="application/json" id="media-config"><?= json_encode($mediaConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/media.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/color.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/site-bg.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/site.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
