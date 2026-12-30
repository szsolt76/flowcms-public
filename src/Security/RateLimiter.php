<?php
declare(strict_types=1);

namespace Flow\Security;

use Flow\Database\Connection;

/** Csúszóablakos korlátozás (pl. belépési próbálkozások), adatbázisban tárolva. */
final class RateLimiter
{
    public function __construct(private readonly Connection $db) {}

    public function tooManyAttempts(string $key, int $max, int $windowSeconds): bool
    {
        $since = time() - $windowSeconds;
        $count = (int)$this->db->value(
            'SELECT COUNT(*) FROM login_attempts WHERE attempt_key = ? AND created_at > ?',
            [hash('sha256', $key), $since],
        );
        return $count >= $max;
    }

    public function hit(string $key): void
    {
        $this->db->run('INSERT INTO login_attempts (attempt_key, created_at) VALUES (?, ?)', [hash('sha256', $key), time()]);
    }

    public function clear(string $key): void
    {
        $this->db->run('DELETE FROM login_attempts WHERE attempt_key = ?', [hash('sha256', $key)]);
    }
}
