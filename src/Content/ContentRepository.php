<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Database\Connection;

final class ContentRepository
{
    public function __construct(private readonly Connection $db) {}

    /** @return array<string,mixed>|null */
    public function findPublished(string $type, string $slug): ?array
    {
        return $this->db->one(
            "SELECT * FROM content WHERE type = ? AND slug = ? AND status = 'published' AND (published_at IS NULL OR published_at <= ?)",
            [$type, $slug, time()],
        );
    }

    /** Egy nyelv kezdőlapja: az alapnyelvi kezdőlap közzétett fordítása. @return array<string,mixed>|null */
    public function findHomeTranslation(string $lang): ?array
    {
        $home = \Flow\I18n\Languages::homeId();
        if ($home === null || $lang === '') return null;
        return $this->db->one(
            "SELECT * FROM content WHERE type = 'page' AND lang = ? AND (tgroup = ? OR id = ?) AND status = 'published' AND (published_at IS NULL OR published_at <= ?) ORDER BY id LIMIT 1",
            [$lang, $home, $home, time()],
        );
    }

    /**
     * Egy tartalom nyelvi változatai (önmagát is beleértve), nyelvenként egy.
     * @param array<string,mixed> $item
     * @return list<array<string,mixed>>
     */
    public function translations(array $item, bool $publishedOnly = false): array
    {
        $group = (int)($item['tgroup'] ?? 0) ?: (int)$item['id'];
        $sql = 'SELECT id, type, slug, title, lang, tgroup, status, published_at FROM content WHERE (id = ? OR tgroup = ?)';
        $args = [$group, $group];
        if ($publishedOnly) { $sql .= " AND status = 'published' AND (published_at IS NULL OR published_at <= ?)"; $args[] = time(); }
        $out = [];
        foreach ($this->db->all($sql . ' ORDER BY id', $args) as $row) $out[(string)$row['lang']] ??= $row;
        return array_values($out);
    }

    /**
     * Fordítás létrehozása: a tartalom másolata a megadott nyelven, piszkozatként, ugyanabban a csoportban.
     * Ha már van ilyen nyelvű változat, annak azonosítóját adja vissza.
     */
    public function createTranslation(int $id, string $lang, ?int $authorId): int
    {
        $item = $this->find($id) ?? throw new \InvalidArgumentException('A tartalom nem található.');
        foreach ($this->translations($item) as $t) if ((string)$t['lang'] === $lang) return (int)$t['id'];
        $group = (int)($item['tgroup'] ?? 0) ?: (int)$item['id'];
        $slugBase = $item['slug'] === \Flow\I18n\Languages::HOME_SLUG ? 'kezdolap-' . ($lang ?: 'alap') : $item['slug'] . '-' . ($lang ?: 'alap');
        $blocks = json_decode((string)$item['blocks'], true) ?: [];
        $newId = $this->save(null, (string)$item['type'], $slugBase, (string)$item['title'], is_array($blocks) ? $blocks : [], 'draft', $authorId, (string)($item['layout'] ?? ''));
        $this->db->run('UPDATE content SET lang = ?, tgroup = ? WHERE id = ?', [$lang, $group, $newId]);
        $this->copyExtras($item, $newId);
        if ((int)($item['tgroup'] ?? 0) === 0) $this->db->run('UPDATE content SET tgroup = ? WHERE id = ?', [$group, $group]);
        return $newId;
    }

    /**
     * Klónozás: független másolat ugyanazon a nyelven, piszkozatként („… (másolat)” címmel, egyedi webcímmel).
     * A kategóriák, a kivonat és az elrendezés is átkerül.
     */
    public function duplicate(int $id, ?int $authorId): int
    {
        $item = $this->find($id) ?? throw new \InvalidArgumentException('A tartalom nem található.');
        $blocks = json_decode((string)$item['blocks'], true) ?: [];
        $title = mb_substr((string)$item['title'], 0, 240) . ' (másolat)';
        $newId = $this->save(null, (string)$item['type'], $item['slug'] . '-masolat', $title, is_array($blocks) ? $blocks : [], 'draft', $authorId, (string)($item['layout'] ?? ''));
        if (array_key_exists('lang', $item)) $this->db->run('UPDATE content SET lang = ? WHERE id = ?', [(string)$item['lang'], $newId]);
        $this->copyExtras($item, $newId);
        return $newId;
    }

    /** Kivonat és kategóriák átvitele egy másolatra. @param array<string,mixed> $from */
    private function copyExtras(array $from, int $to): void
    {
        $this->db->run('UPDATE content SET excerpt = ? WHERE id = ?', [$from['excerpt'] ?? null, $to]);
        if (array_key_exists('bg', $from)) $this->db->run('UPDATE content SET bg = ? WHERE id = ?', [$from['bg'], $to]);
        if (array_key_exists('theme', $from)) $this->db->run('UPDATE content SET theme = ? WHERE id = ?', [$from['theme'], $to]);
        if (array_key_exists('kb_cat', $from)) $this->db->run('UPDATE content SET kb_cat = ?, kb_sort = ? WHERE id = ?', [(int)$from['kb_cat'], (int)($from['kb_sort'] ?? 0), $to]);
        foreach ($this->db->all('SELECT category_id FROM content_categories WHERE content_id = ?', [(int)$from['id']]) as $c) {
            $this->db->run('INSERT INTO content_categories (content_id, category_id) VALUES (?, ?)', [$to, (int)$c['category_id']]);
        }
    }

    /** A tartalom nyelvének módosítása (egy csoportban nyelvenként egy változat lehet). */
    public function setLang(int $id, string $lang): bool
    {
        $item = $this->find($id);
        if (!$item) return false;
        foreach ($this->translations($item) as $t) if ((string)$t['lang'] === $lang && (int)$t['id'] !== $id) return false;
        $this->db->run('UPDATE content SET lang = ? WHERE id = ?', [$lang, $id]);
        return true;
    }

    /** @return list<array<string,mixed>> */
    public function latestPosts(int $limit = 10): array
    {
        return $this->db->all(
            "SELECT id, slug, title, excerpt, published_at FROM content WHERE type = 'post' AND status = 'published' AND (published_at IS NULL OR published_at <= ?) ORDER BY published_at DESC LIMIT " . max(1, min(100, $limit)),
            [time()],
        );
    }

    /** @return array<string,mixed>|null */
    /** Az oldal saját háttere (SiteStyle::sanitizePageBg); null = a weboldal beállítása. */
    public function setBg(int $id, mixed $bg): void
    {
        $clean = SiteStyle::sanitizePageBg($bg);
        $this->db->run('UPDATE content SET bg = ? WHERE id = ?', [$clean === null ? null : json_encode($clean, JSON_UNESCAPED_SLASHES), $id]);
    }

    /** Az oldal saját témája (Megjelenés → Témák); null vagy '' = a weboldal aktív témája. */
    public function setTheme(int $id, ?string $theme): void
    {
        $theme = $theme !== null && preg_match('/^[a-z0-9]{1,40}$/', $theme) ? $theme : null;
        $this->db->run('UPDATE content SET theme = ? WHERE id = ?', [$theme, $id]);
    }

    public function pageTheme(int $id): ?string
    {
        try {
            $v = $this->db->value('SELECT theme FROM content WHERE id = ?', [$id]);
        } catch (\Throwable) {
            return null; // a migráció még nem futott le
        }
        return is_string($v) && $v !== '' ? $v : null;
    }

    /** @return array<string,mixed>|null */
    public function pageBg(int $id): ?array
    {
        try {
            $raw = $this->db->value('SELECT bg FROM content WHERE id = ?', [$id]);
        } catch (\Throwable) {
            return null; // a migráció még nem futott le
        }
        return is_string($raw) && $raw !== '' ? SiteStyle::sanitizePageBg(json_decode($raw, true)) : null;
    }

    public function find(int $id): ?array
    {
        return $this->db->one('SELECT * FROM content WHERE id = ?', [$id]);
    }

    /** @return list<array<string,mixed>> */
    public function listByType(string $type, ?int $authorId = null): array
    {
        return $this->db->all(
            'SELECT c.id, c.type, c.slug, c.title, c.status, c.published_at, c.updated_at, c.author_id, c.lang, c.tgroup, u.name AS author
             FROM content c LEFT JOIN users u ON u.id = c.author_id
             WHERE c.type = ?' . ($authorId !== null ? ' AND c.author_id = ' . (int)$authorId : '') . ' ORDER BY c.updated_at DESC, c.id DESC LIMIT 500',
            [$type],
        );
    }

    /** @return list<array<string,mixed>> */
    public function revisions(int $contentId, int $limit = 30): array
    {
        return $this->db->all(
            'SELECT r.id, r.title, r.created_at, u.name AS author FROM content_revisions r
             LEFT JOIN users u ON u.id = r.author_id WHERE r.content_id = ? ORDER BY r.id DESC LIMIT ' . max(1, min(200, $limit)),
            [$contentId],
        );
    }

    /** @return array<string,mixed>|null */
    public function revision(int $contentId, int $revisionId): ?array
    {
        return $this->db->one('SELECT * FROM content_revisions WHERE id = ? AND content_id = ?', [$revisionId, $contentId]);
    }

    public function delete(int $id): void
    {
        $this->db->run('DELETE FROM content WHERE id = ?', [$id]);
        try { $this->db->run('DELETE FROM kb_feedback WHERE content_id = ?', [$id]); } catch (\Throwable) { /* a tudásbázis táblái még nincsenek meg */ }
    }

    /** Ütközés esetén -2, -3 ... utótagot kap a slug. */
    public function uniqueSlug(string $type, string $slug, ?int $exceptId): string
    {
        $base = $slug;
        for ($i = 2; ; $i++) {
            $taken = $this->db->value('SELECT id FROM content WHERE type = ? AND slug = ? AND id <> ?', [$type, $slug, $exceptId ?? 0]);
            if ($taken === null) return $slug;
            $slug = substr($base, 0, 170) . '-' . $i;
        }
    }

    /** Ment egy tartalmat, és revíziót készít. @param list<array<string,mixed>> $blocks */
    public function save(?int $id, string $type, string $slug, string $title, array $blocks, string $status, ?int $authorId, ?string $layout = null, ?int $publishAt = null, bool $publishNow = false): int
    {
        $slug = $this->uniqueSlug($type, self::slugify($slug !== '' ? $slug : $title), $id);
        $json = json_encode($blocks, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $now  = time();
        return $this->db->transaction(function (Connection $db) use ($id, $type, $slug, $title, $json, $status, $authorId, $now, $layout, $publishAt, $publishNow): int {
            if ($id === null) {
                $db->run(
                    'INSERT INTO content (type, slug, title, blocks, status, author_id, published_at, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?)',
                    [$type, $slug, $title, $json, $status, $authorId, $status === 'published' ? ($publishAt ?? $now) : $publishAt, $now, $now],
                );
                $id = $db->lastInsertId();
            } else {
                $db->run(
                    'UPDATE content SET slug = ?, title = ?, blocks = ?, status = ?, updated_at = ?, published_at = COALESCE(published_at, ?) WHERE id = ?',
                    [$slug, $title, $json, $status, $now, $status === 'published' ? $now : null, $id],
                );
                // megadott (időzített vagy visszadátumozott) közzétételi idő; „most” = az időzítés megszüntetése
                if ($publishAt !== null) {
                    $db->run('UPDATE content SET published_at = ? WHERE id = ?', [$publishAt, $id]);
                } elseif ($publishNow) {
                    $db->run('UPDATE content SET published_at = ? WHERE id = ? AND published_at > ?', [$now, $id, $now]);
                }
            }
            if ($layout !== null) $db->run('UPDATE content SET layout = ? WHERE id = ?', [SiteLayout::validLayout($layout), $id]);
            $db->run('INSERT INTO content_revisions (content_id, title, blocks, author_id, created_at) VALUES (?,?,?,?,?)',
                [$id, $title, $json, $authorId, $now]);
            try {
                (new \Flow\Maintenance\Cleanup($db, new \Flow\Core\Settings($db)))->afterSave($id);
            } catch (\Throwable) {
                // előzmény-korlát: nem akadályozhatja a mentést
            }
            try {
                (new \Flow\Search\SearchIndex($db))->update($id);
            } catch (\Throwable) {
                // a keresőoszlop még nincs meg (frissítés közben) – a kereső később pótolja
            }
            return $id;
        });
    }

    public static function slugify(string $s): string
    {
        $map = ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ö'=>'o','ő'=>'o','ú'=>'u','ü'=>'u','ű'=>'u'];
        $s = strtr(mb_strtolower($s, 'UTF-8'), $map);
        if (function_exists('iconv')) {
            $s = (string)@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        }
        $s = trim((string)preg_replace('#[^a-z0-9]+#', '-', $s), '-');
        return $s !== '' ? substr($s, 0, 180) : 'oldal';
    }
}
