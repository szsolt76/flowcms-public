<?php
declare(strict_types=1);

namespace Flow\Users;

use Flow\Database\Connection;
use Flow\Security\Password;

/** Felhasználók kezelése, az utolsó aktív adminisztrátor védelmével. */
final class UserRepository
{
    public const STATUSES = ['active' => 'Aktív', 'pending' => 'Megerősítésre vár', 'disabled' => 'Letiltva'];

    public function __construct(private readonly Connection $db) {}

    /** A munkamenet felhasználója; letiltott vagy törölt felhasználónál null. */
    public function current(int $id): ?CurrentUser
    {
        $u = $this->db->one('SELECT u.id, u.name, u.email, u.role, u.status, u.prefs, r.name AS role_name, r.permissions, r.menu
            FROM users u LEFT JOIN roles r ON r.slug = u.role WHERE u.id = ?', [$id]);
        if (!$u || $u['status'] !== 'active') return null;
        $perms = $u['role'] === 'admin' ? ['*'] : Permissions::sanitizePermissions(json_decode((string)($u['permissions'] ?? '[]'), true));
        return new CurrentUser((int)$u['id'], (string)$u['name'], (string)$u['email'], (string)$u['role'],
            (string)($u['role_name'] ?? $u['role']), $perms, Permissions::sanitizeMenu(json_decode((string)($u['menu'] ?? '{}'), true)),
            AdminPrefs::sanitize(json_decode((string)($u['prefs'] ?? '{}'), true)));
    }

    /** @return list<array<string,mixed>> */
    public function all(string $search = '', string $role = '', string $status = ''): array
    {
        $where = [];
        $args = [];
        if ($search !== '') {
            $where[] = "(LOWER(u.name) LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!')";
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)) . '%';
            array_push($args, $like, $like);
        }
        if ($role !== '') {
            $where[] = 'u.role = ?';
            $args[] = $role;
        }
        if ($status !== '') {
            $where[] = 'u.status = ?';
            $args[] = $status;
        }
        return $this->db->all('SELECT u.id, u.name, u.email, u.role, u.status, u.created_at, u.last_login_at, u.email_verified_at, r.name AS role_name,
            (SELECT COUNT(*) FROM content c WHERE c.author_id = u.id) AS posts
            FROM users u LEFT JOIN roles r ON r.slug = u.role'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY u.name LIMIT 1000', $args);
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->one('SELECT id, name, email, role, status, created_at, last_login_at, email_verified_at FROM users WHERE id = ?', [$id]);
    }

    public function create(string $name, string $email, string $password, string $role, string $status = 'active'): int
    {
        [$name, $email] = $this->validate($name, $email, null);
        $this->checkPassword($password);
        $this->checkRole($role);
        $now = time();
        $this->db->run('INSERT INTO users (email, name, password_hash, role, status, created_at, updated_at) VALUES (?,?,?,?,?,?,?)',
            [$email, $name, Password::hash($password), $role, isset(self::STATUSES[$status]) ? $status : 'active', $now, $now]);
        return $this->db->lastInsertId();
    }

    /** Név, e-mail, szerepkör, állapot és (ha megadták) új jelszó mentése. */
    public function update(int $id, string $name, string $email, string $role, string $status, string $password = ''): void
    {
        $user = $this->find($id) ?? throw new \InvalidArgumentException('A felhasználó nem található.');
        [$name, $email] = $this->validate($name, $email, $id);
        $this->checkRole($role);
        $status = isset(self::STATUSES[$status]) ? $status : 'active';
        if ($user['role'] === 'admin' && $user['status'] === 'active' && ($role !== 'admin' || $status !== 'active') && $this->activeAdmins() <= 1) {
            throw new \InvalidArgumentException('Ő az egyetlen aktív adminisztrátor: a szerepköre és az állapota nem változtatható.');
        }
        if ($password !== '') $this->checkPassword($password);
        $this->db->run('UPDATE users SET name = ?, email = ?, role = ?, status = ?, updated_at = ? WHERE id = ?', [$name, $email, $role, $status, time(), $id]);
        if ($password !== '') $this->setPassword($id, $password);
    }

    /** A saját profil mentése (szerepkör és állapot nélkül). */
    public function updateProfile(int $id, string $name, string $email): void
    {
        [$name, $email] = $this->validate($name, $email, $id);
        $this->db->run('UPDATE users SET name = ?, email = ?, updated_at = ? WHERE id = ?', [$name, $email, time(), $id]);
    }

    public function setPassword(int $id, string $password): void
    {
        $this->checkPassword($password);
        $this->db->run('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?', [Password::hash($password), time(), $id]);
    }

    public function verifyPassword(int $id, string $password): bool
    {
        return Password::verify($password, (string)$this->db->value('SELECT password_hash FROM users WHERE id = ?', [$id]));
    }

    public function delete(int $id): void
    {
        $user = $this->find($id) ?? throw new \InvalidArgumentException('A felhasználó nem található.');
        if ($user['role'] === 'admin' && $user['status'] === 'active' && $this->activeAdmins() <= 1) {
            throw new \InvalidArgumentException('Az egyetlen aktív adminisztrátor nem törölhető.');
        }
        // tartalmai megmaradnak (szerző nélkül)
        $this->db->run('DELETE FROM users WHERE id = ?', [$id]);
    }

    /** Az admin beállítások (színséma, vezérlőpult) mentése; csak a megadott kulcsok változnak. */
    public function savePrefs(int $id, array $changes): array
    {
        $cur = json_decode((string)$this->db->value('SELECT prefs FROM users WHERE id = ?', [$id]), true);
        $prefs = AdminPrefs::sanitize(array_replace(is_array($cur) ? $cur : [], $changes));
        $this->db->run('UPDATE users SET prefs = ? WHERE id = ?', [json_encode($prefs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $id]);
        return $prefs;
    }

    public function touchLogin(int $id): void
    {
        $this->db->run('UPDATE users SET last_login_at = ? WHERE id = ?', [time(), $id]);
    }

    public function activeAdmins(): int
    {
        return (int)$this->db->value("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'");
    }

    /** @return array{0:string,1:string} */
    private function validate(string $name, string $email, ?int $id): array
    {
        $name = mb_substr(trim(strip_tags($name)), 0, 190);
        $email = mb_strtolower(trim($email));
        if ($name === '') throw new \InvalidArgumentException('A név nem lehet üres.');
        if (strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) throw new \InvalidArgumentException('Érvénytelen e-mail cím.');
        if ($this->db->value('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $id ?? 0]) !== null) {
            throw new \InvalidArgumentException('Ezzel az e-mail címmel már van felhasználó.');
        }
        return [$name, $email];
    }

    private function checkPassword(string $password): void
    {
        if (!Password::isStrongEnough($password)) throw new \InvalidArgumentException('A jelszó legalább 12 karakter legyen.');
        if (strlen($password) > 4096) throw new \InvalidArgumentException('A jelszó túl hosszú.');
    }

    private function checkRole(string $role): void
    {
        if ($this->db->value('SELECT id FROM roles WHERE slug = ?', [$role]) === null) throw new \InvalidArgumentException('Ismeretlen szerepkör.');
    }
}
