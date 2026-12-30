<?php
declare(strict_types=1);

namespace Flow\Menu;

use Flow\Database\Connection;
use Flow\Security\Escaper;

/**
 * Menük: tetszőleges számú menü, mindegyik saját stílussal és megjelenítési hellyel.
 *
 * Hely: a téma fejléce vagy lábléce, illetve bármelyik oldalon a „Menü” blokkal.
 * Menüpont: {label, type: page|post|custom, id?, url?, newTab, children: [...]} – legfeljebb 3 szint.
 * Oldalra / bejegyzésre azonosítóval hivatkozunk, így a webcím vagy a cím változását a menü követi;
 * nem közzétett vagy törölt tartalom nem jelenik meg.
 *
 * Stílus: csak felsorolt értékek (osztályként) és #rrggbb vagy #rrggbbaa (átlátszósággal) színek (CSS-változóként, egy menüre
 * szűkített szabályban) – a CSP miatt nincs inline style attribútum.
 */
final class MenuManager
{
    public const LOCATIONS = ['header' => 'Fejléc (az oldal teteje)', 'footer' => 'Lábléc (az oldal alja)'];
    public const MAX_DEPTH = 3;
    public const MAX_ITEMS = 150;
    public const MAX_MENUS = 100;
    /** Mega panel szélessége: a fejléc teljes szélessége / a tartalom szélessége / a menüpont alatt, kisebb doboz. */
    public const MEGA_WIDTHS = ['full', 'content', 'auto'];

    /** Mega panel (Megjelenés → Mega menü panel) renderelője: részazonosító → HTML ('' ha nincs). @var (\Closure(int):string)|null */
    public ?\Closure $megaPanel = null;

    /** Stílusbeállítások: [típus, megengedett értékek] – az első az alapérték. */
    public const STYLE = [
        'layout'   => ['enum', ['h', 'v']],                     // vízszintes / függőleges
        'align'    => ['enum', ['start', 'center', 'end', 'between']],
        'font'     => ['font'],
        'size'     => ['enum', ['m', 's', 'l', 'xl']],
        'weight'   => ['enum', ['500', '400', '600', '700']],
        'case'     => ['enum', ['none', 'upper']],
        'spacing'  => ['enum', ['m', 's', 'l']],
        'effect'   => ['enum', ['underline-slide', 'none', 'underline', 'underline-center', 'overline', 'pill', 'outline', 'lift', 'dim']],
        'dropdown' => ['enum', ['fade', 'slide', 'scale', 'none']],
        'mobile'   => ['enum', ['toggle', 'wrap']],
        // '1' = a betű- és hatásbeállítások (THEMED) az oldal témájából jönnek (Megjelenés → Témák → Menü)
        'theme'    => ['flag'],
        // kereső a menüsor végén: ikon (lenyíló mező) vagy mező; a keresési kör: tartalomtípus és kategória
        'search'   => ['enum', ['none', 'icon', 'field']],
        'searchIn' => ['enum', ['any', 'post', 'page', 'doc']],
        'searchCat' => ['int'],
        // kosár ikon a menüsor végén (webáruház): auto = a fejléc menüjében, ha a bolt működik és van aktív termék
        // színek: üres = a téma alapértelmezése
        'color' => ['color'], 'colorHover' => ['color'], 'colorActive' => ['color'],
        'bgHover' => ['color'], 'bgActive' => ['color'], 'accent' => ['color'],
        'subBg' => ['color'], 'subColor' => ['color'], 'subColorHover' => ['color'],
    ];
    /** Szín → CSS-változó(k) szóközzel elválasztva (ugyanez a leképezés a szerkesztő élő előnézetében, menus.js).
     *  --fm-c0 / --fm-ch0: a menü saját alapszíne, ezt kapják az almenük és a mobil lenyíló akkor is, ha a fejléc/lábléc a témából más színt ad. */
    public const STYLE_VARS = [
        'color' => '--fm-c --fm-c0', 'colorHover' => '--fm-ch --fm-ch0 --fm-ca --fm-ac --fm-acp', 'colorActive' => '--fm-ca',
        'bgHover' => '--fm-bh', 'bgActive' => '--fm-ba', 'accent' => '--fm-ac --fm-acp',
        'subBg' => '--fm-sb', 'subColor' => '--fm-sc', 'subColorHover' => '--fm-sch',
    ];

    /** A témából vehető beállítások (a téma 'menu*' értékei). */
    public const THEMED = ['size', 'weight', 'case', 'spacing', 'effect', 'dropdown'];
    /** Az aktuális oldal témájának menüstílusa (App::renderPage állítja be): THEMED kulcs => érték. @var array<string,string> */
    public static array $theme = [];

    /** @var array<int, array<string,mixed>>|null */
    private ?array $targets = null;
    private int $seq = 0; // ugyanaz a menü többször is szerepelhet egy oldalon: egyedi elemazonosítók

    public function __construct(private readonly Connection $db) {}

    // ---------------------------------------------------------------- tárolás

    /** @return list<array{id:int,name:string,location:string,count:int}> */
    public function all(): array
    {
        $out = [];
        $lang = \Flow\I18n\Languages::enabled() ? ', lang' : '';
        foreach ($this->db->all("SELECT id, name, location, items{$lang} FROM menus ORDER BY name") as $m) {
            $out[] = ['id' => (int)$m['id'], 'name' => (string)$m['name'], 'location' => (string)$m['location'], 'count' => self::countItems(self::sanitize(json_decode((string)$m['items'], true))), 'lang' => (string)($m['lang'] ?? '')];
        }
        return $out;
    }

    /** @return array{id:int,name:string,location:string,items:list<array<string,mixed>>,style:array<string,string>}|null */
    public function find(int $id): ?array
    {
        $m = $this->db->one('SELECT id, name, location, items, style' . (\Flow\I18n\Languages::enabled() ? ', lang' : '') . ' FROM menus WHERE id = ?', [$id]);
        return $m ? self::hydrate($m) : null;
    }

    /** @return array{id:int,name:string,location:string,items:list<array<string,mixed>>,style:array<string,string>}|null */
    public function forLocation(string $location, ?string $lang = null): ?array
    {
        if (!isset(self::LOCATIONS[$location])) return null;
        $multi = \Flow\I18n\Languages::enabled();
        $lang ??= $multi ? \Flow\I18n\Languages::current() : '';
        $m = match (true) {
            $lang !== '' => $this->db->one("SELECT id, name, location, items, style, lang FROM menus WHERE location = ? AND lang IN (?, '') ORDER BY CASE WHEN lang = '' THEN 1 ELSE 0 END, id LIMIT 1", [$location, $lang]),
            $multi       => $this->db->one("SELECT id, name, location, items, style, lang FROM menus WHERE location = ? AND lang = '' ORDER BY id LIMIT 1", [$location]),
            default      => $this->db->one('SELECT id, name, location, items, style FROM menus WHERE location = ? ORDER BY id LIMIT 1', [$location]),
        };
        return $m ? self::hydrate($m) : null;
    }

    public function create(string $name): int
    {
        if ((int)$this->db->value('SELECT COUNT(*) FROM menus') >= self::MAX_MENUS) throw new \RuntimeException('Legfeljebb ' . self::MAX_MENUS . ' menü hozható létre.');
        $now = time();
        $this->db->run('INSERT INTO menus (name, location, items, style, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)',
            [self::name($name), '', '[]', (string)json_encode(self::defaultStyle()), $now, $now]);
        return $this->db->lastInsertId();
    }

    public function update(int $id, string $name, string $location, mixed $items, mixed $style, ?string $lang = null): void
    {
        $location = isset(self::LOCATIONS[$location]) ? $location : '';
        $this->db->transaction(function (Connection $db) use ($id, $name, $location, $items, $style, $lang): void {
            if ($lang !== null) $db->run('UPDATE menus SET lang = ? WHERE id = ?', [$lang, $id]);
            $cur = $lang ?? (\Flow\I18n\Languages::enabled() ? (string)$db->value('SELECT lang FROM menus WHERE id = ?', [$id]) : null);
            // egy helyen (nyelvenként) egyszerre csak egy menü lehet: a korábbi onnan lekerül
            if ($location !== '') {
                $cur === null
                    ? $db->run("UPDATE menus SET location = '' WHERE location = ? AND id <> ?", [$location, $id])
                    : $db->run("UPDATE menus SET location = '' WHERE location = ? AND lang = ? AND id <> ?", [$location, $cur, $id]);
            }
            $db->run('UPDATE menus SET name = ?, location = ?, items = ?, style = ?, updated_at = ? WHERE id = ?', [
                self::name($name), $location,
                (string)json_encode(self::sanitize($items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                (string)json_encode(self::sanitizeStyle($style), JSON_UNESCAPED_SLASHES),
                time(), $id,
            ]);
            return;
        });
    }

    public function delete(int $id): void
    {
        $this->db->run('DELETE FROM menus WHERE id = ?', [$id]);
    }

    /** @param array<string,mixed> $m */
    private static function hydrate(array $m): array
    {
        return [
            'id' => (int)$m['id'], 'name' => (string)$m['name'], 'location' => (string)$m['location'],
            'items' => self::sanitize(json_decode((string)$m['items'], true)),
            'style' => self::sanitizeStyle(json_decode((string)$m['style'], true)),
            'lang' => (string)($m['lang'] ?? ''),
        ];
    }

    private static function name(string $name): string
    {
        $name = mb_substr(trim(self::text($name)), 0, 120);
        return $name !== '' ? $name : 'Névtelen menü';
    }

    /** @param list<array<string,mixed>> $items */
    private static function countItems(array $items): int
    {
        $n = 0;
        foreach ($items as $it) $n += 1 + self::countItems($it['children'] ?? []);
        return $n;
    }

    // ---------------------------------------------------------------- ellenőrzés

    /** @return list<array<string,mixed>> */
    public static function sanitize(mixed $items): array
    {
        $count = 0;
        return self::clean($items, 1, $count);
    }

    /** @return list<array<string,mixed>> */
    private static function clean(mixed $items, int $depth, int &$count): array
    {
        if (!is_array($items)) return [];
        $out = [];
        foreach ($items as $it) {
            if (!is_array($it) || ++$count > self::MAX_ITEMS) continue;
            $type = in_array($it['type'] ?? '', ['page', 'post', 'custom'], true) ? $it['type'] : 'custom';
            $item = [
                'label'  => mb_substr(trim(self::text($it['label'] ?? '')), 0, 100),
                'type'   => $type,
                'newTab' => !empty($it['newTab']),
            ];
            if ($type === 'custom') {
                $url = trim(self::text($it['url'] ?? ''));
                if (!self::safeUrl($url) || $item['label'] === '') continue;
                $item['url'] = mb_substr($url, 0, 2000);
            } else {
                $id = is_numeric($it['id'] ?? null) ? (int)$it['id'] : 0;
                if ($id <= 0) continue;
                $item['id'] = $id;
            }
            // ikon, rövid leírás, címke (minden szinten; a leírás a mega panelen és a legördülőben látszik)
            $icon = (string)($it['icon'] ?? '');
            if ($icon !== '' && isset(\Flow\Content\Icons::SET[$icon])) $item['icon'] = $icon;
            $desc = mb_substr(trim(self::text($it['desc'] ?? '')), 0, 160);
            if ($desc !== '') $item['desc'] = $desc;
            $badge = mb_substr(trim(self::text($it['badge'] ?? '')), 0, 20);
            if ($badge !== '') $item['badge'] = $badge;
            // mega menü: csak főmenüponton
            if ($depth === 1 && in_array($it['mega'] ?? '', ['cols', 'part'], true)) {
                $item['mega'] = (string)$it['mega'];
                $item['megaWidth'] = in_array($it['megaWidth'] ?? '', self::MEGA_WIDTHS, true) ? (string)$it['megaWidth'] : self::MEGA_WIDTHS[0];
                if ($item['mega'] === 'cols') $item['megaCols'] = max(2, min(6, (int)($it['megaCols'] ?? 4)));
                else $item['megaPart'] = max(0, (int)($it['megaPart'] ?? 0));
            }
            $item['children'] = $depth < self::MAX_DEPTH ? self::clean($it['children'] ?? [], $depth + 1, $count) : [];
            $out[] = $item;
        }
        return $out;
    }

    /** @return array<string,string> */
    public static function defaultStyle(): array
    {
        return self::sanitizeStyle([]);
    }

    /** @return array<string,string> */
    public static function sanitizeStyle(mixed $style): array
    {
        $style = is_array($style) ? $style : [];
        $out = [];
        foreach (self::STYLE as $key => $spec) {
            $v = $style[$key] ?? null;
            if ($spec[0] === 'flag' && $v === null) {
                // régi menü: akkor kövesse a témát, ha a betű- és hatásbeállításai még az alapértékek
                $v = '1';
                foreach (self::THEMED as $k) if (isset($style[$k]) && $style[$k] !== self::STYLE[$k][1][0]) $v = '0';
            }
            $v = is_scalar($v) ? (string)$v : '';
            $out[$key] = match ($spec[0]) {
                'flag'  => in_array($v, ['1', 'true'], true) ? '1' : '0',
                'enum'  => in_array($v, $spec[1], true) ? $v : $spec[1][0],
                'color' => preg_match('/^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/i', $v) ? strtolower($v) : '',
                'font'  => preg_match('/^[a-z0-9](?:[a-z0-9-]{0,58}[a-z0-9])?$/', $v) ? $v : '',
                'int'   => (string)max(0, min(2147483647, (int)$v)),
            };
        }
        return $out;
    }

    public static function safeUrl(string $url): bool
    {
        return $url !== '' && preg_match('#^(https?://[^\s"\'<>]+|/(?!/)[^\s"\'<>]*|\#[A-Za-z0-9_-]*|mailto:[^\s"\'<>]+|tel:[0-9+ ()-]+)$#i', $url) === 1;
    }

    public static function contentUrl(string $type, string $slug, string $lang = '', ?int $tgroup = null): string
    {
        return \Flow\I18n\Languages::url(['type' => $type, 'slug' => $slug, 'lang' => $lang, 'tgroup' => $tgroup]);
    }

    // ---------------------------------------------------------------- megjelenítés

    /** Osztálylista a stílusból (ugyanez a szerkesztő élő előnézetében). @param array<string,string> $s */
    public static function classes(array $s, int $id): string
    {
        $cls = ['fm', 'fm-' . $id, 'fm--' . $s['layout'], 'fm-al-' . $s['align'], 'fm-size-' . $s['size'], 'fm-w-' . $s['weight'],
            'fm-sp-' . $s['spacing'], 'fm-fx-' . $s['effect'], 'fm-dd-' . $s['dropdown'], 'fm-mob-' . $s['mobile']];
        if ($s['case'] === 'upper') $cls[] = 'fm-upper';
        if (($s['theme'] ?? '0') === '1') $cls[] = 'fm-th';
        if ($s['font'] !== '') $cls[] = 'ff-' . $s['font'];
        return implode(' ', $cls);
    }

    /** A témát követő menünél a THEMED értékek a témából. @param array<string,string> $s @return array<string,string> */
    public static function themed(array $s): array
    {
        if (($s['theme'] ?? '0') !== '1') return $s;
        foreach (self::THEMED as $k) {
            $v = self::$theme[$k] ?? null;
            if (is_string($v) && in_array($v, self::STYLE[$k][1], true)) $s[$k] = $v;
        }
        return $s;
    }

    /** Egyedi színek CSS-változóként. @param array<string,string> $s */
    public static function vars(array $s): string
    {
        $out = '';
        foreach (self::STYLE_VARS as $key => $var) {
            if (($s[$key] ?? '') !== '' && preg_match('/^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/', $s[$key])) {
                foreach (explode(' ', $var) as $v) $out .= "{$v}:{$s[$key]};";
            }
        }
        return $out;
    }

    /** Menü a téma egyik helyén. @return array{0:string,1:string} [html, css] */
    public function renderLocation(string $location, string $currentPath = ''): array
    {
        $menu = $this->forLocation($location);
        return $menu ? $this->render($menu, $currentPath) : ['', ''];
    }

    /** @return array{0:string,1:string} */
    public function renderById(int $id, string $currentPath = ''): array
    {
        $menu = $this->find($id);
        return $menu ? $this->render($menu, $currentPath) : ['', ''];
    }

    /** Kosár ikon a fejléc menüjébe (kérésenként egyszer készül el; '' = nem kell, teszteknél null-ra állítható). */
    public static ?string $cart = null;

    /** Csak fejléc menüben, ha a Pro kiegészítő webáruháza aktív, és a beállításainál be van kapcsolva. */
    private static function cart(string $location, \Flow\Database\Connection $db): ?string
    {
        if ($location !== 'header') return null;
        try {
            self::$cart ??= \Flow\Core\Pro::module()?->headerCart($db) ?? '';
        } catch (\Throwable) {
            self::$cart = '';
        }
        return self::$cart === '' ? null : self::$cart;
    }

    /**
     * @param array{id:int,name:string,items:list<array<string,mixed>>,style:array<string,string>} $menu
     * @return array{0:string,1:string} [html, css]
     */
    public function render(array $menu, string $currentPath = ''): array
    {
        $list = $this->renderList($menu['items'], $currentPath, 1, $menu['id']);
        if ($list === '') return ['', ''];
        $id = $menu['id'];
        $s = self::themed($menu['style']);
        $listId = 'fm-list-' . $id . '-' . (++$this->seq);
        $list = preg_replace('/^<ul class="fm-menu" id="[^"]*">/', '<ul class="fm-menu" id="' . $listId . '">', $list, 1);
        if (($s['search'] ?? 'none') !== 'none') {
            $search = (new \Flow\Search\SearchBlock(new \Flow\Content\BlockRenderer()))->render([
                'style' => $s['search'] === 'icon' ? 'icon' : 'minimal', 'align' => 'right', 'source' => $s['searchIn'], 'category' => (int)$s['searchCat'],
                'live' => true, 'button' => '', 'placeholder' => 'Keresés…', 'width' => 'full',
            ]);
            $list = substr($list, 0, -5) . '<li class="fm-item fm-search fm-search--' . $s['search'] . '">' . $search . '</li></ul>';
        }
        $cart = self::cart((string)($menu['location'] ?? ''), $this->db);
        if ($cart !== null) {
            $list = substr($list, 0, -5) . '<li class="fm-item fm-cart">' . $cart . '</li></ul>';
        }
        $toggle = '';
        if ($s['mobile'] === 'toggle') {
            // mobilon a kosár a menügomb mellett marad látható (a lenyíló listában nem)
            if (isset($cart)) $toggle .= '<span class="fm-cart-mob">' . $cart . '</span>';
            $toggle .= '<button type="button" class="fm-toggle" aria-expanded="false" aria-controls="' . $listId . '">'
                . '<span class="fm-toggle-icon" aria-hidden="true"></span><span class="fm-toggle-text">Menü</span></button>';
        }
        $html = '<nav class="' . self::classes($s, $id) . '" aria-label="' . Escaper::attr($menu['name']) . '">' . $toggle . $list . '</nav>';
        $vars = self::vars($s);
        return [$html, $vars !== '' ? ".fm-{$id}{{$vars}}" : ''];
    }

    /** Közzétett oldalak és bejegyzések a hivatkozások feloldásához. @return array<int, array{title:string,url:string}> */
    private function targets(): array
    {
        if ($this->targets !== null) return $this->targets;
        $this->targets = [];
        // időzített (még meg nem jelent) tartalom nem kerül a menübe
        $cols = \Flow\I18n\Languages::enabled() ? ', lang, tgroup' : '';
        foreach ($this->db->all("SELECT id, type, slug, title{$cols} FROM content WHERE status = 'published' AND (published_at IS NULL OR published_at <= ?)", [time()]) as $c) {
            $this->targets[(int)$c['id']] = ['title' => (string)$c['title'], 'url' => \Flow\I18n\Languages::url($c)];
        }
        return $this->targets;
    }

    /** @param list<array<string,mixed>> $items */
    private function renderList(array $items, string $current, int $depth, int $menuId): string
    {
        $li = '';
        foreach ($items as $it) {
            $link = $this->resolve($it);
            if ($link === null) continue; // nem közzétett / törölt tartalom: kimarad (az almenüjével együtt)
            [$url, $label] = $link;
            $mega = $depth === 1 ? $this->mega($it, $current) : '';
            $sub = $mega === '' && $it['children'] ? $this->renderList($it['children'], $current, $depth + 1, $menuId) : '';
            $cls = 'fm-item' . ($sub !== '' || $mega !== '' ? ' fm-has-sub' : '') . ($mega !== '' ? ' fm-has-mega fm-mega-w-' . $it['megaWidth'] : '');
            $li .= '<li class="' . $cls . '">' . $this->anchor($it, $url, $label, $current, 'fm-link', $depth > 1) . $mega . $sub . '</li>';
        }
        if ($li === '') return '';
        return $depth === 1 ? '<ul class="fm-menu" id="fm-list">' . $li . '</ul>' : '<ul class="fm-sub">' . $li . '</ul>';
    }

    /** @return array{0:string,1:string}|null [url, felirat] */
    private function resolve(array $it): ?array
    {
        if ($it['type'] === 'custom') return [(string)$it['url'], (string)$it['label']];
        $t = $this->targets()[(int)$it['id']] ?? null;
        if ($t === null) return null;
        return [$t['url'], $it['label'] !== '' ? (string)$it['label'] : $t['title']];
    }

    /** Hivatkozás ikonnal, címkével és (almenüben / mega panelen) leírással. */
    private function anchor(array $it, string $url, string $label, string $current, string $class, bool $withDesc): string
    {
        $attrs = ' class="' . $class . '" href="' . Escaper::url($url) . '"';
        if ($current !== '' && rtrim($url, '/') === rtrim($current, '/')) $attrs .= ' aria-current="page"';
        if ($it['newTab']) $attrs .= ' target="_blank" rel="noopener noreferrer"';
        $icon = isset($it['icon']) ? \Flow\Content\Icons::svg($it['icon'], 'fm-icon') : '';
        $badge = isset($it['badge']) ? '<span class="fm-badge">' . Escaper::html($it['badge']) . '</span>' : '';
        $desc = $withDesc && isset($it['desc']) ? '<span class="fm-desc">' . Escaper::html($it['desc']) . '</span>' : '';
        $text = '<span class="fm-label">' . Escaper::html($label) . $badge . '</span>';
        return '<a' . $attrs . '>' . $icon . ($desc !== '' ? '<span class="fm-text">' . $text . $desc . '</span>' : $text) . '</a>';
    }

    /** Mega panel egy főmenüponthoz: oszlopok az almenüből, vagy blokkokból épített panel. */
    private function mega(array $it, string $current): string
    {
        $mode = $it['mega'] ?? '';
        if ($mode === 'part') {
            $inner = ($it['megaPart'] ?? 0) > 0 && $this->megaPanel !== null ? ($this->megaPanel)((int)$it['megaPart']) : '';
            return $inner !== '' ? '<div class="fm-mega fm-mega--part"><div class="fm-mega-inner">' . $inner . '</div></div>' : '';
        }
        if ($mode !== 'cols' || !$it['children']) return '';
        $cols = '';
        foreach ($it['children'] as $col) {
            $link = $this->resolve($col);
            if ($link === null) continue;
            $links = '';
            foreach ($col['children'] as $c) {
                $l = $this->resolve($c);
                if ($l !== null) $links .= '<li class="fm-item">' . $this->anchor($c, $l[0], $l[1], $current, 'fm-link', true) . '</li>';
            }
            // a „#” hivatkozású oszlopfej csak felirat (nem kattintható)
            $head = $link[0] === '#' ? '<span class="fm-mega-head">' . (isset($col['icon']) ? \Flow\Content\Icons::svg($col['icon'], 'fm-icon') : '') . '<span class="fm-label">' . Escaper::html($link[1]) . '</span></span>'
                : $this->anchor($col, $link[0], $link[1], $current, 'fm-link fm-mega-head', true);
            $cols .= '<li class="fm-mega-col">' . $head . ($links !== '' ? '<ul class="fm-mega-list">' . $links . '</ul>' : '') . '</li>';
        }
        if ($cols === '') return '';
        return '<div class="fm-mega fm-mega--cols"><div class="fm-mega-inner"><ul class="fm-mega-grid fm-mega-c-' . (int)$it['megaCols'] . '">' . $cols . '</ul></div></div>';
    }

    private static function text(mixed $v): string
    {
        if (!is_scalar($v)) return '';
        return (string)preg_replace('/[\x00-\x1F\x7F]/u', '', mb_scrub((string)$v, 'UTF-8'));
    }
}
