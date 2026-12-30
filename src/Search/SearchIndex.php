<?php
declare(strict_types=1);

namespace Flow\Search;

use Flow\Content\BlockSchema;
use Flow\Database\Connection;

/**
 * Keresési index: a tartalom címe, kivonata és az elemek szövegei egyetlen kisbetűs, ékezet nélküli szövegként
 * (content.search_text). Mentéskor frissül; a hiányzókat a kereső első használatkor pótolja (régi tartalmak, visszaállítás).
 */
final class SearchIndex
{
    /** Ezek a szöveges mezők nem a látogatónak szóló szövegek (címek, képek, technikai beállítások). */
    private const SKIP = ['src', 'href', 'url', 'image', 'poster', 'icon', 'font', 'page', 'target', 'regUrl', 'loginUrl', 'redirect', 'email',
        'fImage', 'bImage', 'category', 'source', 'address', 'allLabel', 'homeLabel', 'doneText', 'empty', 'tags'];

    public function __construct(private readonly Connection $db) {}

    /** Kisbetűs, ékezet nélküli alak (a keresés ékezet- és kis/nagybetű-független). */
    public static function fold(string $s): string
    {
        $s = mb_strtolower($s, 'UTF-8');
        $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ö' => 'o', 'ő' => 'o', 'ú' => 'u', 'ü' => 'u', 'ű' => 'u',
            'ä' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a', 'ç' => 'c', 'č' => 'c', 'ć' => 'c', 'ď' => 'd', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'ě' => 'e',
            'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ľ' => 'l', 'ĺ' => 'l', 'ł' => 'l', 'ñ' => 'n', 'ň' => 'n', 'ń' => 'n', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ø' => 'o',
            'ř' => 'r', 'ŕ' => 'r', 'š' => 's', 'ś' => 's', 'ș' => 's', 'ş' => 's', 'ť' => 't', 'ț' => 't', 'ţ' => 't', 'ù' => 'u', 'û' => 'u', 'ů' => 'u',
            'ý' => 'y', 'ÿ' => 'y', 'ž' => 'z', 'ź' => 'z', 'ż' => 'z', 'ß' => 'ss', 'ă' => 'a', 'đ' => 'd']);
        return trim((string)preg_replace('/\s+/u', ' ', $s));
    }

    /** A tartalom olvasható szövege (cím nélkül): az elemek szövegei, a fülek, oszlopok tartalmával együtt. */
    public static function text(array $blocks): string
    {
        $out = [];
        $walk = static function (array $list) use (&$walk, &$out): void {
            foreach ($list as $b) {
                if (!is_array($b) || !is_string($b['type'] ?? null)) continue;
                $spec = BlockSchema::TYPES[$b['type']] ?? [];
                $d = is_array($b['data'] ?? null) ? $b['data'] : [];
                self::collect($spec, $d, $out);
                if (is_array($b['children'] ?? null)) foreach ($b['children'] as $col) if (is_array($col['children'] ?? null)) $walk($col['children']);
            }
        };
        $walk($blocks);
        $txt = implode(' ', $out);
        $txt = str_replace(['<br>', '</p>', '</li>', '</h2>', '</h3>', '</td>'], ' ', $txt);
        return trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($txt), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /** @param array<string,array> $spec @param array<string,mixed> $d @param list<string> $out */
    private static function collect(array $spec, array $d, array &$out): void
    {
        foreach ($spec as $k => $s) {
            if (in_array($k, self::SKIP, true) || !isset($d[$k])) continue;
            $v = $d[$k];
            switch ($s[0]) {
                case 'rich':
                case 'string':
                    if (is_string($v) && $v !== '' && !preg_match('~^(https?:|/|#)~', $v)) $out[] = $v;
                    break;
                case 'items':
                    if (is_array($v)) foreach ($v as $it) if (is_array($it)) self::collect($s[2], $it, $out);
                    break;
                case 'grid':
                    if (is_array($v)) foreach ($v as $row) if (is_array($row)) foreach ($row as $c) if (is_string($c)) $out[] = $c;
                    break;
            }
        }
    }

    /** A kereshető alak: cím + kivonat + szöveg, ékezet nélkül. */
    public static function build(string $title, ?string $excerpt, string $blocksJson): string
    {
        $blocks = json_decode($blocksJson, true);
        return mb_substr(self::fold($title . ' ' . (string)$excerpt . ' ' . self::text(is_array($blocks) ? $blocks : [])), 0, 60000);
    }

    public function update(int $id): void
    {
        $row = $this->db->one('SELECT title, excerpt, blocks FROM content WHERE id = ?', [$id]);
        if ($row) $this->db->run('UPDATE content SET search_text = ? WHERE id = ?', [self::build((string)$row['title'], $row['excerpt'], (string)$row['blocks']), $id]);
    }

    /** A még nem indexelt tartalmak pótlása (egyszerre legfeljebb $max). */
    public function fillMissing(int $max = 500): int
    {
        $n = 0;
        foreach ($this->db->all('SELECT id FROM content WHERE search_text IS NULL LIMIT ' . max(1, $max)) as $r) { $this->update((int)$r['id']); $n++; }
        return $n;
    }
}
