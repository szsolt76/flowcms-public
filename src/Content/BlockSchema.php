<?php
declare(strict_types=1);

namespace Flow\Content;

/**
 * A szerkesztőből érkező blokkfa szigorú ellenőrzése és tisztítása.
 * Csak ismert blokktípusok és mezők maradnak meg; minden más eldobásra kerül.
 * Így a böngészőből érkező adat soha nem kerül ellenőrizetlenül az adatbázisba.
 */
final class BlockSchema
{
    /** Kép elem: képarányok (kivágás) és maszkok. */
    public const IMG_RATIOS = ['auto', '1/1', '4/3', '3/2', '16/9', '21/9', '3/4', '2/3', '9/16'];
    public const IMG_MASKS = ['none', 'circle', 'ellipse', 'blob', 'arch', 'hexagon', 'octagon', 'diamond', 'triangle', 'star', 'heart', 'fade', 'vignette'];

    public const MAX_BLOCKS = 500;
    private const TEXT = 5000;
    private const SHORT = 300;
    public const TEXT_TAGS = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'];

    /** @var array<string, array<string, array{0:string,1?:mixed}>> mezőleírások: [típus, paraméter] */
    public const TYPES = [
        'heading'   => ['text' => ['string', self::SHORT], 'level' => ['int', [1, 6]], 'align' => ['enum', ['left', 'center', 'right']], 'font' => ['font']],
        // Szöveg: bekezdés vagy címsor (h1–h6) formázható szöveggel, választható betűtípussal
        'paragraph' => ['text' => ['rich', self::TEXT], 'tag' => ['enum', self::TEXT_TAGS], 'align' => ['enum', ['left', 'center', 'right']], 'font' => ['font']],
        'image'     => ['src' => ['string', 2000], 'alt' => ['string', self::SHORT], 'caption' => ['string', self::SHORT],
            'align' => ['enum', ['left', 'center', 'right']],
            'width' => ['int', [0, 100]], 'height' => ['int', [0, 1200]], 'ratio' => ['enum', self::IMG_RATIOS], 'fit' => ['enum', ['cover', 'contain', 'fill']],
            'posX' => ['int', [0, 100], 50], 'posY' => ['int', [0, 100], 50], 'zoom' => ['int', [100, 400]],
            'rotate' => ['int', [-180, 180], 0], 'flip' => ['enum', ['none', 'h', 'v', 'both']],
            'mask' => ['enum', self::IMG_MASKS], 'radius' => ['int', [0, 200], 8], 'opacity' => ['int', [0, 100], 100],
            'shadow' => ['enum', ['none', 's', 'm', 'l']], 'href' => ['string', 2000]],
        'button'    => [
            'label' => ['string', 100], 'href' => ['string', 2000],
            'style' => ['enum', ['primary', 'secondary', 'text']], 'align' => ['enum', ['left', 'center', 'right']],
            'size' => ['enum', ['m', 's', 'l']], 'shape' => ['enum', ['rounded', 'square', 'pill']], 'full' => ['bool'],
            // színek állapotonként: üres = a téma alapértelmezése
            'bg' => ['color'], 'fg' => ['color'], 'bd' => ['color'],
            'bgHover' => ['color'], 'fgHover' => ['color'], 'bdHover' => ['color'],
            'bgActive' => ['color'], 'fgActive' => ['color'], 'bdActive' => ['color'],
            // kreatív gomb: ikon, másodlagos szöveg (alatta vagy rámutatáskor cserélődik), hover-effekt
            'icon' => ['icon'], 'iconPos' => ['enum', ['left', 'right']], 'sub' => ['string', 100], 'subMode' => ['enum', ['below', 'swap']],
            'effect' => ['enum', self::BUTTON_EFFECTS],
        ],
        'hero'      => ['title' => ['string', self::SHORT], 'subtitle' => ['string', 1000], 'image' => ['string', 2000], 'overlay' => ['enum', ['dark', 'light', 'none']]],
        'quote'     => ['text' => ['rich', self::TEXT], 'cite' => ['string', self::SHORT]],
        'list'      => ['items' => ['list', 100], 'ordered' => ['bool']],
        'divider'   => DividerBlock::SCHEMA,
        // Tudásbázis (0.63)
        'kbsearch'  => ProBlocks::SCHEMA['kbsearch'],
        'kbcats'    => ProBlocks::SCHEMA['kbcats'],
        'shoplist'  => ProBlocks::SCHEMA['shoplist'],
        'shopcats'  => ProBlocks::SCHEMA['shopcats'],
        'shopcart'  => ProBlocks::SCHEMA['shopcart'],
        'kbdocs'    => ProBlocks::SCHEMA['kbdocs'],
        'spacer'    => ['size' => ['enum', ['s', 'm', 'l', 'xl']]],
        // Oszlopok: egyforma szélességű vagy tartalomhoz igazodó (pl. fejlécben: logó balra, menü jobbra)
        'columns'   => ['layout' => ['enum', ['equal', 'auto', 'wide-left', 'wide-right']], 'valign' => ['enum', ['top', 'center', 'bottom']], 'gap' => ['enum', ['l', 'm', 's', 'none']],
            // téma-sáv (fejléc/lábléc sora a téma színeivel: fő sor, felső sáv, menüsáv, alsó sáv, felhívó sáv)
            'band' => ['enum', ['', 'main', 'top', 'bar', 'bottom', 'cta']], 'bandBg' => ['color'], 'bandFg' => ['color'],
            // a sáv saját megjelenése (Megjelenés fül): kiemelő szín, térköz, magasság, betűméret, elválasztó vonal
            'bandAcc' => ['color'], 'bandPy' => ['num', [0, 200]], 'bandH' => ['num', [0, 400]], 'bandFs' => ['enum', ['', 's', 'm', 'l']],
            'bandLine' => ['enum', ['', 'none', 'top', 'bottom', 'both']], 'bandLineC' => ['color']],
        // Menü blokk: egy menü (Admin → Menük) bárhová; -1 = a fejléc helyre, -2 = a lábléc helyre állított menü
        'menu'      => ['menu' => ['int', [-2, 2147483647]]],
        // Logó: kép és/vagy az oldal neve, a kezdőlapra mutat
        // a téma saját fejléce / lábléce szerkeszthető elemként (Elrendezés; témaválasztáskor ezek kerülnek a helyére)
        'themeheader' => \Flow\Theme\ThemeChrome::HEADER_SCHEMA,
        'themefooter' => \Flow\Theme\ThemeChrome::FOOTER_SCHEMA,
        'logo'      => ['image' => ['string', 2000], 'text' => ['string', 120], 'size' => ['enum', ['m', 's', 'l']], 'showText' => ['bool'], 'mark' => ['bool']],
        // Táblázat: cellák formázható szöveggel (kézzel vagy CSV-ből), testreszabható stílus
        'table'     => [
            'rows' => ['grid', [self::TABLE_ROWS, self::TABLE_COLS, 1000]],
            'head' => ['bool'], 'headCol' => ['bool'], 'caption' => ['string', self::SHORT],
            'variant' => ['enum', ['lines', 'grid', 'boxed', 'plain']], 'striped' => ['bool'], 'hover' => ['bool'],
            'size' => ['enum', ['m', 's', 'l']], 'align' => ['enum', ['left', 'center', 'right']], 'valign' => ['enum', ['middle', 'top']],
            'font' => ['font'], 'width' => ['enum', ['full', 'auto']], 'mobile' => ['enum', ['scroll', 'stack']],
            'headBg' => ['color'], 'headFg' => ['color'], 'bg' => ['color'], 'fg' => ['color'],
            'border' => ['color'], 'stripe' => ['color'], 'hoverBg' => ['color'],
        ],
        // Doboz: ikon vagy kép + cím + szöveg (+ gomb), testreszabható stílussal
        'infobox'   => [
            'media' => ['enum', ['icon', 'image', 'none']], 'icon' => ['icon'], 'image' => ['string', 2000], 'imgRatio' => ['enum', ['auto', '16/9', '4/3', '1/1']],
            'title' => ['string', self::SHORT], 'titleTag' => ['enum', ['h3', 'h2', 'h4', 'p']], 'text' => ['rich', 2000],
            'btnLabel' => ['string', 120], 'href' => ['string', 2000],
            'layout' => ['enum', ['top', 'left', 'right']], 'align' => ['enum', ['center', 'left', 'right']],
            'iconSize' => ['enum', ['m', 's', 'l', 'xl']], 'iconShape' => ['enum', ['circle', 'rounded', 'square', 'none']],
            'iconColor' => ['color'], 'iconBg' => ['color'], 'bg' => ['color'], 'fg' => ['color'], 'border' => ['color'],
            'radius' => ['int', [0, 60], 12], 'shadow' => ['enum', ['s', 'none', 'm', 'l']], 'pad' => ['enum', ['m', 's', 'l']],
            'hover' => ['enum', ['lift', 'none', 'zoom', 'glow']],
        ],
        // Látogatószámláló: az értékeket a theme.js tölti be (a statikus gyorsítótár mellett is friss)
        'counter'   => [
            'style' => ['enum', ['cards', 'text', 'badge', 'digits', 'big']], 'title' => ['string', self::SHORT],
            'mViews' => ['bool'], 'mVisitors' => ['bool'], 'mToday' => ['bool'], 'mTodayVisitors' => ['bool'], 'mOnline' => ['bool'], 'mPage' => ['bool'],
            'lViews' => ['string', 60], 'lVisitors' => ['string', 60], 'lToday' => ['string', 60], 'lTodayVisitors' => ['string', 60], 'lOnline' => ['string', 60], 'lPage' => ['string', 60],
            'icons' => ['bool'], 'animate' => ['bool'], 'align' => ['enum', ['center', 'left', 'right']], 'digits' => ['int', [1, 9], 6],
            'bg' => ['color'], 'fg' => ['color'], 'accent' => ['color'], 'radius' => ['int', [0, 40], 12],
        ],
        // Számláló: felpörgő számok (1–4 db) vagy visszaszámláló egy időpontig
        'number'    => [
            'mode' => ['enum', ['count', 'countdown']], 'style' => ['enum', ['cards', 'big', 'plain', 'boxes']], 'title' => ['string', self::SHORT],
            'count' => ['int', [1, 4], 3], 'v1' => ['string', 24], 'p1' => ['string', 12], 's1' => ['string', 12], 'l1' => ['string', 80], 'i1' => ['icon'], 'v2' => ['string', 24], 'p2' => ['string', 12], 's2' => ['string', 12], 'l2' => ['string', 80], 'i2' => ['icon'], 'v3' => ['string', 24], 'p3' => ['string', 12], 's3' => ['string', 12], 'l3' => ['string', 80], 'i3' => ['icon'], 'v4' => ['string', 24], 'p4' => ['string', 12], 's4' => ['string', 12], 'l4' => ['string', 80], 'i4' => ['icon'], 
            'decimals' => ['int', [0, 3], 0], 'grouping' => ['bool'], 'duration' => ['int', [300, 6000], 2000], 'icons' => ['bool'],
            'target' => ['string', 16], 'uDays' => ['bool'], 'uHours' => ['bool'], 'uMins' => ['bool'], 'uSecs' => ['bool'],
            'lDays' => ['string', 30], 'lHours' => ['string', 30], 'lMins' => ['string', 30], 'lSecs' => ['string', 30],
            'done' => ['enum', ['text', 'zero', 'hide']], 'doneText' => ['string', 200],
            'align' => ['enum', ['center', 'left', 'right']], 'size' => ['enum', ['m', 's', 'l', 'xl']],
            'bg' => ['color'], 'fg' => ['color'], 'accent' => ['color'], 'radius' => ['int', [0, 40], 12],
        ],
        // Forduló doboz: elő- és hátoldal, négy fordulási irány
        'flipbox'   => [
            'dir' => ['enum', ['right', 'left', 'down', 'up']], 'trigger' => ['enum', ['hover', 'click']],
            'height' => ['int', [120, 900], 300], 'radius' => ['int', [0, 60], 12], 'shadow' => ['enum', ['m', 'none', 's', 'l']],
            'align' => ['enum', ['center', 'left', 'right']], 'iconSize' => ['enum', ['l', 's', 'm', 'xl']],
            'fMedia' => ['enum', ['icon', 'image', 'none']], 'fIcon' => ['icon'], 'fImage' => ['string', 2000],
            'fTitle' => ['string', self::SHORT], 'fText' => ['rich', 1000], 'fBg' => ['color'], 'fFg' => ['color'], 'fOverlay' => ['int', [0, 90], 40],
            'bMedia' => ['enum', ['none', 'icon', 'image']], 'bIcon' => ['icon'], 'bImage' => ['string', 2000],
            'bTitle' => ['string', self::SHORT], 'bText' => ['rich', 1000], 'bBg' => ['color'], 'bFg' => ['color'], 'bOverlay' => ['int', [0, 90], 40],
            'btnLabel' => ['string', 120], 'href' => ['string', 2000],
        ],
        // Kétszínű címsor: 2–3 részből álló cím, a kiemelt rész más színnel / színátmenettel / kiemelővel
        'dualhead'  => [
            'before' => ['string', self::SHORT], 'mark' => ['string', self::SHORT], 'after' => ['string', self::SHORT],
            'level' => ['int', [1, 6], 2], 'align' => ['enum', ['center', 'left', 'right']], 'font' => ['font'],
            'style' => ['enum', ['color', 'gradient', 'marker', 'underline', 'outline', 'pill']], 'layout' => ['enum', ['inline', 'stacked']],
            'kicker' => ['string', 120], 'sub' => ['string', 600], 'icon' => ['icon'], 'line' => ['bool'],
            'c1' => ['color'], 'c2' => ['color'], 'c3' => ['color'], 'cSub' => ['color'],
        ],
        // Animált szöveg: előtag + váltakozó szavak (gépelés, úszás, forgás…) + utótag
        'fancytext' => [
            'prefix' => ['string', 200], 'words' => ['string', 1000], 'suffix' => ['string', 200],
            'effect' => ['enum', ['typing', 'fade-up', 'fade-down', 'fade', 'zoom', 'flip', 'blur', 'slide']],
            'tag' => ['enum', ['h2', 'h1', 'h3', 'h4', 'p']], 'align' => ['enum', ['center', 'left', 'right']], 'font' => ['font'],
            'pause' => ['int', [500, 10000], 2200], 'speed' => ['int', [20, 300], 70], 'cursor' => ['bool'], 'loop' => ['bool'],
            'fg' => ['color'], 'accent' => ['color'], 'accentBg' => ['color'],
        ],
        // Felhívás (call to action): cím, szöveg, 1–2 gomb, sávos / középre zárt / képes / háttérképes elrendezés
        'cta'       => [
            'layout' => ['enum', ['banner', 'center', 'image-left', 'image-right', 'cover']],
            'kicker' => ['string', 120], 'title' => ['string', self::SHORT], 'text' => ['rich', 2000], 'icon' => ['icon'],
            'btn1' => ['string', 100], 'href1' => ['string', 2000], 'btn2' => ['string', 100], 'href2' => ['string', 2000],
            'image' => ['string', 2000], 'overlay' => ['int', [0, 90], 50],
            'bg' => ['color'], 'bg2' => ['color'], 'fg' => ['color'], 'accent' => ['color'], 'accentFg' => ['color'],
            'radius' => ['int', [0, 60], 16], 'pad' => ['enum', ['m', 's', 'l']], 'shadow' => ['enum', ['none', 's', 'm', 'l']],
            'effect' => ['enum', self::BUTTON_EFFECTS],
        ],
        // Nyelvváltó: a webhely nyelvei (az aktuális oldal fordítására, ha van; különben a nyelv kezdőlapjára)
        'form' => [
            'form' => ['int', [0, 2147483647]], 'style' => ['enum', \Flow\Forms\FormBlock::STYLES], 'labels' => ['enum', ['top', 'inside', 'left']],
            'size' => ['enum', ['m', 's', 'l']], 'btnAlign' => ['enum', ['left', 'center', 'right', 'full']], 'card' => ['bool'],
            'accent' => ['color'], 'bg' => ['color'], 'fg' => ['color'], 'fieldBg' => ['color'],
        ],
        'login' => [
            'title' => ['string', 120], 'button' => ['string', 60], 'regUrl' => ['string', 300], 'redirect' => ['string', 300],
            'style' => ['enum', \Flow\Forms\FormBlock::STYLES], 'labels' => ['enum', ['top', 'inside', 'left']],
            'size' => ['enum', ['m', 's', 'l']], 'btnAlign' => ['enum', ['left', 'center', 'right', 'full']], 'card' => ['bool'],
            'accent' => ['color'], 'bg' => ['color'], 'fg' => ['color'], 'fieldBg' => ['color'],
        ],
        'register' => [
            'title' => ['string', 120], 'button' => ['string', 60], 'loginUrl' => ['string', 300],
            'style' => ['enum', \Flow\Forms\FormBlock::STYLES], 'labels' => ['enum', ['top', 'inside', 'left']],
            'size' => ['enum', ['m', 's', 'l']], 'btnAlign' => ['enum', ['left', 'center', 'right', 'full']], 'card' => ['bool'],
            'accent' => ['color'], 'bg' => ['color'], 'fg' => ['color'], 'fieldBg' => ['color'],
        ],
        // Fülek / harmonika / folyamatjelző / jellemzőlista / morzsamenü (0.33)
        'tabs' => [
            'items' => ['items', 12, ['title' => ['string', 80], 'icon' => ['icon'], 'body' => ['rich', 6000]]],
            'style' => ['enum', ['underline', 'pills', 'boxed', 'vertical']], 'align' => ['enum', ['left', 'center', 'stretch']],
            'active' => ['int', [1, 12], 1], 'accent' => ['color'], 'bg' => ['color'],
        ],
        'accordion' => [
            'items' => ['items', 30, ['title' => ['string', 200], 'body' => ['rich', 6000], 'open' => ['bool']]],
            'style' => ['enum', ['bordered', 'separated', 'minimal', 'filled']], 'icon' => ['enum', ['chevron', 'plus']],
            'multi' => ['bool'], 'faq' => ['bool'], 'accent' => ['color'], 'bg' => ['color'],
        ],
        'progress' => [
            'items' => ['items', 12, ['label' => ['string', 100], 'value' => ['int', [0, 100], 50], 'color' => ['color']]],
            'style' => ['enum', ['line', 'thin', 'striped', 'circle']], 'showValue' => ['bool'], 'animate' => ['bool'],
            'color' => ['color'], 'track' => ['color'],
        ],
        'features' => [
            'items' => ['items', 24, ['icon' => ['icon'], 'title' => ['string', 120], 'text' => ['rich', 1000]]],
            'layout' => ['enum', ['list', 'grid2', 'grid3']], 'iconStyle' => ['enum', ['circle', 'square', 'plain']],
            'connector' => ['bool'], 'accent' => ['color'], 'iconBg' => ['color'],
        ],
        'breadcrumbs' => [
            'showHome' => ['bool'], 'homeLabel' => ['string', 40], 'sep' => ['enum', ['chevron', 'slash', 'arrow', 'dot']],
            'style' => ['enum', ['plain', 'pills', 'bar']], 'align' => ['enum', ['left', 'center', 'right']], 'color' => ['color'], 'accent' => ['color'],
        ],
        // Csapattagok / vélemények / árazótábla / interaktív kör (0.34)
        'team' => [
            'items' => ['items', 24, ['image' => ['string', 2000], 'name' => ['string', 120], 'role' => ['string', 120], 'bio' => ['string', 500], 'email' => ['string', 200], 'url' => ['string', 300]]],
            'style' => ['enum', ['card', 'overlay', 'minimal']], 'shape' => ['enum', ['square', 'round', 'portrait']],
            'columns' => ['enum', ['3', '2', '4']], 'accent' => ['color'], 'bg' => ['color'],
        ],
        'testimonials' => [
            'items' => ['items', 20, ['text' => ['rich', 1500], 'name' => ['string', 120], 'role' => ['string', 120], 'image' => ['string', 2000], 'rating' => ['int', [0, 5], 5]]],
            'layout' => ['enum', ['grid', 'slider', 'single']], 'style' => ['enum', ['card', 'bubble', 'plain']],
            'rating' => ['bool'], 'accent' => ['color'], 'bg' => ['color'],
        ],
        'pricing' => [
            'items' => ['items', 6, ['name' => ['string', 80], 'price' => ['string', 30], 'period' => ['string', 40], 'desc' => ['string', 300],
                'features' => ['string', 2000], 'button' => ['string', 60], 'href' => ['string', 300], 'featured' => ['bool'], 'badge' => ['string', 40]]],
            'style' => ['enum', ['cards', 'outline', 'flat']], 'accent' => ['color'], 'bg' => ['color'],
        ],
        'circle' => [
            'items' => ['items', 8, ['icon' => ['icon'], 'title' => ['string', 80], 'text' => ['rich', 1500]]],
            'style' => ['enum', ['icons', 'numbers']], 'trigger' => ['enum', ['hover', 'click']], 'autoplay' => ['bool'],
            'accent' => ['color'], 'bg' => ['color'],
        ],
        // Szűrhető galéria / képharmonika / idővonal / hírszalag (0.35)
        'gallery' => [
            'items' => ['items', 60, ['image' => ['string', 2000], 'title' => ['string', 120], 'caption' => ['string', 300], 'alt' => ['string', 200], 'tags' => ['string', 200], 'href' => ['string', 300]]],
            'layout' => ['enum', ['grid', 'masonry', 'justified', 'metro']], 'ratio' => ['enum', ['square', 'landscape', 'portrait']], 'columns' => ['enum', ['3', '2', '4', '5', '6']],
            'hover' => ['enum', ['zoom', 'overlay', 'lift', 'gray', 'none']], 'gap' => ['enum', ['m', 's', 'l', 'none']], 'caption' => ['enum', ['overlay', 'below', 'none']],
            'rowH' => ['enum', ['m', 's', 'l']], 'filterStyle' => ['enum', ['pill', 'underline', 'buttons']], 'filterAlign' => ['enum', ['center', 'left', 'right']],
            'filter' => ['bool'], 'allLabel' => ['string', 40], 'lightbox' => ['bool'], 'accent' => ['color'],
        ],
        'imgaccordion' => [
            'items' => ['items', 8, ['image' => ['string', 2000], 'label' => ['string', 60], 'title' => ['string', 120], 'text' => ['rich', 800], 'tags' => ['string', 200],
                'button' => ['string', 60], 'href' => ['string', 300], 'bg' => ['color'], 'fg' => ['color']]],
            'style' => ['enum', ['image', 'solid', 'split']], 'direction' => ['enum', ['horizontal', 'vertical']], 'trigger' => ['enum', ['hover', 'click']], 'height' => ['enum', ['m', 's', 'l']],
            'active' => ['int', [1, 8], 1], 'number' => ['bool'], 'gap' => ['enum', ['m', 'none', 's']], 'radius' => ['int', [0, 40], 16],
            'overlay' => ['color'], 'accent' => ['color'], 'bg' => ['color'], 'fg' => ['color'],
        ],
        'timeline' => [
            'mode' => ['enum', ['posts', 'manual']],
            'category' => ['int', [0, 2147483647]], 'source' => ['enum', ['post', 'page', 'any']], 'count' => ['int', [1, 24], 6], 'order' => ['enum', ContentBlocks::ORDERS],
            'items' => ['items', 40, ['date' => ['string', 60], 'title' => ['string', 200], 'text' => ['rich', 1500], 'icon' => ['icon'], 'image' => ['string', 2000], 'href' => ['string', 300]]],
            'layout' => ['enum', ['alternate', 'left']], 'marker' => ['enum', ['dot', 'icon', 'date']],
            'showImage' => ['bool'], 'showText' => ['bool'], 'accent' => ['color'], 'line' => ['color'], 'bg' => ['color'],
        ],
        'ticker' => [
            'mode' => ['enum', ['posts', 'manual']],
            'category' => ['int', [0, 2147483647]], 'source' => ['enum', ['post', 'page', 'any']], 'count' => ['int', [1, 20], 8], 'order' => ['enum', ContentBlocks::ORDERS],
            'items' => ['items', 30, ['text' => ['string', 200], 'href' => ['string', 300]]],
            'label' => ['string', 40], 'animation' => ['enum', ['scroll', 'fade', 'slide']], 'speed' => ['enum', ['normal', 'slow', 'fast']],
            'style' => ['enum', ['bar', 'pill', 'minimal']], 'showDate' => ['bool'], 'accent' => ['color'], 'bg' => ['color'], 'fg' => ['color'],
        ],
        // Látványelemek és lapozók (0.45)
        'tilt' => [
            'image' => ['string', 2000], 'alt' => ['string', 200], 'title' => ['string', 200], 'text' => ['rich', 1500], 'button' => ['string', 60], 'href' => ['string', 300],
            'layout' => ['enum', ['overlay', 'card', 'plain']], 'height' => ['enum', ['m', 's', 'l', 'auto']], 'align' => ['enum', ['left', 'center']],
            'max' => ['int', [2, 30], 12], 'axis' => ['enum', ['both', 'x', 'y']], 'scale' => ['int', [100, 115], 103], 'reverse' => ['bool'], 'listen' => ['enum', ['self', 'page']],
            'glare' => ['bool'], 'glareOpacity' => ['int', [5, 80], 35], 'float' => ['bool'], 'shadow' => ['bool'], 'radius' => ['int', [0, 40], 16],
            'overlay' => ['color'], 'fg' => ['color'], 'accent' => ['color'], 'bg' => ['color'],
        ],
        'compare' => [
            'before' => ['string', 2000], 'after' => ['string', 2000], 'beforeLabel' => ['string', 40], 'afterLabel' => ['string', 40], 'caption' => ['string', 300],
            'orientation' => ['enum', ['horizontal', 'vertical']], 'move' => ['enum', ['drag', 'hover']], 'handle' => ['enum', ['circle', 'arrows', 'line']],
            'labels' => ['enum', ['always', 'hover', 'none']], 'ratio' => ['enum', ['auto', 'landscape', 'wide', 'square']], 'start' => ['int', [0, 100], 50],
            'radius' => ['int', [0, 40], 12], 'line' => ['color'], 'labelBg' => ['color'],
        ],
        'imagebox' => [
            'items' => ['items', 12, ['image' => ['string', 2000], 'alt' => ['string', 200], 'subtitle' => ['string', 80], 'title' => ['string', 200], 'text' => ['rich', 1200], 'link' => ['string', 60], 'href' => ['string', 300]]],
            'layout' => ['enum', ['top', 'side', 'zigzag', 'overlay', 'caption']], 'effect' => ['enum', ['zoom', 'border', 'lift', 'reveal', 'gray', 'none']],
            'columns' => ['enum', ['3', '1', '2', '4']], 'ratio' => ['enum', ['landscape', 'square', 'portrait', 'wide']], 'style' => ['enum', ['card', 'flat', 'outline']],
            'align' => ['enum', ['left', 'center']], 'radius' => ['int', [0, 40], 14], 'accent' => ['color'], 'bg' => ['color'], 'fg' => ['color'], 'overlay' => ['color'],
        ],
        'slider' => [
            'items' => ['items', 12, ['image' => ['string', 2000], 'title' => ['string', 200], 'text' => ['rich', 1000], 'button' => ['string', 60], 'href' => ['string', 300],
                'button2' => ['string', 60], 'href2' => ['string', 300], 'align' => ['enum', ['inherit', 'left', 'center', 'right']], 'overlay' => ['color']]],
            'label' => ['string', 80], 'effect' => ['enum', ['slide', 'fade', 'zoom']], 'height' => ['enum', ['m', 's', 'l', 'full']], 'align' => ['enum', ['center', 'left', 'right']],
            'textAnim' => ['enum', ['up', 'fade', 'none']], 'autoplay' => ['bool'], 'interval' => ['int', [2, 20], 6], 'loop' => ['bool'], 'arrows' => ['bool'],
            'dots' => ['enum', ['dots', 'lines', 'numbers', 'none']], 'radius' => ['int', [0, 40], 0], 'overlay' => ['color'], 'fg' => ['color'], 'accent' => ['color'],
        ],
        'carousel' => [
            'mode' => ['enum', ['manual', 'posts']],
            'category' => ['int', [0, 2147483647]], 'source' => ['enum', ['post', 'page', 'any']], 'count' => ['int', [1, 24], 8], 'order' => ['enum', ContentBlocks::ORDERS],
            'items' => ['items', 24, ['image' => ['string', 2000], 'label' => ['string', 60], 'title' => ['string', 200], 'text' => ['rich', 600], 'href' => ['string', 300]]],
            'label' => ['string', 80], 'style' => ['enum', ['card', 'overlay', 'minimal', 'side']], 'perView' => ['enum', ['3', '1', '2', '4']], 'gap' => ['enum', ['m', 's', 'l']],
            'ratio' => ['enum', ['landscape', 'square', 'portrait']], 'arrows' => ['enum', ['sides', 'bottom', 'top', 'none']], 'dots' => ['bool'],
            'autoplay' => ['bool'], 'interval' => ['int', [2, 20], 5], 'loop' => ['bool'], 'showImage' => ['bool'], 'showText' => ['bool'], 'showLabel' => ['bool'],
            'more' => ['string', 40], 'radius' => ['int', [0, 40], 14], 'accent' => ['color'], 'bg' => ['color'], 'fg' => ['color'],
        ],
        'blog' => [
            'category' => ['int', [0, 2147483647]], 'source' => ['enum', ['post', 'page', 'any']], 'count' => ['int', [1, 24], 6], 'order' => ['enum', ContentBlocks::ORDERS],
            'style' => ['enum', SlideBlocks::BLOG_STYLES], 'columns' => ['enum', ['3', '2', '4']], 'heading' => ['string', 200], 'intro' => ['string', 500],
            'showImage' => ['bool'], 'showExcerpt' => ['bool'], 'showDate' => ['bool'], 'showCategory' => ['bool'], 'showAuthor' => ['bool'], 'showReading' => ['bool'],
            'more' => ['string', 40], 'tabs' => ['bool'], 'allLabel' => ['string', 40], 'radius' => ['int', [0, 40], 14], 'accent' => ['color'], 'bg' => ['color'], 'fg' => ['color'],
        ],
        // Görgetéses és mozgó elemek (0.46)
        'imagecycle' => [
            'items' => ['items', 16, ['image' => ['string', 2000], 'alt' => ['string', 200]]],
            'title' => ['string', 200], 'text' => ['rich', 800], 'button' => ['string', 60], 'href' => ['string', 300],
            'size' => ['enum', ['m', 's', 'l']], 'imgSize' => ['enum', ['m', 's', 'l']], 'shape' => ['enum', ['circle', 'rounded', 'square']],
            'spin' => ['enum', ['slow', 'none', 'normal', 'fast']], 'dir' => ['enum', ['cw', 'ccw']], 'entrance' => ['enum', ['up', 'sides', 'spiral', 'down', 'none']],
            'pause' => ['bool'], 'ring' => ['bool'], 'accent' => ['color'], 'line' => ['color'], 'fg' => ['color'],
        ],
        'stackcards' => [
            'items' => ['items', 10, ['image' => ['string', 2000], 'subtitle' => ['string', 80], 'title' => ['string', 200], 'text' => ['rich', 1200], 'button' => ['string', 60], 'href' => ['string', 300], 'bg' => ['color'], 'fg' => ['color']]],
            'layout' => ['enum', ['right', 'left', 'top', 'bottom']], 'height' => ['enum', ['m', 's', 'l']], 'step' => ['enum', ['m', 's', 'l', 'none']],
            'shrink' => ['bool'], 'shadow' => ['bool'], 'offset' => ['int', [0, 300], 80], 'radius' => ['int', [0, 48], 24], 'accent' => ['color'], 'bg' => ['color'], 'fg' => ['color'],
        ],
        'textscroll' => [
            'text' => ['string', 1500], 'tag' => ['enum', ['h2', 'h3', 'p', 'div']], 'size' => ['enum', ['l', 's', 'm', 'xl']], 'align' => ['enum', ['left', 'center']],
            'weight' => ['enum', ['700', '400', '500', '600', '800']], 'effect' => ['enum', ['fill', 'highlight', 'rise', 'blur']], 'unit' => ['enum', ['word', 'char']],
            'base' => ['color'], 'color' => ['color'], 'mark' => ['color'],
        ],
        'hscroll' => [
            'items' => ['items', 12, ['title' => ['string', 80], 'bg' => ['color'], 'fg' => ['color']]],
            'dir' => ['enum', ['left', 'right']], 'width' => ['enum', ['80', '100', '60', '45', '33']], 'gap' => ['enum', ['m', 'none', 's', 'l']],
            'mobile' => ['enum', ['swipe', 'stack']], 'progress' => ['bool'], 'speed' => ['enum', ['normal', 'slow', 'fast']],
            'bg' => ['color'], 'fg' => ['color'], 'accent' => ['color'],
        ],
        'marquee' => [
            'items' => ['items', 30, ['text' => ['string', 120], 'image' => ['string', 2000], 'alt' => ['string', 200], 'href' => ['string', 300]]],
            'rows' => ['enum', ['1', '2']], 'dir' => ['enum', ['left', 'right', 'up', 'down']], 'speed' => ['int', [10, 300], 60],
            'pause' => ['bool'], 'sep' => ['enum', ['none', 'dot', 'star', 'slash', 'icon']], 'sepIcon' => ['icon'],
            'size' => ['enum', ['m', 's', 'l', 'xl']], 'style' => ['enum', ['plain', 'outline', 'pill', 'band']], 'tilt' => ['int', [-10, 10], 0],
            'imgH' => ['enum', ['m', 's', 'l']], 'gap' => ['enum', ['m', 's', 'l']], 'fade' => ['bool'], 'gray' => ['bool'],
            'fg' => ['color'], 'bg' => ['color'], 'accent' => ['color'],
        ],
        'vtabs' => [
            'items' => ['items', 10, ['title' => ['string', 120], 'text' => ['rich', 1000], 'image' => ['string', 2000], 'alt' => ['string', 200], 'icon' => ['icon'], 'link' => ['string', 60], 'href' => ['string', 300]]],
            'trigger' => ['enum', ['hover', 'click', 'scroll']], 'side' => ['enum', ['right', 'left']], 'number' => ['enum', ['none', 'prefix', 'suffix']],
            'effect' => ['enum', ['fade', 'zoom', 'slide']], 'style' => ['enum', ['list', 'tiles']], 'ratio' => ['enum', ['landscape', 'square', 'portrait', 'wide']],
            'active' => ['int', [1, 10], 1], 'radius' => ['int', [0, 40], 16], 'accent' => ['color'], 'fg' => ['color'], 'bg' => ['color'],
        ],
        // Interaktív rácsok, váltó, nagyító, PDF (0.47)
        'teamgrid' => [
            'items' => ['items', 30, ['image' => ['string', 2000], 'name' => ['string', 120], 'role' => ['string', 120], 'href' => ['string', 300]]],
            'layout' => ['enum', ['grid', 'offset', 'mosaic']], 'columns' => ['enum', ['5', '3', '4', '6']], 'shape' => ['enum', ['round', 'square', 'rounded']],
            'effect' => ['enum', ['blur', 'dim', 'none']], 'zoom' => ['bool'], 'info' => ['enum', ['hover', 'below', 'none']], 'gap' => ['enum', ['m', 's', 'l', 'none']],
            'accent' => ['color'], 'fg' => ['color'], 'bg' => ['color'],
        ],
        'logogrid' => [
            'items' => ['items', 40, ['image' => ['string', 2000], 'name' => ['string', 120], 'href' => ['string', 300]]],
            'style' => ['enum', ['tiles', 'boxed', 'plain', 'outline']], 'columns' => ['enum', ['4', '3', '5', '6', '2']], 'hover' => ['enum', ['color', 'lift', 'zoom', 'none']],
            'gray' => ['bool'], 'tooltip' => ['bool'], 'height' => ['enum', ['m', 's', 'l']], 'heading' => ['string', 200], 'intro' => ['rich', 600], 'layout' => ['enum', ['top', 'side']],
            'radius' => ['int', [0, 40], 12], 'bg' => ['color'], 'line' => ['color'], 'accent' => ['color'], 'fg' => ['color'],
        ],
        'switcher' => [
            'items' => ['items', 6, ['label' => ['string', 60], 'icon' => ['icon']]],
            'style' => ['enum', ['toggle', 'buttons', 'pill', 'underline']], 'align' => ['enum', ['center', 'left', 'right']], 'effect' => ['enum', ['fade', 'slide', 'zoom', 'none']],
            'size' => ['enum', ['m', 's', 'l']], 'active' => ['int', [1, 6], 1], 'accent' => ['color'], 'bg' => ['color'], 'fg' => ['color'],
        ],
        'lightbox' => [
            'trigger' => ['enum', ['button', 'icon', 'image', 'text']], 'label' => ['string', 80], 'icon' => ['icon'], 'image' => ['string', 2000], 'alt' => ['string', 200],
            'play' => ['bool'], 'btnStyle' => ['enum', ['primary', 'outline', 'light']], 'align' => ['enum', ['left', 'center', 'right']], 'size' => ['enum', ['m', 's', 'l']],
            'content' => ['enum', ['image', 'video', 'text']], 'images' => ['items', 30, ['image' => ['string', 2000], 'caption' => ['string', 200]]],
            'video' => ['string', 2000], 'title' => ['string', 200], 'text' => ['rich', 4000],
            'width' => ['enum', ['m', 's', 'l', 'full']], 'effect' => ['enum', ['zoom', 'fade', 'up']], 'overlay' => ['color'], 'accent' => ['color'], 'fg' => ['color'],
        ],
        'pdf' => [
            'file' => ['string', 2000], 'mode' => ['enum', ['simple', 'flip']], 'title' => ['string', 200], 'height' => ['enum', ['m', 's', 'l', 'xl']],
            'page' => ['int', [1, 9999], 1], 'download' => ['bool'], 'fullscreen' => ['bool'], 'cover' => ['bool'], 'shadow' => ['bool'],
            'bg' => ['color'], 'accent' => ['color'], 'fg' => ['color'],
        ],
        // Hasznos elemek (0.48)
        'hours' => [
            'title' => ['string', 120], 'icon' => ['icon'], 'mon' => ['string', 60], 'tue' => ['string', 60], 'wed' => ['string', 60], 'thu' => ['string', 60],
            'fri' => ['string', 60], 'sat' => ['string', 60], 'sun' => ['string', 60], 'closedText' => ['string', 40], 'openText' => ['string', 40], 'shutText' => ['string', 40],
            'note' => ['rich', 300], 'group' => ['bool'], 'today' => ['bool'], 'status' => ['bool'], 'dots' => ['bool'],
            'style' => ['enum', ['list', 'card', 'dark', 'compact']], 'accent' => ['color'], 'bg' => ['color'], 'fg' => ['color'],
        ],
        'code' => [
            'code' => ['string', 20000], 'lang' => ['enum', CodeHighlighter::LANG_KEYS], 'title' => ['string', 120], 'theme' => ['enum', ['dark', 'light', 'ocean', 'dusk']],
            'lines' => ['bool'], 'copy' => ['bool'], 'wrap' => ['bool'], 'highlight' => ['string', 100], 'maxHeight' => ['enum', ['none', 's', 'm', 'l']],
        ],
        'unfold' => [
            'items' => ['items', 1, ['label' => ['string', 60]]], 'height' => ['int', [60, 1200], 220], 'fade' => ['bool'], 'fadeColor' => ['color'],
            'more' => ['string', 60], 'less' => ['string', 60], 'trigger' => ['enum', ['click', 'hover']], 'btnStyle' => ['enum', ['link', 'button', 'pill', 'outline']],
            'align' => ['enum', ['center', 'left', 'right']], 'speed' => ['enum', ['m', 's', 'l']], 'arrow' => ['bool'], 'accent' => ['color'],
        ],
        'map' => [
            'provider' => ['enum', ['osm', 'google']], 'title' => ['string', 120], 'address' => ['string', 300], 'gtype' => ['enum', ['roadmap', 'satellite']],
            'lat' => ['string', 20], 'lng' => ['string', 20], 'zoom' => ['int', [1, 19], 14], 'height' => ['enum', ['m', 's', 'l', 'xl']],
            'markers' => ['items', 30, ['title' => ['string', 120], 'text' => ['string', 300], 'lat' => ['string', 20], 'lng' => ['string', 20], 'color' => ['color'], 'open' => ['bool']]],
            'style' => ['enum', UtilityBlocks::MAP_STYLES], 'wheel' => ['bool'], 'fit' => ['bool'], 'rounded' => ['bool'], 'accent' => ['color'],
        ],
        // Interaktív kiegészítők (0.63)
        'icards' => [
            'items' => ['items', 12, ['image' => ['string', 2000], 'icon' => ['icon'], 'title' => ['string', 120], 'text' => ['rich', 400], 'detail' => ['rich', 3000],
                'button' => ['string', 60], 'href' => ['string', 300]]],
            'mode' => ['enum', ['expand', 'cover']], 'columns' => ['enum', ['3', '2', '4']], 'style' => ['enum', ['card', 'flat', 'overlay']],
            'ratio' => ['enum', ['landscape', 'square', 'portrait']], 'more' => ['string', 40], 'radius' => ['int', [0, 40], 16],
            'accent' => ['color'], 'bg' => ['color'], 'fg' => ['color'],
        ],
        'promo' => [
            'image' => ['string', 2000], 'alt' => ['string', 200], 'subtitle' => ['string', 120], 'title' => ['string', 200], 'text' => ['rich', 800],
            'button' => ['string', 60], 'href' => ['string', 300],
            'effect' => ['enum', ['rise', 'frame', 'shine', 'curtain', 'corner', 'zoom', 'split']], 'height' => ['enum', ['m', 's', 'l']], 'align' => ['enum', ['center', 'left']],
            'radius' => ['int', [0, 40], 16], 'overlay' => ['color'], 'fg' => ['color'], 'accent' => ['color'],
        ],
        'onepage' => [
            'mode' => ['enum', ['auto', 'manual']], 'items' => ['items', 12, ['label' => ['string', 60], 'target' => ['string', 60], 'icon' => ['icon']]],
            'style' => ['enum', ['dots', 'lines', 'numbers', 'icons']], 'pos' => ['enum', ['right', 'left', 'bottom']], 'labels' => ['enum', ['hover', 'always', 'none']],
            'panel' => ['bool'], 'mobile' => ['bool'], 'offset' => ['int', [0, 300], 80], 'label' => ['string', 80],
            'accent' => ['color'], 'bg' => ['color'], 'fg' => ['color'],
        ],
        'hotspots' => [
            'image' => ['string', 2000], 'alt' => ['string', 200], 'caption' => ['string', 300],
            'items' => ['items', 30, ['x' => ['int', [0, 100], 50], 'y' => ['int', [0, 100], 50], 'title' => ['string', 120], 'text' => ['rich', 600],
                'icon' => ['icon'], 'href' => ['string', 300], 'color' => ['color']]],
            'marker' => ['enum', ['pulse', 'dot', 'number', 'icon', 'plus']], 'trigger' => ['enum', ['hover', 'click', 'always']],
            'place' => ['enum', ['auto', 'top', 'bottom', 'left', 'right']], 'size' => ['enum', ['m', 's', 'l']], 'radius' => ['int', [0, 40], 12],
            'accent' => ['color'], 'bg' => ['color'], 'fg' => ['color'],
        ],
        'imgscroll' => [
            'image' => ['string', 2000], 'alt' => ['string', 200], 'href' => ['string', 300], 'caption' => ['string', 300], 'hint' => ['string', 60], 'url' => ['string', 80],
            'mode' => ['enum', ['hover', 'auto', 'manual']], 'dir' => ['enum', ['v', 'h']], 'frame' => ['enum', ['browser', 'none', 'phone', 'laptop']],
            'height' => ['enum', ['m', 's', 'l', 'xl']], 'align' => ['enum', ['center', 'left', 'right']], 'speed' => ['int', [1, 30], 6],
            'radius' => ['int', [0, 40], 12], 'shadow' => ['bool'], 'bg' => ['color'], 'accent' => ['color'],
        ],
        'chart' => [
            'type' => ['enum', ['bar', 'hbar', 'line', 'area', 'pie', 'doughnut']], 'title' => ['string', 200], 'desc' => ['string', 300],
            'labels' => ['string', 2000], 'items' => ['items', 8, ['name' => ['string', 60], 'values' => ['string', 2000], 'color' => ['color']]],
            'height' => ['enum', ['m', 's', 'l']], 'legend' => ['bool'], 'legendPos' => ['enum', ['bottom', 'top', 'right']], 'values' => ['bool'], 'grid' => ['bool'],
            'animate' => ['bool'], 'smooth' => ['bool'], 'prefix' => ['string', 12], 'suffix' => ['string', 12], 'center' => ['string', 40],
            'fg' => ['color'], 'line' => ['color'], 'bg' => ['color'],
        ],
        'flipcarousel' => [
            'items' => ['items', 16, ['image' => ['string', 2000], 'title' => ['string', 120], 'text' => ['rich', 400], 'href' => ['string', 300]]],
            'style' => ['enum', ['coverflow', 'stack', 'flat']], 'ratio' => ['enum', ['portrait', 'square', 'landscape']], 'size' => ['enum', ['m', 's', 'l']],
            'captions' => ['enum', ['active', 'all', 'none']], 'arrows' => ['bool'], 'dots' => ['bool'], 'autoplay' => ['bool'], 'interval' => ['int', [2, 20], 4],
            'loop' => ['bool'], 'reflect' => ['bool'], 'start' => ['int', [1, 16], 1], 'label' => ['string', 80], 'radius' => ['int', [0, 40], 14],
            'accent' => ['color'], 'bg' => ['color'], 'fg' => ['color'],
        ],
        'svgdraw' => [
            'source' => ['enum', ['icon', 'code']], 'icon' => ['icon'], 'code' => ['string', 20000], 'viewBox' => ['string', 60],
            'trigger' => ['enum', ['view', 'hover', 'scroll', 'loop']], 'duration' => ['int', [1, 20], 3], 'width' => ['int', [1, 30], 2], 'size' => ['int', [40, 1200], 220],
            'align' => ['enum', ['center', 'left', 'right']], 'fillAfter' => ['bool'], 'stagger' => ['bool'], 'title' => ['string', 120], 'caption' => ['string', 300],
            'stroke' => ['color'], 'stroke2' => ['color'], 'fill' => ['color'],
        ],
        // Eseménynaptár (0.36)
        'calendar' => [
            'view' => ['enum', ['month', 'list', 'cards', 'agenda']], 'category' => ['string', 80], 'count' => ['int', [1, 50], 6], 'filter' => ['bool'], 'allLabel' => ['string', 40],
            'more' => ['string', 40],
            'when' => ['enum', ['upcoming', 'past']], 'weekStart' => ['enum', ['mon', 'sun']],
            'showLocation' => ['bool'], 'showDesc' => ['bool'], 'addToCal' => ['bool'], 'empty' => ['string', 200],
            'accent' => ['color'], 'bg' => ['color'], 'fg' => ['color'],
        ],
        // Időpontfoglalás (0.59)
        'booking' => ProBlocks::SCHEMA['booking'],
        // Facebook feed (0.37)
        'search' => [
            'style' => ['enum', ['bar', 'pill', 'minimal', 'icon']], 'placeholder' => ['string', 80], 'button' => ['string', 40],
            'width' => ['enum', ['full', 'l', 'm', 's']], 'align' => ['enum', ['left', 'center', 'right']],
            'source' => ['enum', ['any', 'post', 'page', 'doc']], 'category' => ['int', [0, 2147483647]], 'live' => ['bool'],
            'accent' => ['color'], 'bg' => ['color'], 'fg' => ['color'],
        ],
        'embed' => [
            'source' => ['enum', ['link', 'map']], 'url' => ['string', 2000], 'address' => ['string', 200], 'zoom' => ['int', [1, 20], 14],
            'ratio' => ['enum', ['auto', '16:9', '4:3', '1:1', '9:16', '21:9']], 'width' => ['enum', ['full', 'l', 'm', 's']], 'align' => ['enum', ['center', 'left', 'right']],
            'start' => ['int', [0, 86400]], 'autoplay' => ['bool'], 'loop' => ['bool'], 'hideControls' => ['bool'], 'lite' => ['bool'],
            'poster' => ['string', 2000], 'title' => ['string', 120], 'caption' => ['string', 300], 'radius' => ['int', [0, 40], 12], 'shadow' => ['enum', ['none', 's', 'm', 'l']],
        ],
        'fbfeed' => [
            'source' => ['enum', ['api', 'embed']], 'url' => ['string', 300], 'tabs' => ['enum', ['timeline', 'events', 'timeline,events']],
            'width' => ['int', [180, 500], 500], 'height' => ['int', [200, 1500], 600], 'align' => ['enum', ['center', 'left', 'right']],
            'smallHeader' => ['bool'], 'hideCover' => ['bool'], 'facepile' => ['bool'],
            'page' => ['string', 30], 'layout' => ['enum', ['cards', 'list', 'masonry', 'compact']], 'columns' => ['enum', ['3', '1', '2', '4']],
            'count' => ['int', [1, 30], 6], 'textLength' => ['int', [0, 2000], 220],
            'showHeader' => ['bool'], 'showImage' => ['bool'], 'showText' => ['bool'], 'showDate' => ['bool'], 'showStats' => ['bool'], 'showLink' => ['bool'], 'onlyWithImage' => ['bool'],
            'accent' => ['color'], 'bg' => ['color'], 'fg' => ['color'],
        ],
        'langswitch' => [
            'style' => ['enum', ['inline', 'pills', 'dropdown']], 'label' => ['enum', ['name', 'code', 'both']],
            'hideCurrent' => ['bool'], 'align' => ['enum', ['left', 'center', 'right']],
            'flag' => ['enum', ['none', 'before', 'only']], 'flagShape' => ['enum', ['rect', 'round']],
        ],
        // Lista: egy kategória (0 = mind) tartalmai; Tartalom: egy kiválasztott oldal vagy bejegyzés
        'posts'     => [
            'category' => ['int', [0, 2147483647]], 'source' => ['enum', ['post', 'page', 'any']], 'count' => ['int', [1, 24]],
            'order' => ['enum', ContentBlocks::ORDERS], 'style' => ['enum', ContentBlocks::STYLES], 'columns' => ['enum', [3, 2, 4]],
            'showImage' => ['bool'], 'showExcerpt' => ['bool'], 'showDate' => ['bool'], 'more' => ['bool'],
        ],
        'content'   => [
            'ref' => ['int', [0, 2147483647]], 'style' => ['enum', ['card', 'featured', 'compact', 'full']],
            'showImage' => ['bool'], 'showExcerpt' => ['bool'], 'showDate' => ['bool'], 'showTitle' => ['bool'],
        ],
    ];
    public const TABLE_ROWS = 300;
    /** Gomb hover-effektek (a theme.css .fxb-* osztályai). */
    public const BUTTON_EFFECTS = ['none', 'shine', 'fill-right', 'fill-up', 'fill-center', 'fill-diagonal', 'lift', 'grow', 'pulse', 'wobble', 'glow', 'icon-slide', 'gradient', 'underline', 'border-draw'];
    public const TABLE_COLS = 20;

    /** Minden blokkra érvényes animáció-beállítások. */
    public const ANIMATIONS = ['none', 'fade', 'slide-up', 'slide-down', 'slide-left', 'slide-right', 'zoom',
        // előtűnés (0.46): kitakarás irányból, sarokból, nagyítva, redőnyszerű csíkokban
        'reveal-left', 'reveal-right', 'reveal-up', 'reveal-down', 'reveal-corner', 'reveal-corner2', 'reveal-scale', 'blinds-h', 'blinds-v'];
    public const DURATIONS  = [600, 300, 1000, 1500]; // az első az alapérték
    public const DELAYS     = [0, 200, 400, 600, 1000];

    private const COMMON = [
        'anim'      => ['enum', self::ANIMATIONS],
        'animDur'   => ['enum', self::DURATIONS],
        'animDelay' => ['enum', self::DELAYS],
        // mikor látszik (a ragadós fejlécben): mindig / csak az oldal tetején / csak görgetés közben
        'show'      => ['enum', self::SHOW],
        // rögzülés görgetéskor (0.46): a szülő tároló (oszlop, fül…) végéig a helyén marad
        'pin'       => ['enum', ['none', 'top', 'center']],
        'pinOffset' => ['enum', self::PIN_OFFSETS],
        'pinMobile' => ['bool'],
        // horgony (0.63): az elem azonosítója, erre mutathat link (#nev) és az egyoldalas navigáció
        'anchor'    => ['string', 60],
        // elrendezés és stílus (0.49): méret, igazítás, pozíció, réteg, térközök, keret, lekerekítés, árnyék, háttér
        // ('num': üres = nincs beállítva; csak a beállított értékek kerülnek ki, így a régi oldalak nem változnak)
        'bxW'   => ['enum', ['auto', 'box', 'full', 'fit']], 'bxWv' => ['num', [0, 4000]], 'bxWu' => ['enum', ['px', '%', 'vw']],
        'bxAlign' => ['enum', ['left', 'center', 'right']],
        'bxH'   => ['enum', ['auto', 'min', 'fixed']], 'bxHv' => ['num', [0, 4000]], 'bxHu' => ['enum', ['px', 'vh']],
        'bxVa'  => ['enum', ['top', 'center', 'bottom', 'stretch']],
        'bxPos' => ['enum', ['static', 'rel', 'abs']], 'bxAx' => ['enum', ['left', 'right']], 'bxAy' => ['enum', ['top', 'bottom']],
        'bxX'   => ['num', [-4000, 4000]], 'bxXu' => ['enum', ['px', '%']], 'bxY' => ['num', [-4000, 4000]], 'bxYu' => ['enum', ['px', '%']],
        'bxPosM' => ['bool'], 'bxZ' => ['num', [-10, 9999]],
        'bxPt'  => ['num', [0, 600]], 'bxPr' => ['num', [0, 600]], 'bxPb' => ['num', [0, 600]], 'bxPl' => ['num', [0, 600]],
        'bxMt'  => ['num', [-600, 600]], 'bxMr' => ['num', [-600, 600]], 'bxMb' => ['num', [-600, 600]], 'bxMl' => ['num', [-600, 600]],
        'bxBw'  => ['num', [0, 40]], 'bxBs' => ['enum', ['solid', 'dashed', 'dotted', 'double']], 'bxBc' => ['color'],
        'bxR'   => ['num', [0, 1000]], 'bxRu' => ['enum', ['px', '%']],
        'bxSh'  => ['enum', ['none', 's', 'm', 'l', 'xl', 'inner', 'glow', 'custom']], 'bxShc' => ['color'], 'bxBg' => ['color'],
        // egyéni árnyék (0.51): eltolás, elmosás, kiterjedés, erősség
        'bxShX' => ['num', [-200, 200]], 'bxShY' => ['num', [-200, 200]], 'bxShB' => ['num', [0, 300]], 'bxShS' => ['num', [-100, 100]], 'bxShO' => ['num', [0, 100]],
    ];
    public const PIN_OFFSETS = [24, 0, 48, 80, 120];
    public const SHOW = ['always', 'top', 'scrolled'];

    /** @return list<string> */
    public static function types(): array
    {
        return array_keys(self::TYPES);
    }

    /**
     * @param mixed $blocks
     * @return list<array<string,mixed>>
     */
    public static function sanitize(mixed $blocks): array
    {
        $count = 0;
        return self::list($blocks, 0, $count);
    }

    /** Tároló elemek: belső blokklistákkal (oszloponként, fülenként, harmonika-elemenként). */
    public const CONTAINERS = ['columns' => 4, 'tabs' => 12, 'accordion' => 30, 'hscroll' => 12, 'switcher' => 6, 'unfold' => 1];

    /**
     * Tárolók legfeljebb két szint mélyen ágyazhatók egymásba (pl. oszlopok egy fülben); oszlop közvetlenül oszlopba nem.
     * @return list<array<string,mixed>>
     */
    private static function list(mixed $blocks, int $depth, int &$count, string $parent = ''): array
    {
        if (!is_array($blocks)) return [];
        $out = [];
        foreach ($blocks as $b) {
            if (++$count > self::MAX_BLOCKS) break;
            if (!is_array($b) || !is_string($b['type'] ?? null) || !isset(self::TYPES[$b['type']])) continue;
            $type = $b['type'];
            $isCont = isset(self::CONTAINERS[$type]);
            if ($isCont && ($depth >= 2 || ($parent === 'columns' && $type === 'columns'))) continue;
            $block = ['type' => $type, 'data' => self::data($type, is_array($b['data'] ?? null) ? $b['data'] : [])];
            if ($isCont) {
                $max = $type === 'columns' ? 4 : count(is_array($block['data']['items'] ?? null) ? $block['data']['items'] : []);
                $cols = [];
                foreach (array_slice(is_array($b['children'] ?? null) ? array_values($b['children']) : [], 0, $max) as $col) {
                    $cols[] = ['children' => self::list(is_array($col) ? ($col['children'] ?? []) : [], $depth + 1, $count, $type)];
                }
                if ($type === 'columns') while (count($cols) < 2) $cols[] = ['children' => []];
                $block['children'] = $cols;
            }
            $out[] = $block;
        }
        return $out;
    }

    /** @param array<string,mixed> $data @return array<string,mixed> */
    private static function data(string $type, array $data): array
    {
        $clean = [];
        foreach (self::TYPES[$type] + self::COMMON as $field => $spec) {
            $clean[$field] = self::value($spec, $data[$field] ?? null);
        }
        return $clean;
    }

    /** Egy mező értéke a leírása szerint. @param array<int,mixed> $spec */
    private static function value(array $spec, mixed $v): mixed
    {
        return match ($spec[0]) {
            'string' => mb_substr(is_scalar($v) ? self::text((string)$v) : '', 0, $spec[1]),
            'rich'   => is_scalar($v) ? RichText::sanitize(mb_substr(self::text((string)$v), 0, $spec[1] * 2)) : '',
            // harmadik elem: alapérték, ha hiányzik (különben a minimum)
            'int'    => max($spec[1][0], min($spec[1][1], is_numeric($v) ? (int)$v : ($spec[2] ?? $spec[1][0]))),
            // nem kötelező egész szám: üres = nincs beállítva
            'num'    => is_numeric($v) ? max($spec[1][0], min($spec[1][1], (int)round((float)$v))) : '',
            'bool'   => (bool)$v,
            'color'  => is_string($v) && preg_match('/^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/i', $v) ? strtolower($v) : '',
            'enum'   => self::enum($v, $spec[1]),
            'icon'   => is_string($v) && isset(Icons::SET[$v]) ? $v : '',
            // betűtípus azonosítója (osztálynévként kerül ki: ff-<slug>); üres = a téma betűtípusa
            'font'   => is_string($v) && preg_match('/^[a-z0-9](?:[a-z0-9-]{0,58}[a-z0-9])?$/', $v) ? $v : '',
            'grid'   => self::grid($v, ...$spec[1]),
            'list'   => array_values(array_map(
                static fn($i) => mb_substr(self::text((string)$i), 0, 1000),
                array_slice(array_filter(is_array($v) ? $v : [], 'is_scalar'), 0, $spec[1]),
            )),
            // ismétlődő elemek (fülek, harmonika, jellemzők…): [max darab, [mező => leírás]] – egymásba nem ágyazható
            'items'  => array_values(array_map(
                static function (array $it) use ($spec): array {
                    $o = [];
                    foreach ($spec[2] as $k => $sub) $o[$k] = $sub[0] === 'items' ? [] : self::value($sub, $it[$k] ?? null);
                    return $o;
                },
                array_slice(array_values(array_filter(is_array($v) ? $v : [], 'is_array')), 0, $spec[1]),
            )),
        };
    }

    /**
     * Táblázat cellái: téglalap alakú, legfeljebb $rows × $cols, minden cella tisztított formázott szöveg.
     * @return list<list<string>>
     */
    private static function grid(mixed $v, int $rows, int $cols, int $len): array
    {
        $out = [];
        $width = 0;
        foreach (array_slice(array_values(array_filter(is_array($v) ? $v : [], 'is_array')), 0, $rows) as $row) {
            $cells = [];
            foreach (array_slice(array_values($row), 0, $cols) as $c) {
                $cells[] = is_scalar($c) ? RichText::sanitize(mb_substr(self::text((string)$c), 0, $len * 2)) : '';
            }
            $width = max($width, count($cells));
            $out[] = $cells;
        }
        if ($width === 0) return [];
        return array_map(static fn(array $r) => array_pad($r, $width, ''), $out);
    }

    /** @param list<string|int> $allowed */
    private static function enum(mixed $v, array $allowed): string|int
    {
        foreach ($allowed as $a) {
            if (is_scalar($v) && (string)$a === (string)$v) return $a;
        }
        return $allowed[0];
    }

    /** Vezérlőkarakterek eltávolítása (a sortörés marad). */
    private static function text(string $s): string
    {
        $s = mb_scrub($s, 'UTF-8');
        return (string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s);
    }
}
