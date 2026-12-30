<?php
declare(strict_types=1);

namespace Flow\Security;

/** Biztonságos munkamenet: HttpOnly, Secure, SameSite=Lax, szigorú mód, ID-csere belépéskor. */
final class Session
{
    public static function start(string $name, int $lifetime, bool $secure): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        // A munkamenet-azonosító hossza a PHP alapértéke (32 karakter, 192 bit véletlen) – a
        // session.sid_length / sid_bits_per_character beállítás PHP 8.4 óta elavult, ezért nem állítjuk.
        // A __Host- előtag csak HTTPS-en érvényes; fejlesztéskor (http) egyszerű névre váltunk.
        if (!$secure && str_starts_with($name, '__Host-')) {
            $name = substr($name, 7);
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string)$lifetime);
        session_name($name);
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    /** Küldött-e a böngésző munkamenet-sütit (látogatóknak ne indítsunk feleslegesen munkamenetet). */
    public static function hasCookie(string $name, bool $secure): bool
    {
        if (!$secure && str_starts_with($name, '__Host-')) $name = substr($name, 7);
        return isset($_COOKIE[$name]) && is_string($_COOKIE[$name]) && $_COOKIE[$name] !== '';
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function get(string $key, mixed $default = null): mixed { return $_SESSION[$key] ?? $default; }
    public static function set(string $key, mixed $value): void { $_SESSION[$key] = $value; }
    public static function forget(string $key): void { unset($_SESSION[$key]); }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}
