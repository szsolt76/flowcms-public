<?php
declare(strict_types=1);

namespace Flow\Members;

use Flow\Database\Connection;

/** Egyszer használatos, lejáró tokenek; az adatbázisban csak SHA-256 kivonat van, így egy kiszivárgott mentésből sem használhatók. */
final class Tokens
{
    public const TTL = ['verify' => 172800, 'reset' => 3600];

    public function __construct(private readonly Connection $db) {}

    public function create(int $userId, string $kind): string
    {
        $this->db->run('DELETE FROM user_tokens WHERE (user_id = ? AND kind = ?) OR expires_at < ?', [$userId, $kind, time()]);
        $raw = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->db->run('INSERT INTO user_tokens (user_id, kind, token_hash, expires_at, created_at) VALUES (?,?,?,?,?)',
            [$userId, $kind, hash('sha256', $raw), time() + (self::TTL[$kind] ?? 3600), time()]);
        return $raw;
    }

    /** Érvényes-e (nem használja fel). */
    public function peek(string $kind, string $raw): ?int
    {
        if (!preg_match('/^[A-Za-z0-9_-]{40,60}$/', $raw)) return null;
        $id = $this->db->value('SELECT user_id FROM user_tokens WHERE token_hash = ? AND kind = ? AND expires_at >= ?', [hash('sha256', $raw), $kind, time()]);
        return $id === null ? null : (int)$id;
    }

    /** Felhasználja: a felhasználó azonosítója, vagy null, ha érvénytelen / lejárt. */
    public function consume(string $kind, string $raw): ?int
    {
        $uid = $this->peek($kind, $raw);
        if ($uid !== null) $this->db->run('DELETE FROM user_tokens WHERE user_id = ? AND kind = ?', [$uid, $kind]);
        return $uid;
    }
}
