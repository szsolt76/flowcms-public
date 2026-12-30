<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Security\Escaper;

/**
 * Hasznos elemek (0.48): nyitvatartás (a „most nyitva” állapotot a böngésző számolja, így a statikus
 * gyorsítótár mellett is pontos), forráskód kiemeléssel, lenyíló tartalom (tároló) és térkép
 * (OpenStreetMap kulcs nélkül, vagy Google Térkép beágyazás).
 */
final class UtilityBlocks
{
    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
    private const HU_DAYS = ['Hétfő', 'Kedd', 'Szerda', 'Csütörtök', 'Péntek', 'Szombat', 'Vasárnap'];
    private const EN_DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    public const MAP_STYLES = ['standard', 'gray', 'dark', 'warm', 'cool'];

    private static int $seq = 0;

    public function __construct(private readonly BlockRenderer $r, private readonly bool $editor = false) {}

    public function register(): void
    {
        $this->r->register('hours', fn(array $d): string => $this->hours($d));
        $this->r->register('code', fn(array $d): string => $this->code($d));
        $this->r->register('unfold', fn(array $d, array $children = []): string => $this->unfold($d, $children));
        $this->r->register('map', fn(array $d): string => $this->map($d));
    }

    private static function pick(array $d, string $k, array $ok): string
    {
        return in_array($d[$k] ?? null, $ok, true) ? (string)$d[$k] : (string)$ok[0];
    }

    private static function hu(): bool
    {
        return str_starts_with(\Flow\I18n\Languages::htmlLang(), 'hu');
    }

    private function scoped(string $prefix, array $vars, string $extra = ''): string
    {
        return $this->r->scoped($prefix, $this->r->colorVars($vars) . $extra);
    }

    // ------------------------------------------------------------------ nyitvatartás

    /**
     * Egy nap szövegéből az időszakok: „9–17”, „9:00-12:00, 13:00-17:30”.
     * @return list<array{0:string,1:string}> [["09:00","17:00"], …]; üres, ha nem értelmezhető
     */
    public static function parseHours(string $s): array
    {
        $out = [];
        if (preg_match_all('/(\d{1,2})(?:[:.](\d{2}))?\s*[-–—]\s*(\d{1,2})(?:[:.](\d{2}))?/u', $s, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $a = (int)$x[1]; $b = (int)$x[3];
                $am = (int)($x[2] ?? 0); $bm = (int)($x[4] ?? 0);
                if ($a > 24 || $b > 24 || $am > 59 || $bm > 59) continue;
                $out[] = [sprintf('%02d:%02d', $a, $am), sprintf('%02d:%02d', $b, $bm)];
            }
        }
        return $out;
    }

    private static function fmt(array $ranges): string
    {
        $t = static fn(string $x): string => (int)substr($x, 0, 2) . substr($x, 2);
        return implode(', ', array_map(static fn($r) => $t($r[0]) . '–' . $t($r[1]), $ranges));
    }

    private function hours(array $d): string
    {
        $names = self::hu() ? self::HU_DAYS : self::EN_DAYS;
        $closed = trim((string)($d['closedText'] ?? '')) ?: (self::hu() ? 'Zárva' : 'Closed');
        $rows = [];
        $data = [];
        foreach (self::DAYS as $i => $k) {
            $raw = trim((string)($d[$k] ?? ''));
            $ranges = self::parseHours($raw);
            $data[] = $ranges;
            $shown = $raw === '' ? $closed : ($ranges ? self::fmt($ranges) : $raw);
            $rows[] = ['days' => [$i], 'text' => $shown, 'closed' => $raw === ''];
        }
        if (!empty($d['group'])) { // egymást követő, azonos nyitvatartású napok egy sorban
            $g = [];
            foreach ($rows as $row) {
                $last = $g ? count($g) - 1 : -1;
                if ($last >= 0 && $g[$last]['text'] === $row['text']) $g[$last]['days'][] = $row['days'][0];
                else $g[] = $row;
            }
            $rows = $g;
        }
        $list = '';
        foreach ($rows as $row) {
            $first = $row['days'][0];
            $lastDay = $row['days'][count($row['days']) - 1];
            $label = $first === $lastDay ? $names[$first] : $names[$first] . ' – ' . $names[$lastDay];
            $list .= '<li class="b-hr-row' . ($row['closed'] ? ' is-closed' : '') . '" data-days="' . implode(',', $row['days']) . '">'
                . '<span class="b-hr-day">' . Escaper::html($label) . '</span><span class="b-hr-dots" aria-hidden="true"></span>'
                . '<span class="b-hr-time">' . implode(', ', array_map(static fn($x) => '<span class="b-hr-r">' . Escaper::html($x) . '</span>', explode(', ', $row['text']))) . '</span></li>';
        }
        $title = trim((string)($d['title'] ?? ''));
        $icon = ($d['icon'] ?? '') !== '' ? Icons::svg((string)$d['icon'], 'b-hr-ic') : '';
        $status = !empty($d['status']);
        $head = $title !== '' || $icon !== '' || $status
            ? '<header class="b-hr-head">' . $icon . ($title !== '' ? '<h3 class="b-hr-title">' . Escaper::html($title) . '</h3>' : '')
              . ($status ? '<span class="b-hr-status" role="status" hidden></span>' : '') . '</header>' : '';
        $note = trim((string)($d['note'] ?? ''));
        $cfg = ['tz' => date_default_timezone_get(), 'd' => $data, 'hu' => self::hu(),
            'open' => trim((string)($d['openText'] ?? '')) ?: (self::hu() ? 'Most nyitva' : 'Open now'),
            'shut' => trim((string)($d['shutText'] ?? '')) ?: (self::hu() ? 'Most zárva' : 'Closed now')];
        $cls = 'b-hours b-hr--' . self::pick($d, 'style', ['list', 'card', 'dark', 'compact']) . (!empty($d['dots']) ? ' b-hr-dotted' : '') . (!empty($d['today']) ? ' b-hr-today' : '')
            . $this->scoped('s-hr', ['--hr-ac' => (string)($d['accent'] ?? ''), '--hr-bg' => (string)($d['bg'] ?? ''), '--hr-fg' => (string)($d['fg'] ?? '')]);
        return '<section class="' . $cls . '" data-hours="' . Escaper::attr((string)json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '">'
            . $head . '<ul class="b-hr-list">' . $list . '</ul>' . ($note !== '' ? '<p class="b-hr-note">' . BlockRenderer::inline($note) . '</p>' : '') . '</section>';
    }

    // ------------------------------------------------------------------ forráskód

    /** „3, 5-7” → [3,5,6,7] @return array<int,true> */
    public static function lineSet(string $s): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', trim($s)) ?: [] as $part) {
            if (preg_match('/^(\d{1,5})(?:-(\d{1,5}))?$/', $part, $m)) {
                $a = (int)$m[1]; $b = isset($m[2]) ? (int)$m[2] : $a;
                for ($i = min($a, $b); $i <= min(max($a, $b), min($a, $b) + 500); $i++) $out[$i] = true;
            }
        }
        return $out;
    }

    private function code(array $d): string
    {
        $code = rtrim((string)($d['code'] ?? ''), "\n ");
        if (trim($code) === '') return $this->editor ? '<div class="cl-empty">Másold be a kódot a Beállítások panelen.</div>' : '';
        $lang = self::pick($d, 'lang', CodeHighlighter::LANG_KEYS);
        $hl = self::lineSet((string)($d['highlight'] ?? ''));
        $html = '';
        foreach (CodeHighlighter::tokens($code, $lang) as $n => $tokens) {
            $line = '';
            foreach ($tokens as [$c, $t]) $line .= $c === '' ? Escaper::html($t) : '<span class="tk-' . $c . '">' . Escaper::html($t) . '</span>';
            $html .= '<span class="b-code-ln' . (isset($hl[$n + 1]) ? ' is-hl' : '') . '">' . ($line === '' ? "\u{200B}" : $line) . '</span>';
        }
        $title = trim((string)($d['title'] ?? ''));
        $label = $title !== '' ? $title : CodeHighlighter::LANGS[$lang];
        $cls = 'b-code b-code--' . self::pick($d, 'theme', ['dark', 'light', 'ocean', 'dusk']) . (!empty($d['lines']) ? ' b-code-num' : '') . (!empty($d['wrap']) ? ' b-code-wrap' : '')
            . ' b-code-h-' . self::pick($d, 'maxHeight', ['none', 's', 'm', 'l']);
        $copy = !empty($d['copy']);
        return '<figure class="' . $cls . '" data-code>'
            . '<figcaption class="b-code-bar"><span class="b-code-dots" aria-hidden="true"><i></i><i></i><i></i></span><span class="b-code-title">' . Escaper::html($label) . '</span>'
            . ($copy ? '<button type="button" class="b-code-copy" hidden data-done="' . (self::hu() ? 'Kimásolva' : 'Copied') . '">' . Icons::svg('copy', 'b-code-ic') . '<span>' . (self::hu() ? 'Másolás' : 'Copy') . '</span></button>' : '')
            . '</figcaption><pre class="b-code-pre" tabindex="0"><code class="lang-' . $lang . '">' . $html . '</code></pre></figure>';
    }

    // ------------------------------------------------------------------ lenyíló tartalom (tároló)

    private function unfold(array $d, array $children): string
    {
        $kids = is_array($children[0]['children'] ?? null) ? $children[0]['children'] : [];
        $inner = $this->r->renderAll($kids);
        if (trim($inner) === '') return '';
        $uid = 'uf' . (++self::$seq);
        $h = isset($d['height']) && is_numeric($d['height']) ? max(60, min(1200, (int)$d['height'])) : 220;
        $more = trim((string)($d['more'] ?? '')) ?: (self::hu() ? 'Tovább olvasom' : 'Read more');
        $less = trim((string)($d['less'] ?? '')) ?: (self::hu() ? 'Kevesebb' : 'Show less');
        $trigger = self::pick($d, 'trigger', ['click', 'hover']);
        $cls = 'b-unfold b-uf-b-' . self::pick($d, 'btnStyle', ['link', 'button', 'pill', 'outline']) . ' b-uf-al-' . self::pick($d, 'align', ['center', 'left', 'right'])
            . ' b-uf-s-' . self::pick($d, 'speed', ['m', 's', 'l']) . (!empty($d['fade']) ? ' b-uf-fade' : '')
            . $this->scoped('s-uf', ['--uf-ac' => (string)($d['accent'] ?? ''), '--uf-fade' => (string)($d['fadeColor'] ?? '')], '--uf-h:' . $h . 'px;');
        // rámutatásos módban is van gomb: érintőképernyőn és billentyűzettel azzal nyílik
        $btn = '<div class="b-uf-bar"><button type="button" class="b-uf-btn" aria-expanded="false" aria-controls="' . $uid . '" data-more="' . Escaper::attr($more) . '" data-less="' . Escaper::attr($less) . '" hidden>'
              . '<span>' . Escaper::html($more) . '</span>' . (!empty($d['arrow']) ? Icons::svg('chevron-down', 'b-uf-ic') : '') . '</button></div>';
        return '<div class="' . $cls . '" data-unfold="' . $trigger . '">'
            . '<div class="b-uf-body b-panel-blocks" id="' . $uid . '">' . $inner . '</div>' . $btn . '</div>';
    }

    // ------------------------------------------------------------------ térkép

    public static function coord(mixed $v, float $max): ?float
    {
        $s = str_replace(',', '.', trim((string)$v));
        return preg_match('/^-?\d{1,3}(?:\.\d{1,8})?$/', $s) && abs((float)$s) <= $max ? round((float)$s, 6) : null;
    }

    /**
     * Koordináta kinyerése beillesztett hivatkozásból vagy „47.49, 19.04” alakú szövegből
     * (Google Térkép: …/@47.49,19.04,15z; OpenStreetMap: #map=15/47.49/19.04 vagy ?mlat=…&mlon=…).
     * @return array{0:float,1:float}|null
     */
    public static function parseLocation(string $s): ?array
    {
        $s = trim($s);
        $pats = ['~@(-?\d{1,3}\.\d+),(-?\d{1,3}\.\d+)~', '~[#&]map=\d+/(-?\d{1,3}\.\d+)/(-?\d{1,3}\.\d+)~', '~mlat=(-?\d{1,3}\.\d+)&mlon=(-?\d{1,3}\.\d+)~',
            '~[?&]q=(-?\d{1,3}\.\d+),\s*(-?\d{1,3}\.\d+)~', '~^(-?\d{1,3}[.,]\d+)\s*[,; ]\s*(-?\d{1,3}[.,]\d+)$~'];
        foreach ($pats as $p) {
            if (preg_match($p, $s, $m)) {
                $lat = self::coord($m[1], 90);
                $lng = self::coord($m[2], 180);
                if ($lat !== null && $lng !== null) return [$lat, $lng];
            }
        }
        return null;
    }

    private function map(array $d): string
    {
        $provider = self::pick($d, 'provider', ['osm', 'google']);
        $height = self::pick($d, 'height', ['m', 's', 'l', 'xl']);
        $zoom = isset($d['zoom']) && is_numeric($d['zoom']) ? max(1, min(19, (int)$d['zoom'])) : 14;
        if ($provider === 'google') {
            // a meglévő beágyazó elem (hozzájárulás-kezeléssel) a cím alapján
            $ratio = ['s' => '21:9', 'm' => '16:9', 'l' => '4:3', 'xl' => '1:1'][$height];
            $html = (new EmbedBlock($this->r, $this->editor))->render(['source' => 'map', 'address' => (string)($d['address'] ?? ''), 'zoom' => $zoom,
                'ratio' => $ratio, 'width' => 'full', 'radius' => !empty($d['rounded']) ? 16 : 0, 'title' => (string)($d['title'] ?? '')]);
            if (($d['gtype'] ?? '') === 'satellite') $html = str_replace('output=embed', 'output=embed&amp;t=k', $html);
            return $html === '' ? '' : '<div class="b-map b-map--google">' . $html . '</div>';
        }
        $markers = [];
        foreach (array_slice(array_filter(is_array($d['markers'] ?? null) ? $d['markers'] : [], 'is_array'), 0, 30) as $m) {
            $lat = self::coord($m['lat'] ?? '', 90);
            $lng = self::coord($m['lng'] ?? '', 180);
            if ($lat === null || $lng === null) continue;
            $markers[] = ['lat' => $lat, 'lng' => $lng, 't' => mb_substr(trim((string)($m['title'] ?? '')), 0, 120), 'x' => mb_substr(trim((string)($m['text'] ?? '')), 0, 300),
                'c' => preg_match('/^#[0-9a-f]{6}$/i', (string)($m['color'] ?? '')) ? strtolower((string)$m['color']) : '', 'o' => !empty($m['open'])];
        }
        $cLat = self::coord($d['lat'] ?? '', 90);
        $cLng = self::coord($d['lng'] ?? '', 180);
        if ($cLat === null || $cLng === null) {
            if (!$markers) return $this->editor ? '<div class="cl-empty">Adj meg legalább egy jelölőt (cím keresése vagy koordináta) a Beállítások panelen.</div>' : '';
            [$cLat, $cLng] = [$markers[0]['lat'], $markers[0]['lng']];
        }
        $cfg = ['c' => [$cLat, $cLng], 'z' => $zoom, 'm' => $markers, 'wheel' => !empty($d['wheel']), 'fit' => !empty($d['fit']) && count($markers) > 1,
            'ac' => preg_match('/^#[0-9a-f]{6}$/i', (string)($d['accent'] ?? '')) ? strtolower((string)$d['accent']) : ''];
        $osm = 'https://www.openstreetmap.org/?mlat=' . $cLat . '&mlon=' . $cLng . '#map=' . $zoom . '/' . $cLat . '/' . $cLng;
        $title = trim((string)($d['title'] ?? ''));
        return '<div class="b-map b-map--osm b-map-h-' . $height . ' b-map-st-' . self::pick($d, 'style', self::MAP_STYLES) . (!empty($d['rounded']) ? ' b-map-round' : '') . '"'
            . ' data-map="' . Escaper::attr((string)json_encode($cfg, JSON_UNESCAPED_UNICODE)) . '" role="region" aria-label="' . Escaper::attr($title !== '' ? $title : (self::hu() ? 'Térkép' : 'Map')) . '">'
            . '<div class="b-map-canvas"></div>'
            . '<div class="b-map-gate"><p>' . (self::hu() ? 'A térképet az OpenStreetMap szolgáltatja.' : 'Map data © OpenStreetMap.') . '</p>'
            . '<button type="button" class="b-map-load">' . (self::hu() ? 'Térkép betöltése' : 'Load map') . '</button>'
            . '<a class="b-map-ext" href="' . Escaper::attr($osm) . '" target="_blank" rel="noopener">' . (self::hu() ? 'Megnyitás az OpenStreetMapen ↗' : 'Open in OpenStreetMap ↗') . '</a></div></div>';
    }
}
