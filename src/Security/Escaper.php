<?php
declare(strict_types=1);

namespace Flow\Security;

final class Escaper
{
    public static function html(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    public static function attr(string $s): string
    {
        return self::html($s);
    }

    /** Csak http(s), mailto, tel és relatív URL engedett – javascript: és data: tiltva. */
    public static function url(string $url): string
    {
        $url = trim($url);
        if ($url === '' ) return '#';
        if (preg_match('#^(https?:|mailto:|tel:|/(?!/)|\#)#i', $url) !== 1) {
            return '#';
        }
        return self::html($url);
    }
}
