<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Security\Escaper;

/**
 * Görgetéses és mozgó elemek (0.46): képforgó, egymásra csúszó kártyák, görgetésre kiszíneződő szöveg,
 * vízszintes görgetés (tároló: paneljeiben bármilyen elem), futószalag és vizuális fülek.
 * JavaScript nélkül mind olvasható, egyszerű elrendezésben látszik; a mozgás a theme.js FlowScrollFx-ből jön.
 */
final class ScrollBlocks
{
    private static int $seq = 0;

    public function __construct(private readonly BlockRenderer $r) {}

    public function register(): void
    {
        $this->r->register('imagecycle', fn(array $d): string => $this->imageCycle($d));
        $this->r->register('stackcards', fn(array $d): string => $this->stackCards($d));
        $this->r->register('textscroll', fn(array $d): string => $this->textScroll($d));
        $this->r->register('hscroll', fn(array $d, array $children = []): string => $this->hScroll($d, $children));
        $this->r->register('marquee', fn(array $d): string => $this->marquee($d));
        $this->r->register('vtabs', fn(array $d): string => $this->visualTabs($d));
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
    private static function items(array $d, int $max): array
    {
        return array_slice(array_values(array_filter(is_array($d['items'] ?? null) ? $d['items'] : [], 'is_array')), 0, $max);
    }

    private function vars(array $map, string $extra = ''): string
    {
        return $this->r->colorVars($map) . $extra;
    }

    // ------------------------------------------------------------------ képforgó

    private function imageCycle(array $d): string
    {
        $imgs = [];
        foreach (self::items($d, 16) as $it) {
            $src = BlockRenderer::safeImage((string)($it['image'] ?? ''));
            if ($src !== '') $imgs[] = ['src' => $src, 'alt' => (string)($it['alt'] ?? '')];
        }
        if (!$imgs) return '';
        $size = self::pick($d, 'size', ['m', 's', 'l']);
        $img = self::pick($d, 'imgSize', ['m', 's', 'l']);
        $shape = self::pick($d, 'shape', ['circle', 'rounded', 'square']);
        $spin = self::pick($d, 'spin', ['slow', 'none', 'normal', 'fast']);
        $dir = self::pick($d, 'dir', ['cw', 'ccw']);
        $ent = self::pick($d, 'entrance', ['up', 'sides', 'spiral', 'down', 'none']);
        $cls = "b-cycle b-cy-s-{$size} b-cy-i-{$img} b-cy-{$shape} b-cy-spin-{$spin} b-cy-{$dir} b-cy-e-{$ent}" . (!empty($d['pause']) ? ' b-cy-pause' : '') . (!empty($d['ring']) ? ' b-cy-ring-on' : '')
            . $this->r->scoped('s-cy', $this->vars(['--cy-ac' => (string)($d['accent'] ?? ''), '--cy-line' => (string)($d['line'] ?? ''), '--cy-fg' => (string)($d['fg'] ?? '')]));
        $items = '';
        foreach ($imgs as $im) {
            $items .= '<li class="b-cy-item"><img src="' . Escaper::url($im['src']) . '" alt="' . Escaper::attr($im['alt']) . '" loading="lazy" decoding="async"></li>';
        }
        $title = trim((string)($d['title'] ?? ''));
        $text = (string)($d['text'] ?? '');
        $btn = trim((string)($d['button'] ?? ''));
        $href = VisualBlocks::link((string)($d['href'] ?? ''));
        $center = $title !== '' || $text !== '' || ($btn !== '' && $href !== '')
            ? '<div class="b-cy-center">' . ($title !== '' ? '<h3 class="b-cy-title">' . Escaper::html($title) . '</h3>' : '')
                . ($text !== '' ? '<div class="b-cy-text">' . BlockRenderer::inline($text) . '</div>' : '')
                . ($btn !== '' && $href !== '' ? '<a class="b-cy-btn" href="' . Escaper::attr($href) . '">' . Escaper::html($btn) . '</a>' : '') . '</div>'
            : '';
        return '<div class="' . $cls . '" data-cycle><div class="b-cy-stage">' . $center . '<ul class="b-cy-orbit">' . $items . '</ul></div></div>';
    }

    // ------------------------------------------------------------------ egymásra csúszó kártyák

    private function stackCards(array $d): string
    {
        $cards = self::items($d, 10);
        if (!$cards) return '';
        $layout = self::pick($d, 'layout', ['right', 'left', 'top', 'bottom']);
        $height = self::pick($d, 'height', ['m', 's', 'l']);
        $step = self::pick($d, 'step', ['m', 's', 'l', 'none']);
        $cls = "b-stack b-sk--{$layout} b-sk-h-{$height} b-sk-st-{$step}" . (!empty($d['shrink']) ? ' b-sk-shrink' : '') . (!empty($d['shadow']) ? ' b-sk-shadow' : '')
            . $this->r->scoped('s-sk', $this->vars(['--sk-ac' => (string)($d['accent'] ?? ''), '--sk-bg' => (string)($d['bg'] ?? ''), '--sk-fg' => (string)($d['fg'] ?? '')],
                '--sk-top:' . self::int($d, 'offset', 0, 300, 80) . 'px;--sk-r:' . self::int($d, 'radius', 0, 48, 24) . 'px;'));
        $out = '';
        $n = count($cards);
        foreach ($cards as $i => $c) {
            $src = BlockRenderer::safeImage((string)($c['image'] ?? ''));
            $title = trim((string)($c['title'] ?? ''));
            $sub = trim((string)($c['subtitle'] ?? ''));
            $btn = trim((string)($c['button'] ?? ''));
            $href = VisualBlocks::link((string)($c['href'] ?? ''));
            $own = $this->r->scoped('s-ski', $this->vars(['--sk-bg' => (string)($c['bg'] ?? ''), '--sk-fg' => (string)($c['fg'] ?? '')], '--i:' . $i . ';'));
            $out .= '<article class="b-sk-item' . $own . '" aria-label="' . ($i + 1) . ' / ' . $n . '">'
                . '<div class="b-sk-card">'
                . ($src !== '' ? '<div class="b-sk-media"><img src="' . Escaper::url($src) . '" alt="" loading="lazy" decoding="async"></div>' : '')
                . '<div class="b-sk-body">'
                . ($sub !== '' ? '<span class="b-sk-sub">' . Escaper::html($sub) . '</span>' : '')
                . ($title !== '' ? '<h3 class="b-sk-title">' . Escaper::html($title) . '</h3>' : '')
                . (($c['text'] ?? '') !== '' ? '<div class="b-sk-text">' . BlockRenderer::inline((string)$c['text']) . '</div>' : '')
                . ($btn !== '' && $href !== '' ? '<a class="b-sk-btn" href="' . Escaper::attr($href) . '">' . Escaper::html($btn) . ' <span aria-hidden="true">→</span></a>' : '')
                . '</div></div></article>';
        }
        return '<div class="' . $cls . '" data-stack>' . $out . '</div>';
    }

    // ------------------------------------------------------------------ görgetésre kiszíneződő szöveg

    private function textScroll(array $d): string
    {
        $text = trim((string)preg_replace('/\s+/u', ' ', (string)($d['text'] ?? '')));
        if ($text === '') return '';
        $tag = self::pick($d, 'tag', ['h2', 'h3', 'p', 'div']);
        $cls = 'b-tscroll b-ts-' . self::pick($d, 'effect', ['fill', 'highlight', 'rise', 'blur']) . ' b-ts-s-' . self::pick($d, 'size', ['l', 's', 'm', 'xl'])
            . ' b-ts-a-' . self::pick($d, 'align', ['left', 'center']) . ' b-ts-w-' . self::pick($d, 'weight', ['700', '400', '500', '600', '800'])
            . $this->r->scoped('s-ts', $this->vars(['--ts-base' => (string)($d['base'] ?? ''), '--ts-c' => (string)($d['color'] ?? ''), '--ts-mark' => (string)($d['mark'] ?? '')]));
        // a szöveg egyben marad a forrásban (keresők, képernyőolvasók); a darabolást a JS végzi
        return "<{$tag} class=\"{$cls}\" data-tscroll=\"" . self::pick($d, 'unit', ['word', 'char']) . '">' . Escaper::html($text) . "</{$tag}>";
    }

    // ------------------------------------------------------------------ vízszintes görgetés (tároló)

    private function hScroll(array $d, array $children): string
    {
        $items = self::items($d, 12);
        if (!$items) return '';
        $dir = self::pick($d, 'dir', ['left', 'right']);
        $width = self::pick($d, 'width', ['80', '100', '60', '45', '33']);
        $gap = self::pick($d, 'gap', ['m', 'none', 's', 'l']);
        $mobile = self::pick($d, 'mobile', ['swipe', 'stack']);
        $speed = self::pick($d, 'speed', ['normal', 'slow', 'fast']);
        $cls = "b-hscroll b-hs-w-{$width} b-hs-g-{$gap} b-hs-m-{$mobile}"
            . $this->r->scoped('s-hs', $this->vars(['--hs-bg' => (string)($d['bg'] ?? ''), '--hs-fg' => (string)($d['fg'] ?? ''), '--hs-ac' => (string)($d['accent'] ?? '')]));
        $panels = '';
        foreach ($items as $i => $it) {
            $kids = is_array($children[$i]['children'] ?? null) ? $children[$i]['children'] : [];
            $own = $this->r->scoped('s-hsp', $this->vars(['--hs-pbg' => (string)($it['bg'] ?? ''), '--hs-pfg' => (string)($it['fg'] ?? '')]));
            $label = trim((string)($it['title'] ?? ''));
            $panels .= '<section class="b-hs-panel' . $own . '"' . ($label !== '' ? ' aria-label="' . Escaper::attr($label) . '"' : '') . '>'
                . '<div class="b-hs-inner b-panel-blocks">' . $this->r->renderAll($kids) . '</div></section>';
        }
        return '<div class="' . $cls . '" data-hscroll="' . $dir . '" data-hs-speed="' . $speed . '"><div class="b-hs-sticky"><div class="b-hs-track">' . $panels . '</div>'
            . (!empty($d['progress']) ? '<div class="b-hs-bar" aria-hidden="true"><span></span></div>' : '') . '</div></div>';
    }

    // ------------------------------------------------------------------ futószalag

    private function marquee(array $d): string
    {
        $items = [];
        foreach (self::items($d, 30) as $it) {
            $text = trim((string)($it['text'] ?? ''));
            $src = BlockRenderer::safeImage((string)($it['image'] ?? ''));
            if ($text === '' && $src === '') continue;
            $href = VisualBlocks::link((string)($it['href'] ?? ''));
            $inner = ($src !== '' ? '<img src="' . Escaper::url($src) . '" alt="' . Escaper::attr((string)($it['alt'] ?? '') ?: ($text !== '' ? '' : 'logó')) . '" loading="lazy" decoding="async">' : '')
                . ($text !== '' ? '<span>' . Escaper::html($text) . '</span>' : '');
            $items[] = $href !== '' ? '<a class="b-mq-item" href="' . Escaper::attr($href) . '">' . $inner . '</a>' : '<span class="b-mq-item">' . $inner . '</span>';
        }
        if (!$items) return '';
        $sep = self::pick($d, 'sep', ['none', 'dot', 'star', 'slash', 'icon']);
        $sepHtml = match ($sep) {
            'dot' => '<span class="b-mq-sep" aria-hidden="true">•</span>',
            'star' => '<span class="b-mq-sep" aria-hidden="true">✦</span>',
            'slash' => '<span class="b-mq-sep" aria-hidden="true">/</span>',
            'icon' => '<span class="b-mq-sep" aria-hidden="true">' . Icons::svg(($d['sepIcon'] ?? '') !== '' ? (string)$d['sepIcon'] : 'star', 'b-mq-ic') . '</span>',
            default => '',
        };
        $group = implode($sepHtml, $items) . $sepHtml;
        $dir = self::pick($d, 'dir', ['left', 'right', 'up', 'down']);
        $vertical = in_array($dir, ['up', 'down'], true);
        $rows = $vertical ? 1 : (int)self::pick($d, 'rows', ['1', '2']);
        $tilt = self::int($d, 'tilt', -10, 10, 0);
        $cls = 'b-marquee b-mq-' . ($vertical ? 'v' : 'h') . ' b-mq-s-' . self::pick($d, 'size', ['m', 's', 'l', 'xl']) . ' b-mq-st-' . self::pick($d, 'style', ['plain', 'outline', 'pill', 'band'])
            . ' b-mq-ih-' . self::pick($d, 'imgH', ['m', 's', 'l']) . ' b-mq-g-' . self::pick($d, 'gap', ['m', 's', 'l'])
            . (!empty($d['pause']) ? ' b-mq-pause' : '') . (!empty($d['fade']) ? ' b-mq-fade' : '') . (!empty($d['gray']) ? ' b-mq-gray' : '') . ($tilt !== 0 ? ' b-mq-tilt' : '')
            . $this->r->scoped('s-mq', $this->vars(['--mq-fg' => (string)($d['fg'] ?? ''), '--mq-bg' => (string)($d['bg'] ?? ''), '--mq-ac' => (string)($d['accent'] ?? '')], '--mq-tilt:' . $tilt . 'deg;'));
        $out = '';
        for ($r = 0; $r < $rows; $r++) {
            $rdir = $r === 0 ? $dir : ($dir === 'left' ? 'right' : 'left');
            $out .= '<div class="b-mq-row" data-dir="' . $rdir . '"><div class="b-mq-track"><div class="b-mq-group">' . $group . '</div>'
                . '<div class="b-mq-group" aria-hidden="true" inert>' . $group . '</div></div></div>';
        }
        return '<div class="' . $cls . '" data-marquee data-speed="' . self::int($d, 'speed', 10, 300, 60) . '">' . $out . '</div>';
    }

    // ------------------------------------------------------------------ vizuális fülek

    private function visualTabs(array $d): string
    {
        $items = self::items($d, 10);
        if (!$items) return '';
        $uid = 'vt' . (++self::$seq);
        $trigger = self::pick($d, 'trigger', ['hover', 'click', 'scroll']);
        $number = self::pick($d, 'number', ['none', 'prefix', 'suffix']);
        $active = max(0, min(count($items) - 1, self::int($d, 'active', 1, 10, 1) - 1));
        $cls = "b-vtabs b-vt-t-{$trigger} b-vt-side-" . self::pick($d, 'side', ['right', 'left']) . ' b-vt-fx-' . self::pick($d, 'effect', ['fade', 'zoom', 'slide'])
            . ' b-vt--' . self::pick($d, 'style', ['list', 'tiles']) . ' b-vt-r-' . self::pick($d, 'ratio', ['landscape', 'square', 'portrait', 'wide'])
            . $this->r->scoped('s-vt', $this->vars(['--vt-ac' => (string)($d['accent'] ?? ''), '--vt-fg' => (string)($d['fg'] ?? ''), '--vt-bg' => (string)($d['bg'] ?? '')],
                '--vt-r:' . self::int($d, 'radius', 0, 40, 16) . 'px;'));
        $list = '';
        $media = '';
        foreach ($items as $i => $it) {
            $on = $i === $active;
            $num = sprintf('%02d', $i + 1);
            $title = Escaper::html((string)($it['title'] ?? ''));
            $icon = ($it['icon'] ?? '') !== '' ? Icons::svg((string)$it['icon'], 'b-vt-ic') : '';
            $label = ($number === 'prefix' ? '<span class="b-vt-num">' . $num . '</span>' : '') . $icon . '<span class="b-vt-label">' . $title . '</span>'
                . ($number === 'suffix' ? '<span class="b-vt-num">' . $num . '</span>' : '');
            $btn = trim((string)($it['link'] ?? ''));
            $href = VisualBlocks::link((string)($it['href'] ?? ''));
            $src = BlockRenderer::safeImage((string)($it['image'] ?? ''));
            $list .= '<div class="b-vt-item' . ($on ? ' is-active' : '') . '" data-i="' . $i . '">'
                . '<button type="button" class="b-vt-head" id="' . $uid . '-h' . $i . '" aria-controls="' . $uid . '-m' . $i . '" aria-expanded="' . ($on ? 'true' : 'false') . '">' . $label . '</button>'
                . '<div class="b-vt-body">'
                . (($it['text'] ?? '') !== '' ? '<div class="b-vt-text">' . BlockRenderer::inline((string)$it['text']) . '</div>' : '')
                . ($btn !== '' && $href !== '' ? '<a class="b-vt-link" href="' . Escaper::attr($href) . '">' . Escaper::html($btn) . ' <span aria-hidden="true">→</span></a>' : '')
                // mobilon a kép a szöveg alatt (a nagy kép helyett)
                . ($src !== '' ? '<img class="b-vt-mimg" src="' . Escaper::url($src) . '" alt="" loading="lazy" decoding="async">' : '')
                . '</div></div>';
            $media .= '<figure class="b-vt-fig' . ($on ? ' is-active' : '') . '" id="' . $uid . '-m' . $i . '">'
                . ($src !== '' ? '<img src="' . Escaper::url($src) . '" alt="' . Escaper::attr((string)($it['alt'] ?? '')) . '" loading="' . ($on ? 'eager' : 'lazy') . '" decoding="async">' : '<span class="b-vt-ph" aria-hidden="true"></span>')
                . '</figure>';
        }
        return '<div class="' . $cls . '" data-vtabs="' . $trigger . '"><div class="b-vt-list">' . $list . '</div><div class="b-vt-media"><div class="b-vt-frame">' . $media . '</div></div></div>';
    }
}
