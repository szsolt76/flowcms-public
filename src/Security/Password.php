<?php
declare(strict_types=1);

namespace Flow\Security;

final class Password
{
    public static function hash(string $plain): string
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        return password_hash($plain, $algo);
    }

    public static function verify(string $plain, string $hash): bool
    {
        return password_verify($plain, $hash);
    }

    public static function needsRehash(string $hash): bool
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        return password_needs_rehash($hash, $algo);
    }

    /** Minimális szabály: legalább 12 karakter. (Később: kiszivárgott jelszó-lista ellenőrzés.) */
    public static function isStrongEnough(string $plain): bool
    {
        return mb_strlen($plain) >= 12;
    }
}
