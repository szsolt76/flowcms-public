<?php
declare(strict_types=1);

namespace Flow\Users;

/**
 * A jogosultságok és az admin menü elemeinek katalógusa, valamint a
 * szerepkörök menübeállításának tisztítása.
 */
final class Permissions
{
    /** Jogosultság => [címke, csoport] */
    public const ALL = [
        'admin.access'    => ['Belépés az admin felületre', 'Alap'],
        'dashboard'       => ['Vezérlőpult', 'Alap'],
        'pages.edit'      => ['Oldalak létrehozása és szerkesztése (összes)', 'Tartalom'],
        'posts.edit'      => ['Bejegyzések szerkesztése (mindenkié)', 'Tartalom'],
        'posts.own'       => ['Saját bejegyzések írása és szerkesztése', 'Tartalom'],
        'content.publish' => ['Közzététel (enélkül csak piszkozatot menthet)', 'Tartalom'],
        'content.delete'  => ['Törlés (a szerkeszthető tartalmaké)', 'Tartalom'],
        'categories'      => ['Kategóriák kezelése', 'Tartalom'],
        'media'           => ['Médiatár: feltöltés és kezelés', 'Tartalom'],
        'forms'           => ['Űrlapok és a beérkezett kitöltések', 'Tartalom'],
        'events'          => ['Események (eseménynaptár)', 'Tartalom'],
        'docs'            => ['Tudásbázis: súgócikkek, témák, elemzés és beállítások', 'Tartalom'],
        'bookings'        => ['Foglalások: az összes foglalás kezelése', 'Foglalások'],
        'bookings.own'    => ['Foglalások: csak a saját (munkatársként hozzá rendelt) foglalások és munkarend', 'Foglalások'],
        'bookings.setup'  => ['Foglalások: szolgáltatások, munkatársak, zárva tartás, beállítások', 'Foglalások'],
        'shop.products'   => ['Webáruház: termékek, kategóriák, tulajdonságok', 'Webáruház'],
        'shop.orders'     => ['Webáruház: rendelések, kuponok, elállások', 'Webáruház'],
        'shop.settings'   => ['Webáruház: beállítások', 'Webáruház'],
        'appearance'      => ['Megjelenés: fejléc, lábléc, oldalsávok, weboldal', 'Megjelenés'],
        'menus'           => ['Menük', 'Megjelenés'],
        'fonts'           => ['Betűtípusok', 'Megjelenés'],
        'stats'           => ['Látogatottsági statisztika', 'Rendszer'],
        'settings'        => ['Beállítások', 'Rendszer'],
        'users'           => ['Felhasználók kezelése', 'Rendszer'],
        'update'          => ['Frissítés és visszaállítás', 'Rendszer'],
        'backup'          => ['Biztonsági mentés (helyi és WebDAV)', 'Rendszer'],
    ];

    /**
     * Admin menüpontok: kulcs => [címke, útvonal (admin alatt; '/' kezdetű abszolút = weboldal), jogosultság (any-of)].
     * A 'profile' mindenkinek elérhető, akinek van admin hozzáférése.
     */
    public const MENU = [
        'dashboard'  => ['Vezérlőpult', '', ['dashboard']],
        'profile'    => ['Profilom', '/profile', []],
        'my-posts'   => ['Saját bejegyzéseim', '/content/post?mine=1', ['posts.own', 'posts.edit']],
        'pages'      => ['Oldalak', '/content/page', ['pages.edit']],
        'posts'      => ['Bejegyzések', '/content/post', ['posts.edit', 'posts.own']],
        'new-post'   => ['Új bejegyzés', '/content/post/new', ['posts.edit', 'posts.own']],
        'categories' => ['Kategóriák', '/categories', ['categories']],
        'media'      => ['Médiatár', '/media', ['media']],
        'forms'      => ['Űrlapok', '/forms', ['forms']],
        'events'     => ['Események', '/events', ['events']],
        'kb'         => ['Tudásbázis', '/kb', ['docs']],
        'kb-docs'    => ['Súgócikkek', '/content/doc', ['docs']],
        'kb-new'     => ['Új súgócikk', '/content/doc/new', ['docs']],
        'kb-insights' => ['Tudásbázis elemzés', '/kb/insights', ['docs']],
        'kb-settings' => ['Tudásbázis beállításai', '/kb/settings', ['docs']],
        'bookings'   => ['Foglalási naptár', '/bookings', ['bookings', 'bookings.own']],
        'booking-list' => ['Foglalások listája', '/bookings/list', ['bookings', 'bookings.own']],
        'booking-services' => ['Szolgáltatások', '/bookings/services', ['bookings.setup']],
        'booking-resources' => ['Munkatársak és erőforrások', '/bookings/resources', ['bookings.setup', 'bookings.own']],
        'booking-closures' => ['Zárva tartás', '/bookings/closures', ['bookings.setup']],
        'booking-settings' => ['Foglalási beállítások', '/bookings/settings', ['bookings.setup']],
        'shop-orders' => ['Rendelések', '/shop/orders', ['shop.orders']],
        'shop-coupons' => ['Kuponok', '/shop/coupons', ['shop.orders']],
        'shop-products' => ['Termékek', '/shop/products', ['shop.products']],
        'shop-new'   => ['Új termék', '/shop/products/new', ['shop.products']],
        'shop-categories' => ['Termékkategóriák', '/shop/categories', ['shop.products']],
        'shop-attributes' => ['Terméktulajdonságok', '/shop/attributes', ['shop.products']],
        'shop-settings' => ['Webáruház beállításai', '/shop/settings', ['shop.settings']],
        'parts'      => ['Elrendezés (fejléc, lábléc, oldalsávok)', '/parts', ['appearance']],
        'themes'     => ['Témák', '/themes', ['appearance']],
        'site-style' => ['Weboldal stílusa', '/site', ['appearance']],
        'special'    => ['Különleges oldalak', '/special', ['appearance']],
        'popups'     => ['Felugró ablakok', '/popups', ['appearance']],
        'menus'      => ['Menük', '/menus', ['menus']],
        'fonts'      => ['Betűtípusok', '/fonts', ['fonts']],
        'stats'      => ['Statisztika', '/stats', ['stats']],
        'users'      => ['Felhasználók', '/users', ['users']],
        'members'    => ['Regisztráció', '/members', ['users']],
        'settings'   => ['Beállítások', '/settings', ['settings']],
        'consent'    => ['Süti-kezelés', '/consent', ['settings']],
        'languages'  => ['Nyelvek', '/languages', ['settings']],
        'mail'       => ['E-mail küldés', '/mail', ['settings']],
        'facebook'   => ['Facebook', '/facebook', ['settings']],
        'roles'      => ['Szerepkörök', '/roles', ['*']],
        'licence'    => ['Licenc', '/licence', ['settings']],
        'update'     => ['Frissítés', '/update', ['update']],
        'backup'     => ['Biztonsági mentés', '/backup', ['backup']],
        'cleanup'    => ['Adatbázis tisztítása', '/cleanup', ['*']],
        'site'       => ['Oldal megtekintése', '@/', []],
    ];

    /** A Pro kiegészítő jogosultságai: nélküle nem választhatók, de a szerepkörökben megmaradnak. */
    public const PRO = ['docs', 'bookings', 'bookings.own', 'bookings.setup', 'shop.products', 'shop.orders', 'shop.settings'];

    /** Menücsoportok (almenük): kulcs => [címke, ikon, [menüpont => rövid címke az almenüben ('' = a sajátja)]]. */
    /** Csak fizetős licenccel (1 domain / Korlátlan) látható menüpontok. */
    public const PAID = ['kb', 'kb-docs', 'kb-new', 'kb-insights', 'kb-settings',
        'bookings', 'booking-list', 'booking-services', 'booking-resources', 'booking-closures', 'booking-settings',
        'shop-orders', 'shop-coupons', 'shop-products', 'shop-new', 'shop-categories', 'shop-attributes', 'shop-settings'];

    public const GROUPS = [
        'content'    => ['Tartalom', 'book', ['pages' => '', 'posts' => '', 'categories' => '', 'events' => '', 'forms' => '', 'media' => '']],
        'kb'         => ['Tudásbázis', 'question', ['kb' => 'Építő', 'kb-docs' => 'Cikkek', 'kb-insights' => 'Elemzés', 'kb-settings' => 'Beállítások']],
        'bookings'   => ['Foglalások', 'calendar', ['bookings' => 'Naptár', 'booking-list' => 'Lista', 'booking-services' => '', 'booking-resources' => '', 'booking-closures' => '', 'booking-settings' => 'Beállítások']],
        'shop'       => ['Webáruház', 'cart', ['shop-orders' => 'Rendelések', 'shop-coupons' => 'Kuponok', 'shop-products' => 'Termékek', 'shop-categories' => 'Kategóriák', 'shop-attributes' => 'Tulajdonságok', 'shop-settings' => 'Beállítások']],
        'appearance' => ['Megjelenés', 'monitor', ['themes' => '', 'parts' => 'Elrendezés', 'site-style' => 'Weboldal', 'special' => '', 'popups' => '', 'menus' => '', 'fonts' => '']],
        'system'     => ['Beállítások', 'cog', ['settings' => 'Általános', 'languages' => '', 'mail' => '', 'facebook' => '', 'consent' => '', 'users' => '', 'members' => '', 'roles' => '', 'backup' => 'Mentés', 'cleanup' => 'Tisztítás', 'licence' => '', 'update' => '']],
    ];

    /** A teljes (automatikus) menü sorrendje; '@' = csoport. */
    public const AUTO = ['dashboard', '@content', '@kb', '@bookings', '@shop', '@appearance', 'stats', '@system', 'site'];

    /** Menüpont-ikonok (Flow\Content\Icons nevei). */
    public const ICONS = [
        'dashboard' => 'home', 'profile' => 'user', 'my-posts' => 'book', 'pages' => 'book', 'posts' => 'book', 'new-post' => 'plus',
        'categories' => 'tag', 'media' => 'image', 'parts' => 'monitor', 'site-style' => 'monitor', 'themes' => 'monitor', 'special' => 'monitor', 'popups' => 'monitor', 'menus' => 'monitor', 'fonts' => 'monitor',
        'stats' => 'chart', 'users' => 'users', 'members' => 'user', 'roles' => 'key', 'settings' => 'cog', 'consent' => 'shield', 'languages' => 'globe', 'forms' => 'mail', 'events' => 'calendar', 'bookings' => 'calendar', 'booking-list' => 'calendar', 'booking-services' => 'calendar', 'booking-resources' => 'users', 'booking-closures' => 'calendar', 'booking-settings' => 'cog', 'kb' => 'question', 'kb-docs' => 'book', 'kb-new' => 'plus', 'kb-insights' => 'chart', 'kb-settings' => 'cog', 'shop-orders' => 'cart', 'shop-coupons' => 'tag', 'shop-products' => 'cart', 'shop-new' => 'plus', 'shop-categories' => 'tag', 'shop-attributes' => 'tag', 'shop-settings' => 'cog', 'facebook' => 'chat', 'mail' => 'mail', 'update' => 'download', 'licence' => 'key', 'backup' => 'lock', 'cleanup' => 'trash',
        'site' => 'globe', 'link' => 'arrow-right', 'group' => 'briefcase',
    ];

    public const MODES = ['auto' => 'Teljes menü (a jogosultságai szerint)', 'custom' => 'Egyedi menü', 'none' => 'Nincs admin menü'];

    /** @return array<string,array{name:string,permissions:list<string>,menu:array<string,mixed>}> */
    public static function defaultRoles(): array
    {
        return [
            'admin' => ['name' => 'Adminisztrátor', 'permissions' => ['*'], 'menu' => ['mode' => 'auto', 'home' => 'dashboard', 'items' => []]],
            'editor' => ['name' => 'Szerkesztő', 'permissions' => [
                'admin.access', 'dashboard', 'pages.edit', 'posts.edit', 'posts.own', 'content.publish', 'content.delete', 'categories', 'events', 'docs', 'media', 'menus', 'stats',
            ], 'menu' => ['mode' => 'auto', 'home' => 'dashboard', 'items' => []]],
            'author' => ['name' => 'Szerző', 'permissions' => ['admin.access', 'posts.own', 'content.publish', 'media'], 'menu' => [
                'mode' => 'custom', 'home' => 'my-posts', 'items' => [
                    ['key' => 'my-posts', 'label' => ''], ['key' => 'new-post', 'label' => ''], ['key' => 'media', 'label' => ''],
                    ['key' => 'profile', 'label' => ''], ['key' => 'site', 'label' => ''],
                ],
            ]],
            'member' => ['name' => 'Tag', 'permissions' => [], 'menu' => ['mode' => 'none', 'home' => 'site', 'items' => []]],
        ];
    }

    /** @param mixed $list @return list<string> */
    public static function sanitizePermissions(mixed $list): array
    {
        if (!is_array($list)) return [];
        $out = array_values(array_intersect(array_keys(self::ALL), array_map('strval', $list)));
        // posts.edit nélkül is írhat saját bejegyzést, de admin hozzáférés nélkül egyik sem ér semmit
        return $out;
    }

    /**
     * @param mixed $menu
     * @return array{mode:string,home:string,items:list<array{key:string,label:string,url?:string}>}
     */
    public static function sanitizeMenu(mixed $menu): array
    {
        $menu = is_array($menu) ? $menu : [];
        $mode = isset(self::MODES[$menu['mode'] ?? '']) ? (string)$menu['mode'] : 'auto';
        $home = isset(self::MENU[$menu['home'] ?? '']) ? (string)$menu['home'] : 'dashboard';
        $items = [];
        foreach (is_array($menu['items'] ?? null) ? $menu['items'] : [] as $it) {
            if (!is_array($it) || count($items) >= 30) continue;
            $key = (string)($it['key'] ?? '');
            $label = mb_substr(trim(strip_tags((string)($it['label'] ?? ''))), 0, 60);
            // almenüpont: az előző főmenüpont (vagy csoport) alá kerül; az első elem nem lehet az
            $sub = !empty($it['sub']) && $items !== [] && $key !== 'group';
            if ($key === 'link') {
                $url = self::safeUrl((string)($it['url'] ?? ''));
                if ($url === '' || $label === '') continue;
                $row = ['key' => 'link', 'label' => $label, 'url' => $url];
            } elseif ($key === 'group') {
                if ($label === '') continue;
                $row = ['key' => 'group', 'label' => $label];
            } elseif (isset(self::MENU[$key])) {
                $row = ['key' => $key, 'label' => $label];
            } else {
                continue;
            }
            if ($sub) $row['sub'] = true;
            $items[] = $row;
        }
        return ['mode' => $mode, 'home' => $home, 'items' => $items];
    }

    /** Egyedi menüpont címe: relatív útvonal (/…) vagy https:// cím. */
    public static function safeUrl(string $url): string
    {
        $url = trim($url);
        if (strlen($url) > 500 || preg_match('/[\s<>"\'`\\\\]/', $url)) return '';
        if (preg_match('#^/(?!/)[^\x00-\x1f]*$#', $url) || preg_match('#^https://[a-z0-9.-]+(?::\d+)?(?:/[^\x00-\x1f]*)?$#i', $url)) {
            return $url;
        }
        return '';
    }
}
