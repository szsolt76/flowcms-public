<?php
/** @var callable $e @var callable $attr @var callable $asset @var callable $hasAsset @var View $view @var string $admin @var array $theme @var bool $active @var array $fontOptions @var array $installed @var array $defaults @var array $tokens @var array $stacks @var string $previewUrl @var array $presets @var array $mediaConfig @var array $builtinImages @var array $samples @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
$t = $theme['tokens'];
$color = static function (string $k, string $label, string $help = '') use ($t, $defaults, $attr): string {
    $fb = $defaults[$k] !== '' ? $defaults[$k] : '#ffffff';
    return '<div class="color-row' . ($t[$k] === '' ? ' is-default' : '') . '" data-theme-color="' . $k . '" data-fallback="' . $attr($fb) . '"' . ($defaults[$k] === '' ? ' data-optional="1"' : '') . '>'
        . '<span>' . htmlspecialchars($label) . ($help !== '' ? ' <small class="muted">' . htmlspecialchars($help) . '</small>' : '') . '</span>'
        . '<input type="hidden" name="t[' . $k . ']" value="' . $attr((string)$t[$k]) . '">'
        . ($defaults[$k] === '' ? '<button type="button" class="icon-btn" data-clear title="Nincs (alapértelmezett)">✕</button>' : '') . '</div>';
};
$sel = static function (string $k, array $opts) use ($t, $attr): string {
    $h = '<select name="t[' . $k . ']">';
    foreach ($opts as [$v, $l]) $h .= '<option value="' . $attr((string)$v) . '"' . ((string)$t[$k] === (string)$v ? ' selected' : '') . '>' . htmlspecialchars($l) . '</option>';
    return $h . '</select>';
};
$range = static function (string $k, string $label, int $min, int $max, int $step = 1) use ($t, $tokens): string {
    return '<label class="range-row">' . htmlspecialchars($label) . ' <output data-for="' . $k . '"></output>'
        . '<input type="range" name="t[' . $k . ']" min="' . $min . '" max="' . $max . '" step="' . $step . '" value="' . (int)$t[$k] . '"></label>';
};
$img = static function (string $k, string $label) use ($t, $attr, $builtinImages): string {
    $v = (string)$t[$k];
    $h = '<div class="th-img' . ($v === '' ? ' is-empty' : '') . '" data-theme-img="' . $k . '"><span>' . htmlspecialchars($label) . '</span>'
        . '<input type="hidden" name="t[' . $k . ']" value="' . $attr($v) . '">'
        . '<div class="th-img-row"><span class="th-img-thumb">' . ($v !== '' ? '<img src="' . $attr($v) . '" alt="">' : '<em>nincs kép</em>') . '</span>'
        . '<span class="th-img-btns"><button type="button" class="secondary small-btn" data-img-pick>Médiatár…</button>'
        . '<select data-img-builtin aria-label="Beépített kép"><option value="">Beépített kép…</option>';
    foreach ($builtinImages as [$u, $n]) $h .= '<option value="' . $attr($u) . '">' . htmlspecialchars($n) . '</option>';
    return $h . '</select><button type="button" class="icon-btn" data-img-clear title="Kép eltávolítása">✕</button></span></div></div>';
};
$fx = [['underline-slide', 'Becsúszó aláhúzás'], ['underline-center', 'Középről nyíló aláhúzás'], ['underline', 'Aláhúzás'], ['overline', 'Felülvonás'],
    ['pill', 'Kapszula háttér'], ['outline', 'Körvonal'], ['lift', 'Emelkedés'], ['dim', 'A többi halványul'], ['none', 'Csak színváltás']];
$cfg = ['stacks' => array_map(static fn($s) => $s[1], $stacks), 'installed' => $installed, 'defaults' => $defaults, 'presets' => $presets];
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Téma: ' . $theme['name'], 'extraCss' => $hasAsset('/fonts/fonts.css') ? ['/fonts/fonts.css'] : []]) ?>
<main class="site-editor theme-editor">
  <form id="theme-form" class="site-panel" method="post" action="<?= $attr($admin . '/themes/save/' . $theme['id']) ?>">
    <?= Csrf::field() ?>
    <p class="muted small"><a href="<?= $attr($admin . '/themes') ?>">← Témák</a></p>
    <label>A téma neve <input name="name" value="<?= $attr($theme['name']) ?>" maxlength="60" required></label>
    <div class="th-preset">
      <label>Kiindulás egy beépített témából
        <select id="th-preset"><option value="">– válassz –</option><?php foreach ($presets as [$pid, $pname]): ?><option value="<?= $attr($pid) ?>"><?= $e($pname) ?></option><?php endforeach ?></select>
      </label>
      <small class="muted">Minden értéket átír a választott témáéra (mentésig visszavonható az oldal újratöltésével).</small>
    </div>

    <fieldset class="plain">
      <legend>Színek</legend>
      <?= $color('accent', 'Kiemelő szín', 'gombok, linkek, ikonok') ?>
      <?= $color('accent2', 'Második kiemelő szín', 'színátmenetek, jelvények') ?>
      <?= $color('bg', 'Az oldal háttere') ?>
      <?= $color('surface', 'Kártyák, dobozok háttere') ?>
      <?= $color('fg', 'Szöveg') ?>
      <p class="th-contrast" id="th-contrast" hidden></p>
      <?= $color('heading', 'Címsorok', 'üresen: mint a szöveg') ?>
      <?= $color('muted', 'Halvány szöveg', 'alcímek, dátumok') ?>
      <?= $color('line', 'Vonalak, keretek') ?>
      <?= $color('link', 'Linkek', 'üresen: a kiemelő szín') ?>
    </fieldset>

    <fieldset class="plain">
      <legend>Fejléc</legend>
      <label>Elrendezés <?= $sel('hdLayout', array_map(static fn($k, $v) => [$k, $v[0] . ' – ' . $v[1]], array_keys(\Flow\Theme\ThemeChrome::HEADERS), \Flow\Theme\ThemeChrome::HEADERS)) ?></label>
      <label>Stílus <?= $sel('hdStyle', [['plain', 'Egyszerű'], ['border', 'Vonal alatta'], ['shadow', 'Árnyék'], ['glass', 'Üveg (áttetsző, elmosott)'], ['accent', 'Kiemelő csík felül'], ['float', 'Lebegő, lekerekített sáv']]) ?></label>
      <?= $color('hdBg', 'Háttér', 'üresen: átlátszó') ?>
      <?= $color('hdFg', 'Szöveg és menü') ?>
      <?= $color('hdAcc', 'Menü kiemelése', 'egér fölötte, aktív oldal') ?>
      <?= $img('hdImg', 'Háttérkép') ?>
      <?= $range('hdOv', 'A kép takarása a háttérszínnel', 0, 90, 5) ?>
    </fieldset>

    <fieldset class="plain">
      <legend>Lábléc</legend>
      <label>Elrendezés <?= $sel('ftLayout', array_map(static fn($k, $v) => [$k, $v[0] . ' – ' . $v[1]], array_keys(\Flow\Theme\ThemeChrome::FOOTERS), \Flow\Theme\ThemeChrome::FOOTERS)) ?></label>
      <label>Stílus <?= $sel('ftStyle', [['plain', 'Egyszerű'], ['border', 'Vonal felette'], ['band', 'Színes sáv felül'], ['wave', 'Hullámos felső él']]) ?></label>
      <?= $color('ftBg', 'Háttér') ?>
      <?= $color('ftFg', 'Szöveg és menü') ?>
      <?= $color('ftAcc', 'Menü kiemelése') ?>
      <?= $img('ftImg', 'Háttérkép') ?>
      <?= $range('ftOv', 'A kép takarása a háttérszínnel', 0, 90, 5) ?>
      <label>Mintaoldalak profilja <?= $sel('profile', [['altalanos', 'Általános cég'], ['uzlet', 'Üzleti tanácsadó'], ['bolt', 'Webáruház, butik'], ['kreativ', 'Kreatív stúdió'], ['blog', 'Személyes blog'], ['hir', 'Hírportál'], ['szallas', 'Szálloda, wellness'], ['utazas', 'Utazási iroda'], ['szerelo', 'Szerelő, házfelújítás'], ['automoso', 'Autómosó'], ['patika', 'Gyógyszertár'], ['startup', 'Induló technológiai cég']]) ?></label>
      <label>Oldalsáv <?= $sel('sidebar', [['none', 'Nincs'], ['right', 'Jobbra'], ['left', 'Balra']]) ?></label>
      <label>Az oldalsáv stílusa <?= $sel('sbStyle', [['card', 'Kártya (háttérrel, kerettel)'], ['line', 'Vonallal elválasztva'], ['plain', 'Sima']]) ?></label>
      <label>A minta-kezdőlap nyitó része <?= $sel('hero', [['box', 'Felhívó doboz képpel'], ['slide', 'Diavetítő – csúszó váltás'], ['fade', 'Diavetítő – áttűnés'], ['zoom', 'Diavetítő – nagyító áttűnés']]) ?></label>
      <small class="muted">A fejléc és a lábléc elrendezését a weboldal Téma fejléc / Téma lábléc eleme követi (Elrendezés), hacsak ott nem választottál sajátot. Ha az Elrendezés oldalon a fejlécnek vagy láblécnek saját színt adtál, az erősebb a témánál.</small>
    </fieldset>

    <fieldset class="plain">
      <legend>Menü</legend>
      <label>Effekt (egér fölötte / aktív oldal) <?= $sel('mEffect', $fx) ?></label>
      <label>Betűméret <?= $sel('mSize', [['s', 'Kicsi'], ['m', 'Normál'], ['l', 'Nagy'], ['xl', 'Nagyon nagy']]) ?></label>
      <label>Vastagság <?= $sel('mWeight', [['400', 'Normál'], ['500', 'Közepes'], ['600', 'Félkövér'], ['700', 'Kövér']]) ?></label>
      <label>Betűk <?= $sel('mCase', [['none', 'Ahogy beírod'], ['upper', 'CSUPA NAGYBETŰ']]) ?></label>
      <label>Térköz <?= $sel('mSpacing', [['s', 'Szűk'], ['m', 'Normál'], ['l', 'Tágas']]) ?></label>
      <label>Almenü megjelenése <?= $sel('mDrop', [['fade', 'Áttűnés'], ['slide', 'Lecsúszás'], ['scale', 'Kinagyítás'], ['none', 'Azonnal']]) ?></label>
      <?= $color('mColor', 'Szöveg', 'üresen: mint a szöveg') ?>
      <?= $color('mHover', 'Egér fölötte', 'üresen: a kiemelő szín') ?>
      <?= $color('mActive', 'Aktív oldal') ?>
      <?= $color('mBgHover', 'Háttér egér fölötte') ?>
      <?= $color('mSubBg', 'Almenü háttere') ?>
      <?= $color('mSubFg', 'Almenü szövege') ?>
      <small class="muted">A betű- és effektbeállítások azokra a menükre érvényesek, amelyeknél a Menük oldalon be van kapcsolva „A téma menüstílusa szerint” (új menüknél alapból be van). A színeket minden menü megkapja, ha nem adtál neki sajátot.</small>
    </fieldset>

    <fieldset class="plain">
      <legend>Háttérkép</legend>
      <?= $img('bgImg', 'Az oldal háttere') ?>
      <label>Elhelyezés <?= $sel('bgMode', [['cover', 'Kitölti az ablakot (rögzített)'], ['tile', 'Mintázat (ismétlődik)'], ['top', 'Az oldal tetején']]) ?></label>
      <small class="muted">Ha a Megjelenés → Weboldal oldalon saját hátteret adtál meg, az erősebb a témánál.</small>
    </fieldset>

    <fieldset class="plain">
      <legend>Betűk</legend>
      <label>Szöveg betűtípusa <?= $sel('font', $fontOptions) ?></label>
      <label>Címsorok betűtípusa <?= $sel('fontHead', array_merge([['', 'Mint a szövegé']], $fontOptions)) ?></label>
      <?= $range('size', 'Alap betűméret', 14, 22) ?>
      <?= $range('lineH', 'Sortávolság', 130, 200, 5) ?>
      <small class="muted">Google-betűtípust a <a href="<?= $attr($admin . '/fonts') ?>" target="_blank">Betűtípusok</a> oldalon tölthetsz le; utána itt is választható.</small>
    </fieldset>

    <fieldset class="plain">
      <legend>Címsorok</legend>
      <label>Vastagság <?= $sel('headW', [['400', 'Normál'], ['500', 'Közepes'], ['600', 'Félkövér'], ['700', 'Kövér (alapértelmezett)'], ['800', 'Extra kövér'], ['900', 'Fekete']]) ?></label>
      <label>Betűk <?= $sel('headCase', [['none', 'Ahogy beírod'], ['upper', 'CSUPA NAGYBETŰ']]) ?></label>
      <?= $range('headSp', 'Betűköz', -4, 12) ?>
    </fieldset>

    <fieldset class="plain">
      <legend>Gombok</legend>
      <?= $range('btnR', 'Sarkok kerekítése', 0, 40) ?>
      <label>Vastagság <?= $sel('btnW', [['500', 'Közepes'], ['600', 'Félkövér (alapértelmezett)'], ['700', 'Kövér'], ['800', 'Extra kövér']]) ?></label>
      <label>Felirat <?= $sel('btnCase', [['none', 'Ahogy beírod'], ['upper', 'CSUPA NAGYBETŰ']]) ?></label>
    </fieldset>

    <div class="site-actions">
      <span class="muted small" id="site-dirty" hidden>Nem mentett változások</span>
      <a class="button secondary" href="<?= $attr($admin . '/themes/export/' . $theme['id']) ?>" download title="A mentett változat letöltése JSON-fájlként">Exportálás</a>
      <?php if (!$active): ?><button type="submit" name="activate" value="1" class="secondary">Mentés és bekapcsolás</button><?php endif ?>
      <button type="submit">Mentés</button>
    </div>
  </form>
  <section class="site-stage">
    <div class="site-devices" role="group" aria-label="Nézet">
      <button type="button" class="on" data-device="desktop" title="Asztali">🖥</button><button type="button" data-device="tablet" title="Tablet">▭</button><button type="button" data-device="mobile" title="Mobil">📱</button>
    </div>
    <div class="th-stage-bar">
      <label>Előnézet oldala <select id="th-page">
        <optgroup label="Mintaoldalak"><?php foreach ($samples as $sid => [$stitle]): ?><option value="sample:<?= $attr($sid) ?>"><?= $e($stitle) ?></option><?php endforeach ?></optgroup>
        <?php if ($pages): ?><optgroup label="A weboldal oldalai"><?php foreach ($pages as $pg): ?><option value="<?= $attr($pg['slug']) ?>"<?= $pg['slug'] === 'kezdolap' ? ' selected' : '' ?>><?= $e($pg['title']) ?></option><?php endforeach ?></optgroup><?php endif ?>
      </select></label>
      <?php if ($active): ?><span class="badge badge--published">Ez a weboldal aktív témája</span><?php endif ?>
    </div>
    <div class="site-frame" data-device="desktop"><iframe id="site-preview" src="<?= $attr($previewUrl) ?>" title="Előnézet"></iframe></div>
  </section>
</main>
<script type="application/json" id="theme-config"><?= json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/color.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script type="application/json" id="media-config"><?= json_encode($mediaConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<script src="<?= $asset('/assets/media.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/themes.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
