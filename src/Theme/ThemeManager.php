<?php
declare(strict_types=1);

namespace Flow\Theme;

use Flow\Core\Settings;
use Flow\Fonts\FontManager;
use Flow\Menu\MenuManager;

/**
 * Oldaltémák: a weboldal egészére érvényes dizájn-értékek (színek, betűk, címsorok, gombok, fejléc és lábléc).
 * A téma CSS-változókat ad a :root elemre; a theme.css ezekből dolgozik, alapértékei az eredeti megjelenés.
 * Beépített témák (PRESETS, 0.52-től 24 db) + saját témák a settings 'themes' kulcsában: {active, custom: {id: {name, tokens}}}.
 * Egy oldal saját témát kaphat (content.theme). Export/import: JSON {flowcms_theme: 1, name, tokens, fonts}.
 */
final class ThemeManager
{
    public const KEY = 'themes';
    public const DEFAULT_ID = 'alap';
    public const MAX_CUSTOM = 40;

    /** Beépített betűkészletek: a rendszeren elérhető betűk (letöltés nélkül). */
    public const STACKS = [
        'system'       => ['Rendszer (alapértelmezett)', 'system-ui,-apple-system,"Segoe UI",Roboto,sans-serif'],
        'humanist'     => ['Humanista talpatlan', 'Seravek,"Gill Sans Nova",Ubuntu,Calibri,"DejaVu Sans",source-sans-pro,sans-serif'],
        'geometric'    => ['Geometrikus talpatlan', 'Avenir,"Avenir Next LT Pro",Montserrat,Corbel,"URW Gothic",source-sans-pro,sans-serif'],
        'rounded'      => ['Lekerekített talpatlan', 'ui-rounded,"Hiragino Maru Gothic ProN",Quicksand,Comfortaa,Manjari,"Arial Rounded MT","Arial Rounded MT Bold",Calibri,source-sans-pro,sans-serif'],
        'oldstyle'     => ['Klasszikus talpas', '"Iowan Old Style","Palatino Linotype","URW Palladio L",P052,Georgia,serif'],
        'transitional' => ['Modern talpas', 'Charter,"Bitstream Charter","Sitka Text",Cambria,Georgia,serif'],
        'slab'         => ['Vastag talpú', 'Rockwell,"Rockwell Nova","Roboto Slab","DejaVu Serif","Sitka Small",serif'],
        'mono'         => ['Írógép', 'ui-monospace,"Cascadia Code","Source Code Pro",Menlo,Consolas,"DejaVu Sans Mono",monospace'],
    ];

    /**
     * A téma értékei: kulcs => [típus, alapérték, CSS-változó]. Típusok: color (#rrggbb, üres = nincs),
     * font (STACKS kulcs vagy 'g:<slug>' letöltött betű; üres = a szövegé), int [min, max], enum.
     */
    public const TOKENS = [
        'accent'    => ['color', '#2f6fed', '--accent'],
        'accent2'   => ['color', '#7c3aed', '--accent2'],
        'bg'        => ['color', '#ffffff', '--bg'],
        'surface'   => ['color', '#ffffff', '--surface'],
        'fg'        => ['color', '#1d2330', '--fg'],
        'heading'   => ['color', '', '--heading'],
        'muted'     => ['color', '#5b6475', '--muted'],
        'line'      => ['color', '#e4e7ec', '--line'],
        'link'      => ['color', '', '--link'],
        'hdBg'      => ['color', '', '--hd-bg'],
        'hdFg'      => ['color', '', '--hd-fg'],
        'ftBg'      => ['color', '', '--ft-bg'],
        'ftFg'      => ['color', '', '--ft-fg'],
        'hdAcc'     => ['color', '', '--hd-acc'],
        'ftAcc'     => ['color', '', '--ft-acc'],
        'font'      => ['font', 'system', '--font'],
        'fontHead'  => ['font', '', '--font-h'],
        'size'      => ['int', [14, 22], '--fs'],
        'lineH'     => ['int', [130, 200], '--lh'],
        'headW'     => ['enum', ['700', '400', '500', '600', '800', '900'], '--h-w'],
        'headCase'  => ['enum', ['none', 'upper'], '--h-tt'],
        'headSp'    => ['int', [-4, 12], '--h-ls'],
        'btnR'      => ['int', [0, 40], '--btn-r'],
        'btnCase'   => ['enum', ['none', 'upper'], '--btn-tt'],
        'btnW'      => ['enum', ['600', '500', '700', '800'], '--btn-w'],
        // menü: a „témát követő” menük betű- és hatásbeállításai (MenuManager::THEMED), színek minden menünek (ha a menü nem ad meg sajátot)
        'mEffect'   => ['enum', MenuManager::STYLE['effect'][1], ''],
        'mSize'     => ['enum', MenuManager::STYLE['size'][1], ''],
        'mWeight'   => ['enum', MenuManager::STYLE['weight'][1], ''],
        'mCase'     => ['enum', MenuManager::STYLE['case'][1], ''],
        'mSpacing'  => ['enum', MenuManager::STYLE['spacing'][1], ''],
        'mDrop'     => ['enum', MenuManager::STYLE['dropdown'][1], ''],
        'mColor'    => ['color', '', '--mn-c'],
        'mHover'    => ['color', '', '--mn-ch'],
        'mActive'   => ['color', '', '--mn-ca'],
        'mBgHover'  => ['color', '', '--mn-bh'],
        'mSubBg'    => ['color', '', '--mn-sb'],
        'mSubFg'    => ['color', '', '--mn-sc'],
        // fejléc és lábléc: stílus (body osztály th-hd-* / th-ft-*), háttérkép + takarás (a fejléc/lábléc színével, %)
        'hdStyle'   => ['enum', ['plain', 'border', 'shadow', 'glass', 'accent', 'float'], ''],
        'hdImg'     => ['url', '', '--th-hd-img'],
        'hdOv'      => ['int', [0, 90], '--th-hd-ov'],
        'ftStyle'   => ['enum', ['plain', 'border', 'band', 'wave'], ''],
        'ftImg'     => ['url', '', '--th-ft-img'],
        'ftOv'      => ['int', [0, 90], '--th-ft-ov'],
        // az oldal háttérképe (ha a Megjelenés → Weboldal nem ad meg saját hátteret)
        'bgImg'     => ['url', '', '--th-bg-img'],
        'bgMode'    => ['enum', ['cover', 'tile', 'top'], ''],
        // a téma saját fejléce és lábléce (ThemeChrome): elrendezés; a mintaoldalak profilja (minta-cég, képek, szövegek)
        'hdLayout'  => ['enum', ['classic', 'cta', 'center', 'topbar', 'news', 'split'], ''],
        'ftLayout'  => ['enum', ['simple', 'center', 'columns', 'cta'], ''],
        'profile'   => ['enum', ThemeProfiles::IDS, ''],
        // a mintaoldal nyitó része: felhívó doboz vagy diavetítő (slider) csúszó / áttűnő / nagyító váltással
        'hero'      => ['enum', ['box', 'slide', 'fade', 'zoom'], ''],
        // oldalsáv (0.56): nincs / jobbra / balra (a tartalmi oldalakon), és a stílusa: kártya / vonallal elválasztott / sima
        'sidebar'   => ['enum', ['none', 'right', 'left'], ''],
        'sbStyle'   => ['enum', ['card', 'line', 'plain'], ''],
    ];
    private const INT_DEFAULTS = ['size' => 17, 'lineH' => 160, 'headSp' => 0, 'btnR' => 8, 'hdOv' => 40, 'ftOv' => 60];
    /** Témaképek: a médiatárból (/uploads/…) vagy a beépített témák képei (/assets/themes/…). */
    public const URL_RE = '#^/(?:uploads|assets/themes)/(?!.*\.\.)[A-Za-z0-9._~/-]{1,200}\.(?:svg|png|jpe?g|webp|gif|avif)$#';

    /** Beépített témák: id => [név, leírás, a DEFAULTS-tól eltérő értékek]. */
    public const PRESETS = [
        'alap' => ['Alap', 'Tiszta, semleges kiindulópont kék kiemeléssel.', ['hdLayout' => 'classic', 'ftLayout' => 'simple', 'profile' => 'altalanos']],
        'indigo' => ['Indigó', 'Modern, termékoldalakhoz: indigó kiemelés, puha felületek, kapszula gombok. Diavetítős nyitó résszel.', [
            'hdLayout' => 'classic', 'ftLayout' => 'columns', 'profile' => 'startup', 'hero' => 'slide',
            'accent' => '#5b5bd6', 'accent2' => '#e0548a', 'bg' => '#f7f7fb', 'surface' => '#ffffff', 'fg' => '#1b1b2f', 'heading' => '#14142b', 'muted' => '#5d5f7a',
            'line' => '#e3e3f0', 'hdBg' => '#ffffff', 'font' => 'geometric', 'headW' => '800', 'headSp' => -2, 'btnR' => 40, 'btnW' => '700',
            'mEffect' => 'pill', 'mWeight' => '600', 'mBgHover' => '#5b5bd61a', 'hdStyle' => 'glass', 'ftStyle' => 'band', 'bgImg' => '/assets/themes/indigo-glow.svg', 'bgMode' => 'top']],
        'ejfel' => ['Éjfél', 'Sötét téma neonos kiemeléssel; esti hangulathoz, technológiai oldalakhoz.', [
            'hdLayout' => 'split', 'ftLayout' => 'center', 'profile' => 'startup',
            'accent' => '#7c8cff', 'accent2' => '#3ddc97', 'bg' => '#0e1120', 'surface' => '#171b2e', 'fg' => '#e6e8f2', 'heading' => '#ffffff', 'muted' => '#9aa1bd',
            'line' => '#2a3050', 'link' => '#9fb0ff', 'hdBg' => '#0b0e1a', 'hdFg' => '#e6e8f2', 'ftBg' => '#0b0e1a', 'ftFg' => '#9aa1bd', 'font' => 'humanist', 'headW' => '700', 'btnR' => 10,
            'mEffect' => 'underline-center', 'mDrop' => 'scale', 'mHover' => '#3ddc97', 'mSubBg' => '#171b2e', 'mSubFg' => '#e6e8f2', 'hdStyle' => 'border', 'ftStyle' => 'border',
            'bgImg' => '/assets/themes/ejfel-stars.svg', 'bgMode' => 'tile']],
        'erdo' => ['Erdő', 'Természetes, nyugodt: zöld és homok tónusok, klasszikus talpas címsorok. Bal oldalsávval.', [
            'hdLayout' => 'center', 'ftLayout' => 'center', 'profile' => 'utazas', 'sidebar' => 'left', 'sbStyle' => 'plain',
            'accent' => '#2f7d5b', 'accent2' => '#c07a2c', 'bg' => '#f6f3ec', 'surface' => '#fffdf8', 'fg' => '#26302b', 'heading' => '#1d3a2c', 'muted' => '#5f6b63',
            'line' => '#e2dccd', 'link' => '#24694b', 'hdBg' => '#1d3a2c', 'hdFg' => '#f6f3ec', 'ftBg' => '#26302b', 'ftFg' => '#d9d3c4', 'font' => 'humanist', 'fontHead' => 'oldstyle',
            'headW' => '600', 'lineH' => 170, 'btnR' => 4,
            'mEffect' => 'overline', 'mCase' => 'upper', 'mSize' => 's', 'mWeight' => '600', 'mSpacing' => 'l', 'hdAcc' => '#e9c46a', 'ftAcc' => '#e9c46a',
            'hdStyle' => 'shadow', 'ftStyle' => 'wave', 'ftImg' => '/assets/themes/erdo-hills.svg', 'ftOv' => 20]],
        'korall' => ['Korall', 'Vidám és barátságos: korall és sárga, lekerekített betűk és gombok.', [
            'hdLayout' => 'cta', 'ftLayout' => 'center', 'profile' => 'kreativ',
            'accent' => '#f0505a', 'accent2' => '#ffb400', 'bg' => '#fffaf5', 'surface' => '#ffffff', 'fg' => '#2b2233', 'heading' => '#2b2233', 'muted' => '#6e6375',
            'line' => '#f1e4da', 'font' => 'rounded', 'headW' => '800', 'btnR' => 40, 'btnW' => '800', 'size' => 18,
            'mEffect' => 'pill', 'mWeight' => '700', 'mSize' => 'l', 'mDrop' => 'slide', 'mBgHover' => '#f0505a1f', 'hdStyle' => 'float', 'ftStyle' => 'wave',
            'bgImg' => '/assets/themes/korall-blobs.svg', 'bgMode' => 'top']],
        'papir' => ['Papír', 'Szerkesztőségi, letisztult: fekete-fehér, talpas szöveg, nagybetűs címkék. Bal oldalsávval.', [
            'hdLayout' => 'center', 'ftLayout' => 'simple', 'profile' => 'blog', 'sidebar' => 'left', 'sbStyle' => 'line',
            'accent' => '#111111', 'accent2' => '#b3261e', 'bg' => '#fbfaf7', 'surface' => '#ffffff', 'fg' => '#1a1a1a', 'heading' => '#111111', 'muted' => '#666258',
            'line' => '#dedad0', 'link' => '#b3261e', 'font' => 'transitional', 'fontHead' => 'system', 'headW' => '800', 'headSp' => -1,
            'lineH' => 175, 'size' => 18, 'btnR' => 0, 'btnCase' => 'upper', 'btnW' => '700',
            'mEffect' => 'underline', 'mCase' => 'upper', 'mSize' => 's', 'mWeight' => '600', 'mSpacing' => 'l', 'mActive' => '#b3261e', 'hdStyle' => 'border', 'ftStyle' => 'border',
            'bgImg' => '/assets/themes/papir-grain.svg', 'bgMode' => 'tile']],
        'ocean' => ['Óceán', 'Friss, megbízható: türkiz és mélykék, szolgáltatóknak, egészségügynek.', [
            'hdLayout' => 'topbar', 'ftLayout' => 'columns', 'profile' => 'uzlet',
            'accent' => '#0e7c86', 'accent2' => '#f59e0b', 'bg' => '#f2f8f9', 'surface' => '#ffffff', 'fg' => '#16303a', 'heading' => '#0b3a4a', 'muted' => '#557079',
            'line' => '#d6e7ea', 'hdBg' => '#0b3a4a', 'hdFg' => '#ffffff', 'ftBg' => '#0b3a4a', 'ftFg' => '#cfe5ea', 'font' => 'system', 'headW' => '700', 'btnR' => 12,
            'mEffect' => 'lift', 'mDrop' => 'slide', 'hdAcc' => '#7fe3ea', 'ftAcc' => '#7fe3ea',
            'hdStyle' => 'accent', 'hdImg' => '/assets/themes/ocean-waves.svg', 'hdOv' => 35, 'ftStyle' => 'wave']],
        // 0.52: további témák – népszerű stílusirányok (sokoldalú, üzleti, blog, hírportál, webáruház, szolgáltatók) saját, eredeti kidolgozásban
        'lendulet' => ['Lendület', 'Letisztult, sokoldalú: kék kiemelés, halványszürke háttér, határozott címsorok, sötét lábléc. Jobb oldalsávval.', [
            'hdLayout' => 'classic', 'ftLayout' => 'simple', 'profile' => 'altalanos', 'sidebar' => 'right', 'sbStyle' => 'line',
            'accent' => '#2b6cb0', 'accent2' => '#dd6b20', 'bg' => '#f7fafc', 'surface' => '#ffffff', 'fg' => '#2d3748', 'heading' => '#1a202c', 'muted' => '#4a5568',
            'line' => '#e2e8f0', 'hdBg' => '#ffffff', 'ftBg' => '#1a202c', 'ftFg' => '#cbd5e0', 'ftAcc' => '#90cdf4', 'font' => 'system', 'headW' => '700', 'btnR' => 6,
            'mEffect' => 'underline-slide', 'mWeight' => '600', 'hdStyle' => 'border', 'ftStyle' => 'band']],
        'bibor' => ['Bíbor', 'Elegáns webáruházhoz: mély bíbor és arany, talpas címsorok, nagybetűs, ritkított menü.', [
            'hdLayout' => 'topbar', 'ftLayout' => 'columns', 'profile' => 'bolt',
            'accent' => '#7a2e68', 'accent2' => '#b8922a', 'bg' => '#fbf8fa', 'surface' => '#ffffff', 'fg' => '#2a1f29', 'heading' => '#3d1235', 'muted' => '#6e5f6b',
            'line' => '#ecdfe8', 'link' => '#7a2e68', 'hdBg' => '#3d1235', 'hdFg' => '#ffffff', 'hdAcc' => '#e6c65c', 'ftBg' => '#2a1f29', 'ftFg' => '#d9c9d5', 'ftAcc' => '#e6c65c',
            'font' => 'humanist', 'fontHead' => 'oldstyle', 'headW' => '600', 'btnR' => 2, 'btnCase' => 'upper', 'btnW' => '600',
            'mEffect' => 'underline-center', 'mCase' => 'upper', 'mSize' => 's', 'mSpacing' => 'l', 'mHover' => '#e6c65c', 'mSubBg' => '#3d1235', 'mSubFg' => '#f5e9f1',
            'hdStyle' => 'shadow', 'ftStyle' => 'border']],
        'rozsa' => ['Rózsakvarc', 'Anyagszerű, kártyás: lebegő fejléc, árnyékos felületek, rózsaszín és lila kiemelés.', [
            'hdLayout' => 'split', 'ftLayout' => 'cta', 'profile' => 'kreativ',
            'accent' => '#e91e63', 'accent2' => '#9c27b0', 'bg' => '#eeeeee', 'surface' => '#ffffff', 'fg' => '#3c4858', 'heading' => '#3c4858', 'muted' => '#6b7280',
            'line' => '#e3e3e3', 'hdBg' => '#ffffff', 'font' => 'geometric', 'headW' => '700', 'btnR' => 3, 'btnCase' => 'upper', 'btnW' => '500',
            'link' => '#c2185b', 'mEffect' => 'lift', 'mCase' => 'upper', 'mSize' => 's', 'mWeight' => '500', 'mDrop' => 'scale', 'mHover' => '#e91e63',
            'hdStyle' => 'float', 'ftStyle' => 'band']],
        'horizont' => ['Horizont', 'Üzleti: sötét fejléc fénycsíkokkal, narancsvörös kiemelés, szögletes nagybetűs gombok.', [
            'hdLayout' => 'cta', 'ftLayout' => 'simple', 'profile' => 'uzlet',
            'accent' => '#d94a2b', 'accent2' => '#2b2f3a', 'bg' => '#ffffff', 'surface' => '#ffffff', 'fg' => '#444b57', 'heading' => '#1c1f26', 'muted' => '#6b7280',
            'line' => '#e6e7ea', 'hdBg' => '#1a1f2b', 'hdFg' => '#ffffff', 'hdAcc' => '#ff6b4a', 'ftBg' => '#1c1f26', 'ftFg' => '#b4b9c4', 'ftAcc' => '#ff6b4a',
            'font' => 'geometric', 'headW' => '600', 'headSp' => 1, 'btnR' => 0, 'btnCase' => 'upper', 'btnW' => '600',
            'mEffect' => 'underline', 'mCase' => 'upper', 'mSize' => 's', 'mHover' => '#ff6b4a', 'mSubBg' => '#1a1f2b', 'mSubFg' => '#e5e7eb',
            'hdStyle' => 'shadow', 'hdImg' => '/assets/themes/horizont-fenyek.svg', 'hdOv' => 20, 'ftStyle' => 'band']],
        'hajnal' => ['Hajnal', 'Könnyed, színátmenetes: lila-türkiz fények, üveghatású fejléc, kapszula gombok.', [
            'hdLayout' => 'cta', 'ftLayout' => 'center', 'profile' => 'kreativ',
            'accent' => '#5b52e8', 'accent2' => '#0ea5c6', 'bg' => '#fbfbff', 'surface' => '#ffffff', 'fg' => '#2e2c4a', 'heading' => '#1e1b4b', 'muted' => '#615f80',
            'line' => '#e6e4f5', 'ftBg' => '#1e1b4b', 'ftFg' => '#c7c5ee', 'ftAcc' => '#5eead4', 'font' => 'geometric', 'headW' => '800', 'headSp' => -1, 'btnR' => 40, 'btnW' => '700',
            'mEffect' => 'pill', 'mWeight' => '600', 'mBgHover' => '#5b52e81a', 'mDrop' => 'slide',
            'hdStyle' => 'glass', 'ftStyle' => 'wave', 'bgImg' => '/assets/themes/hajnal-fenyek.svg', 'bgMode' => 'top']],
        'naplo' => ['Napló', 'Blogokhoz: tiszta kártyák, ibolya kiemelés, nagyobb betű és kényelmes sortávolság. Jobb oldalsávval.', [
            'hdLayout' => 'classic', 'ftLayout' => 'simple', 'profile' => 'blog', 'sidebar' => 'right', 'sbStyle' => 'card',
            'accent' => '#5046e5', 'accent2' => '#e11d48', 'bg' => '#f6f6f9', 'surface' => '#ffffff', 'fg' => '#30313d', 'heading' => '#111827', 'muted' => '#6b6f80',
            'line' => '#e8e8ef', 'hdBg' => '#ffffff', 'font' => 'system', 'fontHead' => 'geometric', 'size' => 18, 'lineH' => 175, 'headW' => '800', 'headSp' => -2, 'btnR' => 8,
            'mEffect' => 'underline', 'mWeight' => '600', 'hdStyle' => 'border', 'ftStyle' => 'border']],
        'oazis' => ['Oázis', 'Szállodáknak, wellnessnek: homok és arany, könnyed talpas címsorok, ritkított nagybetűs menü.', [
            'hdLayout' => 'center', 'ftLayout' => 'columns', 'profile' => 'szallas',
            'accent' => '#8c6a35', 'accent2' => '#2f4f4f', 'bg' => '#f7f1e6', 'surface' => '#fffdf8', 'fg' => '#3b3a36', 'heading' => '#2b2a26', 'muted' => '#7a7466',
            'line' => '#e7dcc8', 'link' => '#8c6a35', 'hdBg' => '#fffdf8', 'ftBg' => '#2f3a33', 'ftFg' => '#e7dcc8', 'ftAcc' => '#d4b47c',
            'font' => 'humanist', 'fontHead' => 'oldstyle', 'headW' => '400', 'headSp' => 2, 'lineH' => 175, 'btnR' => 0, 'btnCase' => 'upper', 'btnW' => '600',
            'mEffect' => 'underline-center', 'mCase' => 'upper', 'mSize' => 's', 'mSpacing' => 'l', 'mWeight' => '500',
            'hdStyle' => 'border', 'ftStyle' => 'band', 'bgImg' => '/assets/themes/oazis-ivek.svg', 'bgMode' => 'top']],
        'grafit' => ['Grafit', 'Sötét, kreatív ügynökségi stílus: grafit háttér, lila gombok, lime kiemelések, finom rácsminta. Diavetítős nyitó résszel.', [
            'hdLayout' => 'split', 'ftLayout' => 'simple', 'profile' => 'kreativ', 'hero' => 'zoom',
            'accent' => '#6d4aff', 'accent2' => '#c6f432', 'bg' => '#111214', 'surface' => '#1a1b1f', 'fg' => '#e8e8ea', 'heading' => '#ffffff', 'muted' => '#9a9ca3',
            'line' => '#2a2c31', 'link' => '#c6f432', 'hdBg' => '#111214', 'hdFg' => '#f2f2f2', 'hdAcc' => '#c6f432', 'ftBg' => '#0b0c0d', 'ftFg' => '#9a9ca3', 'ftAcc' => '#c6f432',
            'font' => 'geometric', 'headW' => '800', 'headSp' => -3, 'btnR' => 40, 'btnW' => '700',
            'mEffect' => 'dim', 'mCase' => 'upper', 'mSize' => 's', 'mSpacing' => 'l', 'mHover' => '#c6f432', 'mActive' => '#c6f432', 'mSubBg' => '#1a1b1f', 'mSubFg' => '#e8e8ea',
            'hdStyle' => 'border', 'ftStyle' => 'border', 'bgImg' => '/assets/themes/grafit-racs.svg', 'bgMode' => 'tile']],
        'vandor' => ['Vándor', 'Utazási irodáknak, túráknak: türkiz és naplemente-narancs, hegyvonulatos lábléc. Diavetítős nyitó résszel.', [
            'hdLayout' => 'center', 'ftLayout' => 'columns', 'profile' => 'utazas', 'hero' => 'slide',
            'accent' => '#0f766e', 'accent2' => '#ea580c', 'bg' => '#f5faf9', 'surface' => '#ffffff', 'fg' => '#1f2d2b', 'heading' => '#0f3d3a', 'muted' => '#5b6f6c',
            'line' => '#d9e9e6', 'hdBg' => '#ffffff', 'ftBg' => '#123c45', 'ftFg' => '#d6ecea', 'ftAcc' => '#ffb347', 'font' => 'humanist', 'fontHead' => 'geometric',
            'headW' => '800', 'btnR' => 30, 'btnW' => '700',
            'mEffect' => 'pill', 'mWeight' => '600', 'mBgHover' => '#0f766e1a', 'mDrop' => 'slide',
            'hdStyle' => 'shadow', 'ftStyle' => 'wave', 'ftImg' => '/assets/themes/vandor-hegyek.svg', 'ftOv' => 15]],
        'pasztell' => ['Pasztell', 'Személyes bloghoz, életmódhoz: pasztell háttér, kerekded betűk, lebegő fejléc. Jobb oldalsávval és diavetítővel.', [
            'hdLayout' => 'center', 'ftLayout' => 'center', 'profile' => 'blog', 'sidebar' => 'right', 'sbStyle' => 'card', 'hero' => 'fade',
            'accent' => '#c43d6f', 'accent2' => '#4f7fd6', 'bg' => '#fdf6f0', 'surface' => '#ffffff', 'fg' => '#3a3340', 'heading' => '#2b2430', 'muted' => '#7a7080',
            'line' => '#f0e3dc', 'hdBg' => '#ffffff', 'ftBg' => '#f6e6ee', 'ftFg' => '#4b4152', 'font' => 'rounded', 'fontHead' => 'transitional',
            'size' => 18, 'lineH' => 175, 'headW' => '700', 'btnR' => 40,
            'mEffect' => 'underline-slide', 'mWeight' => '600', 'mDrop' => 'scale', 'hdStyle' => 'float', 'ftStyle' => 'wave']],
        'hirlap' => ['Hírlap', 'Hírportálokhoz, magazinokhoz: piros kiemelés, fekete menüsáv, tömör, erős címsorok. Jobb oldalsávval.', [
            'hdLayout' => 'news', 'ftLayout' => 'columns', 'profile' => 'hir', 'sidebar' => 'right', 'sbStyle' => 'line',
            'accent' => '#d32f2f', 'accent2' => '#111111', 'bg' => '#ffffff', 'surface' => '#ffffff', 'fg' => '#222222', 'heading' => '#111111', 'muted' => '#666666',
            'line' => '#e5e5e5', 'link' => '#c62828', 'hdBg' => '#111111', 'hdFg' => '#ffffff', 'hdAcc' => '#ff5252', 'ftBg' => '#111111', 'ftFg' => '#bbbbbb', 'ftAcc' => '#ff5252',
            'font' => 'system', 'fontHead' => 'geometric', 'size' => 16, 'headW' => '900', 'headSp' => -2, 'btnR' => 0, 'btnCase' => 'upper', 'btnW' => '700',
            'mEffect' => 'none', 'mCase' => 'upper', 'mSize' => 's', 'mWeight' => '700', 'mHover' => '#ffffff', 'mBgHover' => '#d32f2f', 'mActive' => '#ff5252', 'mSubBg' => '#1d1d1d', 'mSubFg' => '#eeeeee',
            'hdStyle' => 'accent', 'ftStyle' => 'border', 'bgImg' => '/assets/themes/hirlap-vonalak.svg', 'bgMode' => 'tile']],
        'acel' => ['Acél', 'Sokoldalú, hűvös: acélszürke árnyalatok, kék kiemelés, üveghatású fejléc, keretes menü. Bal oldalsávval.', [
            'hdLayout' => 'classic', 'ftLayout' => 'center', 'profile' => 'altalanos', 'sidebar' => 'left', 'sbStyle' => 'card',
            'accent' => '#3b6ea8', 'accent2' => '#64748b', 'bg' => '#f1f4f7', 'surface' => '#ffffff', 'fg' => '#26313d', 'heading' => '#16202b', 'muted' => '#5f6c7b',
            'line' => '#d8dee6', 'ftBg' => '#26313d', 'ftFg' => '#c3ccd6', 'ftAcc' => '#93c5fd', 'font' => 'humanist', 'headW' => '600', 'headSp' => 1, 'btnR' => 4,
            'mEffect' => 'outline', 'mCase' => 'upper', 'mSize' => 's', 'mSpacing' => 'l', 'mWeight' => '600',
            'hdStyle' => 'glass', 'ftStyle' => 'band']],
        'parazs' => ['Parázs', 'Szerelőknek, házfelújításnak: mélykék és izzó narancs, talpas címsorok, kerekded szöveg.', [
            'hdLayout' => 'topbar', 'ftLayout' => 'cta', 'profile' => 'szerelo',
            'accent' => '#d45204', 'accent2' => '#14213d', 'bg' => '#fbf8f3', 'surface' => '#ffffff', 'fg' => '#1f2937', 'heading' => '#14213d', 'muted' => '#5c6370',
            'line' => '#ebe3d6', 'link' => '#c2410c', 'hdBg' => '#14213d', 'hdFg' => '#ffffff', 'hdAcc' => '#f48c06', 'ftBg' => '#14213d', 'ftFg' => '#d1d5db', 'ftAcc' => '#f48c06',
            'font' => 'rounded', 'fontHead' => 'transitional', 'headW' => '700', 'btnR' => 10, 'btnW' => '700',
            'mEffect' => 'underline-slide', 'mWeight' => '600', 'mHover' => '#f48c06', 'mSubBg' => '#14213d', 'mSubFg' => '#ffffff',
            'hdStyle' => 'shadow', 'ftStyle' => 'plain', 'ftImg' => '/assets/themes/parazs-savok.svg', 'ftOv' => 10]],
        'kristaly' => ['Kristály', 'Könnyed, levegős: hófehér felületek, égkék kiemelés, vékonyabb címsorok, középre igazodó menühatás. Diavetítős nyitó résszel.', [
            'hdLayout' => 'classic', 'ftLayout' => 'center', 'profile' => 'altalanos', 'hero' => 'fade',
            'accent' => '#0272b0', 'accent2' => '#00a99d', 'bg' => '#ffffff', 'surface' => '#ffffff', 'fg' => '#3f3f46', 'heading' => '#1f2937', 'muted' => '#6b7280',
            'line' => '#e5e7eb', 'font' => 'system', 'size' => 16, 'headW' => '500', 'btnR' => 4, 'btnW' => '500',
            'mEffect' => 'underline-center', 'mWeight' => '500', 'hdStyle' => 'shadow', 'ftStyle' => 'border']],
        'melykek' => ['Mélykék', 'Induló vállalkozásoknak: kobaltkék fejléc, napsárga kiemelés, nagy, határozott címsorok.', [
            'hdLayout' => 'cta', 'ftLayout' => 'cta', 'profile' => 'startup',
            'accent' => '#0047ab', 'accent2' => '#f2b705', 'bg' => '#f4f7fc', 'surface' => '#ffffff', 'fg' => '#1b2a41', 'heading' => '#0a1f44', 'muted' => '#52627a',
            'line' => '#dbe3f0', 'hdBg' => '#0047ab', 'hdFg' => '#ffffff', 'hdAcc' => '#ffc72c', 'ftBg' => '#0a1f44', 'ftFg' => '#c5d3ea', 'ftAcc' => '#ffc72c',
            'font' => 'geometric', 'headW' => '800', 'headSp' => -1, 'btnR' => 6, 'btnW' => '700',
            'mEffect' => 'underline', 'mWeight' => '600', 'mHover' => '#ffc72c', 'mSubBg' => '#0a1f44', 'mSubFg' => '#ffffff',
            'hdStyle' => 'shadow', 'ftStyle' => 'wave']],
        'buborek' => ['Buborék', 'Autómosóknak, takarítóknak: tiszta vízkék és napsárga, buborékos háttér, kapszula gombok. Diavetítős nyitó résszel.', [
            'hdLayout' => 'classic', 'ftLayout' => 'cta', 'profile' => 'automoso', 'hero' => 'zoom',
            'accent' => '#0277b5', 'accent2' => '#eab308', 'bg' => '#f0f9ff', 'surface' => '#ffffff', 'fg' => '#0c2a3d', 'heading' => '#075985', 'muted' => '#4b6b80',
            'line' => '#d4ebf7', 'hdBg' => '#ffffff', 'ftBg' => '#075985', 'ftFg' => '#e0f2fe', 'ftAcc' => '#facc15', 'font' => 'rounded', 'headW' => '800',
            'btnR' => 40, 'btnW' => '800', 'btnCase' => 'upper',
            'mEffect' => 'pill', 'mWeight' => '700', 'mBgHover' => '#0277b51a', 'mDrop' => 'scale',
            'hdStyle' => 'float', 'ftStyle' => 'wave', 'bgImg' => '/assets/themes/buborek.svg', 'bgMode' => 'tile']],
        'patika' => ['Patika', 'Gyógyszertáraknak, egészségboltoknak: üde zöld, sok fehér, halvány pluszjeles háttér.', [
            'hdLayout' => 'topbar', 'ftLayout' => 'columns', 'profile' => 'patika',
            'accent' => '#0b8a68', 'accent2' => '#e11d48', 'bg' => '#f6fbf9', 'surface' => '#ffffff', 'fg' => '#1f2f2a', 'heading' => '#0b4d3c', 'muted' => '#5a6f68',
            'line' => '#dcece6', 'hdBg' => '#ffffff', 'ftBg' => '#0b4d3c', 'ftFg' => '#d5ece4', 'ftAcc' => '#7ee0b8', 'font' => 'humanist', 'headW' => '700', 'btnR' => 8,
            'mEffect' => 'lift', 'mWeight' => '600', 'hdStyle' => 'border', 'ftStyle' => 'band',
            'bgImg' => '/assets/themes/patika-plusz.svg', 'bgMode' => 'tile']],
        // diavetítős (slider) nyitó résszel készült témák (0.55)
        'panorama' => ['Panoráma', 'Utazáshoz, élményekhez: teljes szélességű, áttűnő diavetítő, éjkék és naplemente-narancs.', [
            'hdLayout' => 'classic', 'ftLayout' => 'columns', 'profile' => 'utazas', 'hero' => 'fade',
            'accent' => '#c2410c', 'accent2' => '#0ea5e9', 'bg' => '#f7f5f2', 'surface' => '#ffffff', 'fg' => '#1c2433', 'heading' => '#0f1b33', 'muted' => '#5b6475',
            'line' => '#e6e1d9', 'hdBg' => '#0f1b33', 'hdFg' => '#ffffff', 'hdAcc' => '#fdba74', 'ftBg' => '#0f1b33', 'ftFg' => '#cbd5e1', 'ftAcc' => '#fdba74',
            'font' => 'humanist', 'fontHead' => 'geometric', 'headW' => '800', 'headSp' => -1, 'btnR' => 40, 'btnW' => '700',
            'mEffect' => 'underline-slide', 'mWeight' => '600', 'mDrop' => 'slide', 'mSubBg' => '#0f1b33', 'mSubFg' => '#ffffff', 'hdStyle' => 'shadow', 'ftStyle' => 'wave',
            'ftImg' => '/assets/themes/vandor-hegyek.svg', 'ftOv' => 30]],
        'kirakat' => ['Kirakat', 'Butikoknak, webáruházaknak: csúszó termékdiák, fekete-fehér alap, rézszínű kiemelés, ritkított menü.', [
            'hdLayout' => 'split', 'ftLayout' => 'cta', 'profile' => 'bolt', 'hero' => 'slide',
            'accent' => '#8a4b2a', 'accent2' => '#d4a373', 'bg' => '#faf8f5', 'surface' => '#ffffff', 'fg' => '#1a1a1a', 'heading' => '#111111', 'muted' => '#6b645c',
            'line' => '#e8e2d9', 'link' => '#8a4b2a', 'hdBg' => '#ffffff', 'ftBg' => '#111111', 'ftFg' => '#d6d0c7', 'ftAcc' => '#d4a373',
            'font' => 'system', 'fontHead' => 'transitional', 'headW' => '600', 'btnR' => 0, 'btnCase' => 'upper', 'btnW' => '600',
            'mEffect' => 'underline-center', 'mCase' => 'upper', 'mSize' => 's', 'mSpacing' => 'l', 'mWeight' => '600', 'hdStyle' => 'border', 'ftStyle' => 'border']],
        'ritmus' => ['Ritmus', 'Kreatív stúdióknak, rendezvényekhez: nagyító diavetítő, mélylila és lime, kerekded betűk.', [
            'hdLayout' => 'cta', 'ftLayout' => 'center', 'profile' => 'kreativ', 'hero' => 'zoom',
            'accent' => '#6d28d9', 'accent2' => '#84cc16', 'bg' => '#f8f7fc', 'surface' => '#ffffff', 'fg' => '#1e1b2e', 'heading' => '#1e1035', 'muted' => '#625d75',
            'line' => '#e6e2f3', 'hdBg' => '#ffffff', 'ftBg' => '#1e1035', 'ftFg' => '#d9d3ee', 'ftAcc' => '#bef264',
            'font' => 'rounded', 'headW' => '800', 'headSp' => -2, 'btnR' => 40, 'btnW' => '800',
            'mEffect' => 'pill', 'mWeight' => '700', 'mBgHover' => '#6d28d91a', 'mDrop' => 'scale', 'hdStyle' => 'float', 'ftStyle' => 'band',
            'bgImg' => '/assets/themes/hajnal-fenyek.svg', 'bgMode' => 'top']],
        'tornac' => ['Tornác', 'Vendégházaknak, wellnessnek: lassan áttűnő képek, meleg agyag és olajzöld, talpas címsorok.', [
            'hdLayout' => 'topbar', 'ftLayout' => 'columns', 'profile' => 'szallas', 'hero' => 'fade',
            'accent' => '#9a3412', 'accent2' => '#65a30d', 'bg' => '#fbf7f1', 'surface' => '#fffdf9', 'fg' => '#2d2620', 'heading' => '#3b2a1e', 'muted' => '#6f6457',
            'line' => '#ebe1d3', 'link' => '#9a3412', 'hdBg' => '#fffdf9', 'hdAcc' => '#9a3412', 'ftBg' => '#3b2a1e', 'ftFg' => '#e8dccb', 'ftAcc' => '#d9b98c',
            'font' => 'humanist', 'fontHead' => 'oldstyle', 'headW' => '600', 'lineH' => 170, 'btnR' => 6, 'btnCase' => 'upper', 'btnW' => '600',
            'mEffect' => 'overline', 'mCase' => 'upper', 'mSize' => 's', 'mSpacing' => 'l', 'mWeight' => '600', 'hdStyle' => 'shadow', 'ftStyle' => 'wave',
            'ftImg' => '/assets/themes/oazis-ivek.svg', 'ftOv' => 40]],
        'boxutca' => ['Boxutca', 'Autós szolgáltatóknak: csúszó akciós diák, sötét aszfalt és jelzősárga, erős nagybetűs gombok.', [
            'hdLayout' => 'cta', 'ftLayout' => 'cta', 'profile' => 'automoso', 'hero' => 'slide',
            'accent' => '#a16207', 'accent2' => '#facc15', 'bg' => '#f4f4f2', 'surface' => '#ffffff', 'fg' => '#1b1d21', 'heading' => '#111317', 'muted' => '#5c6068',
            'line' => '#e2e2de', 'hdBg' => '#111317', 'hdFg' => '#ffffff', 'hdAcc' => '#facc15', 'ftBg' => '#111317', 'ftFg' => '#c9ccd2', 'ftAcc' => '#facc15',
            'font' => 'system', 'fontHead' => 'geometric', 'headW' => '800', 'headCase' => 'upper', 'btnR' => 4, 'btnCase' => 'upper', 'btnW' => '800',
            'mEffect' => 'outline', 'mCase' => 'upper', 'mWeight' => '700', 'mSubBg' => '#1f2937', 'mSubFg' => '#ffffff', 'hdStyle' => 'accent', 'ftStyle' => 'band']],
    ];

    /** @var array{active:string,custom:array<string,array{name:string,tokens:array<string,mixed>}>,chrome:bool,info:array<string,string>}|null */
    private ?array $state = null;

    /** Export: egy beágyazott kép legnagyobb mérete; import: a teljes fájl legnagyobb mérete. */
    public const MAX_IMAGE = 3_000_000;
    public const MAX_IMPORT = 12_000_000;
    private const IMAGE_TYPES = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];

    /** @param string $publicDir a public mappa (képek exportja/importja); üres = képek nélkül */
    public function __construct(private readonly Settings $settings, private readonly string $publicDir = '') {}

    /** @return array<string,mixed> az alapértékek (= az eredeti megjelenés) */
    public static function defaults(): array
    {
        $out = [];
        foreach (self::TOKENS as $k => [$type, $spec]) {
            $out[$k] = match ($type) {
                'int'  => self::INT_DEFAULTS[$k],
                'enum' => $spec[0],
                default => $spec,
            };
        }
        return $out;
    }

    /** Ellenőrzött értékek; ami hiányzik vagy hibás, az alapértéket kapja. @return array<string,mixed> */
    public static function sanitize(mixed $tokens): array
    {
        $t = is_array($tokens) ? $tokens : [];
        $out = self::defaults();
        foreach (self::TOKENS as $k => [$type, $spec]) {
            if (!array_key_exists($k, $t)) continue;
            $v = $t[$k];
            switch ($type) {
                case 'color':
                    $v = is_string($v) ? strtolower(trim($v)) : '';
                    if ($v === '' && $spec === '') $out[$k] = '';
                    elseif (preg_match('/^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/', $v)) $out[$k] = $v;
                    break;
                case 'font':
                    $v = is_string($v) ? trim($v) : '';
                    if (($v === '' && $k === 'fontHead') || isset(self::STACKS[$v]) || preg_match('/^g:[a-z0-9-]{1,60}$/', $v)) $out[$k] = $v;
                    break;
                case 'int':
                    if (is_numeric($v)) $out[$k] = max($spec[0], min($spec[1], (int)$v));
                    break;
                case 'enum':
                    if (in_array((string)$v, $spec, true)) $out[$k] = (string)$v;
                    break;
                case 'url':
                    $v = is_string($v) ? trim($v) : '';
                    if ($v === '' || preg_match(self::URL_RE, $v)) $out[$k] = $v;
                    break;
            }
        }
        return $out;
    }

    /** @return array{active:string,custom:array<string,array{name:string,tokens:array<string,mixed>}>,chrome:bool,info:array<string,string>} */
    private function state(): array
    {
        if ($this->state !== null) return $this->state;
        $raw = json_decode($this->settings->get(self::KEY, '{}'), true);
        $raw = is_array($raw) ? $raw : [];
        $custom = [];
        foreach (is_array($raw['custom'] ?? null) ? $raw['custom'] : [] as $id => $c) {
            if (!is_string($id) || !preg_match('/^c[0-9a-f]{8}$/', $id) || !is_array($c)) continue;
            $custom[$id] = ['name' => self::cleanName($c['name'] ?? ''), 'tokens' => self::sanitize($c['tokens'] ?? [])];
        }
        $active = is_string($raw['active'] ?? null) ? $raw['active'] : self::DEFAULT_ID;
        if (!isset(self::PRESETS[$active]) && !isset($custom[$active])) $active = self::DEFAULT_ID;
        return $this->state = ['active' => $active, 'custom' => $custom, 'chrome' => !array_key_exists('chrome', $raw) || !empty($raw['chrome']), 'parts' => is_int($raw['parts'] ?? null) ? $raw['parts'] : (!empty($raw['parts']) ? 1 : 0), 'info' => ThemeChrome::cleanInfo($raw['info'] ?? [])];
    }

    /**
     * A téma saját fejléce és lábléce látszik-e a weboldalon. Alapból igen, és minden témaválasztás visszakapcsolja;
     * kikapcsolni az Elrendezés oldalon lehet („a szerkesztett fejléc és lábléc használata”).
     */
    public function chromeEnabled(): bool
    {
        return $this->state()['chrome'];
    }

    /**
     * 0.55-től a téma fejléce és lábléce az Elrendezés részeibe kerül (ThemeParts). Egyszer kell átállítani:
     * ha eddig a téma fejléce látszott (chrome), a részek a téma elemeit kapják.
     */
    public function partsMigrated(): bool
    {
        return $this->partsVersion() >= 2;
    }

    /** 0: még nem állt át, 1: 0.55 (Téma fejléc elem), 2: 0.56 (rendes elemekből). */
    public function partsVersion(): int
    {
        return (int)$this->state()['parts'];
    }

    public function markPartsMigrated(): void
    {
        $s = $this->state();
        $s['parts'] = 2;
        $this->store($s);
    }

    public function setChrome(bool $on): void
    {
        $s = $this->state();
        $s['chrome'] = $on;
        $this->store($s);
    }

    /** A weboldal adatai a téma fejlécéhez és láblécéhez (telefon, e-mail, cím, nyitvatartás, bemutatkozás, gomb). @return array<string,string> */
    public function info(): array
    {
        return $this->state()['info'];
    }

    public function saveInfo(mixed $info): void
    {
        $s = $this->state();
        $s['info'] = ThemeChrome::cleanInfo($info);
        $this->store($s);
    }

    private function store(array $state): void
    {
        $this->state = $state;
        $this->settings->set(self::KEY, json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public static function cleanName(mixed $name): string
    {
        $n = trim(preg_replace('/[\x00-\x1f<>]+/u', '', is_string($name) ? $name : '') ?? '');
        return mb_substr($n !== '' ? $n : 'Saját téma', 0, 60);
    }

    public function activeId(): string
    {
        return $this->state()['active'];
    }

    public function exists(string $id): bool
    {
        return isset(self::PRESETS[$id]) || isset($this->state()['custom'][$id]);
    }

    public static function isPreset(string $id): bool
    {
        return isset(self::PRESETS[$id]);
    }

    /** @return array{id:string,name:string,desc:string,preset:bool,tokens:array<string,mixed>}|null */
    public function get(string $id): ?array
    {
        if (isset(self::PRESETS[$id])) {
            [$name, $desc, $over] = self::PRESETS[$id];
            return ['id' => $id, 'name' => $name, 'desc' => $desc, 'preset' => true, 'tokens' => self::sanitize($over + self::defaults())];
        }
        $c = $this->state()['custom'][$id] ?? null;
        return $c ? ['id' => $id, 'name' => $c['name'], 'desc' => '', 'preset' => false, 'tokens' => $c['tokens']] : null;
    }

    /** Minden téma: előbb a beépítettek, aztán a sajátok. @return list<array{id:string,name:string,desc:string,preset:bool,tokens:array<string,mixed>}> */
    public function all(): array
    {
        $out = [];
        foreach (array_keys(self::PRESETS) as $id) $out[] = $this->get($id);
        foreach (array_keys($this->state()['custom']) as $id) $out[] = $this->get($id);
        return $out;
    }

    /** A választóhoz: [[id, név], ...] */
    public function options(): array
    {
        return array_map(static fn($t) => [$t['id'], $t['name']], $this->all());
    }

    public function activate(string $id): void
    {
        if (!$this->exists($id)) throw new \InvalidArgumentException('Nincs ilyen téma.');
        $s = $this->state();
        $s['active'] = $id;
        $s['chrome'] = true; // a kiválasztott téma a fejlécet, a láblécet és a menüt is adja
        $this->store($s);
    }

    /** Új saját téma (vagy meglévő mentése); a beépítettek nem írhatók felül. */
    public function save(?string $id, string $name, mixed $tokens): string
    {
        $s = $this->state();
        if ($id === null || !isset($s['custom'][$id])) {
            if (count($s['custom']) >= self::MAX_CUSTOM) throw new \RuntimeException('Legfeljebb ' . self::MAX_CUSTOM . ' saját téma lehet.');
            do { $id = 'c' . bin2hex(random_bytes(4)); } while (isset($s['custom'][$id]));
        }
        $s['custom'][$id] = ['name' => self::cleanName($name), 'tokens' => self::sanitize($tokens)];
        $this->store($s);
        return $id;
    }

    public function duplicate(string $id): string
    {
        $t = $this->get($id) ?? throw new \InvalidArgumentException('Nincs ilyen téma.');
        return $this->save(null, mb_substr($t['name'], 0, 50) . ' (másolat)', $t['tokens']);
    }

    public function delete(string $id): void
    {
        $s = $this->state();
        if (!isset($s['custom'][$id])) throw new \InvalidArgumentException('Beépített téma nem törölhető.');
        unset($s['custom'][$id]);
        if ($s['active'] === $id) $s['active'] = self::DEFAULT_ID;
        $this->store($s);
    }

    /** Az oldalon érvényes téma értékei: az oldal saját témája, ha van, különben az aktív. @return array<string,mixed> */
    public function tokensFor(?string $pageTheme = null): array
    {
        $id = $pageTheme !== null && $pageTheme !== '' && $this->exists($pageTheme) ? $pageTheme : $this->activeId();
        return ($this->get($id) ?? $this->get(self::DEFAULT_ID))['tokens'];
    }

    // ------------------------------------------------------------------ CSS

    /** A betűtípus-értékekhez a CSS font-family lista. @param array<string,string> $installed slug => '"Family",fallback' */
    public static function fontStack(string $v, array $installed): string
    {
        if (isset(self::STACKS[$v])) return self::STACKS[$v][1];
        if (str_starts_with($v, 'g:') && isset($installed[substr($v, 2)])) return $installed[substr($v, 2)];
        return self::STACKS['system'][1];
    }

    /** @return array<string,string> slug => CSS family lista a letöltött betűkhöz */
    public function installedStacks(): array
    {
        $out = [];
        foreach ((new FontManager($this->settings, ''))->installed() as $f) {
            if (!FontManager::validFamily((string)$f['family'])) continue;
            $fb = isset(FontManager::FALLBACKS[$f['fallback'] ?? '']) ? $f['fallback'] : 'sans-serif';
            $out[(string)$f['slug']] = '"' . $f['family'] . '",' . $fb;
        }
        return $out;
    }

    /** A választható betűk: [[érték, név], ...] */
    public function fontOptions(): array
    {
        $out = [];
        foreach (self::STACKS as $k => [$label]) $out[] = [$k, $label];
        foreach ((new FontManager($this->settings, ''))->installed() as $f) $out[] = ['g:' . $f['slug'], $f['family'] . ' (letöltött)'];
        return $out;
    }

    /** CSS-változók értékei (a szerver és az élő előnézet ugyanezt használja). @return array<string,string> */
    public static function vars(array $tokens, array $installed = []): array
    {
        $t = self::sanitize($tokens);
        $v = [];
        foreach (self::TOKENS as $k => [$type, , $var]) {
            if ($var === '') continue;
            $val = $t[$k];
            $v[$var] = match (true) {
                $type === 'color' => (string)$val,
                $type === 'url' => $val === '' ? '' : 'url("' . $val . '")',
                $k === 'hdOv' => $t['hdImg'] === '' ? '' : $val . '%',
                $k === 'ftOv' => $t['ftImg'] === '' ? '' : $val . '%',
                $k === 'font' => self::fontStack((string)$val, $installed),
                $k === 'fontHead' => $val === '' ? '' : self::fontStack((string)$val, $installed),
                $k === 'size' => $val . 'px',
                $k === 'lineH' => rtrim(rtrim(number_format($val / 100, 2, '.', ''), '0'), '.'),
                $k === 'headCase', $k === 'btnCase' => $val === 'upper' ? 'uppercase' : 'none',
                $k === 'headSp' => $val === 0 ? 'normal' : ($val / 100) . 'em',
                $k === 'btnR' => $val >= 40 ? '999px' : $val . 'px',
                default => (string)$val,
            };
        }
        return array_filter($v, static fn($x) => $x !== '');
    }

    /** A <body> osztályai a fejléc-, lábléc- és háttérstílushoz (üres = Alap: nincs változás). */
    public static function bodyClasses(array $tokens): string
    {
        $t = self::sanitize($tokens);
        $c = [];
        if ($t['hdStyle'] !== 'plain') $c[] = 'th-hd-' . $t['hdStyle'];
        if ($t['hdImg'] !== '') $c[] = 'th-hd-img';
        if ($t['ftStyle'] !== 'plain') $c[] = 'th-ft-' . $t['ftStyle'];
        if ($t['ftImg'] !== '') $c[] = 'th-ft-img';
        if ($t['bgImg'] !== '') array_push($c, 'th-bg-img', 'th-bg-' . $t['bgMode']);
        return implode(' ', $c);
    }

    /** A témát követő menük beállításai (MenuManager::$theme). @return array<string,string> */
    public static function menuStyle(array $tokens): array
    {
        $t = self::sanitize($tokens);
        return ['effect' => $t['mEffect'], 'size' => $t['mSize'], 'weight' => $t['mWeight'], 'case' => $t['mCase'], 'spacing' => $t['mSpacing'], 'dropdown' => $t['mDrop']];
    }

    /** A témában használt képek (export, előnézet). @return array<string,string> token => url */
    public static function images(array $tokens): array
    {
        $out = [];
        foreach (self::TOKENS as $k => [$type]) if ($type === 'url' && ($tokens[$k] ?? '') !== '') $out[$k] = (string)$tokens[$k];
        return $out;
    }

    public static function isDark(string $hex): bool
    {
        if (!preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})/i', $hex, $m)) return false;
        [$r, $g, $b] = [hexdec($m[1]), hexdec($m[2]), hexdec($m[3])];
        return (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255 < 0.45;
    }

    /** :root { … } a téma változóival; sötét háttérnél color-scheme: dark (űrlapelemek, görgetősáv). */
    public function css(array $tokens): string
    {
        $t = self::sanitize($tokens);
        $css = '';
        foreach (self::vars($t, $this->installedStacks()) as $k => $v) $css .= $k . ':' . $v . ';';
        if (self::isDark((string)$t['bg'])) $css .= 'color-scheme:dark;';
        return ':root{' . $css . '}';
    }

    // ------------------------------------------------------------------ export / import

    /** @return array<string,mixed> */
    public function export(string $id): array
    {
        $t = $this->get($id) ?? throw new \InvalidArgumentException('Nincs ilyen téma.');
        $fonts = [];
        $installed = [];
        foreach ((new FontManager($this->settings, ''))->installed() as $f) $installed[(string)$f['slug']] = (string)$f['family'];
        foreach (['font', 'fontHead'] as $k) {
            $v = (string)$t['tokens'][$k];
            if (str_starts_with($v, 'g:') && isset($installed[substr($v, 2)])) $fonts[$v] = $installed[substr($v, 2)];
        }
        // a médiatárból választott képek a fájlba ágyazva (data URL), így a téma másik weboldalon is teljes;
        // a beépített témaképek (/assets/themes/…) minden FlowCMS-ben megvannak, azok útvonalként maradnak
        $images = [];
        foreach (self::images($t['tokens']) as $k => $url) {
            if (!str_starts_with($url, '/uploads/') || $this->publicDir === '') continue;
            $file = $this->publicDir . $url;
            if (!is_file($file) || filesize($file) > self::MAX_IMAGE) continue;
            $bin = (string)file_get_contents($file);
            $info = @getimagesizefromstring($bin);
            if (!$info || !isset(self::IMAGE_TYPES[$info[2]])) continue;
            $images[$k] = ['name' => basename($url), 'data' => 'data:' . $info['mime'] . ';base64,' . base64_encode($bin)];
        }
        $out = ['flowcms_theme' => 1, 'name' => $t['name'], 'tokens' => $t['tokens'], 'fonts' => $fonts];
        if ($images) $out['images'] = $images;
        return $out;
    }

    /** Beágyazott kép mentése a public/uploads/themes/<téma>/ mappába; csak valódi PNG/JPEG/WebP/GIF. @return string|null az URL */
    private function storeImage(string $themeId, string $token, mixed $img): ?string
    {
        if ($this->publicDir === '' || !is_array($img) || !is_string($img['data'] ?? null)) return null;
        if (!preg_match('#^data:image/(?:png|jpeg|webp|gif);base64,([A-Za-z0-9+/=\s]+)$#', $img['data'], $m)) return null;
        $bin = base64_decode($m[1], true);
        if ($bin === false || $bin === '' || strlen($bin) > self::MAX_IMAGE) return null;
        $info = @getimagesizefromstring($bin);
        if (!$info || !isset(self::IMAGE_TYPES[$info[2]])) return null;
        $dir = $this->publicDir . '/uploads/themes/' . $themeId;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) return null;
        $name = strtolower($token) . '-' . bin2hex(random_bytes(3)) . '.' . self::IMAGE_TYPES[$info[2]];
        if (@file_put_contents($dir . '/' . $name, $bin) === false) return null;
        return '/uploads/themes/' . $themeId . '/' . $name;
    }

    /**
     * Importálás JSON-ból: új saját téma. A hiányzó letöltött betűk helyett a rendszer betűje lesz.
     * @return array{id:string,name:string,missing:list<string>,images:int,lostImages:int}
     */
    public function import(string $json): array
    {
        if (strlen($json) > self::MAX_IMPORT) throw new \InvalidArgumentException('A fájl túl nagy.');
        $data = json_decode($json, true, 16);
        if (!is_array($data) || ($data['flowcms_theme'] ?? null) !== 1 || !is_array($data['tokens'] ?? null)) {
            throw new \InvalidArgumentException('Ez nem FlowCMS-téma (hiányzik a „flowcms_theme” jelölés vagy a „tokens” rész).');
        }
        $tokens = $data['tokens'];
        $have = array_flip(array_map(static fn($f) => 'g:' . $f['slug'], (new FontManager($this->settings, ''))->installed()));
        $missing = [];
        foreach (['font', 'fontHead'] as $k) {
            $v = is_string($tokens[$k] ?? null) ? $tokens[$k] : '';
            if (str_starts_with($v, 'g:') && !isset($have[$v])) {
                $fam = is_array($data['fonts'] ?? null) && is_string($data['fonts'][$v] ?? null) ? (string)$data['fonts'][$v] : substr($v, 2);
                $missing[] = FontManager::validFamily($fam) ? $fam : substr($v, 2);
                $tokens[$k] = $k === 'font' ? 'system' : '';
            }
        }
        $name = self::cleanName($data['name'] ?? '');
        // képek: a beágyazottak a médiatárba kerülnek; ami ezen a weboldalon nincs meg, az kimarad
        $embedded = is_array($data['images'] ?? null) ? $data['images'] : [];
        $pending = [];
        foreach (self::TOKENS as $k => [$type]) {
            if ($type !== 'url') continue;
            $v = is_string($tokens[$k] ?? null) ? $tokens[$k] : '';
            if (isset($embedded[$k])) $pending[$k] = $embedded[$k];
            if (isset($embedded[$k]) || ($v !== '' && (!preg_match(self::URL_RE, $v) || ($this->publicDir !== '' && str_starts_with($v, '/uploads/') && !is_file($this->publicDir . $v))))) $tokens[$k] = '';
        }
        $id = $this->save(null, $name, $tokens);
        $lostImages = 0;
        if ($pending) {
            foreach ($pending as $k => $img) {
                $url = $this->storeImage($id, $k, $img);
                if ($url !== null) $tokens[$k] = $url; else $lostImages++;
            }
            $this->save($id, $name, $tokens);
        }
        return ['id' => $id, 'name' => $name, 'missing' => array_values(array_unique($missing)), 'images' => count($pending) - $lostImages, 'lostImages' => $lostImages];
    }
}
