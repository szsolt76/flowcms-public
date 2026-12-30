<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Database\Connection;
use Flow\Security\Escaper;

/**
 * Tartalmat megjelenítő blokkok:
 * - „Lista” (posts): egy kategória (vagy az összes) oldalai / bejegyzései, többféle stílusban;
 * - „Tartalom” (content): egy kiválasztott oldal vagy bejegyzés kártyaként, kiemelve vagy teljes tartalommal.
 * Csak közzétett tartalom jelenik meg. A kategóriaoldal (/kategoria/…) is ezt használja.
 */
final class ContentBlocks
{
    public const STYLES = ['cards', 'grid', 'list', 'compact', 'featured', 'slider'];
    public const ORDERS = ['newest', 'oldest', 'title', 'updated'];
    private const MONTHS = ['január', 'február', 'március', 'április', 'május', 'június', 'július', 'augusztus', 'szeptember', 'október', 'november', 'december'];
    private int $depth = 0;

    public function __construct(private readonly Connection $db, private readonly BlockRenderer $renderer, private readonly bool $editor = false) {}

    public function register(): void
    {
        $this->renderer->register('posts', fn(array $d): string => $this->posts($d));
        $this->renderer->register('content', fn(array $d): string => $this->content($d));
        $form = new \Flow\Forms\FormBlock(new \Flow\Forms\FormRepository($this->db), $this->renderer);
        $this->renderer->register('form', fn(array $d): string => $form->render($d));
        $acc = new \Flow\Members\AccountBlock(new \Flow\Members\MemberSettings(new \Flow\Core\Settings($this->db), $this->db), $this->renderer);
        $this->renderer->register('login', fn(array $d): string => $acc->login($d));
        $this->renderer->register('register', fn(array $d): string => $acc->register($d));
        (new WidgetBlocks($this->renderer, $this->db))->register();
        (new \Flow\Theme\ThemeBlocks($this->renderer, $this->db))->register();
        (new ShowcaseBlocks($this->renderer))->register();
        (new MediaBlocks($this->renderer))->register();
        (new VisualBlocks($this->renderer))->register();
        (new ScrollBlocks($this->renderer))->register();
        (new InteractiveBlocks($this->renderer))->register();
        (new FancyBlocks($this->renderer))->register();
        (new UtilityBlocks($this->renderer, $this->editor))->register();
        (new SlideBlocks($this->renderer, $this, $this->db, $this->editor))->register();
        (new EmbedBlock($this->renderer, $this->editor))->register();
        (new \Flow\Search\SearchBlock($this->renderer))->register();
        (new FeedBlocks($this->renderer, $this, $this->editor))->register();
        (new \Flow\Events\CalendarBlock($this->renderer, $this->db, $this->editor))->register();
        \Flow\Core\Pro::module()?->registerBlocks($this->renderer, $this->db, $this->editor);
        $root = dirname(__DIR__, 2);
        (new \Flow\Social\FacebookBlock($this->renderer, new \Flow\Social\FacebookFeed(new \Flow\Core\Settings($this->db), new \Flow\Security\Secrets($root), $root), $this->editor))->register();
    }

    // ------------------------------------------------------------------ lekérdezés

    /** @return list<array<string,mixed>> */
    public function query(int $category, string $source, int $limit, int $offset = 0, string $order = 'newest', ?int $exclude = null): array
    {
        [$where, $args] = $this->where($category, $source, $exclude);
        $by = match ($order) {
            'oldest'  => 'COALESCE(c.published_at, c.created_at) ASC, c.id ASC',
            'title'   => 'c.title ASC, c.id ASC',
            'updated' => 'c.updated_at DESC, c.id DESC',
            default   => 'COALESCE(c.published_at, c.created_at) DESC, c.id DESC',
        };
        $cols = \Flow\I18n\Languages::enabled() ? ', c.lang, c.tgroup' : '';
        return $this->db->all("SELECT c.id, c.type, c.slug, c.title, c.blocks, c.excerpt, c.published_at, c.created_at{$cols} FROM content c WHERE {$where} ORDER BY {$by}"
            . ' LIMIT ' . max(1, min(100, $limit)) . ' OFFSET ' . max(0, $offset), $args);
    }

    public function count(int $category, string $source): int
    {
        [$where, $args] = $this->where($category, $source, null);
        return (int)$this->db->value("SELECT COUNT(*) FROM content c WHERE {$where}", $args);
    }

    /** @return array{0:string,1:list<mixed>} */
    private function where(int $category, string $source, ?int $exclude): array
    {
        $w = ["c.status = 'published'", '(c.published_at IS NULL OR c.published_at <= ?)'];
        $args = [time()];
        if (in_array($source, ['post', 'page'], true)) { $w[] = 'c.type = ?'; $args[] = $source; }
        else $w[] = "c.type IN ('page', 'post')"; // a súgócikkek a tudásbázisban listázódnak
        if ($category > 0) { $w[] = 'c.id IN (SELECT content_id FROM content_categories WHERE category_id = ?)'; $args[] = $category; }
        if ($exclude) { $w[] = 'c.id <> ?'; $args[] = $exclude; }
        // többnyelvű oldalon a listák az aktuális nyelv tartalmait mutatják
        if (\Flow\I18n\Languages::enabled() && !$this->editor) { $w[] = 'c.lang = ?'; $args[] = \Flow\I18n\Languages::current(); }
        return [implode(' AND ', $w), $args];
    }

    /** Kártyaadatok egy tartalomból: cím, hivatkozás, dátum, kivonat és az első kép. @param array<string,mixed> $row */
    public static function card(array $row): array
    {
        $blocks = json_decode((string)($row['blocks'] ?? '[]'), true) ?: [];
        [$image, $text] = self::scan(is_array($blocks) ? $blocks : []);
        $excerpt = trim((string)($row['excerpt'] ?? '')) ?: $text;
        if (mb_strlen($excerpt) > 180) $excerpt = rtrim(mb_substr($excerpt, 0, 177), " ,.;:-–") . '…';
        $ts = (int)($row['published_at'] ?? 0) ?: (int)($row['created_at'] ?? 0);
        return ['id' => (int)$row['id'], 'type' => (string)$row['type'], 'title' => (string)$row['title'], 'url' => self::url($row),
                'image' => $image, 'excerpt' => $excerpt, 'date' => $ts ? self::date($ts) : '', 'iso' => $ts ? date('Y-m-d', $ts) : ''];
    }

    /** @param array<string,mixed> $row */
    public static function url(array $row): string
    {
        return \Flow\I18n\Languages::url($row);
    }

    public static function date(int $ts): string
    {
        return date('Y', $ts) . '. ' . self::MONTHS[(int)date('n', $ts) - 1] . ' ' . date('j', $ts) . '.';
    }

    /** Az első kép és az első szöveg a blokkokból (oszlopokban is). @return array{0:string,1:string} */
    private static function scan(array $blocks): array
    {
        $image = $text = '';
        $walk = static function (array $list) use (&$walk, &$image, &$text): void {
            foreach ($list as $b) {
                if (!is_array($b)) continue;
                $d = is_array($b['data'] ?? null) ? $b['data'] : [];
                $type = (string)($b['type'] ?? '');
                if ($image === '') {
                    $src = match ($type) { 'image' => (string)($d['src'] ?? ''), 'hero' => (string)($d['image'] ?? ''), default => '' };
                    if ($src === '' && in_array($type, ['paragraph', 'quote'], true) && preg_match('#<img[^>]+src="([^"]+)"#', (string)($d['text'] ?? ''), $m)) $src = html_entity_decode($m[1]);
                    if ($src !== '' && preg_match(RichText::IMG_URL, $src)) $image = $src;
                }
                if ($text === '') {
                    $t = match ($type) { 'paragraph', 'quote' => (string)($d['text'] ?? ''), 'hero' => (string)($d['subtitle'] ?? ''), default => '' };
                    $t = trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<br>', ' ', $t)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                    if ($t !== '' && ($type !== 'paragraph' || ($d['tag'] ?? 'p') === 'p')) $text = $t;
                }
                // oszlopok: children = [{children: [blokkok]}, …]
                if (is_array($b['children'] ?? null)) foreach ($b['children'] as $col) if (is_array($col['children'] ?? null)) $walk($col['children']);
            }
        };
        $walk($blocks);
        return [$image, $text];
    }

    // ------------------------------------------------------------------ megjelenítés

    /**
     * Tartalomlista a kiválasztott stílusban.
     * @param list<array<string,mixed>> $cards
     * @param array{columns?:int,image?:bool,excerpt?:bool,date?:bool} $o
     */
    public static function renderList(array $cards, string $style, array $o = []): string
    {
        $style = in_array($style, self::STYLES, true) ? $style : 'cards';
        $cols = in_array((int)($o['columns'] ?? 3), [2, 3, 4], true) ? (int)$o['columns'] : 3;
        $items = '';
        foreach ($cards as $i => $c) {
            $big = $style === 'featured' && $i === 0;
            $items .= self::item($c, $style === 'compact' ? false : ($o['image'] ?? true), $style === 'compact' ? false : ($o['excerpt'] ?? true) || $big, $o['date'] ?? true, $big);
        }
        if ($style === 'slider') {
            return "<div class=\"cl cl--slider cl-cols-{$cols}\" data-cl-slider><div class=\"cl-track\">{$items}</div>"
                . '<button type="button" class="cl-nav cl-prev" aria-label="Előző">‹</button><button type="button" class="cl-nav cl-next" aria-label="Következő">›</button></div>';
        }
        return "<div class=\"cl cl--{$style} cl-cols-{$cols}\">{$items}</div>";
    }

    private static function item(array $c, bool $image, bool $excerpt, bool $date, bool $big = false): string
    {
        $url = Escaper::attr((string)$c['url']);
        $img = $image && $c['image'] !== '' ? '<figure class="cl-img"><img src="' . Escaper::attr((string)$c['image']) . '" alt="" loading="lazy" decoding="async"></figure>' : '';
        $meta = $date && $c['date'] !== '' ? '<time class="cl-date" datetime="' . Escaper::attr((string)$c['iso']) . '">' . Escaper::html((string)$c['date']) . '</time>' : '';
        $ex = $excerpt && $c['excerpt'] !== '' ? '<p class="cl-excerpt">' . Escaper::html((string)$c['excerpt']) . '</p>' : '';
        return '<article class="cl-item' . ($big ? ' cl-item--big' : '') . ($img === '' ? ' cl-item--noimg' : '') . "\"><a class=\"cl-link\" href=\"{$url}\">{$img}"
            . "<div class=\"cl-body\">{$meta}<h3 class=\"cl-title\">" . Escaper::html((string)$c['title']) . "</h3>{$ex}<span class=\"cl-more\">Tovább <span aria-hidden=\"true\">→</span></span></div></a></article>";
    }

    /** Lista blokk. @param array<string,mixed> $d */
    private function posts(array $d): string
    {
        $cat = max(0, (int)($d['category'] ?? 0));
        $source = in_array($d['source'] ?? '', ['post', 'page', 'any'], true) ? (string)$d['source'] : 'post';
        $count = max(1, min(24, (int)($d['count'] ?? 6)));
        $order = in_array($d['order'] ?? '', self::ORDERS, true) ? (string)$d['order'] : 'newest';
        $cards = array_map(self::card(...), $this->query($cat, $source, $count, 0, $order));
        if (!$cards) return $this->editor ? '<div class="cl-empty">Ebben a kategóriában még nincs közzétett tartalom.</div>' : '';
        $html = self::renderList($cards, (string)($d['style'] ?? 'cards'),
            ['columns' => (int)($d['columns'] ?? 3), 'image' => !empty($d['showImage']), 'excerpt' => !empty($d['showExcerpt']), 'date' => !empty($d['showDate'])]);
        if (!empty($d['more']) && $cat > 0 && ($c = (new CategoryRepository($this->db))->find($cat))) {
            $html .= '<p class="cl-all"><a href="/kategoria/' . Escaper::attr($c['slug']) . '">Összes: ' . Escaper::html($c['name']) . ' <span aria-hidden="true">→</span></a></p>';
        }
        return '<div class="b-posts">' . $html . '</div>';
    }

    /** Tartalom blokk: egy oldal vagy bejegyzés. @param array<string,mixed> $d */
    private function content(array $d): string
    {
        $id = (int)($d['ref'] ?? 0);
        $cols = \Flow\I18n\Languages::enabled() ? ', lang, tgroup' : '';
        $row = $id > 0 ? $this->db->one("SELECT id, type, slug, title, blocks, excerpt, published_at, created_at{$cols} FROM content WHERE id = ? AND status = 'published' AND (published_at IS NULL OR published_at <= ?)", [$id, time()]) : null;
        if (!$row) return $this->editor ? '<div class="cl-empty">Válaszd ki a megjelenítendő oldalt vagy bejegyzést (csak közzétett tartalom jelenik meg).</div>' : '';
        $style = in_array($d['style'] ?? '', ['card', 'featured', 'compact', 'full'], true) ? (string)$d['style'] : 'card';
        if ($style === 'full') {
            // teljes tartalom; egymásba ágyazott tartalom-blokkok nem futnak (végtelen ciklus ellen)
            if ($this->depth > 0) return '';
            $this->depth++;
            try {
                $blocks = BlockSchema::sanitize(json_decode((string)$row['blocks'], true) ?: []);
                $inner = $this->renderer->renderAll($blocks);
            } finally {
                $this->depth--;
            }
            $title = !empty($d['showTitle']) ? '<h2 class="b-embed-title"><a href="' . Escaper::attr(self::url($row)) . '">' . Escaper::html((string)$row['title']) . '</a></h2>' : '';
            return '<section class="b-embed">' . $title . $inner . '</section>';
        }
        $card = self::card($row);
        $listStyle = ['card' => 'cards', 'featured' => 'featured', 'compact' => 'compact'][$style];
        return '<div class="b-posts b-posts--single">' . self::renderList([$card], $listStyle,
            ['columns' => 2, 'image' => !empty($d['showImage']), 'excerpt' => !empty($d['showExcerpt']), 'date' => !empty($d['showDate'])]) . '</div>';
    }
}
