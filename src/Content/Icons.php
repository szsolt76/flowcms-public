<?php
declare(strict_types=1);

namespace Flow\Content;

/**
 * Beépített, saját rajzolású vonalas ikonkészlet (24×24, currentColor), külső CDN nélkül.
 * A Doboz / Forduló doboz elem használja; a szerkesztő ugyanezt a listát kapja JSON-ban.
 */
final class Icons
{
    /** név => [magyar címke, SVG belső jelölése] */
    public const SET = [
        'star'      => ['Csillag', '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>'],
        'heart'     => ['Szív', '<path d="M12 20s-7.5-4.6-7.5-10A4.3 4.3 0 0112 7.3 4.3 4.3 0 0119.5 10c0 5.4-7.5 10-7.5 10z"/>'],
        'check'     => ['Pipa', '<path d="M5 12.5l4.5 4.5L19 7.5"/>'],
        'check-circle' => ['Pipa körben', '<circle cx="12" cy="12" r="9"/><path d="M8 12.3l2.8 2.8L16.5 9.5"/>'],
        'x'         => ['Kereszt', '<path d="M6 6l12 12M18 6L6 18"/>'],
        'plus'      => ['Plusz', '<path d="M12 5v14M5 12h14"/>'],
        'info'      => ['Információ', '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.5"/>'],
        'alert'     => ['Figyelem', '<path d="M12 3.5L2.8 19.5h18.4z"/><path d="M12 10v4.5M12 17v.3"/>'],
        'question'  => ['Kérdés', '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 015 .3c0 1.7-2.5 2.2-2.5 4M12 17v.3"/>'],
        'phone'     => ['Telefon', '<path d="M5 4h3.5l1.5 4-2 1.3a11 11 0 006.7 6.7L16 14l4 1.5V19a1.5 1.5 0 01-1.6 1.5A16 16 0 013.5 5.6 1.5 1.5 0 015 4z"/>'],
        'mail'      => ['Levél', '<rect x="3" y="5.5" width="18" height="13" rx="2"/><path d="M3.5 7l8.5 6 8.5-6"/>'],
        'map-pin'   => ['Helyszín', '<path d="M12 21s-6.5-6.2-6.5-11.2a6.5 6.5 0 0113 0C18.5 14.8 12 21 12 21z"/><circle cx="12" cy="9.8" r="2.3"/>'],
        'clock'     => ['Óra', '<circle cx="12" cy="12" r="9"/><path d="M12 7v5.2l3.3 2"/>'],
        'calendar'  => ['Naptár', '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>'],
        'user'      => ['Személy', '<circle cx="12" cy="8" r="4"/><path d="M4.5 20.5a7.5 7.5 0 0115 0"/>'],
        'users'     => ['Csapat', '<circle cx="9" cy="8.5" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0113 0"/><path d="M15.5 5.2a3.5 3.5 0 010 6.6M17.5 14.2a6.5 6.5 0 014 5.8"/>'],
        'home'      => ['Ház', '<path d="M3.5 11L12 4l8.5 7"/><path d="M5.5 9.5V20h13V9.5"/><path d="M10 20v-5.5h4V20"/>'],
        'building'  => ['Épület', '<rect x="5" y="3" width="14" height="18" rx="1"/><path d="M9 7h.01M12 7h.01M15 7h.01M9 11h.01M12 11h.01M15 11h.01M9 15h.01M15 15h.01M10.5 21v-3h3v3"/>'],
        'cart'      => ['Kosár', '<path d="M3 4h2.5l2.2 11h10.8L21 7.5H6.4"/><circle cx="9.5" cy="19" r="1.4"/><circle cx="17" cy="19" r="1.4"/>'],
        'tag'       => ['Címke', '<path d="M3.5 12.5V4h8.5l8.5 8.5-8.5 8.5z"/><circle cx="8" cy="8.5" r="1.3"/>'],
        'gift'      => ['Ajándék', '<rect x="3.5" y="9" width="17" height="11.5" rx="1"/><path d="M2.5 9h19M12 9v11.5"/><path d="M12 9C10 4.5 6 5 7.2 7.6 8 9 12 9 12 9zM12 9c2-4.5 6-4 4.8-1.4C16 9 12 9 12 9z"/>'],
        'truck'     => ['Szállítás', '<path d="M2.5 6.5h11v10h-11zM13.5 10h4l3.5 3.5v3h-7.5"/><circle cx="7" cy="18" r="1.8"/><circle cx="17" cy="18" r="1.8"/>'],
        'shield'    => ['Pajzs', '<path d="M12 3l7.5 3v5.5c0 4.6-3.2 8.2-7.5 9.5-4.3-1.3-7.5-4.9-7.5-9.5V6z"/><path d="M8.8 12l2.3 2.3 4.2-4.3"/>'],
        'lock'      => ['Lakat', '<rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8 10.5V7.5a4 4 0 018 0v3"/>'],
        'key'       => ['Kulcs', '<circle cx="8" cy="15" r="4"/><path d="M11 12l8.5-8.5M16 7l2.5 2.5M14 9l2 2"/>'],
        'bolt'      => ['Villám', '<path d="M13.5 2.5L5 13.5h6l-1 8 8.5-11h-6z"/>'],
        'rocket'    => ['Rakéta', '<path d="M12 15.5l-3.5-3.5C10 7 13.5 3.8 20.2 3.8c0 6.7-3.2 10.2-8.2 11.7z"/><path d="M8.5 12H5l2.5-3.5h3.5M12 15.5V19l3.5-2.5V13"/><path d="M6 18l-2 2"/><circle cx="15" cy="9" r="1.4"/>'],
        'target'    => ['Cél', '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.2"/>'],
        'trophy'    => ['Kupa', '<path d="M7.5 4h9v5a4.5 4.5 0 01-9 0z"/><path d="M7.5 6H4.5a3 3 0 003 4M16.5 6h3a3 3 0 01-3 4M12 13.5V17M8.5 20.5h7M9.5 17h5v3.5h-5z"/>'],
        'chart'     => ['Grafikon', '<path d="M3.5 20.5h17"/><path d="M6.5 17v-5M11 17V7M15.5 17v-7.5M20 17V4.5"/>'],
        'trend'     => ['Növekedés', '<path d="M3 17l6-6 4 4 8-8"/><path d="M15 7h6v6"/>'],
        'lightbulb' => ['Ötlet', '<path d="M9 17.5h6M10 21h4"/><path d="M8.5 14.5A6 6 0 1115.5 14.5c-.6.6-1 1.3-1 2.2V17.5h-5v-.8c0-.9-.4-1.6-1-2.2z"/>'],
        'cog'       => ['Fogaskerék', '<circle cx="12" cy="12" r="3"/><path d="M12 2.8v2.4M12 18.8v2.4M2.8 12h2.4M18.8 12h2.4M5.5 5.5l1.7 1.7M16.8 16.8l1.7 1.7M5.5 18.5l1.7-1.7M16.8 7.2l1.7-1.7"/><circle cx="12" cy="12" r="6.5"/>'],
        'wrench'    => ['Szerszám', '<path d="M14.5 4.2a4.8 4.8 0 00-5.6 6.4L3.5 16l4.5 4.5 5.4-5.4a4.8 4.8 0 006.4-5.6l-3 3-3-1-1-3z"/>'],
        'code'      => ['Kód', '<path d="M8.5 7L3.5 12l5 5M15.5 7l5 5-5 5M13.5 4.5l-3 15"/>'],
        'monitor'   => ['Képernyő', '<rect x="2.5" y="4" width="19" height="12.5" rx="1.5"/><path d="M8.5 20.5h7M12 16.5v4"/>'],
        'mobile'    => ['Mobil', '<rect x="6.5" y="2.5" width="11" height="19" rx="2"/><path d="M11 18.5h2"/>'],
        'camera'    => ['Fényképező', '<path d="M3 8.5h4l1.5-2.5h7L17 8.5h4V19H3z"/><circle cx="12" cy="13.3" r="3.5"/>'],
        'image'     => ['Kép', '<rect x="3" y="4.5" width="18" height="15" rx="2"/><circle cx="8.5" cy="9.5" r="1.7"/><path d="M3.5 17.5l5-5 3.5 3.5 2.5-2.5 6 5.5"/>'],
        'music'     => ['Zene', '<path d="M9 18V5.5l11-2V16"/><circle cx="6.5" cy="18" r="2.5"/><circle cx="17.5" cy="16" r="2.5"/>'],
        'book'      => ['Könyv', '<path d="M4 4.5h6a2 2 0 012 2V20a2 2 0 00-2-2H4zM20 4.5h-6a2 2 0 00-2 2V20a2 2 0 012-2h6z"/>'],
        'chat'      => ['Üzenet', '<path d="M4 5h16v11H9.5L5 20v-4H4z"/><path d="M8 9.5h8M8 12.5h5"/>'],
        'globe'     => ['Földgömb', '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.6 2.6 3.8 5.6 3.8 9s-1.2 6.4-3.8 9c-2.6-2.6-3.8-5.6-3.8-9S9.4 5.6 12 3z"/>'],
        'leaf'      => ['Levél (növény)', '<path d="M5 19c0-8 5-14 15-14 0 10-6 15-14 15"/><path d="M5 19l8-8"/>'],
        'sun'       => ['Nap', '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2.5M12 19v2.5M2.5 12H5M19 12h2.5M5.3 5.3l1.8 1.8M16.9 16.9l1.8 1.8M5.3 18.7l1.8-1.8M16.9 7.1l1.8-1.8"/>'],
        'coffee'    => ['Kávé', '<path d="M4 9h12v6a5 5 0 01-5 5H9a5 5 0 01-5-5z"/><path d="M16 10.5h1.5a2.5 2.5 0 010 5H16M8 3.5v2.5M12 3.5v2.5"/>'],
        'smile'     => ['Mosoly', '<circle cx="12" cy="12" r="9"/><path d="M8.5 14.5a4.5 4.5 0 007 0M9 9.5h.01M15 9.5h.01"/>'],
        'thumbs-up' => ['Tetszik', '<path d="M7.5 10.5v10h-4v-10zM7.5 10.5L11 3.5a2 2 0 012.5 2.3l-.8 3.7h5.8a2 2 0 012 2.3l-1.4 7a2 2 0 01-2 1.7H7.5"/>'],
        'arrow-right' => ['Nyíl jobbra', '<path d="M4 12h16M14 6l6 6-6 6"/>'],
        'download'  => ['Letöltés', '<path d="M12 3.5v12M7 10.5l5 5 5-5M4 20.5h16"/>'],
        'eye'       => ['Szem', '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/>'],
        'search'    => ['Keresés', '<circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5L20.5 20.5"/>'],
        'award'     => ['Díj', '<circle cx="12" cy="9" r="5.5"/><path d="M8.5 13.3L7 21l5-2.8 5 2.8-1.5-7.7"/>'],
        'play'      => ['Lejátszás', '<path d="M8 5.5v13l10.5-6.5z"/>'],
        'play-circle' => ['Lejátszás körben', '<circle cx="12" cy="12" r="9"/><path d="M10 8.5v7l5.5-3.5z"/>'],
        'zoom-in'   => ['Nagyító', '<circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5L20.5 20.5M10.5 7.5v6M7.5 10.5h6"/>'],
        'chevron-left' => ['Balra', '<path d="M15 5l-7 7 7 7"/>'],
        'chevron-right' => ['Jobbra', '<path d="M9 5l7 7-7 7"/>'],
        'minus'     => ['Mínusz', '<path d="M5 12h14"/>'],
        'maximize'  => ['Teljes képernyő', '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>'],
        'file-pdf'  => ['Dokumentum', '<path d="M6 3h8l4 4v14H6zM14 3v4h4M9 13h6M9 16.5h6M9 9.5h2"/>'],
        'file'      => ['Dokumentum', '<path d="M6.5 3h7.5l4.5 4.5V21h-12zM14 3v4.5h4.5M9.5 12.5h5M9.5 16.5h5"/>'],
        'copy'      => ['Másolás', '<rect x="8.5" y="8.5" width="11.5" height="11.5" rx="2"/><path d="M15.5 8.5V5.5a1.5 1.5 0 00-1.5-1.5H5.5A1.5 1.5 0 004 5.5V14a1.5 1.5 0 001.5 1.5h3"/>'],
        'chevron-down' => ['Le', '<path d="M5 9l7 7 7-7"/>'],
        'trash'     => ['Kuka', '<path d="M4 7h16M9.5 7V4.5h5V7M6.5 7l1 13h9l1-13M10 11v5.5M14 11v5.5"/>'],
        'briefcase' => ['Aktatáska', '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a1.5 1.5 0 011.5-1.5h3A1.5 1.5 0 0115 5v2M3 12.5h18"/>'],
        'euro'      => ['Pénz', '<path d="M17.5 6.5A6.5 6.5 0 007 12a6.5 6.5 0 0010.5 5.5M4.5 10.5h9M4.5 13.5h9"/>'],
    ];

    public static function svg(string $name, string $class = 'b-icon'): string
    {
        $inner = self::SET[$name][1] ?? null;
        if ($inner === null) return '';
        return '<svg class="' . htmlspecialchars($class, ENT_QUOTES) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $inner . '</svg>';
    }

    /** A szerkesztőnek: [[név, címke, belső SVG], …] */
    public static function forEditor(): array
    {
        $out = [];
        foreach (self::SET as $k => [$label, $inner]) $out[] = [$k, $label, $inner];
        return $out;
    }
}
