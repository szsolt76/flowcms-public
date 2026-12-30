<?php
declare(strict_types=1);

namespace Flow\Licence;

/**
 * LicenceClient.php – licencellenőrzés a(z) FlowCMS programhoz.
 *
 * A szsolt76/licence-manager repó clients/php/LicenceClient.php sablonjából (2.2.0) – NE SZERKESZD:
 * javítás ott, majd újramásolás (csak a namespace sor és a termékadatok sajátok).
 * Ha a projekt névteret használ, írd be a `namespace` sort a declare() alá.
 *
 *     $st = LicenceClient::check($kulcs, $_SERVER['HTTP_HOST'] ?? null);
 *     if ($st['status'] === 'valid') {
 *         $lic = $st['licence'];               // customer, edition, features, domains, expires …
 *         if (LicenceClient::hasFeature($lic, 'export')) { … }
 *         if ($lic['supporter']) { … }        // támogatói licenc → extrák
 *     } else {
 *         echo $st['message'];                 // magyar hibaüzenet
 *     }
 *
 * A fájl CSAK a nyilvános kulcsot tartalmazza – ezzel licencet készíteni nem lehet.
 * Követelmény: PHP 8.1+, sodium bővítmény (a PHP 7.2 óta alapból benne van).
 * Kulcsformátum: <KÓD>-<base64url(JSON)>.<base64url(Ed25519 aláírás)> – lásd INTEGRATION.md.
 */
final class LicenceClient
{
    public const PRODUCT_CODE = 'FLCM';
    public const PRODUCT_NAME = 'FlowCMS';
    public const PUBLIC_KEY_HEX = '44f4b497081bb0ce7a6e34043311936a65958a30ce3360baea96d76d297e6ec1';

    public const VALID = 'valid';
    public const MISSING = 'missing';
    public const INVALID = 'invalid';
    public const EXPIRED = 'expired';
    public const OTHER_DOMAIN = 'otherDomain';

    /**
     * A kulcs teljes ellenőrzése. Sosem dob kivételt.
     *
     * @param string|null $domain a kérés domainje (pl. $_SERVER['HTTP_HOST']); null = nem ellenőrzi
     * @param string|null $today  'ÉÉÉÉ-HH-NN' (teszteléshez); null = mai nap
     * @return array{status:string,message:string,licence:?array}
     *         A licence lejárt és más domainhez tartozó kulcsnál is ki van töltve.
     */
    public static function check(?string $key, ?string $domain = null, ?string $today = null): array
    {
        $key = self::cleanKey((string)$key);
        if ($key === '') return self::result(self::MISSING, 'Nincs aktivált licenc.');
        $dash = strpos($key, '-');
        $dot = $dash === false ? false : strpos($key, '.', $dash + 1);
        if ($dash === false || $dash < 1 || $dot === false) return self::result(self::INVALID, 'Hibás licenckulcs formátum.');
        $code = substr($key, 0, $dash);
        $data = self::b64d(substr($key, $dash + 1, $dot - $dash - 1));
        $sig = self::b64d(substr($key, $dot + 1));
        if ($data === null || $sig === null || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return self::result(self::INVALID, 'Hibás licenckulcs formátum.');
        }
        if ($code !== self::PRODUCT_CODE) {
            return self::result(self::INVALID, 'Ez a licenckulcs nem ehhez a programhoz készült.');
        }
        try {
            $ok = sodium_crypto_sign_verify_detached($sig, $data, (string)hex2bin(self::PUBLIC_KEY_HEX));
        } catch (\Throwable) {
            $ok = false;
        }
        if (!$ok) return self::result(self::INVALID, 'A licenckulcs érvénytelen.');
        $p = json_decode($data, true);
        if (!is_array($p) || ($p['p'] ?? '') !== self::PRODUCT_CODE) {
            return self::result(self::INVALID, 'Ez a licenckulcs nem ehhez a programhoz készült.');
        }
        $lic = self::payload($p);
        $today ??= date('Y-m-d');
        if ($lic['expires'] !== null && $lic['expires'] < $today) {
            return self::result(self::EXPIRED, 'A licenc lejárt: ' . $lic['expires'], $lic);
        }
        if ($domain !== null && !self::allowsDomain($lic['domains'], $domain)) {
            return self::result(self::OTHER_DOMAIN, 'Ez a licenc egy másik domainhez tartozik ('
                . implode(', ', $lic['domains']) . ').', $lic);
        }
        return self::result(self::VALID, '', $lic);
    }

    /** Érvényes-e a kulcs (a domainnel együtt). */
    public static function isValid(?string $key, ?string $domain = null): bool
    {
        return self::check($key, $domain)['status'] === self::VALID;
    }

    public static function hasFeature(?array $licence, string $name): bool
    {
        if ($licence === null) return false;
        $name = strtolower(trim($name));
        foreach ($licence['features'] as $f) {
            if (strtolower($f) === $name) return true;
        }
        return false;
    }

    /**
     * Használható-e a licenc a domainen: domain nélküli és korlátlan (`*`) licencnél
     * mindig; localhost / 127.0.0.1 / ::1 mindig; a `www.` előtag és a port nem számít.
     * @param list<string> $domains
     */
    public static function allowsDomain(array $domains, string $host): bool
    {
        if ($domains === [] || in_array('*', $domains, true)) return true;
        if (self::isLoopback($host)) return true;
        $h = self::normalizeDomain($host);
        if ($h === '') return false;
        foreach ($domains as $d) {
            if (self::normalizeDomain($d) === $h) return true;
        }
        return false;
    }

    public static function isLoopback(string $host): bool
    {
        $h = self::normalizeDomain($host);
        return $h === 'localhost' || str_ends_with($h, '.localhost') || $h === '127.0.0.1' || $h === '::1';
    }

    /** Kisbetű, séma, port, útvonal, záró pont és `www.` nélkül: `WWW.Pelda.hu:8080` → `pelda.hu`. */
    public static function normalizeDomain(string $value): string
    {
        $d = strtolower(trim($value));
        $d = (string)preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $d);
        $d = explode('/', $d, 2)[0];
        if (str_starts_with($d, '[')) {
            $end = strpos($d, ']');
            $d = $end !== false ? substr($d, 1, $end - 1) : substr($d, 1);
        } elseif (substr_count($d, ':') === 1) {
            $d = explode(':', $d, 2)[0];
        }
        $d = rtrim($d, '.');
        return str_starts_with($d, 'www.') ? substr($d, 4) : $d;
    }

    /** Bemásolt kulcs / .lic fájl tartalma: # kezdetű sorok és szóközök nélkül. */
    public static function cleanKey(string $text): string
    {
        $lines = preg_split('/\r?\n/', $text) ?: [];
        $lines = array_filter($lines, static fn(string $l): bool => !str_starts_with(ltrim($l), '#'));
        return (string)preg_replace('/\s+/', '', implode('', $lines));
    }

    // ------------------------------------------------------------------------

    private static function result(string $status, string $message, ?array $licence = null): array
    {
        return ['status' => $status, 'message' => $message, 'licence' => $licence];
    }

    private static function b64d(string $s): ?string
    {
        if ($s === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $s)) return null;
        $r = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
        return $r === false ? null : $r;
    }

    private static function strList(mixed $v): array
    {
        return is_array($v) ? array_values(array_map('strval', array_filter($v, 'is_scalar'))) : [];
    }

    private static function date(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }

    private static function payload(array $p): array
    {
        $type = (string)($p['t'] ?? '');
        return [
            'id' => (string)($p['id'] ?? ''),
            'product' => (string)($p['p'] ?? ''),
            'customer' => (string)($p['c'] ?? ''),
            'company' => (string)($p['co'] ?? ''),
            'email' => (string)($p['e'] ?? ''),
            'edition' => (string)($p['ed'] ?? ''),
            'features' => self::strList($p['f'] ?? []),
            'seats' => (int)($p['s'] ?? 1),
            'machineId' => (string)($p['m'] ?? ''),
            'domains' => self::strList($p['d'] ?? []),
            'issued' => self::date($p['i'] ?? null),
            'expires' => self::date($p['x'] ?? null),     // null = örökös
            'type' => $type,                              // '' = kereskedelmi, 'supporter' = támogatói
            'supporter' => $type === 'supporter',
        ];
    }
}
