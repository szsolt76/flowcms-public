<?php
declare(strict_types=1);

namespace Flow\Update;

use Flow\Core\Pro;
use Flow\Core\Settings;
use Flow\Fonts\FontManager;
use Flow\Licence\Licence;

/**
 * A Pro kiegészítő (webáruház, időpontfoglaló, tudásbázis) telepítése és frissítése a feltöltött ZIP-csomagból.
 *
 * Biztonság: a feltöltött fájl PHP-kódot hoz, ezért csak a FlowSoft által kiadott csomag telepíthető. A csomag SHA-256
 * ellenőrző összegének szerepelnie kell a nyilvános tárolóban lévő listán (LIST), amelyet https-en, tanúsítvány-ellenőrzéssel
 * olvasunk; ugyanaz a forrás, amelyből a FlowCMS is frissül. A csomag csak a pro/ és a public/assets/pro/ mappába írhat,
 * minden útvonala ellenőrzött; hiba esetén a korábbi változat visszaáll. Az adatbázist a kiegészítő migrációi
 * a következő admin-kéréskor egészítik ki (App::migrateIfNeeded).
 */
final class ProInstaller
{
    public const LIST = 'https://raw.githubusercontent.com/' . Updater::REPO . '/main/pro-csomagok.json';
    public const MAX_ZIP = 40 * 1024 * 1024;
    private const DIRS = ['pro/', 'public/assets/pro/'];
    private const MAX_UNPACKED = 120 * 1024 * 1024;
    private const MAX_FILES = 3000;

    /** @var \Closure():string */
    private readonly \Closure $list;

    /** @param (callable():string)|null $list a kiadott csomagok listája JSON-ban (tesztben cserélhető) */
    public function __construct(private readonly string $root, private readonly Settings $settings, private readonly ?Licence $licence, ?callable $list = null)
    {
        $this->list = $list !== null ? $list(...) : self::fetchList(...);
    }

    /** @return array{version:string,api:int}|null a telepített kiegészítő */
    public function installed(): ?array
    {
        return Pro::info($this->root);
    }

    /** Előfeltételek. @return list<string> hibák */
    public function preflight(): array
    {
        $err = [];
        if (!class_exists(\ZipArchive::class)) $err[] = 'A PHP zip kiterjesztése hiányzik (pl. sudo apt install php-zip).';
        if (!function_exists('curl_init')) $err[] = 'A PHP curl kiterjesztése hiányzik (pl. sudo apt install php-curl).';
        foreach (['storage' => 'storage', 'pro' => '.', 'public/assets/pro' => 'public/assets'] as $dir => $parent) {
            $there = is_dir($this->root . '/' . $dir);
            if (!is_writable($this->root . '/' . ($there ? $dir : $parent))) {
                $err[] = $there ? "A(z) {$dir}/ mappa nem írható a webszerver számára." : "A(z) {$dir}/ mappa nem hozható létre: hozd létre, és tedd írhatóvá a webszerver számára.";
            }
        }
        return $err;
    }

    /** A feltöltött csomag ellenőrzése és telepítése. @return string a telepített verzió */
    public function install(string $zipFile): string
    {
        if ($this->licence === null || !$this->licence->isPaid()) throw new UpdateException('A Pro kiegészítőhöz érvényes 1 domain vagy Korlátlan licenc kell. Előbb add meg a licenckulcsot.');
        if ($err = $this->preflight()) throw new UpdateException(implode(' ', $err));
        $version = $this->verify($zipFile);
        $cur = $this->installed();
        if ($cur !== null && version_compare($version, $cur['version'], '<')) throw new UpdateException("Ez a csomag ({$version}) régebbi a telepítettnél ({$cur['version']}).");
        @set_time_limit(600);
        ignore_user_abort(true);
        $staging = $this->root . '/storage/updates/pro-staging';
        Updater::rrmdir($staging);
        try {
            $this->apply($staging, $this->extract($zipFile, $staging, $version));
        } finally {
            Updater::rrmdir($staging);
        }
        return $version;
    }

    /** Kiadott csomag-e a fájl? @return string a verziója a lista szerint */
    private function verify(string $zipFile): string
    {
        $size = (int)@filesize($zipFile);
        if ($size < 1 || $size > self::MAX_ZIP) throw new UpdateException('A csomag üres vagy túl nagy.');
        $list = json_decode(($this->list)(), true);
        if (!is_array($list)) throw new UpdateException('A kiadott Pro csomagok listája nem értelmezhető. Próbáld újra később.');
        $version = $list[(string)hash_file('sha256', $zipFile)] ?? null;
        if (!is_string($version) || !Updater::isSemver($version)) {
            throw new UpdateException('Ez nem a FlowSoft által kiadott, változatlan Pro csomag, ezért nem telepíthető. Az eredeti flowcms-pro-….zip fájlt töltsd fel, kicsomagolás és újracsomagolás nélkül.');
        }
        return $version;
    }

    /** @return list<string> a kicsomagolt fájlok relatív útja */
    public function extract(string $zipFile, string $staging, string $expectVersion): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipFile, \ZipArchive::RDONLY) !== true) throw new UpdateException('A csomag sérült (nem ZIP).');
        $files = [];
        $total = 0;
        try {
            if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_FILES) throw new UpdateException('A csomag fájlszáma nem megfelelő.');
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $st = $zip->statIndex($i);
                $rel = (string)$st['name'];
                if (str_ends_with($rel, '/')) continue;
                if (!Updater::safePath($rel) || !self::own($rel)) throw new UpdateException('A csomag nem engedélyezett útvonalat tartalmaz: ' . $rel);
                $zip->getExternalAttributesIndex($i, $os, $attr);
                if ($os === \ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0xF000) === 0xA000) throw new UpdateException('A csomag szimbolikus linket tartalmaz: ' . $rel);
                $total += (int)$st['size'];
                if ($total > self::MAX_UNPACKED) throw new UpdateException('A csomag kicsomagolva túl nagy.');
                Updater::mkdir(dirname($staging . '/' . $rel));
                $in = $zip->getStream($rel);
                $out = fopen($staging . '/' . $rel, 'wb');
                if (!$in || !$out) throw new UpdateException('A csomag kicsomagolása nem sikerült: ' . $rel);
                stream_copy_to_stream($in, $out);
                fclose($in); fclose($out);
                $files[] = $rel;
            }
        } finally {
            $zip->close();
        }
        $info = Pro::info($staging);
        if ($info === null || !in_array('pro/src/Pro/Module.php', $files, true)) throw new UpdateException('Ez nem a FlowCMS Pro csomagja.');
        if ($info['version'] !== $expectVersion) throw new UpdateException('A csomag verziója nem egyezik a várttal.');
        if ($info['api'] !== Pro::API) throw new UpdateException($info['api'] > Pro::API ? 'Ehhez a Pro csomaghoz újabb FlowCMS kell. Előbb frissítsd a FlowCMS-t a Frissítés oldalon.' : 'Ez a Pro csomag régebbi FlowCMS-hez való. Kérd a FlowSofttól az újabbat.');
        return $files;
    }

    /** Csere karbantartási módban; hiba esetén a korábbi fájlok visszakerülnek. @param list<string> $files */
    public function apply(string $staging, array $files): void
    {
        $backup = $this->root . '/storage/updates/pro-backup';
        Updater::rrmdir($backup);
        $old = [];
        foreach (self::DIRS as $dir) {
            foreach (Updater::listFiles($this->root . '/' . rtrim($dir, '/')) as $abs) $old[] = substr($abs, strlen($this->root) + 1);
        }
        foreach ($old as $rel) Updater::place($this->root . '/' . $rel, $backup . '/' . $rel);
        $updater = new Updater($this->root, $this->settings);
        $updater->maintenance(true);
        try {
            // a pro.json utoljára: félbemaradt csere után a kiegészítő ne látsszon késznek
            @unlink($this->root . '/pro/pro.json');
            foreach ([...array_diff($files, ['pro/pro.json']), 'pro/pro.json'] as $rel) Updater::place($staging . '/' . $rel, $this->root . '/' . $rel);
            foreach (array_diff($old, $files) as $rel) @unlink($this->root . '/' . $rel);
        } catch (\Throwable $t) {
            foreach (array_diff($files, $old) as $rel) @unlink($this->root . '/' . $rel);
            foreach ($old as $rel) Updater::place($backup . '/' . $rel, $this->root . '/' . $rel);
            throw new UpdateException('A Pro kiegészítő fájljainak cseréje nem sikerült, a korábbi állapot visszaállt. (' . $t->getMessage() . ')');
        } finally {
            Updater::rrmdir($backup);
            if (function_exists('opcache_reset')) @opcache_reset();
            $updater->flushStatic();
            $updater->maintenance(false);
        }
    }

    // ------------------------------------------------------------------ segédek

    private static function own(string $rel): bool
    {
        foreach (self::DIRS as $d) if (str_starts_with($rel, $d)) return true;
        return false;
    }

    private static function fetchList(): string
    {
        $body = '';
        $ch = curl_init(self::LIST);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_USERAGENT => 'FlowCMS-Updater',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => static function ($ch, string $c) use (&$body): int {
                $body .= $c;
                return strlen($body) <= 500_000 ? strlen($c) : 0;
            },
        ]);
        if (($ca = FontManager::caBundle()) !== null) curl_setopt($ch, CURLOPT_CAINFO, $ca);
        $ok = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($ok === false || $status !== 200) throw new UpdateException('A csomag eredetisége most nem ellenőrizhető, mert a GitHub nem érhető el (' . ($ok === false ? curl_error($ch) : 'HTTP ' . $status) . '). Próbáld újra később.');
        return $body;
    }
}
