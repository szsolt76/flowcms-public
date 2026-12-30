<?php
declare(strict_types=1);

namespace Flow\Fonts;

use Flow\Core\Settings;

/**
 * Google Fonts betűtípusok letöltése és helyi kiszolgálása.
 *
 * A betűfájlok (woff2) a public/fonts/<slug>/ mappába kerülnek, a @font-face szabályokat
 * a public/fonts/fonts.css tartalmazza. Az oldal megjelenítésekor így semmilyen kérés
 * nem megy a Google felé (gyorsabb, GDPR-barát, és a CSP is szigorú maradhat).
 *
 * Biztonság:
 *  - a betűcsalád neve csak betűt, számot és szóközt tartalmazhat;
 *  - csak a fonts.googleapis.com CSS-e és a fonts.gstatic.com woff2 fájljai tölthetők le
 *    (más címet nem kérünk le, átirányítást nem követünk);
 *  - a letöltött fájl woff2 aláírását és méretét ellenőrizzük;
 *  - a CSS-t mi generáljuk, csak ellenőrzött értékekből.
 */
final class FontManager
{
    public const WEIGHTS   = [100, 200, 300, 400, 500, 600, 700, 800, 900];
    public const FALLBACKS = ['sans-serif' => 'Talpatlan', 'serif' => 'Talpas', 'monospace' => 'Írógép', 'cursive' => 'Kézírás'];
    /** Beépített (rendszer-)betűkészletek: ezek mindig elérhetők, letöltés nélkül. */
    public const BUILTIN   = ['sans' => 'Rendszer – talpatlan', 'serif' => 'Rendszer – talpas', 'mono' => 'Rendszer – írógép'];
    /** Magyar ékezetekhez (ő, ű) a latin-ext is kell; a többi írásrendszert nem töltjük le. */
    public const SUBSETS   = ['latin', 'latin-ext'];
    public const MAX_FONTS = 30;
    private const MAX_CSS  = 200_000;
    private const MAX_FILE = 2_000_000;
    private const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';

    /** @var \Closure(string): array{0:int,1:string} */
    private \Closure $http;

    /** @param null|callable(string, int): array{0:int,1:string} $http tesztekhez cserélhető HTTP-kliens: [státusz, törzs] */
    public function __construct(private readonly Settings $settings, private readonly string $publicDir, ?callable $http = null)
    {
        $this->http = $http !== null ? \Closure::fromCallable($http) : self::fetch(...);
    }

    /** @return list<array{slug:string,family:string,fallback:string,variants:list<string>,faces:list<array<string,string>>}> */
    public function installed(): array
    {
        $list = json_decode($this->settings->get('fonts', '[]'), true);
        return is_array($list) ? array_values(array_filter($list, static fn($f) => is_array($f) && isset($f['slug'], $f['family']))) : [];
    }

    /** A szerkesztő betűtípus-választójához: [[slug, név], ...] (üres = a téma betűtípusa). @return list<array{0:string,1:string}> */
    public function options(): array
    {
        $out = [['', 'A téma betűtípusa']];
        foreach (self::BUILTIN as $slug => $label) $out[] = [$slug, $label];
        foreach ($this->installed() as $f) $out[] = [$f['slug'], $f['family']];
        return $out;
    }

    public static function validFamily(string $family): bool
    {
        return preg_match('/^[A-Za-z0-9][A-Za-z0-9 ]{0,59}$/', $family) === 1;
    }

    public static function slug(string $family): string
    {
        return trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($family)), '-');
    }

    /**
     * Betűcsalád letöltése a megadott változatokkal ("400", "700", "400i" = dőlt).
     * @param list<string> $variants
     * @return array<string,mixed> a telepített betűtípus leírása
     */
    public function install(string $family, array $variants, string $fallback = 'sans-serif'): array
    {
        $family = trim((string)preg_replace('/\s+/', ' ', $family));
        if (!self::validFamily($family)) throw new FontException('Érvénytelen betűtípus-név. Csak betűk, számok és szóköz engedélyezett (pl. „Open Sans”).');
        $slug = self::slug($family);
        if (isset(self::BUILTIN[$slug])) throw new FontException('Ez a név foglalt.');
        if (!isset(self::FALLBACKS[$fallback])) $fallback = 'sans-serif';
        $variants = self::normalizeVariants($variants);
        if (!$variants) throw new FontException('Válassz legalább egy vastagságot.');
        $current = $this->installed();
        $existing = array_values(array_filter($current, static fn($f) => $f['slug'] === $slug));
        if (!$existing && count($current) >= self::MAX_FONTS) throw new FontException('Legfeljebb ' . self::MAX_FONTS . ' betűtípus tölthető le.');

        $dir = $this->publicDir . '/fonts/' . $slug;
        $faces = [];
        $files = [];   // gstatic URL → helyi fájlnév (változó betűtípusnál több vastagság ugyanaz a fájl)
        $got = [];
        foreach ($variants as $v) {
            $italic = str_ends_with($v, 'i');
            $weight = (int)$v;
            $url = 'https://fonts.googleapis.com/css2?family=' . str_replace(' ', '+', $family)
                . ':ital,wght@' . ($italic ? '1' : '0') . ',' . $weight . '&display=swap';
            [$status, $css] = ($this->http)($url, self::MAX_CSS);
            if ($status === 400 || $status === 404) continue; // ez a vastagság nem létezik ennél a betűtípusnál
            if ($status !== 200) throw new FontException("A Google Fonts nem érhető el (HTTP {$status}). Ellenőrizd, hogy a szerver elérheti-e a fonts.googleapis.com címet.");
            foreach (self::parseCss($css) as $face) {
                if (!in_array($face['subset'], self::SUBSETS, true)) continue;
                if (!isset($files[$face['url']])) {
                    $name = "{$slug}-{$weight}" . ($italic ? 'i' : '') . "-{$face['subset']}.woff2";
                    [$st, $bin] = ($this->http)($face['url'], self::MAX_FILE);
                    if ($st !== 200 || !self::isWoff2($bin)) throw new FontException('Hibás vagy túl nagy betűfájl érkezett, a letöltés megszakadt.');
                    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) throw new FontException('A public/fonts mappa nem írható.');
                    if (file_put_contents("{$dir}/{$name}", $bin, LOCK_EX) === false) throw new FontException('A betűfájl nem menthető.');
                    $files[$face['url']] = $name;
                }
                $faces[] = ['style' => $italic ? 'italic' : 'normal', 'weight' => (string)$weight, 'file' => $files[$face['url']], 'range' => $face['range']];
            }
            $got[] = $v;
        }
        if (!$faces) throw new FontException("„{$family}” nem található a Google Fonts kínálatában (vagy a kért vastagságok nem léteznek). Ellenőrizd a nevet a fonts.google.com oldalon.");

        // régi, már nem használt fájlok törlése (újratelepítéskor)
        foreach (glob($dir . '/*.woff2') ?: [] as $old) {
            if (!in_array(basename($old), $files, true)) @unlink($old);
        }
        $font = ['slug' => $slug, 'family' => $family, 'fallback' => $fallback, 'variants' => $got, 'faces' => $faces];
        $list = array_values(array_filter($current, static fn($f) => $f['slug'] !== $slug));
        $list[] = $font;
        usort($list, static fn($a, $b) => strcasecmp($a['family'], $b['family']));
        $this->save($list);
        return $font;
    }

    public function remove(string $slug): bool
    {
        $list = $this->installed();
        $keep = array_values(array_filter($list, static fn($f) => $f['slug'] !== $slug));
        if (count($keep) === count($list)) return false;
        $dir = $this->publicDir . '/fonts/' . self::slug($slug);
        foreach (glob($dir . '/*.woff2') ?: [] as $f) @unlink($f);
        @rmdir($dir);
        $this->save($keep);
        return true;
    }

    /** A fonts.css újragenerálása a nyilvántartásból. */
    public function writeCss(): void
    {
        $css = "/* FlowCMS – helyben kiszolgált betűtípusok (automatikusan generált fájl, ne szerkeszd) */\n";
        foreach ($this->installed() as $f) {
            if (!self::validFamily((string)$f['family'])) continue;
            $slug = self::slug((string)$f['slug']);
            foreach ((array)($f['faces'] ?? []) as $face) {
                $file = (string)($face['file'] ?? '');
                $range = (string)($face['range'] ?? '');
                if (!preg_match('/^[a-z0-9-]+\.woff2$/', $file)) continue;
                $css .= sprintf("@font-face{font-family:\"%s\";font-style:%s;font-weight:%d;font-display:swap;src:url(/fonts/%s/%s) format(\"woff2\")%s}\n",
                    $f['family'], ($face['style'] ?? '') === 'italic' ? 'italic' : 'normal', max(100, min(900, (int)($face['weight'] ?? 400))),
                    $slug, $file, self::validRange($range) ? ";unicode-range:{$range}" : '');
            }
            $fallback = isset(self::FALLBACKS[$f['fallback'] ?? '']) ? $f['fallback'] : 'sans-serif';
            $css .= ".ff-{$slug}{font-family:\"{$f['family']}\",{$fallback}}\n";
        }
        $dir = $this->publicDir . '/fonts';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $tmp = $dir . '/fonts.css.' . bin2hex(random_bytes(4));
        file_put_contents($tmp, $css, LOCK_EX);
        rename($tmp, $dir . '/fonts.css');
    }

    /**
     * A Google által adott CSS feldolgozása: @font-face blokkok a megelőző /* subset *\/ megjegyzéssel.
     * @return list<array{subset:string,url:string,range:string}>
     */
    public static function parseCss(string $css): array
    {
        $out = [];
        preg_match_all('#/\*\s*([a-z0-9-]+)\s*\*/\s*@font-face\s*\{([^}]*)\}#i', $css, $m, PREG_SET_ORDER);
        foreach ($m as [, $subset, $body]) {
            if (!preg_match('#src:\s*url\((https://fonts\.gstatic\.com/[A-Za-z0-9/._-]+\.woff2)\)#', $body, $u)) continue;
            $range = preg_match('/unicode-range:\s*([^;]+);/', $body, $r) ? trim($r[1]) : '';
            $out[] = ['subset' => strtolower($subset), 'url' => $u[1], 'range' => self::validRange($range) ? $range : ''];
        }
        return $out;
    }

    /** @param list<string> $variants @return list<string> */
    private static function normalizeVariants(array $variants): array
    {
        $out = [];
        foreach ($variants as $v) {
            if (is_string($v) && preg_match('/^([1-9]00)(i?)$/', $v, $m) && in_array((int)$m[1], self::WEIGHTS, true)) $out[$v] = true;
        }
        return array_slice(array_map(strval(...), array_keys($out)), 0, 18);
    }

    private static function validRange(string $r): bool
    {
        return $r !== '' && preg_match('/^U\+[0-9A-Fa-f?]{1,6}(-[0-9A-Fa-f]{1,6})?(,\s*U\+[0-9A-Fa-f?]{1,6}(-[0-9A-Fa-f]{1,6})?)*$/', $r) === 1;
    }

    private static function isWoff2(string $bin): bool
    {
        return strlen($bin) > 48 && strlen($bin) <= self::MAX_FILE && str_starts_with($bin, 'wOF2');
    }

    /** @param list<array<string,mixed>> $list */
    private function save(array $list): void
    {
        $this->settings->set('fonts', (string)json_encode($list, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $this->writeCss();
    }

    /** Használható CA-csomag: a php.ini beállítása, ha létezik; különben a rendszer ismert helyei. */
    public static function caBundle(): ?string
    {
        $candidates = [
            (string)ini_get('curl.cainfo'), (string)ini_get('openssl.cafile'),
            '/etc/ssl/certs/ca-certificates.crt',      // Debian, Ubuntu, Arch, Alpine
            '/etc/pki/tls/certs/ca-bundle.crt',        // RHEL, CentOS, Fedora
            '/etc/pki/ca-trust/extracted/pem/tls-ca-bundle.pem',
            '/etc/ssl/ca-bundle.pem',                  // openSUSE
            '/etc/ssl/cert.pem',                       // macOS, Alpine, BSD
            '/usr/local/etc/openssl@3/cert.pem', '/opt/homebrew/etc/openssl@3/cert.pem', // Homebrew
        ];
        foreach ($candidates as $f) {
            if ($f !== '' && is_file($f) && is_readable($f) && filesize($f) > 0) return $f;
        }
        return null;
    }

    /**
     * Letöltés csak a két Google-címről, https-en, átirányítás nélkül, méretkorláttal.
     * @return array{0:int,1:string}
     */
    private static function fetch(string $url, int $max): array
    {
        if (!preg_match('#^https://(fonts\.googleapis\.com/css2\?|fonts\.gstatic\.com/)#', $url)) {
            throw new FontException('Nem engedélyezett letöltési cím.');
        }
        if (!function_exists('curl_init')) {
            throw new FontException('A letöltéshez a PHP curl kiterjesztése szükséges (sudo apt install php-curl).');
        }
        $body = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_USERAGENT => self::UA,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body, $max): int {
                if (strlen($body) + strlen($chunk) > $max) return 0; // túl nagy: megszakítás
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        // Egyes PHP-csomagok (pl. FlyEnv, Homebrew-buildek) olyan tanúsítványfájlra hivatkoznak, amely a gépen
        // nem létezik. Ilyenkor a rendszer saját CA-csomagját adjuk meg. Az ellenőrzést SOHA nem kapcsoljuk ki.
        if (($ca = self::caBundle()) !== null) curl_setopt($ch, CURLOPT_CAINFO, $ca);
        $ok = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($ok === false && $status === 0) {
            $errno = curl_errno($ch);
            if (in_array($errno, [60, 77], true)) { // CURLE_PEER_FAILED_VERIFICATION, CURLE_SSL_CACERT_BADFILE
                throw new FontException('A szerver nem tudja ellenőrizni a Google tanúsítványát, mert a PHP nem talál érvényes tanúsítványcsomagot ('
                    . curl_error($ch) . '). Megoldás: a php.ini-ben állítsd be a curl.cainfo és az openssl.cafile értékét a rendszer CA-fájljára, '
                    . 'pl. /etc/ssl/certs/ca-certificates.crt (Debian/Ubuntu) vagy /etc/pki/tls/certs/ca-bundle.crt (RHEL/Fedora), majd indítsd újra a PHP-t.');
            }
            throw new FontException('A Google Fonts nem érhető el: ' . curl_error($ch));
        }
        return [$ok === false ? 0 : $status, $body];
    }
}
