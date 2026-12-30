<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Security\Escaper;

/**
 * Interaktív elemek (0.47): csapatrács (rámutatott tag kiemelése), logórács, tartalomváltó (tároló: bármilyen
 * elem kerülhet a változataiba), nagyító (kép, videó vagy szöveg felugró ablakban) és PDF-megtekintő.
 * JavaScript nélkül is olvasható minden; a viselkedés a theme.js FlowInteract / FlowPdf részéből jön.
 */
final class InteractiveBlocks
{
    private static int $seq = 0;

    public function __construct(private readonly BlockRenderer $r) {}

    public function register(): void
    {
        $this->r->register('teamgrid', fn(array $d): string => $this->teamGrid($d));
        $this->r->register('logogrid', fn(array $d): string => $this->logoGrid($d));
        $this->r->register('switcher', fn(array $d, array $children = []): string => $this->switcher($d, $children));
        $this->r->register('lightbox', fn(array $d): string => $this->lightbox($d));
        $this->r->register('pdf', fn(array $d): string => $this->pdf($d));
    }

    private static function pick(array $d, string $k, array $ok): string
    {
        return in_array($d[$k] ?? null, $ok, true) ? (string)$d[$k] : (string)$ok[0];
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

    /** Csak a saját médiatárban lévő PDF (a megjelenítő ugyanarról a címről tölti le). */
    public static function pdfUrl(string $u): string
    {
        $u = trim($u);
        return preg_match('#^/uploads/[A-Za-z0-9/._-]+\.pdf$#i', $u) && !str_contains($u, '..') ? $u : '';
    }

    /** Saját feltöltött videó (mp4 / webm). */
    public static function videoFile(string $u): string
    {
        $u = trim($u);
        return preg_match('#^/uploads/[A-Za-z0-9/._-]+\.(mp4|webm|m4v)$#i', $u) && !str_contains($u, '..') ? $u : '';
    }

    // ------------------------------------------------------------------ csapatrács

    private function teamGrid(array $d): string
    {
        $cells = '';
        foreach (self::items($d, 30) as $it) {
            $src = BlockRenderer::safeImage((string)($it['image'] ?? ''));
            if ($src === '') continue;
            $name = trim((string)($it['name'] ?? ''));
            $role = trim((string)($it['role'] ?? ''));
            $href = VisualBlocks::link((string)($it['href'] ?? ''));
            $info = $name !== '' || $role !== ''
                ? '<span class="b-tg-info">' . ($name !== '' ? '<strong>' . Escaper::html($name) . '</strong>' : '') . ($role !== '' ? '<small>' . Escaper::html($role) . '</small>' : '') . '</span>' : '';
            $img = '<span class="b-tg-pic"><img src="' . Escaper::url($src) . '" alt="' . Escaper::attr($name) . '" loading="lazy" decoding="async"></span>';
            $cells .= '<li class="b-tg-item">' . ($href !== ''
                ? '<a class="b-tg-card" href="' . Escaper::attr($href) . '">' . $img . $info . '</a>'
                : '<div class="b-tg-card" tabindex="0">' . $img . $info . '</div>') . '</li>';
        }
        if ($cells === '') return '';
        $cls = 'b-tgrid b-tg--' . self::pick($d, 'layout', ['grid', 'offset', 'mosaic']) . ' b-tg-c' . self::pick($d, 'columns', ['5', '3', '4', '6'])
            . ' b-tg-' . self::pick($d, 'shape', ['round', 'square', 'rounded']) . ' b-tg-fx-' . self::pick($d, 'effect', ['blur', 'dim', 'none'])
            . ' b-tg-i-' . self::pick($d, 'info', ['hover', 'below', 'none']) . ' b-tg-g-' . self::pick($d, 'gap', ['m', 's', 'l', 'none'])
            . (!empty($d['zoom']) ? ' b-tg-zoom' : '')
            . $this->scoped('s-tg', ['--tg-ac' => (string)($d['accent'] ?? ''), '--tg-fg' => (string)($d['fg'] ?? ''), '--tg-bg' => (string)($d['bg'] ?? '')]);
        return '<div class="' . $cls . '"><ul class="b-tg-list">' . $cells . '</ul></div>';
    }

    // ------------------------------------------------------------------ logórács

    private function logoGrid(array $d): string
    {
        $tip = !empty($d['tooltip']);
        $cells = '';
        foreach (self::items($d, 40) as $it) {
            $src = BlockRenderer::safeImage((string)($it['image'] ?? ''));
            $name = trim((string)($it['name'] ?? ''));
            if ($src === '' && $name === '') continue;
            $inner = $src !== ''
                ? '<img src="' . Escaper::url($src) . '" alt="' . Escaper::attr($name) . '" loading="lazy" decoding="async">'
                : '<span class="b-lg-name">' . Escaper::html($name) . '</span>';
            $href = VisualBlocks::link((string)($it['href'] ?? ''));
            $logo = $href !== ''
                ? '<a class="b-lg-logo" href="' . Escaper::attr($href) . '"' . (str_starts_with($href, 'https://') ? ' target="_blank" rel="noopener"' : '') . '>' . $inner . '</a>'
                : '<span class="b-lg-logo">' . $inner . '</span>';
            $cells .= '<li class="b-lg-cell">' . $logo . ($tip && $name !== '' && $src !== '' ? '<span class="b-lg-tip" aria-hidden="true">' . Escaper::html($name) . '</span>' : '') . '</li>';
        }
        if ($cells === '') return '';
        $heading = trim((string)($d['heading'] ?? ''));
        $intro = trim((string)($d['intro'] ?? ''));
        $head = $heading !== '' || $intro !== ''
            ? '<header class="b-lg-head">' . ($heading !== '' ? '<h3 class="b-lg-title">' . Escaper::html($heading) . '</h3>' : '')
              . ($intro !== '' ? '<p class="b-lg-intro">' . BlockRenderer::inline($intro) . '</p>' : '') . '</header>' : '';
        $radius = isset($d['radius']) && is_numeric($d['radius']) ? max(0, min(40, (int)$d['radius'])) : 12;
        $cls = 'b-logos b-lg--' . self::pick($d, 'style', ['tiles', 'boxed', 'plain', 'outline']) . ' b-lg-c' . self::pick($d, 'columns', ['4', '3', '5', '6', '2'])
            . ' b-lg-h-' . self::pick($d, 'hover', ['color', 'lift', 'zoom', 'none']) . ' b-lg-ht-' . self::pick($d, 'height', ['m', 's', 'l'])
            . ($head !== '' ? ' b-lg-l-' . self::pick($d, 'layout', ['top', 'side']) : '') . (!empty($d['gray']) ? ' b-lg-gray' : '')
            . $this->scoped('s-lg', ['--lg-bg' => (string)($d['bg'] ?? ''), '--lg-line' => (string)($d['line'] ?? ''), '--lg-ac' => (string)($d['accent'] ?? ''), '--lg-fg' => (string)($d['fg'] ?? '')], '--lg-r:' . $radius . 'px;');
        return '<section class="' . $cls . '">' . $head . '<ul class="b-lg-grid">' . $cells . '</ul></section>';
    }

    // ------------------------------------------------------------------ tartalomváltó (tároló)

    private function switcher(array $d, array $children): string
    {
        $items = self::items($d, 6);
        if (!$items) return '';
        $uid = 'sw' . (++self::$seq);
        $style = self::pick($d, 'style', ['toggle', 'buttons', 'pill', 'underline']);
        if ($style === 'toggle' && count($items) !== 2) $style = 'pill'; // kapcsoló csak két változathoz illik
        $active = max(0, min(count($items) - 1, (int)($d['active'] ?? 1) - 1));
        $label = static fn(array $it, int $i): string => trim((string)($it['label'] ?? '')) !== '' ? trim((string)$it['label']) : ($i + 1) . '. változat';
        $opt = function (array $it, int $i) use ($active, $label, $uid): string {
            $on = $i === $active;
            $icon = ($it['icon'] ?? '') !== '' ? Icons::svg((string)$it['icon'], 'b-sw-ic') : '';
            return '<button type="button" class="b-sw-opt' . ($on ? ' is-active' : '') . '" data-i="' . $i . '" aria-pressed="' . ($on ? 'true' : 'false') . '" aria-controls="' . $uid . '-p' . $i . '">'
                . $icon . '<span>' . Escaper::html($label($it, $i)) . '</span></button>';
        };
        $bar = '';
        if ($style === 'toggle') {
            $bar = $opt($items[0], 0) . '<button type="button" class="b-sw-knob" role="switch" aria-checked="' . ($active === 1 ? 'true' : 'false') . '" aria-label="'
                . Escaper::attr($label($items[0], 0) . ' / ' . $label($items[1], 1)) . '"><span></span></button>' . $opt($items[1], 1);
        } else {
            foreach ($items as $i => $it) $bar .= $opt($it, $i);
        }
        $panels = '';
        foreach ($items as $i => $it) {
            $kids = is_array($children[$i]['children'] ?? null) ? $children[$i]['children'] : [];
            $panels .= '<div class="b-sw-panel b-panel-blocks" id="' . $uid . '-p' . $i . '" data-i="' . $i . '"' . ($i === $active ? '' : ' hidden') . '>' . $this->r->renderAll($kids) . '</div>';
        }
        $cls = 'b-switch b-sw--' . $style . ' b-sw-al-' . self::pick($d, 'align', ['center', 'left', 'right']) . ' b-sw-fx-' . self::pick($d, 'effect', ['fade', 'slide', 'zoom', 'none'])
            . ' b-sw-s-' . self::pick($d, 'size', ['m', 's', 'l'])
            . $this->scoped('s-sw', ['--sw-ac' => (string)($d['accent'] ?? ''), '--sw-bg' => (string)($d['bg'] ?? ''), '--sw-fg' => (string)($d['fg'] ?? '')]);
        return '<div class="' . $cls . '" data-switcher><div class="b-sw-bar" role="group" aria-label="Változat választása">' . $bar . '</div>'
            . '<div class="b-sw-panels">' . $panels . '</div></div>';
    }

    // ------------------------------------------------------------------ nagyító (lightbox)

    /** @return array<string,mixed>|null a felugró ablak tartalma (a theme.js ebből építi fel) */
    public static function lightboxPayload(array $d): ?array
    {
        $content = self::pick($d, 'content', ['image', 'video', 'text']);
        if ($content === 'image') {
            $list = [];
            foreach (self::items($d, 30, 'images') as $it) {
                $src = BlockRenderer::safeImage((string)($it['image'] ?? ''));
                if ($src !== '') $list[] = ['src' => $src, 'cap' => mb_substr(trim((string)($it['caption'] ?? '')), 0, 200)];
            }
            return $list ? ['type' => 'image', 'items' => $list] : null;
        }
        if ($content === 'video') {
            $raw = (string)($d['video'] ?? '');
            if (($file = self::videoFile($raw)) !== '') return ['type' => 'file', 'src' => $file];
            $e = EmbedBlock::parse($raw, ['autoplay' => true]);
            if ($e === null || !in_array($e['provider'], ['youtube', 'vimeo'], true)) return null;
            // automatikus lejátszás hanggal: a megnyitás maga a felhasználói kattintás
            $src = str_replace(['&mute=1', 'mute=1&', '&muted=1', 'muted=1&'], '', $e['src']);
            return ['type' => 'embed', 'src' => $src, 'short' => $e['kind'] === 'short'];
        }
        $title = trim((string)($d['title'] ?? ''));
        $text = trim((string)($d['text'] ?? ''));
        return $title !== '' || $text !== '' ? ['type' => 'text'] : null;
    }

    private function lightbox(array $d): string
    {
        $payload = self::lightboxPayload($d);
        if ($payload === null) return '';
        $uid = 'lbx' . (++self::$seq);
        $trigger = self::pick($d, 'trigger', ['button', 'icon', 'image', 'text']);
        $label = trim((string)($d['label'] ?? ''));
        $isVideo = in_array($payload['type'], ['embed', 'file'], true);
        if ($label === '') $label = $isVideo ? 'Videó lejátszása' : ($payload['type'] === 'image' ? 'Képek megtekintése' : 'Megnyitás');
        $iconName = ($d['icon'] ?? '') !== '' ? (string)$d['icon'] : ($isVideo ? 'play' : 'zoom-in');
        $icon = Icons::svg($iconName, 'b-lbx-ic');
        $attrs = ' type="button" aria-haspopup="dialog" aria-controls="' . $uid . '"';
        $btn = match ($trigger) {
            'icon' => '<button class="b-lbx-trigger b-lbx-icon"' . $attrs . ' aria-label="' . Escaper::attr($label) . '">' . $icon . '</button>',
            'text' => '<button class="b-lbx-trigger b-lbx-text"' . $attrs . '>' . Escaper::html($label) . '</button>',
            'image' => (function () use ($d, $attrs, $label, $icon, $payload): string {
                $src = BlockRenderer::safeImage((string)($d['image'] ?? ''));
                if ($src === '' && $payload['type'] === 'image') $src = (string)$payload['items'][0]['src'];
                $alt = trim((string)($d['alt'] ?? '')) ?: $label;
                return '<button class="b-lbx-trigger b-lbx-thumb"' . $attrs . ' aria-label="' . Escaper::attr($label) . '">'
                    . ($src !== '' ? '<img src="' . Escaper::url($src) . '" alt="' . Escaper::attr($alt) . '" loading="lazy" decoding="async">' : '<span class="b-lbx-noimg"></span>')
                    . (!empty($d['play']) ? '<span class="b-lbx-play" aria-hidden="true">' . $icon . '</span>' : '') . '</button>';
            })(),
            default => '<button class="b-lbx-trigger b-lbx-btn b-lbx-btn--' . self::pick($d, 'btnStyle', ['primary', 'outline', 'light']) . '"' . $attrs . '>'
                . (($d['icon'] ?? '') !== '' || $isVideo ? $icon : '') . '<span>' . Escaper::html($label) . '</span></button>',
        };
        $tpl = '';
        if ($payload['type'] === 'text') {
            $title = trim((string)($d['title'] ?? ''));
            $tpl = '<template class="b-lbx-tpl">' . ($title !== '' ? '<h2 class="b-lbx-title">' . Escaper::html($title) . '</h2>' : '')
                . (trim((string)($d['text'] ?? '')) !== '' ? '<div class="b-lbx-rich b-rich"><p>' . BlockRenderer::inline((string)$d['text']) . '</p></div>' : '') . '</template>';
        }
        // JavaScript nélkül: a kép / videó linkként nyílik meg
        $noJs = match ($payload['type']) {
            'image' => (string)$payload['items'][0]['src'],
            'file' => (string)$payload['src'],
            default => '',
        };
        $cls = 'b-lbx b-lbx-al-' . self::pick($d, 'align', ['left', 'center', 'right']) . ' b-lbx-s-' . self::pick($d, 'size', ['m', 's', 'l'])
            . $this->scoped('s-lbx', ['--lbx-ac' => (string)($d['accent'] ?? ''), '--lbx-ov' => (string)($d['overlay'] ?? ''), '--lbx-fg' => (string)($d['fg'] ?? '')]);
        return '<div class="' . $cls . '" id="' . $uid . '" data-lbx="' . Escaper::attr((string)json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '"'
            . ' data-lbx-w="' . self::pick($d, 'width', ['m', 's', 'l', 'full']) . '" data-lbx-anim="' . self::pick($d, 'effect', ['zoom', 'fade', 'up']) . '">'
            . $btn . $tpl . ($noJs !== '' ? '<noscript><a href="' . Escaper::url($noJs) . '">' . Escaper::html($label) . '</a></noscript>' : '') . '</div>';
    }

    // ------------------------------------------------------------------ PDF-megtekintő

    private function pdf(array $d): string
    {
        $url = self::pdfUrl((string)($d['file'] ?? ''));
        if ($url === '') return '';
        $mode = self::pick($d, 'mode', ['simple', 'flip']);
        $title = trim((string)($d['title'] ?? ''));
        $name = $title !== '' ? $title : basename($url);
        $page = isset($d['page']) && is_numeric($d['page']) ? max(1, min(9999, (int)$d['page'])) : 1;
        $btn = static fn(string $cls, string $label, string $icon): string => '<button type="button" class="b-pdf-b ' . $cls . '" aria-label="' . $label . '" title="' . $label . '" hidden>' . Icons::svg($icon, 'b-pdf-ic') . '</button>';
        $bar = '<div class="b-pdf-bar">'
            . '<span class="b-pdf-name">' . Escaper::html($name) . '</span>'
            . '<span class="b-pdf-nav">' . $btn('b-pdf-prev', 'Előző oldal', 'chevron-left')
            . '<span class="b-pdf-pages" aria-live="polite" hidden></span>' . $btn('b-pdf-next', 'Következő oldal', 'chevron-right') . '</span>'
            . '<span class="b-pdf-tools">'
            . ($mode === 'simple' ? $btn('b-pdf-out', 'Kicsinyítés', 'minus') . $btn('b-pdf-in', 'Nagyítás', 'plus') : '')
            . (!empty($d['fullscreen']) ? $btn('b-pdf-full', 'Teljes képernyő', 'maximize') : '')
            . (!empty($d['download']) ? '<a class="b-pdf-b b-pdf-dl" href="' . Escaper::url($url) . '" download aria-label="Letöltés" title="Letöltés">' . Icons::svg('download', 'b-pdf-ic') . '</a>' : '')
            . '</span></div>';
        $cls = 'b-pdf b-pdf--' . $mode . ' b-pdf-h-' . self::pick($d, 'height', ['m', 's', 'l', 'xl']) . (!empty($d['shadow']) ? ' b-pdf-shadow' : '')
            . $this->scoped('s-pdf', ['--pdf-bg' => (string)($d['bg'] ?? ''), '--pdf-ac' => (string)($d['accent'] ?? ''), '--pdf-fg' => (string)($d['fg'] ?? '')]);
        return '<figure class="' . $cls . '" data-pdf="' . Escaper::url($url) . '" data-pdf-page="' . $page . '"' . (!empty($d['cover']) ? ' data-pdf-cover' : '') . '>'
            . $bar . '<div class="b-pdf-stage" tabindex="0" aria-label="' . Escaper::attr($name) . '"><p class="b-pdf-msg">'
            . '<a href="' . Escaper::url($url) . '" target="_blank" rel="noopener">' . Escaper::html($name) . ' megnyitása (PDF)</a></p></div></figure>';
    }
}
