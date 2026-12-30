<?php
declare(strict_types=1);

namespace Flow\Theme;

use Flow\Content\BlockRenderer;
use Flow\Content\BlockSchema;
use Flow\Content\Icons;
use Flow\Menu\MenuManager;
use Flow\Security\Escaper;

/**
 * A téma saját fejléce és lábléce (hdLayout / ftLayout), a téma menüstílusával.
 * Mintaoldalakon a témaprofil adataival (minta-cégnév, minta-menü), a weboldalon – ha bekapcsolják – a weboldal
 * menüivel (fejléc / lábléc helyre állított menü), logójával és a Témák oldalon megadott elérhetőségekkel.
 * A kimenet ugyanúgy .site-header / .site-footer, így a téma fejléc- és láblécstílusai (th-hd-*, th-ft-*) is érvényesek.
 */
final class ThemeChrome
{
    /** Fejléc-elrendezések: kulcs => [név, leírás] */
    public const HEADERS = [
        'classic' => ['Klasszikus', 'Logó balra, menü jobbra'],
        'cta'     => ['Gombbal', 'Logó balra, menü és kiemelt gomb jobbra'],
        'center'  => ['Középre zárt', 'Logó középen, alatta a menü'],
        'topbar'  => ['Felső sávval', 'Elérhetőségi sáv, alatta logó, menü, gomb'],
        'news'    => ['Hírportál', 'Dátumsáv, nagy középre zárt logó, teljes szélességű menüsáv'],
        'split'   => ['Középső menüvel', 'Logó balra, menü középen, kereső és gomb jobbra'],
    ];
    /** Lábléc-elrendezések */
    public const FOOTERS = [
        'simple'  => ['Egysoros', 'Szerzői jog és menü egy sorban'],
        'center'  => ['Középre zárt', 'Logó, rövid bemutatkozás, menü, szerzői jog'],
        'columns' => ['Oszlopos', 'Négy oszlop: bemutatkozás, oldalak, elérhetőség, nyitvatartás'],
        'cta'     => ['Felhívással', 'Felhívó sáv gombbal, alatta oszlopok'],
    ];
    /** A weboldal saját adatai a téma fejlécéhez/láblécéhez (Megjelenés → Témák). */
    public const INFO = ['tagline' => 120, 'phone' => 40, 'email' => 120, 'address' => 160, 'hours' => 80, 'about' => 300, 'btn' => 40, 'btnUrl' => 300, 'ctaTitle' => 120];

    /** A „Téma fejléc” / „Téma lábléc” elem mezői (üres = a téma, illetve a Témák oldal adatai szerint). */
    public const HEADER_SCHEMA = [
        'layout' => ['enum', ['', 'classic', 'cta', 'center', 'topbar', 'news', 'split']],
        'menu' => ['int', [-2, 2147483647], -1],
        'logo' => ['string', 2000], 'logoText' => ['string', 120], 'noName' => ['bool'],
        'tagline' => ['string', 120], 'phone' => ['string', 40], 'email' => ['string', 120], 'hours' => ['string', 80],
        'btn' => ['string', 40], 'btnUrl' => ['string', 300], 'search' => ['enum', ['show', 'hide']],
    ];
    public const FOOTER_SCHEMA = [
        'layout' => ['enum', ['', 'simple', 'center', 'columns', 'cta']],
        'menu' => ['int', [-2, 2147483647], -2], 'menu2' => ['int', [-2, 2147483647], -1],
        'logo' => ['string', 2000], 'logoText' => ['string', 120], 'noName' => ['bool'],
        'about' => ['string', 300], 'tagline' => ['string', 120], 'phone' => ['string', 40], 'email' => ['string', 120],
        'address' => ['string', 160], 'hours' => ['string', 80], 'btn' => ['string', 40], 'btnUrl' => ['string', 300],
        'ctaTitle' => ['string', 120], 'copy' => ['string', 200],
    ];
    /** Az éppen renderelt oldal témájának értékei (App::renderPage állítja; a téma-elemek ehhez igazodnak). @var array<string,mixed> */
    public static array $tokens = [];
    /** Az éppen renderelt oldal útvonala (a menü aktív pontjához). */
    public static string $path = '';

    /** @param array<string,mixed>|null $logo a weboldal logó-blokkjának adatai (null: a név szövegként) */
    public function __construct(
        private readonly BlockRenderer $r,
        private readonly MenuManager $menus,
        private readonly string $siteName,
        private readonly ?array $logo = null,
    ) {}

    /** A weboldal fejlécében szereplő első logó-blokk adatai (a logóképhez). @return array<string,mixed>|null */
    public static function findLogo(mixed $blocks): ?array
    {
        foreach (is_array($blocks) ? $blocks : [] as $b) {
            if (!is_array($b)) continue;
            if (($b['type'] ?? '') === 'logo') return is_array($b['data'] ?? null) ? $b['data'] + ['showText' => true] : null;
            foreach (is_array($b['children'] ?? null) ? $b['children'] : [] as $c) {
                $found = self::findLogo(is_array($c) ? ($c['children'] ?? []) : []);
                if ($found !== null) return $found;
            }
        }
        return null;
    }

    /** @param array<string,mixed> $info */
    public static function cleanInfo(mixed $info): array
    {
        $in = is_array($info) ? $info : [];
        $out = [];
        foreach (self::INFO as $k => $max) {
            $v = is_scalar($in[$k] ?? null) ? trim(preg_replace('/[\x00-\x1f<>]+/u', ' ', (string)$in[$k]) ?? '') : '';
            $out[$k] = mb_substr($v, 0, $max);
        }
        if ($out['btnUrl'] !== '' && !preg_match('#^(/[A-Za-z0-9/_.~%\#?=&-]*|https://[A-Za-z0-9.-]+(/[A-Za-z0-9/_.~%\#?=&+-]*)?|mailto:[^\s"\'<>]+|tel:[0-9+ ()-]+)$#', $out['btnUrl'])) $out['btnUrl'] = '';
        return $out;
    }

    /**
     * @param array<string,mixed> $t a téma értékei
     * @param array<string,string> $info elérhetőségek (cleanInfo)
     * @param array<string,mixed>|null $profile mintaoldalakon a témaprofil (minta-menü, minta-név)
     */
    public function header(array $t, array $info, ?array $profile, string $path = ''): string
    {
        $layout = self::headerLayout($t);
        $sticky = self::stickyLayout($layout) ? ' part-sticky' : '';
        return '<header class="site-header site-part' . $sticky . '">' . $this->headerBlock($t, $info, $profile, $path) . '</header>';
    }

    public static function headerLayout(array $t, string $own = ''): string
    {
        return isset(self::HEADERS[$own]) ? $own : (isset(self::HEADERS[$t['hdLayout'] ?? '']) ? (string)$t['hdLayout'] : 'classic');
    }

    public static function footerLayout(array $t, string $own = ''): string
    {
        return isset(self::FOOTERS[$own]) ? $own : (isset(self::FOOTERS[$t['ftLayout'] ?? '']) ? (string)$t['ftLayout'] : 'simple');
    }

    /** A hírportál és a felső sávos fejléc nem ragadós (a menüsáv / a fő sor marad fent). */
    public static function stickyLayout(string $layout): bool
    {
        return !in_array($layout, ['news', 'topbar'], true);
    }

    /**
     * A fejléc belseje (a „Téma fejléc” elem is ezt rajzolja).
     * @param array{layout?:string,menu?:int,logo?:array<string,mixed>|null,search?:bool} $o az elem saját beállításai
     */
    public function headerBlock(array $t, array $info, ?array $profile, string $path = '', array $o = []): string
    {
        $layout = self::headerLayout($t, (string)($o['layout'] ?? ''));
        $logo = $this->logo($profile, $layout === 'news' ? 'l' : 'm', $o['logo'] ?? null);
        $menu = $this->menu('header', $profile, $path, $layout === 'center' || $layout === 'news' ? 'center' : ($layout === 'split' ? 'center' : 'end'), 'h', false, $o['menu'] ?? -1);
        $btn = in_array($layout, ['cta', 'topbar', 'split'], true) ? $this->button($info, $profile) : '';
        // ha a fejléc háttere közel azonos a kiemelő színnel, a gomb fordított színű (különben beleolvadna)
        if ($btn !== '' && self::near((string)($t['hdBg'] ?? ''), (string)($t['accent'] ?? ''))) $btn = str_replace('class="thc-cta"', 'class="thc-cta thc-cta--inv"', $btn);
        $wrap = static fn(string $cls, string $html): string => '<div class="' . $cls . '"><div class="thc-wrap">' . $html . '</div></div>';
        $html = match ($layout) {
            'topbar' => ($info['phone'] . $info['email'] . $info['hours'] . $info['tagline'] !== ''
                    ? $wrap('thc-top', $this->contacts($info, ['phone', 'email', 'hours'], true) . '<span class="thc-grow"></span>' . ($info['tagline'] !== '' ? '<span class="thc-tag">' . Escaper::html($info['tagline']) . '</span>' : ''))
                    : '')
                . $wrap('thc-main', $logo . '<span class="thc-grow"></span>' . $menu . $btn),
            'news' => $wrap('thc-top', '<span>' . Escaper::html(self::hungarianDate()) . '</span><span class="thc-grow"></span>' . $this->contacts($info, ['email'], true))
                . $wrap('thc-main', $logo . ($info['tagline'] !== '' ? '<p class="thc-tag">' . Escaper::html($info['tagline']) . '</p>' : ''))
                . $wrap('thc-bar', $menu),
            'center' => $wrap('thc-main', $logo . ($info['tagline'] !== '' ? '<p class="thc-tag">' . Escaper::html($info['tagline']) . '</p>' : '') . $menu),
            'split' => $wrap('thc-main', $logo . $menu . (($o['search'] ?? true) ? '<span class="thc-icons"><a class="thc-ico" href="/kereses" aria-label="Keresés">' . Icons::svg('search') . '</a></span>' : '<span></span>') . $btn),
            default => $wrap('thc-main', $logo . '<span class="thc-grow"></span>' . $menu . $btn),
        };
        return '<div class="th-chrome thh-' . $layout . '">' . $html . '</div>';
    }

    /** @param array<string,mixed> $t @param array<string,string> $info @param array<string,mixed>|null $profile */
    public function footer(array $t, array $info, ?array $profile, string $path = ''): string
    {
        return '<footer class="site-footer site-part th-chrome-part">' . $this->footerBlock($t, $info, $profile, $path) . '</footer>';
    }

    /**
     * A lábléc belseje (a „Téma lábléc” elem is ezt rajzolja).
     * @param array{layout?:string,menu?:int,menu2?:int,logo?:array<string,mixed>|null,copy?:string} $o az elem saját beállításai
     */
    public function footerBlock(array $t, array $info, ?array $profile, string $path = '', array $o = []): string
    {
        $layout = self::footerLayout($t, (string)($o['layout'] ?? ''));
        $name = $profile['brand'] ?? $this->siteName;
        $own = trim((string)($o['copy'] ?? ''));
        $copy = '<p class="thc-copy">' . ($own !== '' ? Escaper::html($own) : '© ' . date('Y') . ' ' . Escaper::html($name)) . '</p>';
        $logoData = $o['logo'] ?? null;
        $about = $info['about'] !== '' ? '<p class="thc-about">' . Escaper::html($info['about']) . '</p>' : '';
        $wrap = static fn(string $cls, string $html): string => '<div class="' . $cls . '"><div class="thc-wrap">' . $html . '</div></div>';
        $cols = function () use ($info, $profile, $path, $about, $o, $logoData): string {
            $pages = $this->menu('header', $profile, $path, 'start', 'v', true, $o['menu2'] ?? -1);
            $contact = $this->contacts($info, ['address', 'phone', 'email'], false);
            $c = '<div class="thc-col">' . $this->logo($profile, 'm', $logoData) . $about . '</div>';
            if ($pages !== '') $c .= '<div class="thc-col"><h3 class="thc-h">Oldalak</h3>' . $pages . '</div>';
            if ($contact !== '') $c .= '<div class="thc-col"><h3 class="thc-h">Elérhetőség</h3>' . $contact . '</div>';
            if ($info['hours'] !== '' || $info['tagline'] !== '') {
                $c .= '<div class="thc-col"><h3 class="thc-h">' . ($info['hours'] !== '' ? 'Nyitvatartás' : 'Rólunk') . '</h3>'
                    . ($info['hours'] !== '' ? '<p>' . Escaper::html($info['hours']) . '</p>' : '')
                    . ($info['tagline'] !== '' ? '<p class="thc-tag">' . Escaper::html($info['tagline']) . '</p>' : '') . '</div>';
            }
            return '<div class="thc-cols">' . $c . '</div>';
        };
        $fmenu = $this->menu('footer', $profile, $path, $layout === 'center' ? 'center' : 'end', 'h', true, $o['menu'] ?? -2);
        $html = match ($layout) {
            'center' => $wrap('thc-main', $this->logo($profile, 'm', $logoData) . $about . $fmenu . $copy),
            'columns' => $wrap('thc-main', $cols()) . $wrap('thc-bottom', $copy . '<span class="thc-grow"></span>' . $fmenu),
            'cta' => $wrap('thc-band', '<p class="thc-band-t">' . Escaper::html($info['ctaTitle'] !== '' ? $info['ctaTitle'] : ($profile['ctaTitle'] ?? 'Kérdése van? Keressen minket!')) . '</p><span class="thc-grow"></span>' . $this->button($info, $profile, true))
                . $wrap('thc-main', $cols()) . $wrap('thc-bottom', $copy . '<span class="thc-grow"></span>' . $fmenu),
            default => $wrap('thc-main', $copy . '<span class="thc-grow"></span>' . $fmenu),
        };
        return '<div class="th-chrome thf-' . $layout . '">' . $html . '</div>';
    }

    /** @param array<string,mixed>|null $own az elem saját logója (null: a weboldal logója / neve) */
    private function logo(?array $profile, string $size, ?array $own = null): string
    {
        if ($profile !== null) {
            $name = (string)$profile['brand'];
            return '<a class="b-logo b-logo--' . $size . ' thc-brand" href="/" rel="home"><span class="thc-mark" aria-hidden="true">' . Escaper::html(mb_strtoupper(mb_substr($name, 0, 1))) . '</span><span class="b-logo-text">' . Escaper::html($name) . '</span></a>';
        }
        $d = ($own ?? $this->logo ?? ['showText' => true]);
        $d['size'] = $size;
        if (trim((string)($d['text'] ?? '')) === '') $d['text'] = $this->siteName;
        return $this->r->renderAll(BlockSchema::sanitize([['type' => 'logo', 'data' => $d]]));
    }

    /** Menü a téma stílusával: mintaoldalon a profil minta-menüje, különben a weboldal adott helyre állított menüje. */
    private function menu(string $location, ?array $profile, string $path, string $align, string $layout = 'h', bool $flat = false, int $pick = -1): string
    {
        $style = MenuManager::sanitizeStyle(['theme' => true, 'align' => $align, 'layout' => $layout, 'mobile' => $flat ? 'wrap' : 'toggle', 'dropdown' => $flat ? 'none' : 'fade']);
        if ($profile !== null) {
            $items = ThemeProfiles::menuItems($profile);
            if ($location === 'footer') $items = MenuManager::sanitize([
                ['label' => 'Adatvédelem', 'type' => 'custom', 'url' => '#a'], ['label' => 'Impresszum', 'type' => 'custom', 'url' => '#i'], ['label' => 'Kapcsolat', 'type' => 'custom', 'url' => '#k'],
            ]);
            if ($flat) $items = array_map(static function ($i) { $i['children'] = []; return $i; }, $items);
            $menu = ['id' => $location === 'header' ? 990001 : 990002, 'name' => 'Minta', 'items' => $items, 'style' => $style];
        } else {
            // a választott menü: -1 / -2 = a fejléc / lábléc helyre állított, >0 = egy adott menü, 0 = nincs
            if ($pick === 0) return '';
            $m = $pick > 0 ? $this->menus->find($pick) : $this->menus->forLocation($pick === -2 ? 'footer' : 'header');
            if (!$m) return '';
            if ($flat) $m['items'] = array_map(static function ($i) { $i['children'] = []; return $i; }, $m['items']);
            $menu = ['style' => $style] + $m;
            $menu['style'] = $style;
        }
        [$html, $css] = $this->menus->render($menu, $path);
        $this->r->addStyle($css);
        return $html !== '' ? '<div class="b-menu thc-menu">' . $html . '</div>' : '';
    }

    private function button(array $info, ?array $profile, bool $big = false): string
    {
        $label = $info['btn'] !== '' ? $info['btn'] : (string)($profile['btn'] ?? '');
        if ($label === '') return '';
        $href = $info['btnUrl'] !== '' ? $info['btnUrl'] : '#kapcsolat';
        $b = BlockSchema::sanitize([['type' => 'button', 'data' => ['label' => $label, 'href' => $href, 'style' => 'primary', 'size' => $big ? 'l' : 's']]]);
        return '<span class="thc-cta">' . $this->r->renderAll($b) . '</span>';
    }

    /** @param list<string> $keys */
    private function contacts(array $info, array $keys, bool $inline): string
    {
        $icons = ['phone' => 'phone', 'email' => 'mail', 'hours' => 'clock', 'address' => 'map-pin'];
        $out = '';
        foreach ($keys as $k) {
            $v = $info[$k] ?? '';
            if ($v === '') continue;
            $text = Escaper::html($v);
            if ($k === 'phone') $text = '<a href="tel:' . Escaper::attr(preg_replace('/[^0-9+]/', '', $v) ?? '') . '">' . $text . '</a>';
            if ($k === 'email' && filter_var($v, FILTER_VALIDATE_EMAIL)) $text = '<a href="mailto:' . Escaper::attr($v) . '">' . $text . '</a>';
            $out .= ($inline ? '<span class="thc-ci">' : '<p class="thc-ci">') . Icons::svg($icons[$k], 'b-icon thc-i') . $text . ($inline ? '</span>' : '</p>');
        }
        return $out;
    }

    /** Két #rrggbb szín közel van-e egymáshoz. */
    public static function near(string $a, string $b): bool
    {
        if (!preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})/i', $a, $x) || !preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})/i', $b, $y)) return false;
        $d = 0;
        for ($i = 1; $i <= 3; $i++) $d += (hexdec($x[$i]) - hexdec($y[$i])) ** 2;
        return sqrt($d) < 80;
    }

    public static function hungarianDate(?int $ts = null): string
    {
        $ts ??= time();
        $months = ['január', 'február', 'március', 'április', 'május', 'június', 'július', 'augusztus', 'szeptember', 'október', 'november', 'december'];
        $days = ['vasárnap', 'hétfő', 'kedd', 'szerda', 'csütörtök', 'péntek', 'szombat'];
        return date('Y', $ts) . '. ' . $months[(int)date('n', $ts) - 1] . ' ' . date('j', $ts) . '., ' . $days[(int)date('w', $ts)];
    }
}
