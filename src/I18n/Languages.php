<?php
declare(strict_types=1);

namespace Flow\I18n;

use Flow\Core\Settings;
use Flow\Database\Connection;

/**
 * A webhely nyelvei. Az alapnyelv URL-előtag nélkül él (/rolunk), a többi előtaggal (/en/about-us).
 * Az adatbázisban az alapnyelvet az üres nyelvkód ('') jelöli, így a többnyelvűség bekapcsolása
 * a meglévő tartalmakat nem érinti. A kérés aktuális nyelve statikus állapot (kérésenként beállítva).
 */
final class Languages
{
    public const KEY = 'languages';
    public const CODE = '/^[a-z]{2}(?:-[a-z]{2})?$/';
    public const HOME_SLUG = 'kezdolap';
    /** Gyakori nyelvek a választólistához: kód => saját nyelvén írt név. */
    public const PRESETS = [
        'hu' => 'Magyar', 'en' => 'English', 'de' => 'Deutsch', 'fr' => 'Français', 'it' => 'Italiano', 'es' => 'Español',
        'sk' => 'Slovenčina', 'ro' => 'Română', 'hr' => 'Hrvatski', 'sr' => 'Srpski', 'sl' => 'Slovenščina', 'cs' => 'Čeština',
        'pl' => 'Polski', 'uk' => 'Українська', 'ru' => 'Русский', 'nl' => 'Nederlands', 'pt' => 'Português', 'tr' => 'Türkçe',
        'zh' => '中文', 'ja' => '日本語',
    ];

    /** @var array{enabled:bool,default:string,list:array<string,string>}|null */
    private static ?array $cfg = null;
    private static string $current = '';
    private static ?int $home = null;
    /** Nyelvek, amelyeknek van közzétett kezdőlap-fordítása (az alapnyelv mindig). @var array<string,true> */
    private static array $homes = [];
    /** Az épp megjelenített tartalom elérhető nyelvi változatai: kód => URL (a nyelvváltó blokknak). @var array<string,string> */
    public static array $alternates = [];

    /** @return array{enabled:bool,default:string,list:array<string,string>,flags:array<string,string>} */
    public static function load(Settings $settings, ?Connection $db = null): array
    {
        self::$cfg = self::sanitize(json_decode($settings->get(self::KEY), true));
        self::$current = '';
        self::$alternates = [];
        self::$home = null;
        self::$homes = [];
        if ($db !== null) {
            $id = $db->value("SELECT id FROM content WHERE type = 'page' AND slug = ?", [self::HOME_SLUG]);
            self::$home = $id !== null ? (int)$id : null;
            if (self::$home !== null && self::$cfg['enabled']) {
                try {
                    foreach ($db->all("SELECT DISTINCT lang FROM content WHERE type = 'page' AND tgroup = ? AND lang <> '' AND status = 'published' AND (published_at IS NULL OR published_at <= ?)", [self::$home, time()]) as $r) {
                        self::$homes[(string)$r['lang']] = true;
                    }
                } catch (\Throwable) {
                    // a nyelvi oszlopok még nincsenek meg (frissítés közben)
                }
            }
        }
        return self::$cfg;
    }

    /** @return array{enabled:bool,default:string,list:array<string,string>,flags:array<string,string>} */
    public static function config(): array
    {
        return self::$cfg ??= self::sanitize(null);
    }

    /** @return array{enabled:bool,default:string,list:array<string,string>,flags:array<string,string>} */
    public static function sanitize(mixed $in): array
    {
        $in = is_array($in) ? $in : [];
        $list = [];
        foreach (is_array($in['list'] ?? null) ? $in['list'] : [] as $code => $name) {
            $code = strtolower(trim((string)$code));
            $name = trim(preg_replace('/[\x00-\x1F\x7F<>]/u', '', (string)$name) ?? '');
            if (!preg_match(self::CODE, $code) || isset($list[$code]) || count($list) >= 30) continue;
            $list[$code] = mb_substr($name !== '' ? $name : (self::PRESETS[$code] ?? strtoupper($code)), 0, 40);
        }
        $default = strtolower((string)($in['default'] ?? 'hu'));
        if (!preg_match(self::CODE, $default)) $default = 'hu';
        if (!isset($list[$default])) $list = [$default => self::PRESETS[$default] ?? strtoupper($default)] + $list;
        // kézzel választott zászló nyelvenként (pl. en → us); hiányzó = automatikus
        $flags = [];
        foreach (is_array($in['flags'] ?? null) ? $in['flags'] : [] as $code => $country) {
            if (isset($list[$code]) && is_string($country) && Flags::has($country) && $country !== Flags::country((string)$code)) $flags[$code] = $country;
        }
        return ['enabled' => !empty($in['enabled']) && count($list) > 1, 'default' => $default, 'list' => $list, 'flags' => $flags];
    }

    public static function enabled(): bool
    {
        return self::config()['enabled'];
    }

    public static function default(): string
    {
        return self::config()['default'];
    }

    /** @return array<string,string> kód => név */
    public static function all(): array
    {
        return self::config()['list'];
    }

    /** A nyelv zászlajának országkódja (kézi választás vagy automatikus). */
    public static function flag(string $code): string
    {
        return Flags::country($code, self::config()['flags'][$code] ?? null);
    }

    /** Valódi nyelvkód ('' → alapnyelv). */
    public static function code(string $lang): string
    {
        return $lang === '' ? self::default() : $lang;
    }

    /** Tárolt alak (alapnyelv → ''). */
    public static function norm(string $lang): string
    {
        $lang = strtolower($lang);
        return $lang === self::default() || !isset(self::all()[$lang]) ? '' : $lang;
    }

    public static function current(): string
    {
        return self::$current;
    }

    public static function setCurrent(string $lang): void
    {
        self::$current = self::norm($lang);
    }

    /** A <html lang> értéke. */
    public static function htmlLang(): string
    {
        return self::code(self::$current);
    }

    public static function prefix(string $lang): string
    {
        $lang = self::norm($lang);
        return $lang === '' || !self::enabled() ? '' : '/' . $lang;
    }

    /**
     * Nyelvi előtag felismerése: /en/rolunk → ['en', '/rolunk'].
     * Csak bekapcsolt, nem alapértelmezett nyelvnél; különben az útvonal változatlan.
     * @return array{0:string,1:string}
     */
    public static function detect(string $path): array
    {
        if (!self::enabled() || !preg_match('#^/([a-z]{2}(?:-[a-z]{2})?)(/.*)?$#', $path, $m)) return ['', $path];
        if (self::norm($m[1]) === '') return ['', $path];
        $rest = $m[2] ?? '';
        return [$m[1], $rest === '' || $rest === '/' ? '/' : rtrim($rest, '/')];
    }

    public static function homeId(): ?int
    {
        return self::$home;
    }

    /** Kezdőlap-e (az alapnyelvi kezdőlap vagy annak fordítása). @param array<string,mixed> $row */
    public static function isHome(array $row): bool
    {
        if (($row['type'] ?? '') !== 'page') return false;
        if (($row['slug'] ?? '') === self::HOME_SLUG) return true;
        return self::$home !== null && (int)($row['tgroup'] ?? 0) === self::$home;
    }

    /** Egy tartalom webcíme a nyelvi előtaggal. @param array<string,mixed> $row type, slug, lang, tgroup */
    public static function url(array $row): string
    {
        $prefix = self::prefix((string)($row['lang'] ?? ''));
        if (self::isHome($row)) return $prefix === '' ? '/' : $prefix;
        if (($row['type'] ?? '') === 'doc') return $prefix . (\Flow\Core\Pro::module()?->docPath($row) ?? '/' . $row['slug']);
        return $prefix . (($row['type'] ?? '') === 'post' ? '/blog/' : '/') . $row['slug'];
    }

    /** Van-e a nyelvnek saját (közzétett) kezdőlapja. */
    public static function hasHome(string $lang): bool
    {
        $lang = self::norm($lang);
        return $lang === '' || isset(self::$homes[$lang]);
    }

    /** Nyelv kezdőlapjának címe. */
    public static function homeUrl(string $lang): string
    {
        $p = self::prefix($lang);
        return $p === '' ? '/' : $p;
    }
}
