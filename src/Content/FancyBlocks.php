<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Security\Escaper;

/**
 * Interaktív kiegészítő elemek (0.63): interaktív kártyák (kattintásra kinyíló részletek), promóciós kép
 * (rámutatási effektekkel), egyoldalas navigáció (horgonyokra, görgetéskövetéssel), kép jelölőpontokkal,
 * görgethető kép (hosszú képernyőkép keretben), grafikon (szerveren rajzolt SVG), lapozó 3D körhinta
 * és rajzolódó SVG. Saját tervezésű elemek; JavaScript nélkül is olvashatók, a viselkedés a theme.js
 * FlowExtra részéből jön.
 */
final class FancyBlocks
{
    private static int $seq = 0;

    /** A grafikon alapszínei rögzített sorrendben (színtévesztőknél is jól elkülönülnek). */
    public const CHART_COLORS = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];

    /** Az SVG-rajz megengedett elemei és attribútumai (minden más eldobva: nincs szkript, hivatkozás, stílus). */
    private const SVG_TAGS = [
        'path' => ['d'], 'polyline' => ['points'], 'polygon' => ['points'], 'line' => ['x1', 'y1', 'x2', 'y2'],
        'circle' => ['cx', 'cy', 'r'], 'ellipse' => ['cx', 'cy', 'rx', 'ry'], 'rect' => ['x', 'y', 'width', 'height', 'rx', 'ry'],
    ];

    public function __construct(private readonly BlockRenderer $r) {}

    public function register(): void
    {
        $this->r->register('icards', fn(array $d): string => $this->cards($d));
        $this->r->register('promo', fn(array $d): string => $this->promo($d));
        $this->r->register('onepage', fn(array $d): string => $this->onePage($d));
        $this->r->register('hotspots', fn(array $d): string => $this->hotspots($d));
        $this->r->register('imgscroll', fn(array $d): string => $this->imageScroller($d));
        $this->r->register('chart', fn(array $d): string => $this->chart($d));
        $this->r->register('flipcarousel', fn(array $d): string => $this->flipCarousel($d));
        $this->r->register('svgdraw', fn(array $d): string => $this->svgDraw($d));
    }

    private static function pick(array $d, string $k, array $ok): string
    {
        return in_array($d[$k] ?? null, $ok, true) ? (string)$d[$k] : (string)$ok[0];
    }

    private static function int(array $d, string $k, int $min, int $max, int $def): int
    {
        return isset($d[$k]) && is_numeric($d[$k]) ? max($min, min($max, (int)$d[$k])) : $def;
    }

    /** @return list<array<string,mixed>> */
    private static function items(array $d, int $max, string $key = 'items'): array
    {
        return array_slice(array_values(array_filter(is_array($d[$key] ?? null) ? $d[$key] : [], 'is_array')), 0, $max);
    }

    private function scoped(string $prefix, array $vars, string $extra = ''): string
    {
        return $this->r->scoped($prefix, $this->r->colorVars($vars) . $extra);
    }

    private static function str(array $a, string $k): string
    {
        return trim((string)($a[$k] ?? ''));
    }

    private static function img(string $src, string $alt, string $cls, bool $lazy = true): string
    {
        return '<img class="' . $cls . '" src="' . Escaper::url($src) . '" alt="' . Escaper::attr($alt) . '"' . ($lazy ? ' loading="lazy"' : '') . ' decoding="async">';
    }

    /** Horgony (elem azonosítója) a megengedett karakterekből: betűvel kezdődik, kisbetű, szám, - és _. */
    public static function anchor(string $s): string
    {
        $s = strtolower(strtr(trim($s), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ö' => 'o', 'ő' => 'o', 'ú' => 'u', 'ü' => 'u', 'ű' => 'u',
            'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ö' => 'o', 'Ő' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ű' => 'u', '#' => '']));
        $s = trim((string)preg_replace('/[^a-z0-9_-]+/', '-', $s), '-');
        return preg_match('/^[a-z][a-z0-9_-]{0,59}$/', $s) ? $s : '';
    }

    // ------------------------------------------------------------------ interaktív kártyák

    private function cards(array $d): string
    {
        $items = self::items($d, 12);
        if (!$items) return '';
        $mode = self::pick($d, 'mode', ['expand', 'cover']);
        $uid = 'ic' . (++self::$seq);
        $more = self::str($d, 'more') !== '' ? self::str($d, 'more') : 'Részletek';
        $cells = '';
        foreach ($items as $i => $it) {
            $title = self::str($it, 'title');
            $src = BlockRenderer::safeImage((string)($it['image'] ?? ''));
            $icon = ($it['icon'] ?? '') !== '' ? Icons::svg((string)$it['icon'], 'b-ic-icon') : '';
            $text = self::str($it, 'text');
            $detail = self::str($it, 'detail');
            $pid = $uid . '-' . $i;
            $card = '<button type="button" class="b-ic-card" aria-expanded="false" aria-controls="' . $pid . '">'
                . ($src !== '' ? '<span class="b-ic-media">' . self::img($src, '', 'b-ic-img') . '</span>' : '')
                . '<span class="b-ic-body">' . $icon
                . ($title !== '' ? '<strong class="b-ic-title">' . Escaper::html($title) . '</strong>' : '')
                . ($text !== '' ? '<span class="b-ic-text">' . BlockRenderer::inline($text) . '</span>' : '')
                . '<span class="b-ic-more">' . Escaper::html($more) . ' <span aria-hidden="true">→</span></span></span></button>';
            $href = VisualBlocks::link((string)($it['href'] ?? ''));
            $btn = self::str($it, 'button');
            $panel = '<div class="b-ic-detail" id="' . $pid . '" role="region" aria-label="' . Escaper::attr($title) . '" hidden>'
                . '<button type="button" class="b-ic-close" aria-label="Bezárás">' . Icons::svg('x', 'b-ic-x') . '</button>'
                . ($src !== '' ? '<div class="b-ic-dmedia">' . self::img($src, $title, 'b-ic-dimg') . '</div>' : '')
                . '<div class="b-ic-dbody">' . ($title !== '' ? '<h3 class="b-ic-dtitle">' . Escaper::html($title) . '</h3>' : '')
                . '<div class="b-ic-drich b-rich"><p>' . BlockRenderer::inline($detail !== '' ? $detail : $text) . '</p></div>'
                . ($btn !== '' && $href !== '' ? '<a class="b-ic-btn" href="' . Escaper::attr($href) . '">' . Escaper::html($btn) . '</a>' : '')
                . '</div></div>';
            $cells .= '<li class="b-ic-item">' . $card . $panel . '</li>';
        }
        $cls = 'b-icards b-ic--' . $mode . ' b-ic-c' . self::pick($d, 'columns', ['3', '2', '4']) . ' b-ic-s-' . self::pick($d, 'style', ['card', 'flat', 'overlay'])
            . ' b-ic-r-' . self::pick($d, 'ratio', ['landscape', 'square', 'portrait'])
            . $this->scoped('s-ic', ['--ic-ac' => (string)($d['accent'] ?? ''), '--ic-bg' => (string)($d['bg'] ?? ''), '--ic-fg' => (string)($d['fg'] ?? '')],
                '--ic-rad:' . self::int($d, 'radius', 0, 40, 16) . 'px;');
        return '<div class="' . $cls . '" data-icards><ul class="b-ic-grid">' . $cells . '</ul></div>';
    }

    // ------------------------------------------------------------------ promóciós kép

    private function promo(array $d): string
    {
        $src = BlockRenderer::safeImage((string)($d['image'] ?? ''));
        $title = self::str($d, 'title');
        if ($src === '' && $title === '') return '';
        $sub = self::str($d, 'subtitle');
        $text = self::str($d, 'text');
        $btn = self::str($d, 'button');
        $href = VisualBlocks::link((string)($d['href'] ?? ''));
        $body = '<span class="b-pr-body">'
            . ($sub !== '' ? '<span class="b-pr-sub">' . Escaper::html($sub) . '</span>' : '')
            . ($title !== '' ? '<strong class="b-pr-title">' . Escaper::html($title) . '</strong>' : '')
            . ($text !== '' ? '<span class="b-pr-text">' . BlockRenderer::inline($text) . '</span>' : '')
            . ($btn !== '' ? '<span class="b-pr-btn">' . Escaper::html($btn) . '</span>' : '') . '</span>';
        $inner = ($src !== '' ? self::img($src, self::str($d, 'alt'), 'b-pr-img') : '')
            . '<span class="b-pr-ov" aria-hidden="true"></span><span class="b-pr-frame" aria-hidden="true"></span>' . $body;
        $cls = 'b-promo b-pr--' . self::pick($d, 'effect', ['rise', 'frame', 'shine', 'curtain', 'corner', 'zoom', 'split'])
            . ' b-pr-h-' . self::pick($d, 'height', ['m', 's', 'l']) . ' b-pr-al-' . self::pick($d, 'align', ['center', 'left'])
            . $this->scoped('s-pr', ['--pr-ov' => (string)($d['overlay'] ?? ''), '--pr-fg' => (string)($d['fg'] ?? ''), '--pr-ac' => (string)($d['accent'] ?? '')],
                '--pr-rad:' . self::int($d, 'radius', 0, 40, 16) . 'px;');
        return $href !== ''
            ? '<a class="' . $cls . '" href="' . Escaper::attr($href) . '">' . $inner . '</a>'
            : '<div class="' . $cls . '" tabindex="0">' . $inner . '</div>';
    }

    // ------------------------------------------------------------------ egyoldalas navigáció

    private function onePage(array $d): string
    {
        $style = self::pick($d, 'style', ['dots', 'lines', 'numbers', 'icons']);
        $links = '';
        if (self::pick($d, 'mode', ['auto', 'manual']) === 'manual') {
            foreach (self::items($d, 12) as $i => $it) {
                $id = self::anchor((string)($it['target'] ?? ''));
                if ($id === '') continue;
                $label = self::str($it, 'label') !== '' ? self::str($it, 'label') : $id;
                $mark = match ($style) {
                    'numbers' => '<span class="b-op-num">' . sprintf('%02d', $i + 1) . '</span>',
                    'icons' => ($it['icon'] ?? '') !== '' ? Icons::svg((string)$it['icon'], 'b-op-ic') : '<span class="b-op-dot"></span>',
                    default => '<span class="b-op-dot"></span>',
                };
                $links .= '<li><a class="b-op-link" href="#' . $id . '"><span class="b-op-mark" aria-hidden="true">' . $mark . '</span><span class="b-op-label">' . Escaper::html($label) . '</span></a></li>';
            }
            if ($links === '') return '';
        }
        $cls = 'b-onep b-op--' . $style . ' b-op-p-' . self::pick($d, 'pos', ['right', 'left', 'bottom']) . ' b-op-l-' . self::pick($d, 'labels', ['hover', 'always', 'none'])
            . (!empty($d['mobile']) ? ' b-op-mob' : '') . (!empty($d['panel']) ? ' b-op-panel' : '')
            . $this->scoped('s-op', ['--op-ac' => (string)($d['accent'] ?? ''), '--op-bg' => (string)($d['bg'] ?? ''), '--op-fg' => (string)($d['fg'] ?? '')]);
        return '<nav class="' . $cls . '" data-onepage data-offset="' . self::int($d, 'offset', 0, 300, 80) . '"' . ($links === '' ? ' data-auto' : '')
            . ' aria-label="' . Escaper::attr(self::str($d, 'label') !== '' ? self::str($d, 'label') : 'Az oldal szakaszai') . '"><ul class="b-op-list">' . $links . '</ul></nav>';
    }

    // ------------------------------------------------------------------ kép jelölőpontokkal

    private function hotspots(array $d): string
    {
        $src = BlockRenderer::safeImage((string)($d['image'] ?? ''));
        if ($src === '') return '';
        $uid = 'hot' . (++self::$seq);
        $marker = self::pick($d, 'marker', ['pulse', 'dot', 'number', 'icon', 'plus']);
        $placeOpt = self::pick($d, 'place', ['auto', 'top', 'bottom', 'left', 'right']);
        $spots = '';
        foreach (self::items($d, 30) as $i => $it) {
            $x = self::int($it, 'x', 0, 100, 50);
            $y = self::int($it, 'y', 0, 100, 50);
            $title = self::str($it, 'title');
            $text = self::str($it, 'text');
            $href = VisualBlocks::link((string)($it['href'] ?? ''));
            $place = $placeOpt !== 'auto' ? $placeOpt : ($x > 68 ? 'left' : ($x < 32 ? 'right' : ($y < 34 ? 'bottom' : 'top')));
            $inner = match ($marker) {
                'number' => '<span class="b-hot-n">' . ($i + 1) . '</span>',
                'icon' => Icons::svg(($it['icon'] ?? '') !== '' ? (string)$it['icon'] : 'plus', 'b-hot-ic'),
                'plus' => Icons::svg('plus', 'b-hot-ic'),
                default => '',
            };
            $tid = $uid . '-' . $i;
            $tip = $title !== '' || $text !== ''
                ? '<span class="b-hot-tip b-hot-t-' . $place . '" id="' . $tid . '" role="tooltip">'
                  . ($title !== '' ? '<strong class="b-hot-title">' . Escaper::html($title) . '</strong>' : '')
                  . ($text !== '' ? '<span class="b-hot-text">' . BlockRenderer::inline($text) . '</span>' : '')
                  . ($href !== '' ? '<a class="b-hot-link" href="' . Escaper::attr($href) . '">Tovább →</a>' : '') . '</span>' : '';
            $label = $title !== '' ? $title : ($i + 1) . '. pont';
            $spots .= '<span class="b-hot-spot' . $this->scoped('s-hp', ['--hot-c' => (string)($it['color'] ?? '')], '--x:' . $x . '%;--y:' . $y . '%;') . '">'
                . '<button type="button" class="b-hot-pin" aria-label="' . Escaper::attr($label) . '"' . ($tip !== '' ? ' aria-describedby="' . $tid . '" aria-expanded="false"' : '') . '>' . $inner . '</button>'
                . $tip . '</span>';
        }
        $cap = self::str($d, 'caption');
        $cls = 'b-hots b-hot--' . $marker . ' b-hot-tr-' . self::pick($d, 'trigger', ['hover', 'click', 'always']) . ' b-hot-s-' . self::pick($d, 'size', ['m', 's', 'l'])
            . $this->scoped('s-hot', ['--hot-ac' => (string)($d['accent'] ?? ''), '--hot-bg' => (string)($d['bg'] ?? ''), '--hot-fg' => (string)($d['fg'] ?? '')],
                '--hot-rad:' . self::int($d, 'radius', 0, 40, 12) . 'px;');
        return '<figure class="' . $cls . '" data-hots><div class="b-hot-stage">' . self::img($src, self::str($d, 'alt'), 'b-hot-img') . $spots . '</div>'
            . ($cap !== '' ? '<figcaption class="b-hot-cap">' . Escaper::html($cap) . '</figcaption>' : '') . '</figure>';
    }

    // ------------------------------------------------------------------ görgethető kép

    private function imageScroller(array $d): string
    {
        $src = BlockRenderer::safeImage((string)($d['image'] ?? ''));
        if ($src === '') return '';
        $mode = self::pick($d, 'mode', ['hover', 'auto', 'manual']);
        $frame = self::pick($d, 'frame', ['browser', 'none', 'phone', 'laptop']);
        $hint = self::str($d, 'hint');
        $href = VisualBlocks::link((string)($d['href'] ?? ''));
        $bar = $frame === 'browser' ? '<span class="b-is-bar" aria-hidden="true"><i></i><i></i><i></i>'
            . (self::str($d, 'url') !== '' ? '<span class="b-is-url">' . Escaper::html(self::str($d, 'url')) . '</span>' : '') . '</span>' : '';
        $view = '<span class="b-is-view"' . ($mode === 'manual' ? ' tabindex="0"' : '') . '>' . self::img($src, self::str($d, 'alt'), 'b-is-img')
            . ($hint !== '' && $mode === 'hover' ? '<span class="b-is-hint">' . Escaper::html($hint) . '</span>' : '') . '</span>';
        $inner = '<span class="b-is-frame">' . $bar . $view . '</span>';
        $cap = self::str($d, 'caption');
        $cls = 'b-iscr b-is--' . $mode . ' b-is-d-' . self::pick($d, 'dir', ['v', 'h']) . ' b-is-f-' . $frame . ' b-is-h-' . self::pick($d, 'height', ['m', 's', 'l', 'xl'])
            . ' b-is-al-' . self::pick($d, 'align', ['center', 'left', 'right']) . (!empty($d['shadow']) ? ' b-is-shadow' : '')
            . $this->scoped('s-is', ['--is-fr' => (string)($d['bg'] ?? ''), '--is-ac' => (string)($d['accent'] ?? '')],
                '--is-t:' . self::int($d, 'speed', 1, 30, 6) . 's;--is-rad:' . self::int($d, 'radius', 0, 40, 12) . 'px;');
        return '<figure class="' . $cls . '">' . ($href !== '' ? '<a class="b-is-link" href="' . Escaper::attr($href) . '">' . $inner . '</a>' : $inner)
            . ($cap !== '' ? '<figcaption class="b-is-cap">' . Escaper::html($cap) . '</figcaption>' : '') . '</figure>';
    }

    // ------------------------------------------------------------------ grafikon

    /** Értéklista: pontosvesszővel tagolva (ekkor a vessző tizedesjel), különben vesszővel vagy szóközzel. @return list<string> */
    public static function splitList(string $s): array
    {
        $s = trim($s);
        if ($s === '') return [];
        $parts = str_contains($s, ';') || str_contains($s, "\n") ? preg_split('/[;\n]/', $s) : explode(',', $s);
        return array_map('trim', $parts ?: []);
    }

    /** @return list<float|null> */
    public static function numbers(string $s): array
    {
        $semi = str_contains($s, ';') || str_contains($s, "\n");
        $out = [];
        foreach (self::splitList($s) as $p) {
            $p = str_replace([' ', "\u{00a0}"], '', $p);
            if ($semi) $p = str_replace(',', '.', $p);
            $out[] = is_numeric($p) ? (float)$p : null;
        }
        return $out;
    }

    /** Kerek beosztás: [alsó, felső, lépés]. @return array{0:float,1:float,2:float} */
    public static function niceScale(float $min, float $max, int $ticks = 5): array
    {
        if ($max <= $min) $max = $min + 1;
        $raw = ($max - $min) / max(1, $ticks - 1);
        $mag = 10 ** floor(log10($raw));
        $step = $mag * (($raw / $mag) <= 1 ? 1 : (($raw / $mag) <= 2 ? 2 : (($raw / $mag) <= 2.5 ? 2.5 : (($raw / $mag) <= 5 ? 5 : 10))));
        return [floor($min / $step) * $step, ceil($max / $step) * $step, $step];
    }

    private static function fmt(float $v, string $pre, string $suf): string
    {
        $dec = abs($v - round($v)) < 1e-9 ? 0 : (abs($v * 10 - round($v * 10)) < 1e-9 ? 1 : 2);
        return $pre . number_format($v, $dec, ',', "\u{00a0}") . $suf;
    }

    private static function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }

    /** Oszlop, amelynek csak az adatvége lekerekített (az alapvonalon egyenes). */
    private static function barPath(float $x, float $y, float $w, float $h, bool $horiz, bool $neg): string
    {
        $r = min(4.0, ($horiz ? $h : $w) / 2, ($horiz ? $w : $h));
        $n = [self::class, 'n'];
        if (!$horiz) {
            if ($neg) return 'M' . $n($x) . ' ' . $n($y) . 'H' . $n($x + $w) . 'V' . $n($y + $h - $r) . 'Q' . $n($x + $w) . ' ' . $n($y + $h) . ' ' . $n($x + $w - $r) . ' ' . $n($y + $h)
                . 'H' . $n($x + $r) . 'Q' . $n($x) . ' ' . $n($y + $h) . ' ' . $n($x) . ' ' . $n($y + $h - $r) . 'Z';
            return 'M' . $n($x) . ' ' . $n($y + $h) . 'V' . $n($y + $r) . 'Q' . $n($x) . ' ' . $n($y) . ' ' . $n($x + $r) . ' ' . $n($y)
                . 'H' . $n($x + $w - $r) . 'Q' . $n($x + $w) . ' ' . $n($y) . ' ' . $n($x + $w) . ' ' . $n($y + $r) . 'V' . $n($y + $h) . 'Z';
        }
        if ($neg) return 'M' . $n($x + $w) . ' ' . $n($y) . 'H' . $n($x + $r) . 'Q' . $n($x) . ' ' . $n($y) . ' ' . $n($x) . ' ' . $n($y + $r)
            . 'V' . $n($y + $h - $r) . 'Q' . $n($x) . ' ' . $n($y + $h) . ' ' . $n($x + $r) . ' ' . $n($y + $h) . 'H' . $n($x + $w) . 'Z';
        return 'M' . $n($x) . ' ' . $n($y) . 'H' . $n($x + $w - $r) . 'Q' . $n($x + $w) . ' ' . $n($y) . ' ' . $n($x + $w) . ' ' . $n($y + $r)
            . 'V' . $n($y + $h - $r) . 'Q' . $n($x + $w) . ' ' . $n($y + $h) . ' ' . $n($x + $w - $r) . ' ' . $n($y + $h) . 'H' . $n($x) . 'Z';
    }

    /** @param list<array{0:float,1:float}> $pts */
    private static function linePath(array $pts, bool $smooth): string
    {
        $n = [self::class, 'n'];
        $d = 'M' . $n($pts[0][0]) . ' ' . $n($pts[0][1]);
        $c = count($pts);
        for ($i = 1; $i < $c; $i++) {
            if (!$smooth) { $d .= 'L' . $n($pts[$i][0]) . ' ' . $n($pts[$i][1]); continue; }
            $p0 = $pts[max(0, $i - 2)]; $p1 = $pts[$i - 1]; $p2 = $pts[$i]; $p3 = $pts[min($c - 1, $i + 1)];
            $d .= 'C' . $n($p1[0] + ($p2[0] - $p0[0]) / 6) . ' ' . $n($p1[1] + ($p2[1] - $p0[1]) / 6) . ' '
                . $n($p2[0] - ($p3[0] - $p1[0]) / 6) . ' ' . $n($p2[1] - ($p3[1] - $p1[1]) / 6) . ' ' . $n($p2[0]) . ' ' . $n($p2[1]);
        }
        return $d;
    }

    private function chart(array $d): string
    {
        $type = self::pick($d, 'type', ['bar', 'hbar', 'line', 'area', 'pie', 'doughnut']);
        $labels = array_map(static fn(string $s): string => mb_substr($s, 0, 40), array_slice(self::splitList((string)($d['labels'] ?? '')), 0, 40));
        $series = [];
        foreach (self::items($d, 8) as $i => $it) {
            $vals = self::numbers((string)($it['values'] ?? ''));
            if (!array_filter($vals, static fn($v) => $v !== null)) continue;
            $c = (string)($it['color'] ?? '');
            $series[] = ['name' => mb_substr(self::str($it, 'name'), 0, 60), 'vals' => $vals,
                'color' => preg_match('/^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/i', $c) ? strtolower($c) : self::CHART_COLORS[count($series) % 8]];
        }
        if (!$series) return '';
        $pie = in_array($type, ['pie', 'doughnut'], true);
        if ($pie) $series = [$series[0]];
        $n = max(count($labels), ...array_map(static fn($s) => count($s['vals']), $series));
        $n = min($n, 40);
        for ($i = count($labels); $i < $n; $i++) $labels[] = (string)($i + 1);
        $pre = mb_substr(self::str($d, 'prefix'), 0, 12);
        $suf = mb_substr((string)($d['suffix'] ?? ''), 0, 12);
        $h = ['s' => 240, 'm' => 320, 'l' => 420][self::pick($d, 'height', ['m', 's', 'l'])];
        $title = self::str($d, 'title');
        $showVals = !empty($d['values']);
        $marks = '';
        $axis = '';
        $legend = [];
        $W = 640;

        if ($pie) {
            $s = $series[0];
            $vals = array_map(static fn($v) => max(0.0, (float)$v), array_slice(array_pad($s['vals'], $n, 0.0), 0, $n));
            $sum = array_sum($vals);
            if ($sum <= 0) return '';
            $W = $h; $cx = $h / 2; $cy = $h / 2; $R = $h / 2 - 8; $r0 = $type === 'doughnut' ? $R * 0.58 : 0.0;
            $a = -M_PI / 2;
            foreach ($vals as $i => $v) {
                if ($v <= 0) continue;
                $col = self::CHART_COLORS[$i % 8];
                $sweep = $v / $sum * 2 * M_PI;
                $a2 = $a + $sweep;
                $big = $sweep > M_PI ? 1 : 0;
                $p = static fn(float $rr, float $ang): string => self::n($cx + $rr * cos($ang)) . ' ' . self::n($cy + $rr * sin($ang));
                if ($sweep >= 2 * M_PI - 1e-6) {
                    $path = $r0 > 0 ? 'M' . $p($R, 0) . 'A' . self::n($R) . ' ' . self::n($R) . ' 0 1 1 ' . $p($R, M_PI) . 'A' . self::n($R) . ' ' . self::n($R) . ' 0 1 1 ' . $p($R, 0)
                        . 'M' . $p($r0, 0) . 'A' . self::n($r0) . ' ' . self::n($r0) . ' 0 1 0 ' . $p($r0, M_PI) . 'A' . self::n($r0) . ' ' . self::n($r0) . ' 0 1 0 ' . $p($r0, 0) . 'Z'
                        : 'M' . $p($R, 0) . 'A' . self::n($R) . ' ' . self::n($R) . ' 0 1 1 ' . $p($R, M_PI) . 'A' . self::n($R) . ' ' . self::n($R) . ' 0 1 1 ' . $p($R, 0) . 'Z';
                } else {
                    $path = 'M' . $p($R, $a) . 'A' . self::n($R) . ' ' . self::n($R) . ' 0 ' . $big . ' 1 ' . $p($R, $a2)
                        . ($r0 > 0 ? 'L' . $p($r0, $a2) . 'A' . self::n($r0) . ' ' . self::n($r0) . ' 0 ' . $big . ' 0 ' . $p($r0, $a) . 'Z' : 'L' . self::n($cx) . ' ' . self::n($cy) . 'Z');
                }
                $pct = round($v / $sum * 100, 1);
                $tip = $labels[$i] . ': ' . self::fmt($v, $pre, $suf) . ' (' . number_format($pct, $pct == floor($pct) ? 0 : 1, ',', '') . '%)';
                $marks .= '<path class="b-ch-mark b-ch-slice" d="' . $path . '" fill="' . $col . '" data-tip="' . Escaper::attr($tip) . '" tabindex="0"><title>' . Escaper::html($tip) . '</title></path>';
                if ($showVals && $sweep > 0.3) {
                    $mid = ($a + $a2) / 2; $lr = $r0 > 0 ? ($R + $r0) / 2 : $R * 0.62;
                    $marks .= '<text class="b-ch-plabel" x="' . self::n($cx + $lr * cos($mid)) . '" y="' . self::n($cy + $lr * sin($mid)) . '" text-anchor="middle" dominant-baseline="middle">'
                        . number_format($pct, 0, ',', '') . '%</text>';
                }
                $legend[] = [$col, $labels[$i]];
                $a = $a2;
            }
            if ($r0 > 0 && self::str($d, 'center') !== '') {
                $axis .= '<text class="b-ch-center" x="' . self::n($cx) . '" y="' . self::n($cy) . '" text-anchor="middle" dominant-baseline="middle">' . Escaper::html(self::str($d, 'center')) . '</text>';
            }
        } else {
            $all = [];
            foreach ($series as $s) foreach ($s['vals'] as $v) if ($v !== null) $all[] = $v;
            [$lo, $hi, $step] = self::niceScale(min(0.0, ...$all), max(0.0, ...$all));
            $horiz = $type === 'hbar';
            $lw = 0;
            if ($horiz) { foreach ($labels as $l) $lw = max($lw, mb_strlen($l)); }
            // a feliratok szélessége: keskeny helyen a betű 1,6-szorosára nő (theme.js), ezért bővebb hely
            $padL = $horiz ? min(200, 14 + $lw * 9) : 16 + max(mb_strlen(self::fmt($hi, $pre, $suf)), mb_strlen(self::fmt($lo, $pre, $suf))) * 9;
            $padR = 16; $padT = $showVals ? 26 : 14; $padB = $horiz ? 32 : 40;
            $pw = $W - $padL - $padR; $ph = $h - $padT - $padB;
            $vx = static fn(float $v): float => $padL + ($v - $lo) / ($hi - $lo) * $pw;   // vízszintes oszlopok
            $vy = static fn(float $v): float => $padT + $ph - ($v - $lo) / ($hi - $lo) * $ph;
            $grid = !empty($d['grid']);
            for ($t = $lo; $t <= $hi + $step / 2; $t += $step) {
                $txt = Escaper::html(self::fmt($t, $pre, $suf));
                if ($horiz) {
                    $x = $vx($t);
                    if ($grid || abs($t) < 1e-9) $axis .= '<line class="b-ch-grid' . (abs($t) < 1e-9 ? ' b-ch-base' : '') . '" x1="' . self::n($x) . '" x2="' . self::n($x) . '" y1="' . $padT . '" y2="' . self::n($padT + $ph) . '"/>';
                    $axis .= '<text class="b-ch-tick" x="' . self::n($x) . '" y="' . self::n($h - 8) . '" text-anchor="middle">' . $txt . '</text>';
                } else {
                    $y = $vy($t);
                    if ($grid || abs($t) < 1e-9) $axis .= '<line class="b-ch-grid' . (abs($t) < 1e-9 ? ' b-ch-base' : '') . '" x1="' . self::n($padL) . '" x2="' . self::n($W - $padR) . '" y1="' . self::n($y) . '" y2="' . self::n($y) . '"/>';
                    $axis .= '<text class="b-ch-tick" x="' . self::n($padL - 8) . '" y="' . self::n($y) . '" text-anchor="end" dominant-baseline="middle">' . $txt . '</text>';
                }
            }
            $band = ($horiz ? $ph : $pw) / $n;
            $every = (int)max(1, ceil($n / ($horiz ? 40 : 12)));
            foreach ($labels as $i => $l) {
                if ($i % $every) continue;
                $txt = Escaper::html($l);
                $axis .= $horiz
                    ? '<text class="b-ch-cat" x="' . self::n($padL - 8) . '" y="' . self::n($padT + $band * ($i + .5)) . '" text-anchor="end" dominant-baseline="middle">' . $txt . '</text>'
                    : '<text class="b-ch-cat" x="' . self::n($padL + $band * ($i + .5)) . '" y="' . self::n($h - 14) . '" text-anchor="middle">' . $txt . '</text>';
            }
            $multi = count($series) > 1;
            if (in_array($type, ['bar', 'hbar'], true)) {
                $k = count($series);
                $gw = $band * 0.72; $bw = max(2.0, ($gw - 2 * ($k - 1)) / $k);
                foreach ($series as $si => $s) {
                    foreach (array_slice($s['vals'], 0, $n) as $i => $v) {
                        if ($v === null) continue;
                        $off = $band * $i + ($band - $gw) / 2 + $si * ($bw + 2);
                        $tip = $labels[$i] . ($multi && $s['name'] !== '' ? ' · ' . $s['name'] : '') . ': ' . self::fmt($v, $pre, $suf);
                        if ($horiz) {
                            $x0 = $vx(0.0); $x1 = $vx($v);
                            $path = self::barPath(min($x0, $x1), $padT + $off, max(0.5, abs($x1 - $x0)), $bw, true, $v < 0);
                            $lab = $showVals ? '<text class="b-ch-val" x="' . self::n($v < 0 ? $x1 - 4 : $x1 + 4) . '" y="' . self::n($padT + $off + $bw / 2) . '" text-anchor="' . ($v < 0 ? 'end' : 'start') . '" dominant-baseline="middle">' . Escaper::html(self::fmt($v, $pre, $suf)) . '</text>' : '';
                        } else {
                            $y0 = $vy(0.0); $y1 = $vy($v);
                            $path = self::barPath($padL + $off, min($y0, $y1), $bw, max(0.5, abs($y1 - $y0)), false, $v < 0);
                            $lab = $showVals ? '<text class="b-ch-val" x="' . self::n($padL + $off + $bw / 2) . '" y="' . self::n($v < 0 ? $y1 + 14 : $y1 - 6) . '" text-anchor="middle">' . Escaper::html(self::fmt($v, $pre, $suf)) . '</text>' : '';
                        }
                        $marks .= '<path class="b-ch-mark b-ch-bar' . ($v < 0 ? ' is-neg' : '') . '" d="' . $path . '" fill="' . $s['color'] . '" data-tip="' . Escaper::attr($tip) . '" tabindex="0"><title>' . Escaper::html($tip) . '</title></path>' . $lab;
                    }
                }
            } else {
                $smooth = !empty($d['smooth']);
                foreach ($series as $si => $s) {
                    $pts = [];
                    $dots = '';
                    foreach (array_slice($s['vals'], 0, $n) as $i => $v) {
                        if ($v === null) continue;
                        $x = $padL + $band * ($i + .5); $y = $vy($v);
                        $pts[] = [$x, $y];
                        $tip = $labels[$i] . ($multi && $s['name'] !== '' ? ' · ' . $s['name'] : '') . ': ' . self::fmt($v, $pre, $suf);
                        $dots .= '<circle class="b-ch-mark b-ch-dot" cx="' . self::n($x) . '" cy="' . self::n($y) . '" r="4.5" fill="' . $s['color'] . '" data-tip="' . Escaper::attr($tip) . '" tabindex="0"><title>' . Escaper::html($tip) . '</title></circle>';
                        if ($showVals) $dots .= '<text class="b-ch-val" x="' . self::n($x) . '" y="' . self::n($y - 10) . '" text-anchor="middle">' . Escaper::html(self::fmt($v, $pre, $suf)) . '</text>';
                    }
                    if (!$pts) continue;
                    $line = self::linePath($pts, $smooth);
                    if ($type === 'area') {
                        $base = self::n($vy(max($lo, 0.0)));
                        $marks .= '<path class="b-ch-area" d="' . $line . 'L' . self::n(end($pts)[0]) . ' ' . $base . 'L' . self::n($pts[0][0]) . ' ' . $base . 'Z" fill="' . $s['color'] . '" fill-opacity="' . ($multi ? '.14' : '.2') . '"/>';
                    }
                    $marks .= '<path class="b-ch-line" d="' . $line . '" stroke="' . $s['color'] . '" pathLength="1"/>' . '<g class="b-ch-dots">' . $dots . '</g>';
                }
            }
            if ($multi) foreach ($series as $i => $s) $legend[] = [$s['color'], $s['name'] !== '' ? $s['name'] : ($i + 1) . '. adatsor'];
        }

        // táblázatos nézet a felolvasóknak (és JavaScript / SVG nélkül)
        $tbl = '<table class="b-ch-table"><caption>' . Escaper::html($title !== '' ? $title : 'Grafikon adatai') . '</caption><thead><tr><th scope="col"></th>';
        foreach ($series as $i => $s) $tbl .= '<th scope="col">' . Escaper::html($s['name'] !== '' ? $s['name'] : ($i + 1) . '. adatsor') . '</th>';
        $tbl .= '</tr></thead><tbody>';
        foreach ($labels as $i => $l) {
            $tbl .= '<tr><th scope="row">' . Escaper::html($l) . '</th>';
            foreach ($series as $s) $tbl .= '<td>' . (isset($s['vals'][$i]) && $s['vals'][$i] !== null ? Escaper::html(self::fmt((float)$s['vals'][$i], $pre, $suf)) : '–') . '</td>';
            $tbl .= '</tr>';
        }
        $tbl .= '</tbody></table>';
        $leg = '';
        if ($legend && !empty($d['legend'])) {
            $leg = '<ul class="b-ch-legend">';
            foreach ($legend as [$c, $l]) $leg .= '<li><svg class="b-ch-sw" viewBox="0 0 12 12" aria-hidden="true"><rect width="12" height="12" rx="3" fill="' . $c . '"/></svg>' . Escaper::html($l) . '</li>';
            $leg .= '</ul>';
        }
        $cls = 'b-chart b-ch--' . $type . (!empty($d['animate']) ? ' b-ch-anim' : '') . ' b-ch-lg-' . self::pick($d, 'legendPos', ['bottom', 'top', 'right'])
            . $this->scoped('s-ch', ['--ch-fg' => (string)($d['fg'] ?? ''), '--ch-grid' => (string)($d['line'] ?? ''), '--ch-bg' => (string)($d['bg'] ?? '')]);
        $desc = self::str($d, 'desc');
        return '<figure class="' . $cls . '" data-chart>'
            . ($title !== '' ? '<figcaption class="b-ch-title">' . Escaper::html($title) . ($desc !== '' ? '<small>' . Escaper::html($desc) . '</small>' : '') . '</figcaption>' : '')
            . '<div class="b-ch-wrap">' . $leg . '<div class="b-ch-plot"><svg class="b-ch-svg" viewBox="0 0 ' . self::n($W) . ' ' . $h . '" role="img" aria-label="' . Escaper::attr($title !== '' ? $title : 'Grafikon') . '"'
            . ($pie ? ' data-pie' : '') . '>' . $axis . $marks . '</svg><div class="b-ch-tip" hidden></div></div></div>' . $tbl . '</figure>';
    }

    // ------------------------------------------------------------------ lapozó 3D körhinta

    private function flipCarousel(array $d): string
    {
        $items = [];
        foreach (self::items($d, 16) as $it) if (BlockRenderer::safeImage((string)($it['image'] ?? '')) !== '') $items[] = $it;
        if (!$items) return '';
        $start = min(count($items), self::int($d, 'start', 1, 16, 1)) - 1;
        $slides = '';
        foreach ($items as $i => $it) {
            $src = BlockRenderer::safeImage((string)$it['image']);
            $title = self::str($it, 'title');
            $text = self::str($it, 'text');
            $href = VisualBlocks::link((string)($it['href'] ?? ''));
            $cap = $title !== '' || $text !== ''
                ? '<span class="b-fc-cap">' . ($title !== '' ? '<strong>' . Escaper::html($title) . '</strong>' : '') . ($text !== '' ? '<span>' . BlockRenderer::inline($text) . '</span>' : '') . '</span>' : '';
            $media = self::img($src, $title, 'b-fc-img', $i !== $start) . $cap;
            $slides .= '<li class="b-fc-item' . ($i === $start ? ' is-active' : '') . '" data-i="' . $i . '" aria-roledescription="dia" aria-label="' . ($i + 1) . ' / ' . count($items) . '">'
                . ($href !== '' ? '<a class="b-fc-card" href="' . Escaper::attr($href) . '">' . $media . '</a>' : '<span class="b-fc-card">' . $media . '</span>') . '</li>';
        }
        $nav = !empty($d['arrows'])
            ? '<button type="button" class="b-fc-arrow b-fc-prev" aria-label="Előző" hidden>' . Icons::svg('chevron-left', 'b-fc-ic') . '</button>'
              . '<button type="button" class="b-fc-arrow b-fc-next" aria-label="Következő" hidden>' . Icons::svg('chevron-right', 'b-fc-ic') . '</button>' : '';
        $cls = 'b-flipc b-fc--' . self::pick($d, 'style', ['coverflow', 'stack', 'flat']) . ' b-fc-r-' . self::pick($d, 'ratio', ['portrait', 'square', 'landscape'])
            . ' b-fc-s-' . self::pick($d, 'size', ['m', 's', 'l']) . ' b-fc-cap-' . self::pick($d, 'captions', ['active', 'all', 'none'])
            . (!empty($d['reflect']) ? ' b-fc-reflect' : '')
            . $this->scoped('s-fc', ['--fc-ac' => (string)($d['accent'] ?? ''), '--fc-bg' => (string)($d['bg'] ?? ''), '--fc-fg' => (string)($d['fg'] ?? '')],
                '--fc-rad:' . self::int($d, 'radius', 0, 40, 14) . 'px;');
        return '<div class="' . $cls . '" data-flipc data-start="' . $start . '"' . (!empty($d['loop']) ? ' data-loop' : '')
            . (!empty($d['autoplay']) ? ' data-auto="' . self::int($d, 'interval', 2, 20, 4) . '"' : '') . ' role="region" aria-roledescription="körhinta" aria-label="'
            . Escaper::attr(self::str($d, 'label') !== '' ? self::str($d, 'label') : 'Képek') . '">'
            . '<div class="b-fc-stage" tabindex="0"><ul class="b-fc-list">' . $slides . '</ul>' . $nav . '</div>'
            . (!empty($d['dots']) ? '<div class="b-fc-dots" hidden></div>' : '') . '</div>';
    }

    // ------------------------------------------------------------------ rajzolódó SVG

    /**
     * Beillesztett SVG-kódból vagy útvonal-adatból biztonságos alakzatok (csak a megengedett elemek és számszerű
     * attribútumok; minden más eldobva). @return array{0:string,1:string} [belső SVG, viewBox]
     */
    public static function svgShapes(string $src): array
    {
        $src = trim($src);
        if ($src === '') return ['', ''];
        $num = '-?(?:\d+\.?\d*|\.\d+)(?:e-?\d+)?';
        if (!str_contains($src, '<')) { // csak útvonal-adat (d)
            return preg_match('/^[MmLlHhVvCcSsQqTtAaZz0-9eE.,\s+-]+$/', $src) && preg_match('/^\s*[Mm]/', $src)
                ? ['<path pathLength="1" d="' . Escaper::attr(preg_replace('/\s+/', ' ', $src)) . '"/>', ''] : ['', ''];
        }
        $vb = '';
        if (preg_match('/<svg\b[^>]*\bviewBox\s*=\s*["\']\s*(' . $num . ')[\s,]+(' . $num . ')[\s,]+(' . $num . ')[\s,]+(' . $num . ')\s*["\']/i', $src, $m)) {
            $vb = "{$m[1]} {$m[2]} {$m[3]} {$m[4]}";
        }
        $out = '';
        $count = 0;
        preg_match_all('/<(path|polyline|polygon|line|circle|ellipse|rect)\b([^>]*)>/i', $src, $els, PREG_SET_ORDER);
        foreach ($els as $el) {
            $tag = strtolower($el[1]);
            $attrs = '';
            foreach (self::SVG_TAGS[$tag] as $a) {
                if (!preg_match('/\s' . $a . '\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $el[2], $am)) continue;
                $v = trim($am[3] ?? '') !== '' ? $am[3] : $am[2];
                $ok = $a === 'd' ? preg_match('/^[MmLlHhVvCcSsQqTtAaZz0-9eE.,\s+-]+$/', $v) : ($a === 'points' ? preg_match('/^[0-9eE.,\s+-]+$/', $v) : preg_match('/^' . $num . '%?$/', trim($v)));
                if ($ok) $attrs .= ' ' . $a . '="' . Escaper::attr(trim((string)preg_replace('/\s+/', ' ', $v))) . '"';
            }
            if ($attrs === '' || ($tag === 'path' && !str_contains($attrs, ' d='))) continue;
            $out .= '<' . $tag . ' pathLength="1"' . $attrs . '/>';
            if (++$count >= 300) break;
        }
        return [$out, $vb];
    }

    private function svgDraw(array $d): string
    {
        $source = self::pick($d, 'source', ['icon', 'code']);
        $vb = '0 0 24 24';
        if ($source === 'icon') {
            $inner = Icons::SET[(string)($d['icon'] ?? '')][1] ?? Icons::SET['star'][1];
            $inner = (string)preg_replace('/<(path|polyline|polygon|line|circle|ellipse|rect)\b/', '<$1 pathLength="1"', $inner);
        } else {
            [$inner, $v] = self::svgShapes((string)($d['code'] ?? ''));
            if ($inner === '') return '';
            if ($v !== '') $vb = $v;
            elseif (preg_match('/^\s*(-?[\d.]+)[\s,]+(-?[\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)\s*$/', (string)($d['viewBox'] ?? ''), $m)) $vb = "{$m[1]} {$m[2]} {$m[3]} {$m[4]}";
        }
        $size = self::int($d, 'size', 40, 1200, 220);
        $vbW = (float)(explode(' ', $vb)[2] ?? 24) ?: 24.0;
        // a vonalvastagság képpontban értendő: a nézőmező egységeire számolva
        $sw = self::n(max(0.01, self::int($d, 'width', 1, 30, 2) * $vbW / $size));
        $title = self::str($d, 'title');
        $cap = self::str($d, 'caption');
        $cls = 'b-svgd b-sd--' . self::pick($d, 'trigger', ['view', 'hover', 'scroll', 'loop']) . ' b-sd-al-' . self::pick($d, 'align', ['center', 'left', 'right'])
            . (!empty($d['fillAfter']) ? ' b-sd-fill' : '') . (!empty($d['stagger']) ? ' b-sd-stagger' : '')
            . $this->scoped('s-sd', ['--sd-c' => (string)($d['stroke'] ?? ''), '--sd-f' => (string)($d['fill'] ?? ''), '--sd-c2' => (string)($d['stroke2'] ?? '')],
                '--sd-t:' . self::int($d, 'duration', 1, 20, 3) . 's;--sd-sz:' . $size . 'px;--sd-w:' . $sw . ';');
        return '<figure class="' . $cls . '" data-svgd><svg class="b-sd-svg" viewBox="' . $vb . '" fill="none" stroke-linecap="round" stroke-linejoin="round"'
            . ($title !== '' ? ' role="img" aria-label="' . Escaper::attr($title) . '"' : ' aria-hidden="true"') . '>' . $inner . '</svg>'
            . ($cap !== '' ? '<figcaption class="b-sd-cap">' . Escaper::html($cap) . '</figcaption>' : '') . '</figure>';
    }
}
