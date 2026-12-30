<?php
declare(strict_types=1);

namespace Flow\Update;

use Flow\Core\Settings;
use Flow\Fonts\FontManager;

/**
 * Beépített frissítő: új kiadás keresése a FlowCMS nyilvános tárolójában, letöltés, ellenőrzés, mentés, csere, visszaállítás.
 * A forrás rögzített (REPO, a legutóbbi GitHub Release), szándékosan nem állítható; hozzáférési kulcs nem kell hozzá.
 *
 * Biztonság:
 * - csak https, csak api.github.com és codeload.github.com, tanúsítvány-ellenőrzéssel, méretkorláttal;
 * - a csomag minden útvonala ellenőrzött (nincs „..”, abszolút út, szimbolikus link), kötelező fájlok és verziószám;
 * - a felhasználói adat (config, storage, feltöltések, betűtípusok, gyorsítótár) érintetlen marad;
 * - csere előtt minden felülírt / törölt fájl mentésre kerül, hiba esetén automatikus visszaállítás.
 * Az adatbázis-migrációk a következő admin-kéréskor maguktól lefutnak (App::migrateIfNeeded), már az új kóddal.
 */
final class Updater
{
    public const REPO = 'szsolt76/flowcms-public';
    private const API = 'https://api.github.com';
    private const UA = 'FlowCMS-Updater';
    private const MAX_ZIP = 60 * 1024 * 1024;
    private const MAX_UNPACKED = 250 * 1024 * 1024;
    private const MAX_FILES = 6000;
    /** Ezekhez a frissítés nem nyúl (a felhasználó adatai, a helyi beállítások és a külön csomagban lévő Pro kiegészítő). */
    private const PRESERVE = ['config/', 'storage/', 'public/uploads/', 'public/fonts/', 'public/static/', 'vendor/', '.git/', 'public/.user.ini',
        'pro/', 'public/assets/pro/'];
    /** Ezekben a mappákban az új verzióból hiányzó fájlok törlődnek (mentés után). */
    private const SYNC_DIRS = ['src/', 'migrations/', 'themes/default/', 'public/assets/', 'bin/'];
    private const REQUIRED = ['VERSION', 'public/index.php', 'src/autoload.php', 'src/Core/App.php'];
    public const MAINTENANCE = 'storage/maintenance.flag';

    public function __construct(private readonly string $root, private readonly Settings $settings, private readonly array $config = []) {}

    public static function currentVersion(string $root): string
    {
        return trim((string)@file_get_contents($root . '/VERSION')) ?: '0.0.0';
    }

    // ------------------------------------------------------------------ ellenőrzés

    /**
     * Van-e újabb verzió? Az eredmény a beállításokba is kerül (a vezérlőpult jelzéséhez).
     * @return array{current:string,latest:string,ref:string,label:string,notes:string,url:string,date:string,available:bool,checked:int}
     */
    public function check(): array
    {
        $current = self::currentVersion($this->root);
        [$st, $body] = $this->api('/repos/' . self::REPO . '/releases/latest');
        if ($st === 404) throw new UpdateException('Még nincs elérhető kiadás. Próbáld újra később.');
        $rel = $this->json($st, $body);
        $tag = (string)($rel['tag_name'] ?? '');
        $latest = ltrim($tag, 'vV');
        if (!self::isSemver($latest)) throw new UpdateException("A legutóbbi kiadás címkéje ({$tag}) nem verziószám (pl. v1.2.3).");
        $out = ['latest' => $latest, 'ref' => $tag, 'label' => (string)($rel['name'] ?? '') ?: $tag,
                'notes' => mb_substr((string)($rel['body'] ?? ''), 0, 20000), 'url' => (string)($rel['html_url'] ?? ''),
                'date' => (string)($rel['published_at'] ?? ''),
                'current' => $current, 'available' => version_compare($latest, $current, '>'), 'checked' => time()];
        $this->settings->set('update_last_check', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $out;
    }

    /** @return array<string,mixed>|null a legutóbbi ellenőrzés eredménye */
    public function lastCheck(): ?array
    {
        $d = json_decode($this->settings->get('update_last_check'), true);
        if (!is_array($d) || !isset($d['latest'], $d['label'], $d['checked'])) return null;
        // ha közben frissült (vagy kézzel lett frissítve), a régi „elérhető” jelzés ne maradjon
        $d['current'] = self::currentVersion($this->root);
        if (version_compare((string)$d['latest'], $d['current'], '<=')) $d['available'] = false;
        return $d;
    }

    // ------------------------------------------------------------------ frissítés

    /** Előfeltételek: kiterjesztések és írható fájlok. @return list<string> hibák */
    public function preflight(): array
    {
        $err = [];
        if (!class_exists(\ZipArchive::class)) $err[] = 'A PHP zip kiterjesztése hiányzik (pl. sudo apt install php-zip).';
        if (!function_exists('curl_init')) $err[] = 'A PHP curl kiterjesztése hiányzik (pl. sudo apt install php-curl).';
        foreach (['storage', 'src', 'public/assets', 'themes/default', 'migrations'] as $d) {
            if (!is_writable($this->root . '/' . $d)) $err[] = "A(z) {$d}/ mappa nem írható a webszerver számára.";
        }
        foreach (['VERSION', 'public/index.php'] as $f) {
            if (!is_writable($this->root . '/' . $f)) $err[] = "A(z) {$f} fájl nem írható a webszerver számára.";
        }
        return $err;
    }

    public function isGitCheckout(): bool
    {
        return is_dir($this->root . '/.git');
    }

    /**
     * Letöltés, ellenőrzés, mentés és csere. Hiba esetén a régi fájlok visszakerülnek.
     * @return array{from:string,to:string,backup:string,changed:int,removed:int}
     */
    public function update(): array
    {
        if ($err = $this->preflight()) throw new UpdateException(implode(' ', $err));
        $info = $this->check();
        if (!$info['available']) throw new UpdateException('Nincs újabb verzió.');
        @set_time_limit(600);
        ignore_user_abort(true);
        $work = $this->root . '/storage/updates';
        self::mkdir($work);
        $zipFile = $work . '/package.zip';
        $staging = $work . '/staging';
        self::rrmdir($staging);
        try {
            $this->download('/repos/' . self::REPO . '/zipball/' . rawurlencode($info['ref']), $zipFile);
            $files = $this->extract($zipFile, $staging, $info['latest']);
            $result = $this->apply($staging, $files, $info);
        } finally {
            @unlink($zipFile);
            self::rrmdir($staging);
        }
        return $result;
    }

    /** A letöltött csomag kicsomagolása ellenőrzéssel. @return list<string> relatív fájlutak */
    public function extract(string $zipFile, string $staging, string $expectVersion): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipFile, \ZipArchive::RDONLY) !== true) throw new UpdateException('A letöltött csomag sérült (nem ZIP).');
        try {
            if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_FILES) throw new UpdateException('A csomag fájlszáma nem megfelelő.');
            $first = (string)$zip->getNameIndex(0);
            $prefix = str_contains($first, '/') ? substr($first, 0, strpos($first, '/') + 1) : '';
            $files = [];
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $st = $zip->statIndex($i);
                $name = (string)$st['name'];
                if ($prefix !== '' && !str_starts_with($name, $prefix)) throw new UpdateException('A csomag szerkezete váratlan.');
                $rel = substr($name, strlen($prefix));
                if ($rel === '' || str_ends_with($rel, '/')) continue; // mappa
                if (!self::safePath($rel)) throw new UpdateException('A csomag nem biztonságos útvonalat tartalmaz: ' . $rel);
                $zip->getExternalAttributesIndex($i, $os, $attr);
                if ($os === \ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0xF000) === 0xA000) throw new UpdateException('A csomag szimbolikus linket tartalmaz: ' . $rel);
                if (self::preserved($rel)) continue;
                $total += (int)$st['size'];
                if ($total > self::MAX_UNPACKED) throw new UpdateException('A csomag kicsomagolva túl nagy.');
                $target = $staging . '/' . $rel;
                self::mkdir(dirname($target));
                $in = $zip->getStream($name);
                $out = fopen($target, 'wb');
                if (!$in || !$out) throw new UpdateException('A csomag kicsomagolása nem sikerült: ' . $rel);
                stream_copy_to_stream($in, $out);
                fclose($in); fclose($out);
                $files[] = $rel;
            }
        } finally {
            $zip->close();
        }
        foreach (self::REQUIRED as $req) {
            if (!in_array($req, $files, true)) throw new UpdateException("A csomagból hiányzik: {$req} – ez nem FlowCMS-csomag.");
        }
        $ver = trim((string)file_get_contents($staging . '/VERSION'));
        if ($ver !== $expectVersion) throw new UpdateException("A csomag verziója ({$ver}) nem egyezik a várttal ({$expectVersion}).");
        return $files;
    }

    /**
     * Mentés + csere, karbantartási módban. Hiba esetén visszaállítás.
     * @param list<string> $files
     * @return array{from:string,to:string,backup:string,changed:int,removed:int}
     */
    public function apply(string $staging, array $files, array $info): array
    {
        $from = self::currentVersion($this->root);
        $id = date('Ymd-His') . '-' . preg_replace('/[^0-9a-z.]/i', '', $from);
        $backup = $this->root . '/storage/backups/' . $id;
        self::mkdir($backup . '/files');
        $new = array_fill_keys($files, true);
        $replaced = $added = $removed = [];
        foreach ($files as $rel) {
            $cur = $this->root . '/' . $rel;
            if (is_file($cur)) {
                if (hash_file('sha256', $cur) === hash_file('sha256', $staging . '/' . $rel)) continue; // változatlan
                $replaced[] = $rel;
            } else {
                $added[] = $rel;
            }
        }
        foreach (self::SYNC_DIRS as $dir) {
            foreach (self::listFiles($this->root . '/' . $dir) as $abs) {
                $rel = substr($abs, strlen($this->root) + 1);
                if (!isset($new[$rel]) && !self::preserved($rel)) $removed[] = $rel;
            }
        }
        // mentés: a felülírt és a törlendő fájlok
        foreach (array_merge($replaced, $removed) as $rel) {
            self::mkdir(dirname($backup . '/files/' . $rel));
            if (!copy($this->root . '/' . $rel, $backup . '/files/' . $rel)) throw new UpdateException('A mentés nem sikerült: ' . $rel);
        }
        $db = $this->sqliteFile();
        if ($db !== null) @copy($db, $backup . '/database.sqlite');
        $manifest = ['from' => $from, 'to' => $info['latest'], 'ref' => $info['ref'], 'created' => time(),
                     'replaced' => $replaced, 'added' => $added, 'removed' => $removed, 'database' => $db !== null];
        file_put_contents($backup . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        $this->maintenance(true);
        try {
            // a VERSION utoljára: ha bármi félremegy, a régi verziószám marad
            $order = array_merge(array_diff(array_merge($replaced, $added), ['VERSION']), in_array('VERSION', array_merge($replaced, $added), true) ? ['VERSION'] : []);
            foreach ($order as $rel) self::place($staging . '/' . $rel, $this->root . '/' . $rel);
            foreach ($removed as $rel) @unlink($this->root . '/' . $rel);
        } catch (\Throwable $t) {
            $this->restoreFiles($backup, $manifest);
            $this->maintenance(false);
            throw new UpdateException('A fájlok cseréje nem sikerült, a korábbi verzió visszaállt. (' . $t->getMessage() . ')');
        }
        if (function_exists('opcache_reset')) @opcache_reset();
        $this->flushStatic();
        $this->maintenance(false);
        $this->pruneBackups(5);
        return ['from' => $from, 'to' => $info['latest'], 'backup' => $id, 'changed' => count($replaced) + count($added), 'removed' => count($removed)];
    }

    // ------------------------------------------------------------------ mentések, visszaállítás

    /** @return list<array{id:string,from:string,to:string,created:int,files:int,database:bool}> */
    public function backups(): array
    {
        $out = [];
        foreach (glob($this->root . '/storage/backups/*/manifest.json') ?: [] as $f) {
            $m = json_decode((string)file_get_contents($f), true);
            if (!is_array($m)) continue;
            $out[] = ['id' => basename(dirname($f)), 'from' => (string)$m['from'], 'to' => (string)$m['to'], 'created' => (int)$m['created'],
                      'files' => count($m['replaced'] ?? []) + count($m['added'] ?? []) + count($m['removed'] ?? []), 'database' => !empty($m['database'])];
        }
        usort($out, static fn($a, $b) => $b['created'] <=> $a['created']);
        return $out;
    }

    /** A fájlok visszaállítása egy mentésből (az adatbázis marad; SQLite-nál a mentett másolat a mentés mappájában van). */
    public function rollback(string $id): string
    {
        if (!preg_match('/^[0-9]{8}-[0-9]{6}-[0-9a-z.]+$/i', $id)) throw new UpdateException('Ismeretlen mentés.');
        $backup = $this->root . '/storage/backups/' . $id;
        $m = json_decode((string)@file_get_contents($backup . '/manifest.json'), true);
        if (!is_array($m)) throw new UpdateException('Ismeretlen mentés.');
        $this->maintenance(true);
        try {
            $this->restoreFiles($backup, $m);
        } finally {
            if (function_exists('opcache_reset')) @opcache_reset();
            $this->flushStatic();
            $this->maintenance(false);
        }
        return (string)$m['from'];
    }

    private function restoreFiles(string $backup, array $m): void
    {
        foreach ((array)($m['added'] ?? []) as $rel) {
            if (is_string($rel) && self::safePath($rel)) @unlink($this->root . '/' . $rel);
        }
        foreach (array_merge((array)($m['replaced'] ?? []), (array)($m['removed'] ?? [])) as $rel) {
            if (!is_string($rel) || !self::safePath($rel) || !is_file($backup . '/files/' . $rel)) continue;
            self::place($backup . '/files/' . $rel, $this->root . '/' . $rel);
        }
    }

    private function pruneBackups(int $keep): void
    {
        foreach (array_slice($this->backups(), $keep) as $b) self::rrmdir($this->root . '/storage/backups/' . $b['id']);
    }

    // ------------------------------------------------------------------ segédek

    public function maintenance(bool $on): void
    {
        $f = $this->root . '/' . self::MAINTENANCE;
        if ($on) file_put_contents($f, (string)time()); else @unlink($f);
    }

    /** Karbantartás folyamatban? (legfeljebb 15 percig, hogy egy megszakadt frissítés ne zárja ki örökre a látogatókat) */
    public static function inMaintenance(string $root): bool
    {
        $f = $root . '/' . self::MAINTENANCE;
        return is_file($f) && time() - (int)@filemtime($f) < 900;
    }

    private function sqliteFile(): ?string
    {
        $db = $this->config['db'] ?? [];
        if (($db['driver'] ?? '') !== 'sqlite') return null;
        $p = (string)($db['path'] ?? '');
        return $p !== '' && is_file($p) ? $p : null;
    }

    private function flushStatic(): void
    {
        foreach (self::listFiles($this->root . '/public/static') as $f) @unlink($f);
    }

    public static function safePath(string $rel): bool
    {
        if ($rel === '' || $rel[0] === '/' || str_contains($rel, '\\') || str_contains($rel, "\0") || preg_match('/^[A-Za-z]:/', $rel)) return false;
        foreach (explode('/', $rel) as $seg) if ($seg === '' || $seg === '.' || $seg === '..') return false;
        return true;
    }

    public static function preserved(string $rel): bool
    {
        foreach (self::PRESERVE as $p) {
            if (str_ends_with($p, '/') ? str_starts_with($rel, $p) : $rel === $p) return true;
        }
        return false;
    }

    public static function isSemver(string $v): bool
    {
        return (bool)preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$/', $v);
    }

    /** Atomikus csere: ideiglenes fájl ugyanabban a mappában, majd átnevezés. */
    private static function place(string $src, string $dst): void
    {
        self::mkdir(dirname($dst));
        $tmp = $dst . '.flow-tmp-' . bin2hex(random_bytes(4));
        if (!copy($src, $tmp)) throw new UpdateException('Nem írható: ' . $dst);
        if (is_file($dst)) @chmod($tmp, fileperms($dst) & 0777);
        if (!rename($tmp, $dst)) { @unlink($tmp); throw new UpdateException('Nem cserélhető: ' . $dst); }
    }

    /** @return list<string> */
    private static function listFiles(string $dir): array
    {
        if (!is_dir($dir)) return [];
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) if ($f->isFile() && !$f->isLink()) $out[] = $f->getPathname();
        return $out;
    }

    private static function mkdir(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new UpdateException('A mappa nem hozható létre: ' . $dir);
    }

    private static function rrmdir(string $dir): void
    {
        if (!is_dir($dir) || is_link($dir)) return;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        @rmdir($dir);
    }

    /** @return array<string,mixed> */
    private function json(int $status, string $body): array
    {
        if ($status === 403 || $status === 429) throw new UpdateException('A GitHub most nem fogad több kérést erről a szerverről (óránkénti lekérdezési korlát). Próbáld újra egy óra múlva.');
        if ($status !== 200) throw new UpdateException("A GitHub váratlan választ adott (HTTP {$status}).");
        $d = json_decode($body, true);
        if (!is_array($d)) throw new UpdateException('A GitHub válasza nem értelmezhető.');
        return $d;
    }

    /** @return array{0:int,1:string} */
    private function api(string $path, string $accept = 'application/vnd.github+json'): array
    {
        $body = '';
        $r = $this->request(self::API . $path, $accept, static function (string $chunk) use (&$body): bool {
            $body .= $chunk;
            return strlen($body) <= 2 * 1024 * 1024;
        });
        return [$r[0], $body];
    }

    private function download(string $path, string $file): void
    {
        $fh = fopen($file, 'wb');
        if (!$fh) throw new UpdateException('A letöltés nem menthető (storage/updates).');
        $size = 0;
        $write = static function (string $chunk) use ($fh, &$size): bool {
            $size += strlen($chunk);
            return $size <= self::MAX_ZIP && fwrite($fh, $chunk) === strlen($chunk);
        };
        try {
            [$st, $loc] = $this->request(self::API . $path, 'application/vnd.github+json', $write);
            if ($st === 302 || $st === 301 || $st === 307) {
                // a GitHub a letöltőszerverére irányít
                if (!preg_match('#^https://codeload\.github\.com/#', $loc)) throw new UpdateException('Váratlan letöltési cím.');
                ftruncate($fh, 0); rewind($fh); $size = 0;
                [$st] = $this->request($loc, '*/*', $write);
            }
            if ($st === 404) throw new UpdateException('A csomag nem tölthető le.');
            if ($st !== 200) throw new UpdateException("A csomag letöltése nem sikerült (HTTP {$st}).");
        } finally {
            fclose($fh);
        }
    }

    /**
     * Egy https kérés, átirányítás követése nélkül.
     * @param callable(string):bool $sink false = megszakítás (méretkorlát)
     * @return array{0:int,1:string} státusz, Location fejléc
     */
    private function request(string $url, string $accept, callable $sink): array
    {
        if (!preg_match('#^https://(api\.github\.com|codeload\.github\.com)/#', $url)) throw new UpdateException('Nem engedélyezett cím.');
        if (!function_exists('curl_init')) throw new UpdateException('A PHP curl kiterjesztése hiányzik.');
        $headers = ['Accept: ' . $accept, 'X-GitHub-Api-Version: 2022-11-28'];
        $location = '';
        $aborted = false;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 300,
            CURLOPT_USERAGENT => self::UA,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $h) use (&$location): int {
                if (stripos($h, 'location:') === 0) $location = trim(substr($h, 9));
                return strlen($h);
            },
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use ($sink, &$aborted): int {
                if (!$sink($chunk)) { $aborted = true; return 0; }
                return strlen($chunk);
            },
        ]);
        if (($ca = FontManager::caBundle()) !== null) curl_setopt($ch, CURLOPT_CAINFO, $ca);
        $ok = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($aborted) throw new UpdateException('A letöltés túl nagy.');
        if ($ok === false && $status === 0) {
            $errno = curl_errno($ch);
            if (in_array($errno, [60, 77], true)) {
                throw new UpdateException('A szerver nem tudja ellenőrizni a GitHub tanúsítványát (' . curl_error($ch) . '). A php.ini-ben állítsd be a curl.cainfo és az openssl.cafile értékét a rendszer CA-fájljára.');
            }
            throw new UpdateException('A GitHub nem érhető el: ' . curl_error($ch));
        }
        return [$status, $location];
    }
}
