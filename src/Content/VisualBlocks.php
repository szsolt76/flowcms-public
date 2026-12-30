<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Security\Escaper;

/**
 * Látványelemek (0.45): billenő kártya (3D döntés egérre, csillanással), kép-összehasonlító (előtte / utána)
 * és képes dobozok (rácsban, több elrendezéssel és rámutatási effekttel).
 * JavaScript nélkül is olvasható: a billenés és a csúszka csak kiegészítés.
 */
final class VisualBlocks
{
    public function __construct(private readonly BlockRenderer $r) {}

    public function register(): void
    {
        $this->r->register('tilt', fn(array $d): string => $this->tilt($d));
        $this->r->register('compare', fn(array $d): string => $this->compare($d));
        $this->r->register('imagebox', fn(array $d): string => $this->imageBox($d));
    }

    private static function pick(array $d, string $k, array $ok): string
    {
        return in_array($d[$k] ?? null, $ok, true) ? (string)$d[$k] : (string)$ok[0];
    }

    private static function int(array $d, string $k, int $min, int $max, int $def): int
    {
        return isset($d[$k]) && is_numeric($d[$k]) ? max($min, min($max, (int)$d[$k])) : $def;
    }

    public static function link(string $href): string
    {
        return preg_match('#^(/[A-Za-z0-9/_.~%\#?=&-]*|https?://[^\s<>"]+|\#[A-Za-z0-9_-]*|mailto:[^\s<>"]+|tel:[0-9+ ()-]+)$#', $href) ? $href : '';
    }

    // ------------------------------------------------------------------ billenő kártya

    private function tilt(array $d): string
    {
        $src = BlockRenderer::safeImage((string)($d['image'] ?? ''));
        $layout = self::pick($d, 'layout', ['overlay', 'card', 'plain']);
        $height = self::pick($d, 'height', ['m', 's', 'l', 'auto']);
        $align = self::pick($d, 'align', ['left', 'center']);
        $title = trim((string)($d['title'] ?? ''));
        $text = (string)($d['text'] ?? '');
        $btn = trim((string)($d['button'] ?? ''));
        $href = self::link((string)($d['href'] ?? ''));
        $vars = $this->r->colorVars(['--tb-ov' => (string)($d['overlay'] ?? ''), '--tb-fg' => (string)($d['fg'] ?? ''), '--tb-ac' => (string)($d['accent'] ?? ''), '--tb-bg' => (string)($d['bg'] ?? '')])
            . '--tb-r:' . self::int($d, 'radius', 0, 40, 16) . 'px;';
        $cls = "b-tilt b-tb--{$layout} b-tb-h-{$height} b-tb-a-{$align}" . (!empty($d['shadow']) ? ' b-tb-shadow' : '') . (!empty($d['float']) ? ' b-tb-float' : '')
            . $this->r->scoped('s-tb', $vars);
        $data = ' data-tilt="' . self::int($d, 'max', 2, 30, 12) . '" data-tilt-axis="' . self::pick($d, 'axis', ['both', 'x', 'y']) . '"'
            . ' data-tilt-scale="' . self::int($d, 'scale', 100, 115, 103) . '"'
            . (!empty($d['reverse']) ? ' data-tilt-reverse' : '') . (self::pick($d, 'listen', ['self', 'page']) === 'page' ? ' data-tilt-page' : '')
            . (!empty($d['glare']) ? ' data-tilt-glare="' . self::int($d, 'glareOpacity', 5, 80, 35) . '"' : '');
        $img = $src !== '' ? '<img class="b-tb-img" src="' . Escaper::url($src) . '" alt="' . Escaper::attr((string)($d['alt'] ?? '')) . '" loading="lazy" decoding="async">' : '<span class="b-tb-img is-empty" aria-hidden="true"></span>';
        $body = '';
        if ($layout !== 'plain' && ($title !== '' || $text !== '' || $btn !== '')) {
            $body = '<div class="b-tb-body">' . ($title !== '' ? '<h3 class="b-tb-title">' . Escaper::html($title) . '</h3>' : '')
                . ($text !== '' ? '<div class="b-tb-text">' . BlockRenderer::inline($text) . '</div>' : '')
                . ($btn !== '' && $href !== '' ? '<a class="b-tb-btn" href="' . Escaper::attr($href) . '">' . Escaper::html($btn) . ' <span aria-hidden="true">→</span></a>' : '')
                . '</div>';
        }
        // „plain” képnél a hivatkozás az egész kártyára kerül
        $inner = $img . $body . '<span class="b-tb-glare" aria-hidden="true"></span>';
        if ($layout === 'plain' && $href !== '') $inner = '<a class="b-tb-link" href="' . Escaper::attr($href) . '"' . ($title !== '' ? ' aria-label="' . Escaper::attr($title) . '"' : '') . '>' . $inner . '</a>';
        return '<div class="' . $cls . '"' . $data . '><div class="b-tb-card">' . $inner . '</div></div>';
    }

    // ------------------------------------------------------------------ kép-összehasonlító

    private function compare(array $d): string
    {
        $before = BlockRenderer::safeImage((string)($d['before'] ?? ''));
        $after = BlockRenderer::safeImage((string)($d['after'] ?? ''));
        if ($before === '' || $after === '') return '';
        $dir = self::pick($d, 'orientation', ['horizontal', 'vertical']);
        $move = self::pick($d, 'move', ['drag', 'hover']);
        $handle = self::pick($d, 'handle', ['circle', 'arrows', 'line']);
        $labels = self::pick($d, 'labels', ['always', 'hover', 'none']);
        $ratio = self::pick($d, 'ratio', ['auto', 'landscape', 'wide', 'square']);
        $start = self::int($d, 'start', 0, 100, 50);
        $bl = trim((string)($d['beforeLabel'] ?? ''));
        $al = trim((string)($d['afterLabel'] ?? ''));
        $vars = $this->r->colorVars(['--ic-line' => (string)($d['line'] ?? ''), '--ic-lbg' => (string)($d['labelBg'] ?? '')])
            . '--ic-pos:' . $start . '%;--ic-r:' . self::int($d, 'radius', 0, 40, 12) . 'px;';
        $cls = "b-compare b-ic--{$dir} b-ic-h-{$handle} b-ic-l-{$labels} b-ic-r-{$ratio}" . $this->r->scoped('s-ic', $vars);
        $lbl = static fn(string $t, string $c) => $t !== '' && $labels !== 'none' ? '<span class="b-ic-label ' . $c . '">' . Escaper::html($t) . '</span>' : '';
        $aria = trim(($bl ?: 'Előtte') . ' / ' . ($al ?: 'Utána'));
        return '<figure class="' . $cls . '" data-compare="' . $move . '"><div class="b-ic-box">'
            . '<img class="b-ic-img b-ic-after" src="' . Escaper::url($after) . '" alt="' . Escaper::attr($al ?: 'Utána') . '" loading="lazy" decoding="async">'
            . '<div class="b-ic-clip"><img class="b-ic-img b-ic-before" src="' . Escaper::url($before) . '" alt="' . Escaper::attr($bl ?: 'Előtte') . '" loading="lazy" decoding="async"></div>'
            . $lbl($bl, 'b-ic-lb') . $lbl($al, 'b-ic-la')
            . '<input class="b-ic-range" type="range" min="0" max="100" step="0.5" value="' . $start . '" aria-label="' . Escaper::attr($aria . ' – határvonal') . '"'
            . ($dir === 'vertical' ? ' aria-orientation="vertical"' : '') . '>'
            . '<span class="b-ic-handle" aria-hidden="true"><span class="b-ic-knob"><svg viewBox="0 0 24 24"><path d="M9 7l-5 5 5 5M15 7l5 5-5 5"/></svg></span></span>'
            . '</div>'
            . (($cap = trim((string)($d['caption'] ?? ''))) !== '' ? '<figcaption class="b-ic-cap">' . Escaper::html($cap) . '</figcaption>' : '')
            . '</figure>';
    }

    // ------------------------------------------------------------------ képes dobozok

    private function imageBox(array $d): string
    {
        $items = array_slice(array_values(array_filter(is_array($d['items'] ?? null) ? $d['items'] : [], 'is_array')), 0, 12);
        if (!$items) return '';
        $layout = self::pick($d, 'layout', ['top', 'side', 'zigzag', 'overlay', 'caption']);
        $effect = self::pick($d, 'effect', ['zoom', 'border', 'lift', 'reveal', 'gray', 'none']);
        $cols = self::pick($d, 'columns', ['3', '1', '2', '4']);
        $ratio = self::pick($d, 'ratio', ['landscape', 'square', 'portrait', 'wide']);
        $style = self::pick($d, 'style', ['card', 'flat', 'outline']);
        $align = self::pick($d, 'align', ['left', 'center']);
        $vars = $this->r->colorVars(['--ib-ac' => (string)($d['accent'] ?? ''), '--ib-bg' => (string)($d['bg'] ?? ''), '--ib-fg' => (string)($d['fg'] ?? ''), '--ib-ov' => (string)($d['overlay'] ?? '')])
            . '--ib-r:' . self::int($d, 'radius', 0, 40, 14) . 'px;';
        $cls = "b-imagebox b-ib--{$layout} b-ib-fx-{$effect} b-ib-c{$cols} b-ib-r-{$ratio} b-ib-s-{$style} b-ib-a-{$align}" . $this->r->scoped('s-ib', $vars);
        $out = '';
        foreach ($items as $it) {
            $src = BlockRenderer::safeImage((string)($it['image'] ?? ''));
            $title = trim((string)($it['title'] ?? ''));
            $sub = trim((string)($it['subtitle'] ?? ''));
            $text = (string)($it['text'] ?? '');
            $more = trim((string)($it['link'] ?? ''));
            $href = self::link((string)($it['href'] ?? ''));
            $tag = $href !== '' && $more === '' ? 'a' : 'div'; // felirat nélküli link: az egész doboz kattintható
            $open = $tag === 'a' ? '<a class="b-ib-item" href="' . Escaper::attr($href) . '">' : '<article class="b-ib-item">';
            $close = $tag === 'a' ? '</a>' : '</article>';
            $out .= $open
                . '<div class="b-ib-media">' . ($src !== '' ? '<img src="' . Escaper::url($src) . '" alt="' . Escaper::attr((string)($it['alt'] ?? '')) . '" loading="lazy" decoding="async">' : '<span class="b-ib-ph" aria-hidden="true"></span>')
                . ($effect === 'border' ? '<span class="b-ib-frame" aria-hidden="true"></span>' : '') . '</div>'
                . '<div class="b-ib-body">'
                . ($sub !== '' ? '<span class="b-ib-sub">' . Escaper::html($sub) . '</span>' : '')
                . ($title !== '' ? '<h3 class="b-ib-title">' . Escaper::html($title) . '</h3>' : '')
                . ($text !== '' ? '<div class="b-ib-text">' . BlockRenderer::inline($text) . '</div>' : '')
                . ($more !== '' && $href !== '' ? '<a class="b-ib-more" href="' . Escaper::attr($href) . '">' . Escaper::html($more) . ' <span aria-hidden="true">→</span></a>' : '')
                . '</div>' . $close;
        }
        return '<div class="' . $cls . '">' . $out . '</div>';
    }
}
