<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Database\Connection;

/**
 * Sablonrészek: a fejléc, a lábléc és az oldalsávok – blokkokból, ugyanazzal a szerkesztővel, mint az oldalak.
 * Fejlécből és láblécből egy-egy van; oldalsávból tetszőleges számú.
 */
final class PartRepository
{
    public const KINDS = ['header' => 'Fejléc', 'footer' => 'Lábléc', 'sidebar' => 'Oldalsáv', 'mega' => 'Mega menü panel', 'popup' => 'Felugró ablak'];

    /** Megjelenés: csak felsorolt értékek és #rrggbb vagy #rrggbbaa (átlátszósággal) színek. Az első az alapérték. */
    public const STYLE = [
        'bg' => ['color'], 'color' => ['color'], 'link' => ['color'], 'border' => ['color'],
        'padding' => ['enum', ['m', 's', 'l', 'none']],
        'width'   => ['enum', ['contained', 'full']],   // tartalom szélessége: az oldal szélességéig / teljes
        'sticky'  => ['bool'],                          // fejléc: görgetéskor a képernyő tetején marad
        'size'    => ['enum', ['m', 's', 'l']],         // oldalsáv szélessége
        'height'  => ['enum', ['auto', '60', '80', '100', '120', '160', '200', '300']], // legkisebb magasság (px)
        'anim'    => ['enum', BlockSchema::ANIMATIONS],  // megjelenési animáció (mint az elemeknél)
        'animDur' => ['enum', ['600', '300', '1000', '1500']],
        // ragadós fejléc görgetett állapota
        'shrink'  => ['enum', ['none', 's', 'm', 'l']], // összemegy görgetéskor: nem / kicsit / közepesen / erősen
        'bgScrolled' => ['color'], 'colorScrolled' => ['color'],
        // oldalsáv: elhelyezés és térközök (px), magasság, hol jelenjen meg
        'edge'    => ['enum', ['content', 'page']],     // a tartalom szélességén belül / a lap széléig
        'fill'    => ['enum', ['content', 'full']],     // a tartalmához igazodik / teljes magasságú
        'mTop'    => ['int', 0, 200, 24], 'mBottom' => ['int', 0, 200, 0],
        'mOuter'  => ['int', 0, 200, 0], 'gap' => ['int', 0, 200, 40],
        'show'    => ['enum', ['manual', 'all', 'except', 'only']], // csak oldalanként / mindenhol / kivéve / csak ezeken
        'side'    => ['enum', ['right', 'left']],
        'pages'   => ['ids'],
        // a téma fejléc-/lábléc-elrendezésének stílusa (témaválasztáskor áll be; '' = nincs)
        'tlayout' => ['enum', ['', 'classic', 'cta', 'center', 'topbar', 'news', 'split', 'simple', 'columns', 'card', 'line', 'plain']],
        // felugró ablak: megjelenés, időzítés, gyakoriság, hol (Popups::SPEC)
        'popup'   => ['popup'],
    ];
    /** Oldalsáv-térközök CSS-változói. */
    public const SPACING_VARS = ['mTop' => '--sb-mt', 'mBottom' => '--sb-mb', 'mOuter' => '--sb-mo', 'gap' => '--sb-gap'];
    public const STYLE_VARS = ['bg' => '--part-bg', 'color' => '--part-fg', 'link' => '--part-link', 'border' => '--part-border',
        'bgScrolled' => '--part-bg-s', 'colorScrolled' => '--part-fg-s'];

    public function __construct(private readonly Connection $db) {}

    /** @return array{id:int,kind:string,name:string,blocks:list<array<string,mixed>>,style:array<string,mixed>}|null */
    public function find(int $id): ?array
    {
        $p = $this->db->one('SELECT * FROM parts WHERE id = ?', [$id]);
        return $p ? self::hydrate($p) : null;
    }

    /** A fejléc vagy a lábléc; többnyelvű oldalon az adott nyelvű változat, ha van (különben az alap). */
    public function get(string $kind, ?string $lang = null): ?array
    {
        if (!in_array($kind, ['header', 'footer'], true)) return null;
        $lang ??= \Flow\I18n\Languages::enabled() ? \Flow\I18n\Languages::current() : '';
        $p = $lang !== ''
            ? $this->db->one("SELECT * FROM parts WHERE kind = ? AND lang IN (?, '') ORDER BY CASE WHEN lang = '' THEN 1 ELSE 0 END, id LIMIT 1", [$kind, $lang])
            : $this->db->one(\Flow\I18n\Languages::enabled() ? "SELECT * FROM parts WHERE kind = ? AND lang = '' ORDER BY id LIMIT 1" : 'SELECT * FROM parts WHERE kind = ? ORDER BY id LIMIT 1', [$kind]);
        return $p ? self::hydrate($p) : null;
    }

    /** Fejléc / lábléc nyelvi változata (másolat az alapból); ha már van, annak azonosítója. */
    public function createTranslation(int $id, string $lang): int
    {
        $part = $this->db->one('SELECT * FROM parts WHERE id = ?', [$id]);
        if (!$part || !in_array($part['kind'], ['header', 'footer'], true) || $lang === '') throw new \InvalidArgumentException('Ehhez nem készíthető nyelvi változat.');
        $have = $this->db->value('SELECT id FROM parts WHERE kind = ? AND lang = ?', [$part['kind'], $lang]);
        if ($have !== null) return (int)$have;
        $now = time();
        $this->db->run('INSERT INTO parts (kind, name, blocks, style, lang, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$part['kind'], mb_substr($part['name'] . ' (' . strtoupper($lang) . ')', 0, 120), $part['blocks'], $part['style'], $lang, $now, $now]);
        return $this->db->lastInsertId();
    }

    /** @return list<array{id:int,kind:string,name:string,count:int,lang:string}> */
    public function all(): array
    {
        $out = [];
        $lang = \Flow\I18n\Languages::enabled() ? ', lang' : '';
        foreach ($this->db->all("SELECT id, kind, name, blocks{$lang} FROM parts ORDER BY CASE kind WHEN 'header' THEN 0 WHEN 'footer' THEN 1 WHEN 'sidebar' THEN 2 ELSE 3 END, " . ($lang ? 'lang, ' : '') . 'name') as $p) {
            $out[] = ['id' => (int)$p['id'], 'kind' => (string)$p['kind'], 'name' => (string)$p['name'], 'count' => count(json_decode((string)$p['blocks'], true) ?: []), 'lang' => (string)($p['lang'] ?? '')];
        }
        return $out;
    }

    /**
     * Az általánosan beállított oldalsáv egy tartalomhoz (mindenhol / kivéve / csak ezeken).
     * A legkisebb azonosítójú illeszkedő nyer. $contentId null: nem tartalom (kategória, 404).
     * @return array{0:string,1:int}|null [oldal, oldalsáv-azonosító]
     */
    public function globalSidebar(?int $contentId): ?array
    {
        foreach ($this->db->all("SELECT id, style FROM parts WHERE kind = 'sidebar' ORDER BY id") as $p) {
            $s = self::sanitizeStyle(json_decode((string)$p['style'], true));
            $listed = $contentId !== null && in_array($contentId, $s['pages'], true);
            $hit = match ($s['show']) {
                'all' => true, 'except' => !$listed, 'only' => $listed, default => false,
            };
            if ($hit) return [$s['side'], (int)$p['id']];
        }
        return null;
    }

    /** @return list<array{0:int,1:string}> */
    public function sidebarOptions(): array
    {
        return array_map(static fn($p) => [(int)$p['id'], (string)$p['name']], $this->db->all("SELECT id, name FROM parts WHERE kind = 'sidebar' ORDER BY name"));
    }

    public function createSidebar(string $name): int
    {
        return $this->create('sidebar', $name);
    }

    /** Mega menü panel: blokkokból épített legördülő tartalom (Menük → menüpont → Mega menü). */
    public function createMega(string $name): int
    {
        return $this->create('mega', $name);
    }

    /** Felugró ablak: blokkokból, időzíthető megjelenéssel (Megjelenés → Felugró ablakok). */
    public function createPopup(string $name): int
    {
        return $this->create('popup', $name);
    }

    private function create(string $kind, string $name): int
    {
        if ((int)$this->db->value('SELECT COUNT(*) FROM parts WHERE kind = ?', [$kind]) >= 100) throw new \RuntimeException('Legfeljebb 100 ilyen rész hozható létre.');
        $now = time();
        $this->db->run('INSERT INTO parts (kind, name, blocks, style, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$kind, self::name($name, self::KINDS[$kind]), '[]', '{}', $now, $now]);
        return $this->db->lastInsertId();
    }

    /** @return list<array{0:int,1:string}> a mega panelek a menüszerkesztőnek */
    public function megaOptions(): array
    {
        return array_map(static fn($p) => [(int)$p['id'], (string)$p['name']], $this->db->all("SELECT id, name FROM parts WHERE kind = 'mega' ORDER BY name"));
    }

    /** @param list<array<string,mixed>> $blocks már BlockSchema-val ellenőrzött blokkok */
    public function save(int $id, string $name, array $blocks, mixed $style): void
    {
        $part = $this->find($id);
        if (!$part) return;
        $this->db->run('UPDATE parts SET name = ?, blocks = ?, style = ?, updated_at = ? WHERE id = ?', [
            self::name($name, self::KINDS[$part['kind']] ?? 'Rész'),
            json_encode($blocks, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            json_encode(self::sanitizeStyle($style), JSON_THROW_ON_ERROR),
            time(), $id,
        ]);
    }

    /** Csak oldalsáv törölhető (a fejléc és a lábléc kiüríthető). */
    public function deleteSidebar(int $id): bool
    {
        // oldalsáv, vagy a fejléc / lábléc egy nyelvi változata (az alap nem törölhető)
        return $this->db->run("DELETE FROM parts WHERE id = ? AND (kind IN ('sidebar', 'mega', 'popup') OR lang <> '')", [$id])->rowCount() > 0;
    }

    /** @return array<string,mixed> */
    public static function sanitizeStyle(mixed $style): array
    {
        $style = is_array($style) ? $style : [];
        $out = [];
        foreach (self::STYLE as $k => $spec) {
            $v = $style[$k] ?? null;
            $out[$k] = match ($spec[0]) {
                'color' => is_string($v) && preg_match('/^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/i', $v) ? strtolower($v) : '',
                'enum'  => is_scalar($v) && in_array((string)$v, $spec[1], true) ? (string)$v : $spec[1][0],
                'bool'  => (bool)$v,
                'int'   => is_numeric($v) ? max($spec[1], min($spec[2], (int)$v)) : $spec[3],
                'ids'   => is_array($v) ? array_values(array_slice(array_unique(array_filter(array_map('intval', array_filter($v, 'is_scalar')), static fn($i) => $i > 0)), 0, 1000)) : [],
                'popup' => Popups::sanitize($v),
            };
        }
        return $out;
    }

    /** Osztályok a megjelenéshez. @param array<string,mixed> $s */
    public static function classes(array $s, int $id, string $kind): string
    {
        $cls = ['site-part', 'part-' . $id, 'part-pad-' . $s['padding'], 'part-w-' . $s['width']];
        if ($kind === 'header' && $s['sticky']) {
            $cls[] = 'part-sticky';
            if ($s['shrink'] !== 'none') $cls[] = 'part-shrink-' . $s['shrink'];
        }
        if ($kind === 'sidebar') array_push($cls, 'part-size-' . $s['size'], 'part-edge-' . $s['edge'], 'part-fill-' . $s['fill']);
        if ($kind !== 'sidebar' && $s['height'] !== 'auto') $cls[] = 'part-h-' . $s['height'];
        if ($s['tlayout'] !== '' && in_array($kind, ['header', 'footer', 'sidebar'], true)) $cls[] = 'tl-' . $s['tlayout'];
        foreach (self::STYLE_VARS as $k => $_) if ($s[$k] !== '') $cls[] = 'part-has-' . $k;
        return implode(' ', $cls);
    }

    /** A rész animációja: a téma ugyanazokat az fx-osztályokat használja, mint a blokkoknál. Üres, ha nincs. @param array<string,mixed> $s */
    public static function animClasses(array $s): string
    {
        return $s['anim'] === 'none' ? '' : "fx fx-{$s['anim']} fx-dur-{$s['animDur']} fx-delay-0";
    }

    /** Színek CSS-változóként (a részre szűkítve). @param array<string,mixed> $s */
    public static function css(array $s, int $id, string $kind = ''): string
    {
        $vars = $sp = '';
        foreach (self::STYLE_VARS as $k => $var) if ($s[$k] !== '') $vars .= "{$var}:{$s[$k]};";
        if ($kind === 'sidebar') foreach (self::SPACING_VARS as $k => $var) if ($s[$k] !== self::STYLE[$k][3]) $sp .= "{$var}:{$s[$k]}px;";
        $css = $vars . $sp !== '' ? ".part-{$id}{{$vars}{$sp}}" : '';
        // a térközöket a tartalom oszlopa is ismeri (a teljes szélességű elemek az oldalsávig érnek)
        if ($sp !== '') $css .= ".site-body:has(>.part-{$id}){{$sp}}";
        return $css;
    }

    /** @param array<string,mixed> $p */
    private static function hydrate(array $p): array
    {
        return [
            'id' => (int)$p['id'], 'kind' => (string)$p['kind'], 'name' => (string)$p['name'],
            'blocks' => BlockSchema::sanitize(json_decode((string)$p['blocks'], true) ?: []),
            'style' => self::sanitizeStyle(json_decode((string)$p['style'], true)),
            'lang' => (string)($p['lang'] ?? ''),
        ];
    }

    private static function name(string $name, string $default): string
    {
        $name = mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F]/u', '', $name)), 0, 120);
        return $name !== '' ? $name : $default;
    }
}
