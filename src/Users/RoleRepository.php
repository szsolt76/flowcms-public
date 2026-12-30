<?php
declare(strict_types=1);

namespace Flow\Users;

use Flow\Database\Connection;

/** Szerepkörök: beépített (admin, szerkesztő, szerző, tag) és egyediek. */
final class RoleRepository
{
    public function __construct(private readonly Connection $db) {}

    /** @return list<array<string,mixed>> felhasználószámmal */
    public function all(): array
    {
        $rows = $this->db->all('SELECT r.*, (SELECT COUNT(*) FROM users u WHERE u.role = r.slug) AS users FROM roles r ORDER BY r.builtin DESC, r.id');
        return array_map($this->hydrate(...), $rows);
    }

    /** @return array<string,string> slug => név */
    public function options(): array
    {
        $out = [];
        foreach ($this->db->all('SELECT slug, name FROM roles ORDER BY builtin DESC, id') as $r) {
            $out[(string)$r['slug']] = (string)$r['name'];
        }
        return $out;
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $r = $this->db->one('SELECT r.*, (SELECT COUNT(*) FROM users u WHERE u.role = r.slug) AS users FROM roles r WHERE r.id = ?', [$id]);
        return $r ? $this->hydrate($r) : null;
    }

    /** @return array<string,mixed>|null */
    public function findBySlug(string $slug): ?array
    {
        $r = $this->db->one('SELECT * FROM roles WHERE slug = ?', [$slug]);
        return $r ? $this->hydrate($r) : null;
    }

    public function create(string $name, ?string $copyFrom = null): int
    {
        $name = $this->name($name);
        $base = \Flow\Content\ContentRepository::slugify($name);
        $base = substr($base !== '' ? $base : 'szerepkor', 0, 34);
        $slug = $base;
        for ($i = 2; $this->db->value('SELECT id FROM roles WHERE slug = ?', [$slug]) !== null; $i++) {
            $slug = $base . '-' . $i;
        }
        $src = $copyFrom !== null ? $this->findBySlug($copyFrom) : null;
        $perms = $src && $src['slug'] !== 'admin' ? $src['permissions'] : ['admin.access', 'dashboard'];
        $menu = $src ? $src['menu'] : Permissions::sanitizeMenu([]);
        $this->db->run('INSERT INTO roles (slug, name, permissions, menu, builtin, created_at) VALUES (?,?,?,?,0,?)',
            [$slug, $name, json_encode($perms), json_encode($menu, JSON_UNESCAPED_UNICODE), time()]);
        return $this->db->lastInsertId();
    }

    /** Az admin szerepkör jogosultságai nem módosíthatók (mindig minden), csak a neve és a menüje. */
    public function update(int $id, string $name, mixed $permissions, mixed $menu): void
    {
        $role = $this->find($id) ?? throw new \InvalidArgumentException('A szerepkör nem található.');
        $perms = $role['slug'] === 'admin' ? ['*'] : Permissions::sanitizePermissions($permissions);
        $this->db->run('UPDATE roles SET name = ?, permissions = ?, menu = ? WHERE id = ?', [
            $this->name($name), json_encode($perms), json_encode(Permissions::sanitizeMenu($menu), JSON_UNESCAPED_UNICODE), $id,
        ]);
    }

    public function delete(int $id): void
    {
        $role = $this->find($id) ?? throw new \InvalidArgumentException('A szerepkör nem található.');
        if ($role['builtin']) throw new \InvalidArgumentException('Beépített szerepkör nem törölhető.');
        if ($role['users'] > 0) throw new \InvalidArgumentException('Ehhez a szerepkörhöz még ' . $role['users'] . ' felhasználó tartozik: előbb sorold át őket.');
        $this->db->run('DELETE FROM roles WHERE id = ?', [$id]);
    }

    private function name(string $name): string
    {
        $name = mb_substr(trim(strip_tags($name)), 0, 120);
        if ($name === '') throw new \InvalidArgumentException('A szerepkör neve nem lehet üres.');
        return $name;
    }

    /** @param array<string,mixed> $r @return array<string,mixed> */
    private function hydrate(array $r): array
    {
        $perms = json_decode((string)$r['permissions'], true);
        $r['id'] = (int)$r['id'];
        $r['builtin'] = (int)$r['builtin'] === 1;
        $r['permissions'] = $r['slug'] === 'admin' ? ['*'] : Permissions::sanitizePermissions($perms);
        $r['menu'] = Permissions::sanitizeMenu(json_decode((string)$r['menu'], true));
        if (isset($r['users'])) $r['users'] = (int)$r['users'];
        return $r;
    }
}
