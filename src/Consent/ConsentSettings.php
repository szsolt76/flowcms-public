<?php
declare(strict_types=1);

namespace Flow\Consent;

use Flow\Core\Settings;

/**
 * Süti-hozzájárulás (GDPR / ePrivacy) beállításai: szövegek, kategóriák, megjelenés, külső szkriptek.
 * A böngészőben a consent.js jeleníti meg; a beállítás JSON-ként kerül az oldalba (a statikus
 * gyorsítótárral is működik), a hozzájárulást a böngésző localStorage-e tárolja (nem süti).
 */
final class ConsentSettings
{
    public const KEY = 'consent';
    public const CATS = ['preferences' => 'Beállítások', 'statistics' => 'Statisztika', 'marketing' => 'Marketing'];
    public const LAYOUTS = ['bar-bottom' => 'Sáv alul', 'bar-top' => 'Sáv felül', 'box-left' => 'Doboz bal alul', 'box-right' => 'Doboz jobb alul', 'modal' => 'Ablak középen'];
    public const SCRIPT_TYPES = ['ga4' => 'Google Analytics 4 (G-…)', 'gtm' => 'Google Tag Manager (GTM-…)', 'fbpixel' => 'Meta (Facebook) Pixel', 'src' => 'Egyéb szkript (https cím)'];
    /** Megjelenési animációk (a consent.css fc-anim-* osztályai). */
    public const ANIMS = ['soft' => 'Finom beúszás (alap)', 'fade' => 'Áttűnés', 'slide' => 'Becsúszás a képernyő széléről', 'side' => 'Becsúszás oldalról',
        'zoom' => 'Nagyítás', 'pop' => 'Rugós felbukkanás', 'flip' => 'Átfordulás', 'blur' => 'Élesedés', 'none' => 'Nincs animáció'];
    private const COLOR = '/^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/i';

    /** @return array<string,mixed> */
    public static function defaults(): array
    {
        return [
            'enabled' => false, 'version' => 1, 'layout' => 'bar-bottom',
            'title' => 'Sütiket használunk 🍪',
            'message' => 'Az oldal működéséhez szükséges sütiket mindig használjuk. Hozzájárulásoddal statisztikai és marketing célú sütiket is, hogy jobban megismerjük, mi érdekel. A döntésed bármikor módosíthatod.',
            'policyLabel' => 'Adatkezelési tájékoztató', 'policyUrl' => '', 'policyPage' => 0, 'policyNewTab' => false,
            'btnAccept' => 'Mindent elfogadok', 'btnReject' => 'Csak a szükségesek', 'btnSettings' => 'Beállítások', 'btnSave' => 'Kiválasztottak mentése',
            'necessaryLabel' => 'Szükséges', 'necessaryDesc' => 'Az oldal alapvető működéséhez kellenek (pl. a döntésed megjegyzése), ezért nem kapcsolhatók ki.',
            'cats' => [
                'preferences' => ['on' => false, 'label' => 'Beállítások', 'desc' => 'Megjegyzik a választásaidat (pl. nyelv), hogy kényelmesebb legyen az oldal.'],
                'statistics' => ['on' => true, 'label' => 'Statisztika', 'desc' => 'Névtelen adatokat gyűjtenek arról, hogyan használják a látogatók az oldalt.'],
                'marketing' => ['on' => true, 'label' => 'Marketing', 'desc' => 'Személyre szabott hirdetésekhez és közösségi funkciókhoz használjuk.'],
            ],
            'bg' => '#ffffff', 'fg' => '#1d2330', 'accent' => '#2f6fed', 'accentFg' => '#ffffff', 'btn2Bg' => '#e8ecf3', 'btn2Fg' => '#1d2330', 'overlay' => '#0f172a80',
            'radius' => 14, 'btnRadius' => 8, 'shadow' => 'm', 'font' => '', 'width' => 440, 'btnStyle' => 'filled',
            'anim' => 'soft', 'animDur' => 400, 'animDelay' => 0, 'animOut' => true,
            'equalButtons' => true, 'reopen' => 'left', 'reopenLabel' => 'Sütibeállítások', 'expiryDays' => 180, 'statsNeedConsent' => false,
            'scripts' => [],
        ];
    }

    public function __construct(private readonly Settings $settings) {}

    /** @return array<string,mixed> */
    public function get(): array
    {
        return self::sanitize(json_decode($this->settings->get(self::KEY, '{}'), true));
    }

    /** Mentés; ha $askAgain, a verzió nő, így mindenkitől újra kérünk hozzájárulást. */
    public function save(mixed $in, bool $askAgain = false): void
    {
        $cur = $this->get();
        $new = self::sanitize($in);
        $new['version'] = $cur['version'] + ($askAgain ? 1 : 0);
        $this->settings->set(self::KEY, json_encode($new, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @return array<string,mixed> */
    public static function sanitize(mixed $in): array
    {
        $in = is_array($in) ? $in : [];
        $d = self::defaults();
        $out = [];
        $str = static fn($v, int $max, string $def) => is_scalar($v) ? mb_substr(trim(strip_tags((string)$v)), 0, $max) : $def;
        foreach ($d as $k => $def) {
            $v = $in[$k] ?? null;
            $out[$k] = match (true) {
                $k === 'cats' => self::cats($v),
                $k === 'scripts' => self::scripts($v),
                $k === 'layout' => isset(self::LAYOUTS[$v ?? '']) ? (string)$v : $def,
                $k === 'shadow' => in_array($v, ['none', 's', 'm', 'l'], true) ? $v : $def,
                $k === 'btnStyle' => in_array($v, ['filled', 'outline', 'pill'], true) ? $v : $def,
                $k === 'reopen' => in_array($v, ['left', 'right', 'none'], true) ? $v : $def,
                $k === 'policyUrl' => self::url(is_scalar($v) ? (string)$v : ''),
                $k === 'policyPage' => max(0, (int)(is_scalar($v) ? $v : 0)),
                $k === 'anim' => isset(self::ANIMS[is_string($v) ? $v : '']) ? (string)$v : $def,
                $k === 'animDur' => max(150, min(1500, (int)($v ?? $def))),
                $k === 'animDelay' => max(0, min(10, (int)($v ?? $def))),
                $k === 'font' => is_string($v) && preg_match('/^[a-z0-9-]{0,60}$/', $v) ? $v : '',
                in_array($k, ['bg', 'fg', 'accent', 'accentFg', 'btn2Bg', 'btn2Fg', 'overlay'], true) => is_string($v) && preg_match(self::COLOR, $v) ? strtolower($v) : $def,
                is_bool($def) => $v === null ? ($in === [] ? $def : false) : (bool)$v,
                $k === 'version' => max(1, (int)($v ?? 1)),
                $k === 'radius' => max(0, min(40, (int)($v ?? $def))),
                $k === 'btnRadius' => max(0, min(40, (int)($v ?? $def))),
                $k === 'width' => max(300, min(720, (int)($v ?? $def))),
                $k === 'expiryDays' => max(1, min(395, (int)($v ?? $def))),
                $k === 'message' => $v === null ? $def : $str($v, 1500, $def),
                default => $v === null ? $def : ($str($v, 200, $def) ?: $def),
            };
        }
        return $out;
    }

    /** @return array<string,array{on:bool,label:string,desc:string}> */
    private static function cats(mixed $v): array
    {
        $d = self::defaults()['cats'];
        $v = is_array($v) ? $v : [];
        $out = [];
        foreach ($d as $k => $def) {
            $c = is_array($v[$k] ?? null) ? $v[$k] : [];
            $out[$k] = [
                'on' => $v === [] ? $def['on'] : !empty($c['on']),
                'label' => mb_substr(trim(strip_tags((string)($c['label'] ?? ''))), 0, 60) ?: $def['label'],
                'desc' => mb_substr(trim(strip_tags((string)($c['desc'] ?? ''))), 0, 400) ?: $def['desc'],
            ];
        }
        return $out;
    }

    /** @return list<array{type:string,id:string,cat:string}> */
    private static function scripts(mixed $v): array
    {
        $out = [];
        foreach (is_array($v) ? $v : [] as $s) {
            if (!is_array($s) || count($out) >= 20) continue;
            $type = (string)($s['type'] ?? '');
            $id = trim((string)($s['id'] ?? ''));
            $cat = isset(self::CATS[$s['cat'] ?? '']) ? (string)$s['cat'] : 'marketing';
            $ok = match ($type) {
                'ga4' => (bool)preg_match('/^G-[A-Z0-9]{4,20}$/', $id),
                'gtm' => (bool)preg_match('/^GTM-[A-Z0-9]{4,12}$/', $id),
                'fbpixel' => (bool)preg_match('/^\d{6,20}$/', $id),
                'src' => (bool)preg_match('#^https://[a-z0-9.-]+\.[a-z]{2,}(/[A-Za-z0-9/._~%+=&?-]*)?$#i', $id) && strlen($id) <= 500,
                default => false,
            };
            if ($ok) $out[] = ['type' => $type, 'id' => $id, 'cat' => $cat];
        }
        return $out;
    }

    private static function url(string $u): string
    {
        $u = trim($u);
        return preg_match('~^(/(?!/)[A-Za-z0-9/._%#-]*|https://[a-z0-9.-]+(/[A-Za-z0-9/._%+=&?#-]*)?)$~i', $u) ? $u : '';
    }

    /** A külső szkriptek domainjei (a CSP-hez). @return list<string> */
    public static function hosts(array $cfg): array
    {
        $hosts = [];
        foreach ($cfg['scripts'] as $s) {
            $hosts = array_merge($hosts, match ($s['type']) {
                'ga4', 'gtm' => ['https://www.googletagmanager.com', 'https://*.google-analytics.com', 'https://*.analytics.google.com'],
                'fbpixel' => ['https://connect.facebook.net', 'https://www.facebook.com'],
                default => ['https://' . strtolower((string)parse_url($s['id'], PHP_URL_HOST))],
            });
        }
        return array_values(array_unique($hosts));
    }

    /**
     * A kiválasztott adatkezelési oldal webcíme: az aktuális nyelvű közzétett fordítás, ennek híján az eredeti oldal,
     * ha közzé van téve. Ha nincs kiválasztott oldal, a kézzel megadott cím marad. Nem közzétett oldalra nem mutat link.
     */
    public static function withPolicy(array $cfg, \Flow\Database\Connection $db, ?string $lang = null): array
    {
        if ((int)$cfg['policyPage'] <= 0) return $cfg;
        $row = self::policyRow($db, (int)$cfg['policyPage'], $lang ?? \Flow\I18n\Languages::current());
        $cfg['policyUrl'] = $row !== null ? \Flow\I18n\Languages::url($row) : '';
        return $cfg;
    }

    /** @return array<string,mixed>|null a megjelenítendő (közzétett) adatkezelési oldal */
    public static function policyRow(\Flow\Database\Connection $db, int $id, string $lang = ''): ?array
    {
        $repo = new \Flow\Content\ContentRepository($db);
        $item = $repo->find($id);
        if ($item === null || $item['type'] !== 'page') return null;
        $pub = $repo->translations($item, true);
        $lang = \Flow\I18n\Languages::norm($lang);
        $same = $picked = null;
        foreach ($pub as $row) {
            if ((string)$row['lang'] === $lang) $same ??= $row;
            if ((int)$row['id'] === $id) $picked = $row;
        }
        return $same ?? $picked;
    }

    /** A böngészőnek átadott beállítás (az oldalba ágyazva). @return array<string,mixed> */
    public static function publicConfig(array $cfg): array
    {
        $c = $cfg;
        unset($c['enabled']);
        $c['cats'] = array_filter($cfg['cats'], static fn($x) => $x['on']);
        return $c;
    }
}
