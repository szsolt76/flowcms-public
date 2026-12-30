<?php
declare(strict_types=1);

namespace Flow\Security;

/** Szinkronizált CSRF-token (munkamenetenként), konstans idejű összehasonlítással. */
final class Csrf
{
    private const KEY = '_csrf';

    public static function token(): string
    {
        $t = Session::get(self::KEY);
        if (!is_string($t)) {
            $t = bin2hex(random_bytes(32));
            Session::set(self::KEY, $t);
        }
        return $t;
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . Escaper::attr(self::token()) . '">';
    }

    public static function verify(?string $given): bool
    {
        $t = Session::get(self::KEY);
        return is_string($t) && is_string($given) && hash_equals($t, $given);
    }
}
