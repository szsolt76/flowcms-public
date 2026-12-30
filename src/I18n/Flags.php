<?php
declare(strict_types=1);

namespace Flow\I18n;

/**
 * Egyszerűsített, saját rajzolású zászlók (SVG, 30×20) a nyelvváltóhoz. Emoji helyett SVG, mert a Windows
 * nem jelenít meg zászló-emojit. A címerek leegyszerűsített jelzések, nem pontos heraldikai rajzok.
 */
final class Flags
{
    /** Nyelvkód => ország alapértelmezése (ahol a kettő eltér). */
    private const LANG_COUNTRY = ['en' => 'gb', 'cs' => 'cz', 'uk' => 'ua', 'sr' => 'rs', 'sl' => 'si', 'ja' => 'jp', 'zh' => 'cn', 'da' => 'dk', 'sv' => 'se', 'el' => 'gr', 'et' => 'ee', 'ga' => 'ie', 'nb' => 'no', 'no' => 'no'];

    /** Országkód => SVG belső rajz (viewBox 0 0 30 20). */
    private const SHAPES = [
        'hu' => '<path fill="#ce2939" d="M0 0h30v7H0z"/><path fill="#fff" d="M0 7h30v6H0z"/><path fill="#477050" d="M0 13h30v7H0z"/>',
        'de' => '<path d="M0 0h30v7H0z"/><path fill="#dd0000" d="M0 7h30v6H0z"/><path fill="#ffce00" d="M0 13h30v7H0z"/>',
        'at' => '<path fill="#c8102e" d="M0 0h30v20H0z"/><path fill="#fff" d="M0 7h30v6H0z"/>',
        'fr' => '<path fill="#002395" d="M0 0h10v20H0z"/><path fill="#fff" d="M10 0h10v20H10z"/><path fill="#ed2939" d="M20 0h10v20H20z"/>',
        'it' => '<path fill="#009246" d="M0 0h10v20H0z"/><path fill="#fff" d="M10 0h10v20H10z"/><path fill="#ce2b37" d="M20 0h10v20H20z"/>',
        'ro' => '<path fill="#002b7f" d="M0 0h10v20H0z"/><path fill="#fcd116" d="M10 0h10v20H10z"/><path fill="#ce1126" d="M20 0h10v20H20z"/>',
        'ie' => '<path fill="#169b62" d="M0 0h10v20H0z"/><path fill="#fff" d="M10 0h10v20H10z"/><path fill="#ff883e" d="M20 0h10v20H20z"/>',
        'es' => '<path fill="#aa151b" d="M0 0h30v20H0z"/><path fill="#f1bf00" d="M0 5h30v10H0z"/>',
        'pl' => '<path fill="#fff" d="M0 0h30v10H0z"/><path fill="#dc143c" d="M0 10h30v10H0z"/>',
        'ua' => '<path fill="#0057b7" d="M0 0h30v10H0z"/><path fill="#ffd700" d="M0 10h30v10H0z"/>',
        'ru' => '<path fill="#fff" d="M0 0h30v7H0z"/><path fill="#0039a6" d="M0 7h30v6H0z"/><path fill="#d52b1e" d="M0 13h30v7H0z"/>',
        'nl' => '<path fill="#ae1c28" d="M0 0h30v7H0z"/><path fill="#fff" d="M0 7h30v6H0z"/><path fill="#21468b" d="M0 13h30v7H0z"/>',
        'sk' => '<path fill="#fff" d="M0 0h30v7H0z"/><path fill="#0b4ea2" d="M0 7h30v6H0z"/><path fill="#ee1c25" d="M0 13h30v7H0z"/><path fill="#fff" d="M7.6 4.6h7.8v6.6c0 2.6-1.9 4.1-3.9 5.1-2-1-3.9-2.5-3.9-5.1z"/><path fill="#ee1c25" d="M8.2 5.2h6.6v6c0 2.2-1.6 3.4-3.3 4.3-1.7-.9-3.3-2.1-3.3-4.3z"/><path fill="#fff" d="M11 7h1v1.2h1.6v.9H12v.7h2.1v.9H12V13h-1v-2.3H8.9v-.9H11v-.7H9.4v-.9H11z"/><path fill="#0b4ea2" d="M8.6 13.2c.8-.8 1.7-.8 2.9-.1 1.2-.7 2.1-.7 2.9.1-.6 1-1.6 1.6-2.9 2.3-1.3-.7-2.3-1.3-2.9-2.3z"/>',
        'si' => '<path fill="#fff" d="M0 0h30v7H0z"/><path fill="#0000ff" d="M0 7h30v6H0z"/><path fill="#ff0000" d="M0 13h30v7H0z"/><path fill="#0000ff" stroke="#ff0000" stroke-width=".4" d="M6.2 3.6h5.2v4.6c0 1.8-1.3 2.6-2.6 3.3-1.3-.7-2.6-1.5-2.6-3.3z"/><path fill="#fff" d="M6.6 8.7l1.2-1.6.6.8.4-.8 1.4 1.6c-.4.9-1 1.4-1.4 1.6-.6-.2-1.8-.8-2.2-1.6z"/>',
        'hr' => '<path fill="#ff0000" d="M0 0h30v7H0z"/><path fill="#fff" d="M0 7h30v6H0z"/><path fill="#171796" d="M0 13h30v7H0z"/><path fill="#fff" stroke="#171796" stroke-width=".3" d="M12 4.8h6v5.4c0 2-1.4 3.1-3 3.8-1.6-.7-3-1.8-3-3.8z"/><path fill="#ff0000" d="M12 4.8h1.2V6H12zm2.4 0h1.2V6h-1.2zm2.4 0H18V6h-1.2zM13.2 6h1.2v1.2h-1.2zm2.4 0h1.2v1.2h-1.2zM12 7.2h1.2v1.2H12zm2.4 0h1.2v1.2h-1.2zm2.4 0H18v1.2h-1.2zM13.2 8.4h1.2v1.2h-1.2zm2.4 0h1.2v1.2h-1.2zM12 9.6h1.2v1.2H12zm2.4 0h1.2v1.2h-1.2zm2.4 0H18v1.2h-1.2zM13.2 10.8h1.2V12h-1.2zm2.4 0h1.2V12h-1.2zM14.4 12h1.2v1.2h-1.2z"/>',
        'rs' => '<path fill="#c6363c" d="M0 0h30v7H0z"/><path fill="#0c4076" d="M0 7h30v6H0z"/><path fill="#fff" d="M0 13h30v7H0z"/><path fill="#c6363c" stroke="#edb92e" stroke-width=".4" d="M8 5h5v5.2c0 1.7-1.2 2.6-2.5 3.2C9.2 12.8 8 11.9 8 10.2z"/><path fill="#fff" d="M10.1 6h.8v2h1.3v.8h-1.3v3h-.8v-3H8.8V8h1.3z"/>',
        'cz' => '<path fill="#fff" d="M0 0h30v10H0z"/><path fill="#d7141a" d="M0 10h30v10H0z"/><path fill="#11457e" d="M0 0l15 10L0 20z"/>',
        'pt' => '<path fill="#046a38" d="M0 0h12v20H0z"/><path fill="#da291c" d="M12 0h18v20H12z"/><circle cx="12" cy="10" r="4" fill="#ffe900"/><path fill="#da291c" stroke="#fff" stroke-width=".4" d="M10.3 7.8h3.4v2.8c0 1-.8 1.6-1.7 2-.9-.4-1.7-1-1.7-2z"/>',
        'tr' => '<path fill="#e30a17" d="M0 0h30v20H0z"/><circle cx="11" cy="10" r="5" fill="#fff"/><circle cx="12.25" cy="10" r="4" fill="#e30a17"/><path fill="#fff" d="M15.1 10l4.5-1.5-2.8 3.8V7.7l2.8 3.8z"/>',
        'cn' => '<path fill="#ee1c25" d="M0 0h30v20H0z"/><path fill="#ffff00" d="M5 2l1.2 3.6H10L6.9 7.8 8.1 11.4 5 9.2 1.9 11.4 3.1 7.8 0 5.6h3.8z"/><circle cx="10" cy="2" r=".8" fill="#ffff00"/><circle cx="12" cy="4" r=".8" fill="#ffff00"/><circle cx="12" cy="7" r=".8" fill="#ffff00"/><circle cx="10" cy="9" r=".8" fill="#ffff00"/>',
        'jp' => '<path fill="#fff" d="M0 0h30v20H0z"/><circle cx="15" cy="10" r="6" fill="#bc002d"/>',
        'gb' => '<path fill="#012169" d="M0 0h30v20H0z"/><path stroke="#fff" stroke-width="4" d="M0 0l30 20M30 0L0 20"/><path stroke="#c8102e" stroke-width="1.6" d="M0 0l30 20M30 0L0 20"/><path stroke="#fff" stroke-width="6.6" d="M15 0v20M0 10h30"/><path stroke="#c8102e" stroke-width="4" d="M15 0v20M0 10h30"/>',
        'us' => '<path fill="#b22234" d="M0 0h30v20H0z"/><path stroke="#fff" stroke-width="1.54" d="M0 2.31h30M0 5.38h30M0 8.46h30M0 11.54h30M0 14.62h30M0 17.69h30"/><path fill="#3c3b6e" d="M0 0h12v10.77H0z"/><g fill="#fff"><circle cx="2" cy="2" r=".55"/><circle cx="6" cy="2" r=".55"/><circle cx="10" cy="2" r=".55"/><circle cx="4" cy="4.2" r=".55"/><circle cx="8" cy="4.2" r=".55"/><circle cx="2" cy="6.4" r=".55"/><circle cx="6" cy="6.4" r=".55"/><circle cx="10" cy="6.4" r=".55"/><circle cx="4" cy="8.6" r=".55"/><circle cx="8" cy="8.6" r=".55"/></g>',
        'ch' => '<path fill="#da291c" d="M0 0h30v20H0z"/><path fill="#fff" d="M13.5 4h3v4.5H21v3h-4.5V16h-3v-4.5H9v-3h4.5z"/>',
        'dk' => '<path fill="#c8102e" d="M0 0h30v20H0z"/><path fill="#fff" d="M9 0h4v20H9zM0 8h30v4H0z"/>',
        'se' => '<path fill="#006aa7" d="M0 0h30v20H0z"/><path fill="#fecc00" d="M9 0h4v20H9zM0 8h30v4H0z"/>',
        'no' => '<path fill="#ba0c2f" d="M0 0h30v20H0z"/><path fill="#fff" d="M8 0h6v20H8zM0 7h30v6H0z"/><path fill="#00205b" d="M9.5 0h3v20h-3zM0 8.5h30v3H0z"/>',
        'fi' => '<path fill="#fff" d="M0 0h30v20H0z"/><path fill="#002f6c" d="M8 0h5v20H8zM0 7.5h30v5H0z"/>',
        'gr' => '<path fill="#0d5eaf" d="M0 0h30v20H0z"/><path stroke="#fff" stroke-width="2.22" d="M0 3.33h30M0 7.78h30M0 12.22h30M0 16.67h30"/><path fill="#0d5eaf" d="M0 0h11.1v11.1H0z"/><path fill="#fff" d="M4.44 0h2.22v11.1H4.44zM0 4.44h11.1v2.22H0z"/>',
        'ee' => '<path fill="#0072ce" d="M0 0h30v7H0z"/><path d="M0 7h30v6H0z"/><path fill="#fff" d="M0 13h30v7H0z"/>',
        'be' => '<path d="M0 0h10v20H0z"/><path fill="#fdda24" d="M10 0h10v20H10z"/><path fill="#ef3340" d="M20 0h10v20H20z"/>',
        'bg' => '<path fill="#fff" d="M0 0h30v7H0z"/><path fill="#00966e" d="M0 7h30v6H0z"/><path fill="#d62612" d="M0 13h30v7H0z"/>',
        'lt' => '<path fill="#fdb913" d="M0 0h30v7H0z"/><path fill="#006a44" d="M0 7h30v6H0z"/><path fill="#c1272d" d="M0 13h30v7H0z"/>',
        'lv' => '<path fill="#9e3039" d="M0 0h30v20H0z"/><path fill="#fff" d="M0 8h30v4H0z"/>',
    ];

    /** Választható zászlók (Admin → Nyelvek): országkód => név. */
    public const NAMES = [
        'hu' => 'Magyarország', 'gb' => 'Egyesült Királyság', 'us' => 'Egyesült Államok', 'ie' => 'Írország', 'de' => 'Németország', 'at' => 'Ausztria', 'ch' => 'Svájc',
        'fr' => 'Franciaország', 'be' => 'Belgium', 'it' => 'Olaszország', 'es' => 'Spanyolország', 'pt' => 'Portugália', 'nl' => 'Hollandia', 'sk' => 'Szlovákia',
        'ro' => 'Románia', 'hr' => 'Horvátország', 'rs' => 'Szerbia', 'si' => 'Szlovénia', 'cz' => 'Csehország', 'pl' => 'Lengyelország', 'ua' => 'Ukrajna',
        'ru' => 'Oroszország', 'bg' => 'Bulgária', 'gr' => 'Görögország', 'tr' => 'Törökország', 'dk' => 'Dánia', 'se' => 'Svédország', 'no' => 'Norvégia',
        'fi' => 'Finnország', 'ee' => 'Észtország', 'lv' => 'Lettország', 'lt' => 'Litvánia', 'cn' => 'Kína', 'jp' => 'Japán',
    ];

    /** A nyelvhez tartozó ország: kézi választás, regionális kód (de-at → at), vagy a nyelv alapértelmezése. */
    public static function country(string $lang, ?string $override = null): string
    {
        if ($override !== null && isset(self::SHAPES[$override])) return $override;
        $lang = strtolower($lang);
        if (preg_match('/^[a-z]{2}-([a-z]{2})$/', $lang, $m) && isset(self::SHAPES[$m[1]])) return $m[1];
        $base = substr($lang, 0, 2);
        return self::LANG_COUNTRY[$base] ?? $base;
    }

    public static function has(string $country): bool
    {
        return isset(self::SHAPES[$country]);
    }

    /** SVG zászló; ismeretlen országnál üres szöveg (ilyenkor a nyelvváltó a kódot mutatja). */
    public static function svg(string $country, string $class = 'flag'): string
    {
        if (!isset(self::SHAPES[$country])) return '';
        return '<svg class="' . $class . '" viewBox="0 0 30 20" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false">' . self::SHAPES[$country] . '</svg>';
    }
}
