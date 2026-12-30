<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Security\Escaper;

/**
 * Képes elemek: szűrhető galéria (saját nagyítóval) és képharmonika.
 * Képek csak a médiatárból vagy https-ről; JavaScript nélkül minden kép látszik, a szűrősáv rejtve marad.
 */
final class MediaBlocks
{
    private static int $seq = 0;

    public function __construct(private readonly BlockRenderer $r) {}

    public function register(): void
    {
        $this->r->register('gallery', fn(array $d): string => $this->gallery($d));
        $this->r->register('imgaccordion', fn(array $d): string => $this->imgAccordion($d));
    }

    private static function pick(array $d, string $k, array $ok): string
    {
        return in_array($d[$k] ?? null, $ok, true) ? (string)$d[$k] : (string)$ok[0];
    }

    /** @return list<array<string,mixed>> */
    private static function items(array $d): array
    {
        return array_values(array_filter(is_array($d['items'] ?? null) ? $d['items'] : [], 'is_array'));
    }

    private function colors(array $d, array $map): string
    {
        $vars = [];
        foreach ($map as $key => $var) $vars[$var] = (string)($d[$key] ?? '');
        return $this->r->scoped('s-md', $this->r->colorVars($vars));
    }

    /** Címke -> szűrőkulcs (ékezet nélkül, kisbetűvel). */
    public static function tagKey(string $tag): string
    {
        $t = mb_strtolower(trim($tag));
        $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ö' => 'o', 'ő' => 'o', 'ú' => 'u', 'ü' => 'u', 'ű' => 'u']);
        return trim((string)preg_replace('/[^a-z0-9]+/', '-', $t), '-');
    }

    /** @return array<string,string> kulcs => felirat */
    private static function tags(string $raw): array
    {
        $out = [];
        foreach (explode(',', $raw) as $t) {
            $t = trim($t);
            $k = self::tagKey($t);
            if ($k !== '' && !isset($out[$k])) $out[$k] = $t;
        }
        return $out;
    }

    private static function link(string $href): string
    {
        return preg_match('#^(/[A-Za-z0-9/_.~%\#-]*|https://[^\s<>"]+|\#[A-Za-z0-9_-]*)$#', $href) ? $href : '';
    }

    // ------------------------------------------------------------------ szűrhető galéria

    private function gallery(array $d): string
    {
        $items = [];
        foreach (self::items($d) as $it) {
            $src = BlockRenderer::safeImage((string)($it['image'] ?? ''));
            if ($src !== '') $items[] = ['src' => $src] + $it;
        }
        if (!$items) return '';
        $layout = self::pick($d, 'layout', ['grid', 'masonry', 'justified', 'metro']);
        $ratio = self::pick($d, 'ratio', ['square', 'landscape', 'portrait']);
        $cols = self::pick($d, 'columns', ['3', '2', '4', '5', '6']);
        $hover = self::pick($d, 'hover', ['zoom', 'overlay', 'lift', 'gray', 'none']);
        $caption = self::pick($d, 'caption', ['overlay', 'below', 'none']);
        $gap = self::pick($d, 'gap', ['m', 's', 'l', 'none']);
        $lightbox = !empty($d['lightbox']);
        $uid = 'gl' . (++self::$seq);
        $all = [];
        $cells = '';
        foreach ($items as $i => $it) {
            $tags = self::tags((string)($it['tags'] ?? ''));
            $all += $tags;
            $title = trim((string)($it['title'] ?? ''));
            $cap = trim((string)($it['caption'] ?? ''));
            $img = '<img src="' . Escaper::url($it['src']) . '" alt="' . Escaper::attr((string)($it['alt'] ?? '') ?: $title) . '" loading="lazy" decoding="async">';
            $over = $title !== '' || $cap !== ''
                ? '<span class="b-gal-cap">' . ($title !== '' ? '<strong>' . Escaper::html($title) . '</strong>' : '') . ($cap !== '' ? '<small>' . Escaper::html($cap) . '</small>' : '') . '</span>' : '';
            $href = self::link((string)($it['href'] ?? ''));
            if ($lightbox && $href === '') {
                $inner = '<a class="b-gal-a" href="' . Escaper::url($it['src']) . '" data-gal-open="' . $i . '">' . $img . $over . '</a>';
            } elseif ($href !== '') {
                $inner = '<a class="b-gal-a" href="' . Escaper::attr($href) . '">' . $img . $over . '</a>';
            } else {
                $inner = '<span class="b-gal-a">' . $img . $over . '</span>';
            }
            $cells .= '<figure class="b-gal-item" data-tags="' . Escaper::attr(implode(' ', array_keys($tags))) . '">' . $inner . '</figure>';
        }
        $filter = '';
        if (!empty($d['filter']) && count($all) > 0) {
            $allLabel = trim((string)($d['allLabel'] ?? '')) ?: 'Mind';
            $btn = static fn(string $k, string $label, bool $on): string => '<button type="button" class="b-gal-f' . ($on ? ' is-active' : '') . '" data-filter="' . Escaper::attr($k) . '" aria-pressed="' . ($on ? 'true' : 'false') . '">' . Escaper::html($label) . '</button>';
            $filter = '<div class="b-gal-filters b-gal-fs-' . self::pick($d, 'filterStyle', ['pill', 'underline', 'buttons']) . ' b-gal-fa-' . self::pick($d, 'filterAlign', ['center', 'left', 'right']) . '" role="group" aria-label="Szűrés" hidden>' . $btn('*', $allLabel, true);
            foreach ($all as $k => $label) $filter .= $btn($k, $label, false);
            $filter .= '</div>';
        }
        $cls = "b-gallery b-gal--{$layout} b-gal-r-{$ratio} b-gal-c{$cols} b-gal-h-{$hover} b-gal-g-{$gap} b-gal-cap-{$caption} b-gal-rh-" . self::pick($d, 'rowH', ['m', 's', 'l']) . $this->colors($d, ['accent' => '--gl-ac']);
        return '<div class="' . $cls . '" id="' . $uid . '"' . ($lightbox ? ' data-gal-lightbox' : '') . ' data-gallery>' . $filter
            . '<div class="b-gal-grid">' . $cells . '</div><p class="b-gal-empty" hidden>Ebben a csoportban nincs kép.</p></div>';
    }

    // ------------------------------------------------------------------ képharmonika

    private function imgAccordion(array $d): string
    {
        $items = array_slice(self::items($d), 0, 8);
        if (!$items) return '';
        $style = self::pick($d, 'style', ['image', 'solid', 'split']);
        $dir = self::pick($d, 'direction', ['horizontal', 'vertical']);
        $trigger = self::pick($d, 'trigger', ['hover', 'click']);
        $height = self::pick($d, 'height', ['m', 's', 'l']);
        $active = max(1, min(count($items), (int)($d['active'] ?? 1))) - 1;
        $radius = isset($d['radius']) && is_numeric($d['radius']) ? max(0, min(40, (int)$d['radius'])) : 16;
        $cls = "b-imgacc b-ia--{$dir} b-ia-st-{$style} b-ia-h-{$height} b-ia-g-" . self::pick($d, 'gap', ['m', 'none', 's'])
            . (!empty($d['number']) ? ' b-ia-num' : '')
            . $this->r->scoped('s-md', $this->r->colorVars(['--ia-ov' => (string)($d['overlay'] ?? ''), '--ia-ac' => (string)($d['accent'] ?? ''),
                '--ia-bg' => (string)($d['bg'] ?? ''), '--ia-fg' => (string)($d['fg'] ?? '')]) . '--ia-r:' . $radius . 'px;');
        $out = '';
        foreach ($items as $i => $it) {
            $src = BlockRenderer::safeImage((string)($it['image'] ?? ''));
            $title = (string)($it['title'] ?? '');
            $label = trim((string)($it['label'] ?? ''));
            $href = self::link((string)($it['href'] ?? ''));
            $btn = trim((string)($it['button'] ?? ''));
            $tags = '';
            foreach (self::tags((string)($it['tags'] ?? '')) as $t) $tags .= '<li>' . Escaper::html($t) . '</li>';
            $on = $i === $active;
            $own = $this->r->scoped('s-iap', $this->r->colorVars(['--ia-pbg' => (string)($it['bg'] ?? ''), '--ia-pfg' => (string)($it['fg'] ?? '')]));
            $img = $src !== '' ? '<img class="b-ia-img" src="' . Escaper::url($src) . '" alt="" loading="lazy" decoding="async">' : '<span class="b-ia-img is-empty"></span>';
            $out .= '<article class="b-ia-panel' . ($on ? ' is-active' : '') . $own . '" tabindex="0" aria-expanded="' . ($on ? 'true' : 'false') . '">'
                . ($style === 'solid' ? '' : $img)
                . (!empty($d['number']) ? '<span class="b-ia-no" aria-hidden="true">' . sprintf('%02d', $i + 1) . '</span>' : '')
                . '<div class="b-ia-body">' . ($label !== '' ? '<p class="b-ia-label">' . Escaper::html($label) . '</p>' : '')
                . '<h3 class="b-ia-title">' . Escaper::html($title) . '</h3>'
                . '<div class="b-ia-more"><div>' . (($it['text'] ?? '') !== '' ? '<p>' . BlockRenderer::inline((string)$it['text']) . '</p>' : '')
                . ($tags !== '' ? '<ul class="b-ia-tags">' . $tags . '</ul>' : '')
                . ($btn !== '' && $href !== '' ? '<a class="b-button b-button--primary b-ia-btn" href="' . Escaper::attr($href) . '">' . Escaper::html($btn) . '</a>' : '')
                . '</div></div></div></article>';
        }
        return '<div class="' . $cls . '" data-imgacc="' . $trigger . '">' . $out . '</div>';
    }
}
