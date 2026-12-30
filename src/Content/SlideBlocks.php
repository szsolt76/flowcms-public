<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Database\Connection;
use Flow\Security\Escaper;

/**
 * Lapozós és bejegyzés-elemek (0.45): diavetítő (teljes szélességű diák), tartalomkörhinta
 * (kártyák kézzel vagy bejegyzésekből) és blog-elrendezések (magazin, ráírt, dátumcímkés, oldalt képes, számozott).
 * JavaScript nélkül a diavetítő az első diát, a körhinta görgethető sort mutat.
 */
final class SlideBlocks
{
    public const BLOG_STYLES = ['magazine', 'overlay', 'datebadge', 'side', 'numbered'];
    private const MON = ['jan.', 'febr.', 'márc.', 'ápr.', 'máj.', 'jún.', 'júl.', 'aug.', 'szept.', 'okt.', 'nov.', 'dec.'];
    private static int $seq = 0;

    public function __construct(
        private readonly BlockRenderer $r,
        private readonly ContentBlocks $content,
        private readonly Connection $db,
        private readonly bool $editor = false,
    ) {}

    public function register(): void
    {
        $this->r->register('slider', fn(array $d): string => $this->slider($d));
        $this->r->register('carousel', fn(array $d): string => $this->carousel($d));
        $this->r->register('blog', fn(array $d): string => $this->blog($d));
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

    /** @return list<array<string,mixed>> közzétett tartalmak a Bejegyzéslista szabályai szerint */
    private function rows(array $d, int $max): array
    {
        $cat = max(0, (int)($d['category'] ?? 0));
        $source = self::pick($d, 'source', ['post', 'page', 'any']);
        $order = in_array($d['order'] ?? '', ContentBlocks::ORDERS, true) ? (string)$d['order'] : 'newest';
        return $this->content->query($cat, $source, self::int($d, 'count', 1, $max, 6), 0, $order);
    }

    private function empty(string $msg = 'Ebben a kategóriában még nincs közzétett tartalom.'): string
    {
        return $this->editor ? '<div class="cl-empty">' . Escaper::html($msg) . '</div>' : '';
    }

    // ------------------------------------------------------------------ diavetítő

    private function slider(array $d): string
    {
        $slides = self::items($d, 12);
        if (!$slides) return '';
        $effect = self::pick($d, 'effect', ['slide', 'fade', 'zoom']);
        $height = self::pick($d, 'height', ['m', 's', 'l', 'full']);
        $dots = self::pick($d, 'dots', ['dots', 'lines', 'numbers', 'none']);
        $align = self::pick($d, 'align', ['center', 'left', 'right']);
        $anim = self::pick($d, 'textAnim', ['up', 'fade', 'none']);
        $vars = $this->r->colorVars(['--sl-ov' => (string)($d['overlay'] ?? ''), '--sl-fg' => (string)($d['fg'] ?? ''), '--sl-ac' => (string)($d['accent'] ?? '')])
            . '--sl-r:' . self::int($d, 'radius', 0, 40, 0) . 'px;';
        $cls = "b-slider b-sl--{$effect} b-sl-h-{$height} b-sl-a-{$align} b-sl-t-{$anim} b-sl-d-{$dots}" . $this->r->scoped('s-sl', $vars);
        $uid = 'sl' . (++self::$seq);
        $n = count($slides);
        $out = '';
        foreach ($slides as $i => $s) {
            $src = BlockRenderer::safeImage((string)($s['image'] ?? ''));
            $own = self::pick($s, 'align', ['inherit', 'left', 'center', 'right']);
            $title = trim((string)($s['title'] ?? ''));
            $text = (string)($s['text'] ?? '');
            $btns = '';
            foreach ([['button', 'href', 'primary'], ['button2', 'href2', 'ghost']] as [$bk, $hk, $kind]) {
                $label = trim((string)($s[$bk] ?? ''));
                $href = VisualBlocks::link((string)($s[$hk] ?? ''));
                if ($label !== '' && $href !== '') $btns .= '<a class="b-sl-btn b-sl-btn--' . $kind . '" href="' . Escaper::attr($href) . '">' . Escaper::html($label) . '</a>';
            }
            $ov = $this->r->colorVars(['--sl-ov' => (string)($s['overlay'] ?? '')]);
            $out .= '<div class="b-sl-slide' . ($i === 0 ? ' is-active' : '') . ($own !== 'inherit' ? ' b-sl-a-' . $own : '') . $this->r->scoped('s-sls', $ov) . '"'
                . ' role="group" aria-roledescription="dia" aria-label="' . ($i + 1) . ' / ' . $n . '"' . ($i === 0 ? '' : ' aria-hidden="true"') . '>'
                . ($src !== '' ? '<img class="b-sl-img" src="' . Escaper::url($src) . '" alt="" ' . ($i === 0 ? 'fetchpriority="high"' : 'loading="lazy"') . ' decoding="async">' : '')
                . '<div class="b-sl-content"><div class="b-sl-inner">'
                . ($title !== '' ? '<h2 class="b-sl-title">' . Escaper::html($title) . '</h2>' : '')
                . ($text !== '' ? '<div class="b-sl-text">' . BlockRenderer::inline($text) . '</div>' : '')
                . ($btns !== '' ? '<div class="b-sl-btns">' . $btns . '</div>' : '')
                . '</div></div></div>';
        }
        $nav = '';
        if ($n > 1) {
            if (!empty($d['arrows'])) $nav .= '<button type="button" class="b-sl-arrow b-sl-prev" aria-label="Előző dia" aria-controls="' . $uid . '-t">‹</button><button type="button" class="b-sl-arrow b-sl-next" aria-label="Következő dia" aria-controls="' . $uid . '-t">›</button>';
            if ($dots !== 'none') {
                $nav .= '<div class="b-sl-dots">';
                for ($i = 0; $i < $n; $i++) $nav .= '<button type="button" class="b-sl-dot' . ($i === 0 ? ' is-active' : '') . '" aria-label="' . ($i + 1) . '. dia"' . ($i === 0 ? ' aria-current="true"' : '') . '>' . ($dots === 'numbers' ? sprintf('%02d', $i + 1) : '') . '</button>';
                $nav .= '</div>';
            }
        }
        $auto = !empty($d['autoplay']) && $n > 1 ? ' data-auto="' . self::int($d, 'interval', 2, 20, 6) . '"' : '';
        return '<section class="' . $cls . '" id="' . $uid . '" aria-roledescription="diavetítő" aria-label="' . Escaper::attr(trim((string)($d['label'] ?? '')) ?: 'Diavetítő') . '"'
            . ' data-slider' . $auto . (!empty($d['loop']) ? ' data-loop' : '') . '>'
            . '<div class="b-sl-track" id="' . $uid . '-t" aria-live="' . ($auto !== '' ? 'off' : 'polite') . '">' . $out . '</div>' . $nav
            . ($auto !== '' ? '<button type="button" class="b-sl-pause" aria-label="Automatikus lapozás megállítása"><span aria-hidden="true"></span></button>' : '')
            . '</section>';
    }

    // ------------------------------------------------------------------ tartalomkörhinta

    private function carousel(array $d): string
    {
        $mode = self::pick($d, 'mode', ['manual', 'posts']);
        $cards = [];
        if ($mode === 'posts') {
            foreach ($this->rows($d, 24) as $row) {
                $c = ContentBlocks::card($row);
                $cards[] = ['image' => $c['image'], 'label' => $c['date'], 'title' => $c['title'], 'text' => Escaper::html((string)$c['excerpt']), 'href' => $c['url']];
            }
            if (!$cards) return $this->empty();
        } else {
            foreach (self::items($d, 24) as $it) {
                $cards[] = ['image' => BlockRenderer::safeImage((string)($it['image'] ?? '')), 'label' => trim((string)($it['label'] ?? '')), 'title' => trim((string)($it['title'] ?? '')),
                    'text' => BlockRenderer::inline((string)($it['text'] ?? '')), 'href' => VisualBlocks::link((string)($it['href'] ?? ''))];
            }
            if (!$cards) return '';
        }
        $style = self::pick($d, 'style', ['card', 'overlay', 'minimal', 'side']);
        $per = self::pick($d, 'perView', ['3', '1', '2', '4']);
        $gap = self::pick($d, 'gap', ['m', 's', 'l']);
        $ratio = self::pick($d, 'ratio', ['landscape', 'square', 'portrait']);
        $arrows = self::pick($d, 'arrows', ['sides', 'bottom', 'top', 'none']);
        $showImg = !empty($d['showImage']);
        $showText = !empty($d['showText']);
        $showLabel = !empty($d['showLabel']);
        $more = trim((string)($d['more'] ?? ''));
        $vars = $this->r->colorVars(['--cc-ac' => (string)($d['accent'] ?? ''), '--cc-bg' => (string)($d['bg'] ?? ''), '--cc-fg' => (string)($d['fg'] ?? '')])
            . '--cc-r:' . self::int($d, 'radius', 0, 40, 14) . 'px;';
        $cls = "b-carousel b-cc--{$style} b-cc-p{$per} b-cc-g-{$gap} b-cc-r-{$ratio} b-cc-n-{$arrows}" . $this->r->scoped('s-cc', $vars);
        $uid = 'cc' . (++self::$seq);
        $out = '';
        foreach ($cards as $i => $c) {
            $img = $showImg && $c['image'] !== '' ? '<div class="b-cc-media"><img src="' . Escaper::url($c['image']) . '" alt="" loading="lazy" decoding="async"></div>' : '';
            $title = $c['title'] !== '' ? '<h3 class="b-cc-title">' . ($c['href'] !== '' ? '<a href="' . Escaper::attr($c['href']) . '">' . Escaper::html($c['title']) . '</a>' : Escaper::html($c['title'])) . '</h3>' : '';
            $out .= '<article class="b-cc-item' . ($img === '' ? ' b-cc-noimg' : '') . '" role="group" aria-roledescription="kártya" aria-label="' . ($i + 1) . ' / ' . count($cards) . '">' . $img
                . '<div class="b-cc-body">'
                . ($showLabel && $c['label'] !== '' ? '<span class="b-cc-label">' . Escaper::html($c['label']) . '</span>' : '')
                . $title
                . ($showText && $c['text'] !== '' ? '<div class="b-cc-text">' . $c['text'] . '</div>' : '')
                . ($more !== '' && $c['href'] !== '' ? '<a class="b-cc-more" href="' . Escaper::attr($c['href']) . '" tabindex="-1" aria-hidden="true">' . Escaper::html($more) . ' <span>→</span></a>' : '')
                . '</div></article>';
        }
        $nav = $arrows !== 'none'
            ? '<div class="b-cc-nav"><button type="button" class="b-cc-arrow b-cc-prev" aria-label="Előző" aria-controls="' . $uid . '-t">‹</button><button type="button" class="b-cc-arrow b-cc-next" aria-label="Következő" aria-controls="' . $uid . '-t">›</button></div>' : '';
        $auto = !empty($d['autoplay']) ? ' data-auto="' . self::int($d, 'interval', 2, 20, 5) . '"' : '';
        return '<section class="' . $cls . '" id="' . $uid . '" aria-roledescription="körhinta" aria-label="' . Escaper::attr(trim((string)($d['label'] ?? '')) ?: 'Körhinta') . '" data-carousel' . $auto
            . (!empty($d['loop']) ? ' data-loop' : '') . '>'
            . '<div class="b-cc-track" id="' . $uid . '-t" tabindex="0">' . $out . '</div>' . $nav
            . (!empty($d['dots']) ? '<div class="b-cc-dots" hidden></div>' : '') . '</section>';
    }

    // ------------------------------------------------------------------ blog-elrendezések

    /**
     * Kiegészítő adatok a kártyákhoz: első kategória, szerző, olvasási idő (perc, 200 szó/perc).
     * @param list<int> $ids @return array<int,array{cat:string,catSlug:string,cats:list<string>,author:string,minutes:int}>
     */
    private function extras(array $ids): array
    {
        if (!$ids) return [];
        $in = implode(',', array_fill(0, count($ids), '?'));
        $out = [];
        foreach ($ids as $id) $out[$id] = ['cat' => '', 'catSlug' => '', 'cats' => [], 'author' => '', 'minutes' => 1];
        foreach ($this->db->all("SELECT cc.content_id, c.name, c.slug FROM content_categories cc JOIN categories c ON c.id = cc.category_id WHERE cc.content_id IN ({$in}) ORDER BY c.name", $ids) as $r) {
            $o = &$out[(int)$r['content_id']];
            if ($o['cat'] === '') { $o['cat'] = (string)$r['name']; $o['catSlug'] = (string)$r['slug']; }
            $o['cats'][] = (string)$r['slug'];
            unset($o);
        }
        try {
            $rows = $this->db->all("SELECT c.id, u.name AS author, c.search_text FROM content c LEFT JOIN users u ON u.id = c.author_id WHERE c.id IN ({$in})", $ids);
        } catch (\Throwable) {
            $rows = $this->db->all("SELECT c.id, u.name AS author, '' AS search_text FROM content c LEFT JOIN users u ON u.id = c.author_id WHERE c.id IN ({$in})", $ids);
        }
        foreach ($rows as $r) {
            $words = preg_match_all('/\S+/u', (string)$r['search_text']);
            $out[(int)$r['id']]['author'] = (string)($r['author'] ?? '');
            $out[(int)$r['id']]['minutes'] = max(1, (int)ceil($words / 200));
        }
        return $out;
    }

    private function blog(array $d): string
    {
        $rows = $this->rows($d, 24);
        if (!$rows) return $this->empty();
        $style = self::pick($d, 'style', self::BLOG_STYLES);
        $cols = self::pick($d, 'columns', ['3', '2', '4']);
        $o = ['image' => !empty($d['showImage']), 'excerpt' => !empty($d['showExcerpt']), 'date' => !empty($d['showDate']), 'cat' => !empty($d['showCategory']),
              'author' => !empty($d['showAuthor']), 'reading' => !empty($d['showReading']), 'more' => trim((string)($d['more'] ?? ''))];
        $extra = $this->extras(array_map(static fn($r) => (int)$r['id'], $rows));
        $vars = $this->r->colorVars(['--bl-ac' => (string)($d['accent'] ?? ''), '--bl-bg' => (string)($d['bg'] ?? ''), '--bl-fg' => (string)($d['fg'] ?? '')])
            . '--bl-r:' . self::int($d, 'radius', 0, 40, 14) . 'px;--bl-n:' . max(1, count($rows) - 1) . ';';
        $cls = "b-blog b-bl--{$style} b-bl-c{$cols}" . $this->r->scoped('s-bl', $vars);
        $items = '';
        $tabs = [];
        foreach ($rows as $i => $row) {
            $c = ContentBlocks::card($row);
            $x = $extra[$c['id']] ?? ['cat' => '', 'catSlug' => '', 'cats' => [], 'author' => '', 'minutes' => 1];
            if ($x['cat'] !== '') $tabs[$x['catSlug']] = $x['cat'];
            foreach ($x['cats'] as $slug) $tabs[$slug] ??= $slug;
            $items .= $this->blogItem($c, $x, $o, $style, $i);
        }
        $head = '';
        $heading = trim((string)($d['heading'] ?? ''));
        $intro = trim((string)($d['intro'] ?? ''));
        if ($heading !== '' || $intro !== '') {
            $head = '<header class="b-bl-head">' . ($heading !== '' ? '<h2 class="b-bl-heading">' . Escaper::html($heading) . '</h2>' : '')
                . ($intro !== '' ? '<p class="b-bl-intro">' . Escaper::html($intro) . '</p>' : '') . '</header>';
        }
        $filter = '';
        if (!empty($d['tabs']) && count($tabs) > 1) {
            // a nevek a kategóriák közül (a slug csak akkor marad, ha nincs név)
            foreach ($this->db->all('SELECT slug, name FROM categories') as $c) if (isset($tabs[$c['slug']])) $tabs[$c['slug']] = (string)$c['name'];
            $filter = '<div class="b-bl-tabs" role="group" aria-label="Szűrés kategóriára" hidden><button type="button" class="b-bl-tab is-active" data-cat="*" aria-pressed="true">'
                . Escaper::html(trim((string)($d['allLabel'] ?? '')) ?: 'Mind') . '</button>';
            foreach ($tabs as $slug => $name) $filter .= '<button type="button" class="b-bl-tab" data-cat="' . Escaper::attr($slug) . '" aria-pressed="false">' . Escaper::html($name) . '</button>';
            $filter .= '</div>';
        }
        return '<div class="' . $cls . '"' . ($filter !== '' ? ' data-blog' : '') . '>' . $head . $filter . '<div class="b-bl-grid">' . $items . '</div></div>';
    }

    /** @param array<string,mixed> $c @param array<string,mixed> $x @param array<string,mixed> $o */
    private function blogItem(array $c, array $x, array $o, string $style, int $i): string
    {
        $url = Escaper::attr((string)$c['url']);
        $ts = $c['iso'] !== '' ? strtotime((string)$c['iso']) : 0;
        $meta = [];
        if ($o['date'] && $c['date'] !== '' && $style !== 'datebadge') $meta[] = '<time datetime="' . Escaper::attr((string)$c['iso']) . '">' . Escaper::html((string)$c['date']) . '</time>';
        if ($o['author'] && $x['author'] !== '') $meta[] = '<span class="b-bl-author">' . Escaper::html($x['author']) . '</span>';
        if ($o['reading']) $meta[] = '<span class="b-bl-read">' . $x['minutes'] . ' perc olvasás</span>';
        $metaHtml = $meta ? '<div class="b-bl-meta">' . implode('<span class="b-bl-sep" aria-hidden="true">·</span>', $meta) . '</div>' : '';
        $cat = $o['cat'] && $x['cat'] !== '' ? '<span class="b-bl-cat">' . Escaper::html($x['cat']) . '</span>' : '';
        $badge = $style === 'datebadge' && $o['date'] && $ts
            ? '<time class="b-bl-badge" datetime="' . Escaper::attr((string)$c['iso']) . '"><b>' . date('j', $ts) . '</b><span>' . self::MON[(int)date('n', $ts) - 1] . '</span></time>' : '';
        $num = $style === 'numbered' ? '<span class="b-bl-num" aria-hidden="true">' . sprintf('%02d', $i + 1) . '</span>' : '';
        $showImg = $o['image'] && $c['image'] !== '' && $style !== 'numbered';
        $img = $showImg ? '<div class="b-bl-media"><img src="' . Escaper::url((string)$c['image']) . '" alt="" loading="lazy" decoding="async">' . $badge . '</div>' : '';
        if (!$showImg && $badge !== '') $metaHtml = $badge . $metaHtml;
        $big = $style === 'magazine' && $i === 0;
        $ex = ($o['excerpt'] || $big) && $c['excerpt'] !== '' && !($style === 'magazine' && !$big) ? '<p class="b-bl-ex">' . Escaper::html((string)$c['excerpt']) . '</p>' : '';
        $more = $o['more'] !== '' ? '<span class="b-bl-more">' . Escaper::html($o['more']) . ' <span aria-hidden="true">→</span></span>' : '';
        return '<article class="b-bl-item' . ($big ? ' is-big' : '') . ($img === '' ? ' b-bl-noimg' : '') . '" data-cats="' . Escaper::attr(implode(' ', $x['cats'])) . '">'
            . '<a class="b-bl-link" href="' . $url . '">' . $num . $img
            . '<div class="b-bl-body">' . $cat . '<h3 class="b-bl-title">' . Escaper::html((string)$c['title']) . '</h3>' . $metaHtml . $ex . $more . '</div></a></article>';
    }
}
