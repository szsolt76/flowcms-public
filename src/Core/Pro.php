<?php
declare(strict_types=1);

namespace Flow\Core;

/**
 * A Pro kiegészítő (webáruház, időpontfoglaló, tudásbázis) felismerése. A kiegészítő külön csomag: a pro/ és a
 * public/assets/pro/ mappában van. Nélküle a FlowCMS teljes értékű, csak ezek a funkciók nem látszanak.
 */
final class Pro
{
    /** A mag és a kiegészítő közötti felület (ProModule) változata; csak azonos változattal töltődik be. */
    public const API = 1;

    private static ProModule|false|null $module = null;

    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    public static function module(): ?ProModule
    {
        if (self::$module === null) {
            $info = self::info();
            self::$module = $info !== null && $info['api'] === self::API && is_file(self::root() . '/pro/src/Pro/Module.php') ? new \Flow\Pro\Module() : false;
        }
        return self::$module ?: null;
    }

    /** Telepítve van, de nem ehhez a FlowCMS-verzióhoz való (frissíteni kell). */
    public static function outdated(): bool
    {
        return self::info() !== null && self::module() === null;
    }

    /** @return array{version:string,api:int}|null a telepített kiegészítő adatai (akkor is, ha nem ehhez a verzióhoz való) */
    public static function info(?string $root = null): ?array
    {
        $d = json_decode((string)@file_get_contents(($root ?? self::root()) . '/pro/pro.json'), true);
        return is_array($d) && isset($d['version'], $d['api']) ? ['version' => (string)$d['version'], 'api' => (int)$d['api']] : null;
    }
}
