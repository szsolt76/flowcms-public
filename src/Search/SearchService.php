<?php
declare(strict_types=1);

namespace Flow\Search;

use Flow\Database\Connection;
use Flow\Security\Escaper;

/** Keresés a közzétett tartalmakban: szavanként (mind kell), ékezet- és kisbetű-független, a cím találata többet ér. */
final class SearchService
{
    public const SOURCES = ['any', 'post', 'page', 'doc'];
    /** Találattípusok megnevezése. */
    public const LABELS = ['page' => 'Oldal', 'post' => 'Bejegyzés', 'doc' => 'Súgócikk'];

    public function __construct(private readonly Connection $db) {}

    /** @return list<string> a kereső szavai (kisbetűs, ékezet nélküli) */
    public static function terms(string $q): array
    {
        $words = preg_split('/[\s,;:!?"„”()\[\]]+/u', SearchIndex::fold(mb_substr($q, 0, 200))) ?: [];
        $words = array_values(array_unique(array_filter($words, static fn($w) => mb_strlen($w) >= 2)));
        return array_slice($words, 0, 6);
    }

    /**
     * @return array{total:int,items:list<array{id:int,title:string,url:string,type:string,date:int,snippet:string}>}
     */
    public function search(string $q, string $source = 'any', int $category = 0, int $page = 1, int $per = 10, ?string $lang = null): array
    {
        $terms = self::terms($q);
        if ($terms === []) return ['total' => 0, 'items' => []];
        try {
            (new SearchIndex($this->db))->fillMissing();
        } catch (\Throwable) {
            return ['total' => 0, 'items' => []]; // a migráció még nem futott le
        }
        $w = ["c.status = 'published'", '(c.published_at IS NULL OR c.published_at <= ?)'];
        $args = [time()];
        $kb = (bool)\Flow\Core\Pro::module()?->docsSearchable();
        if ($source === 'doc' && !$kb) return ['total' => 0, 'items' => []];
        if (in_array($source, ['post', 'page', 'doc'], true)) { $w[] = 'c.type = ?'; $args[] = $source; }
        else $w[] = $kb ? "c.type IN ('page', 'post', 'doc')" : "c.type IN ('page', 'post')";
        if ($category > 0) { $w[] = 'c.id IN (SELECT content_id FROM content_categories WHERE category_id = ?)'; $args[] = $category; }
        if ($lang !== null) { $w[] = 'c.lang = ?'; $args[] = $lang; }
        foreach ($terms as $t) { $w[] = "c.search_text LIKE ? ESCAPE '!'"; $args[] = '%' . strtr($t, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%'; }
        $special = $this->specialIds();
        if ($special) { $w[] = 'c.id NOT IN (' . implode(',', $special) . ')'; }
        $rows = $this->db->all('SELECT c.id, c.type, c.slug, c.title, c.excerpt, c.blocks, c.lang, c.published_at, c.created_at, c.search_text FROM content c WHERE '
            . implode(' AND ', $w) . ' ORDER BY COALESCE(c.published_at, c.created_at) DESC LIMIT 300', $args);
        foreach ($rows as &$r) {
            $title = SearchIndex::fold((string)$r['title']);
            $score = 0;
            foreach ($terms as $t) {
                if (str_contains($title, $t)) $score += $title === $t ? 40 : 12;
                $score += min(10, substr_count((string)$r['search_text'], $t));
            }
            $r['score'] = $score;
        }
        unset($r);
        usort($rows, static fn($a, $b) => [$b['score'], (int)($b['published_at'] ?: $b['created_at'])] <=> [$a['score'], (int)($a['published_at'] ?: $a['created_at'])]);
        $total = count($rows);
        $items = [];
        foreach (array_slice($rows, max(0, ($page - 1) * $per), $per) as $r) {
            $blocks = json_decode((string)$r['blocks'], true);
            $text = trim((string)$r['excerpt']) . ' ' . SearchIndex::text(is_array($blocks) ? $blocks : []);
            $items[] = [
                'id' => (int)$r['id'], 'title' => (string)$r['title'], 'url' => \Flow\I18n\Languages::url($r), 'type' => (string)$r['type'],
                'date' => (int)($r['published_at'] ?: $r['created_at']), 'snippet' => self::snippet(trim($text), $terms),
            ];
        }
        return ['total' => $total, 'items' => $items];
    }

    /** @return list<int> a 404-es, karbantartási és belépési oldalak nem találatok */
    private function specialIds(): array
    {
        $s = json_decode((string)(new \Flow\Core\Settings($this->db))->get('special', '{}'), true);
        return is_array($s) ? array_values(array_filter(array_map('intval', [$s['notFound'] ?? 0, $s['maintenance'] ?? 0, $s['login'] ?? 0]))) : [];
    }

    /** Kivonat a találat körül, a keresett szavak <mark>-kal kiemelve (HTML-biztos). @param list<string> $terms */
    public static function snippet(string $text, array $terms, int $len = 180): string
    {
        if ($text === '') return '';
        $folded = SearchIndex::fold($text);
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));
        if (mb_strlen($folded) !== mb_strlen($text)) $folded = mb_strtolower($text); // ritka eset (pl. ß): kiemelés ékezettel
        $pos = null;
        foreach ($terms as $t) { $p = mb_strpos($folded, $t); if ($p !== false && ($pos === null || $p < $pos)) $pos = $p; }
        $start = $pos === null ? 0 : max(0, $pos - 50);
        if ($start > 0) { $sp = mb_strpos($text, ' ', $start); if ($sp !== false && $sp < $start + 20) $start = $sp + 1; }
        $piece = mb_substr($text, $start, $len);
        $fpiece = mb_substr($folded, $start, $len);
        // kiemelendő szakaszok
        $marks = [];
        foreach ($terms as $t) {
            $off = 0;
            while (($p = mb_strpos($fpiece, $t, $off)) !== false) { $marks[] = [$p, $p + mb_strlen($t)]; $off = $p + 1; }
        }
        usort($marks, static fn($a, $b) => $a[0] <=> $b[0]);
        $out = '';
        $at = 0;
        foreach ($marks as [$a, $b]) {
            if ($a < $at) { if ($b > $at) { $out .= '<mark>' . Escaper::html(mb_substr($piece, $at, $b - $at)) . '</mark>'; $at = $b; } continue; }
            $out .= Escaper::html(mb_substr($piece, $at, $a - $at)) . '<mark>' . Escaper::html(mb_substr($piece, $a, $b - $a)) . '</mark>';
            $at = $b;
        }
        $out .= Escaper::html(mb_substr($piece, $at));
        return ($start > 0 ? '…' : '') . $out . ($start + $len < mb_strlen($text) ? '…' : '');
    }
}
