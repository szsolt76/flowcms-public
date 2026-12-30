<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Database\Connection;

/** Kategóriák kezelése és a tartalmak hozzárendelése. */
final class CategoryRepository
{
    public const MAX = 500;

    public function __construct(private readonly Connection $db) {}

    /** @return list<array{id:int,name:string,slug:string,description:string,count:int}> */
    public function all(): array
    {
        $rows = $this->db->all('SELECT c.id, c.name, c.slug, c.description, COUNT(cc.content_id) AS cnt FROM categories c
            LEFT JOIN content_categories cc ON cc.category_id = c.id GROUP BY c.id, c.name, c.slug, c.description ORDER BY c.name');
        return array_map(static fn($r) => ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'slug' => (string)$r['slug'],
            'description' => (string)($r['description'] ?? ''), 'count' => (int)$r['cnt']], $rows);
    }

    /** @return list<array{0:int,1:string}> */
    public function options(): array
    {
        return array_map(static fn($r) => [(int)$r['id'], (string)$r['name']], $this->db->all('SELECT id, name FROM categories ORDER BY name'));
    }

    /** @return array{id:int,name:string,slug:string,description:string}|null */
    public function find(int $id): ?array
    {
        $r = $this->db->one('SELECT id, name, slug, description FROM categories WHERE id = ?', [$id]);
        return $r ? self::row($r) : null;
    }

    /** @return array{id:int,name:string,slug:string,description:string}|null */
    public function findBySlug(string $slug): ?array
    {
        $r = $this->db->one('SELECT id, name, slug, description FROM categories WHERE slug = ?', [$slug]);
        return $r ? self::row($r) : null;
    }

    public function create(string $name, string $description = ''): int
    {
        $name = self::clean($name, 120);
        if ($name === '') throw new \InvalidArgumentException('A kategória neve nem lehet üres.');
        if ((int)$this->db->value('SELECT COUNT(*) FROM categories') >= self::MAX) throw new \InvalidArgumentException('Legfeljebb ' . self::MAX . ' kategória lehet.');
        $existing = $this->db->value('SELECT id FROM categories WHERE LOWER(name) = LOWER(?)', [$name]);
        if ($existing !== null) return (int)$existing;
        $this->db->run('INSERT INTO categories (name, slug, description, created_at) VALUES (?, ?, ?, ?)',
            [$name, $this->uniqueSlug(ContentRepository::slugify($name), null), self::clean($description, 1000), time()]);
        return $this->db->lastInsertId();
    }

    public function update(int $id, string $name, string $slug, string $description): void
    {
        $name = self::clean($name, 120);
        if ($name === '') throw new \InvalidArgumentException('A kategória neve nem lehet üres.');
        $slug = $this->uniqueSlug(ContentRepository::slugify($slug !== '' ? $slug : $name), $id);
        $this->db->run('UPDATE categories SET name = ?, slug = ?, description = ? WHERE id = ?', [$name, $slug, self::clean($description, 1000), $id]);
    }

    public function delete(int $id): void
    {
        $this->db->run('DELETE FROM content_categories WHERE category_id = ?', [$id]);
        $this->db->run('DELETE FROM categories WHERE id = ?', [$id]);
    }

    /** @return list<int> */
    public function forContent(int $contentId): array
    {
        return array_map('intval', array_column($this->db->all('SELECT category_id FROM content_categories WHERE content_id = ?', [$contentId]), 'category_id'));
    }

    /** @param list<int> $ids csak létező kategóriák maradnak meg */
    public function setForContent(int $contentId, array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($i) => $i > 0)));
        $valid = $ids ? array_map('intval', array_column($this->db->all(
            'SELECT id FROM categories WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids), 'id')) : [];
        $this->db->transaction(function (Connection $db) use ($contentId, $valid): void {
            $db->run('DELETE FROM content_categories WHERE content_id = ?', [$contentId]);
            foreach ($valid as $cid) $db->run('INSERT INTO content_categories (content_id, category_id) VALUES (?, ?)', [$contentId, $cid]);
        });
    }

    private function uniqueSlug(string $slug, ?int $except): string
    {
        $base = substr($slug, 0, 120);
        $slug = $base;
        for ($i = 2; $this->db->value('SELECT id FROM categories WHERE slug = ? AND id <> ?', [$slug, $except ?? 0]) !== null; $i++) $slug = $base . '-' . $i;
        return $slug;
    }

    private static function clean(string $s, int $max): string
    {
        return mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F]/u', ' ', $s)), 0, $max);
    }

    /** @param array<string,mixed> $r */
    private static function row(array $r): array
    {
        return ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'slug' => (string)$r['slug'], 'description' => (string)($r['description'] ?? '')];
    }
}
