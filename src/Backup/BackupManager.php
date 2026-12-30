<?php
declare(strict_types=1);

namespace Flow\Backup;

use Flow\Core\Settings;
use Flow\Database\Connection;
use Flow\Security\Secrets;

/**
 * Biztonsági mentés: adatbázis + feltöltött fájlok + betűtípusok (+ beállításfájl) egy ZIP-ben,
 * helyben (storage/site-backups) és/vagy WebDAV szerverre. Kézzel vagy ütemezve (bin/cron.php,
 * vagy a webes cron-cím) fut.
 */
final class BackupManager
{
    public const KEY = 'backup';
    public const FREQS = ['off' => 'Kikapcsolva', 'daily' => 'Naponta', 'weekly' => 'Hetente', 'monthly' => 'Havonta'];
    public const DAYS = [1 => 'hétfő', 2 => 'kedd', 3 => 'szerda', 4 => 'csütörtök', 5 => 'péntek', 6 => 'szombat', 7 => 'vasárnap'];
    private const PREFIX = 'flowcms-mentes-';

    public function __construct(
        private readonly string $root,
        private readonly Connection $db,
        private readonly Settings $settings,
        private readonly array $dbConfig = [],
        private readonly string $appUrl = '',
    ) {}

    public function dir(): string
    {
        return $this->root . '/storage/site-backups';
    }

    // ---- beállítások ----

    /** @return array<string,mixed> */
    public function options(): array
    {
        $o = json_decode($this->settings->get(self::KEY), true);
        $o = is_array($o) ? $o : [];
        return [
            'parts' => [
                'db' => (bool)($o['parts']['db'] ?? true), 'uploads' => (bool)($o['parts']['uploads'] ?? true),
                'fonts' => (bool)($o['parts']['fonts'] ?? true), 'config' => (bool)($o['parts']['config'] ?? false),
            ],
            'freq' => isset(self::FREQS[$o['freq'] ?? '']) ? $o['freq'] : 'off',
            'hour' => max(0, min(23, (int)($o['hour'] ?? 3))),
            'weekday' => max(1, min(7, (int)($o['weekday'] ?? 7))),
            'keepLocal' => max(1, min(100, (int)($o['keepLocal'] ?? 7))),
            'dav' => [
                'enabled' => (bool)($o['dav']['enabled'] ?? false),
                'address' => (string)($o['dav']['address'] ?? ''), 'port' => (int)($o['dav']['port'] ?? 0),
                'user' => (string)($o['dav']['user'] ?? ''), 'pass' => (string)($o['dav']['pass'] ?? ''),
                'folder' => WebDav::cleanPath((string)($o['dav']['folder'] ?? '')),
                'keep' => max(1, min(365, (int)($o['dav']['keep'] ?? 14))),
            ],
            'next' => (int)($o['next'] ?? 0),
            'last' => is_array($o['last'] ?? null) ? $o['last'] : null,
            'cronKey' => (string)($o['cronKey'] ?? ''),
        ];
    }

    /** @param array<string,mixed> $in űrlapadatok; jelszó: üres = a régi marad */
    public function saveOptions(array $in, Secrets $secrets): void
    {
        $o = $this->options();
        $o['parts'] = [];
        foreach (['db', 'uploads', 'fonts', 'config'] as $p) $o['parts'][$p] = !empty($in['parts'][$p]);
        if (!array_filter($o['parts'])) throw new BackupException('Legalább egy elemet válassz ki a mentéshez.');
        $o['freq'] = isset(self::FREQS[$in['freq'] ?? '']) ? (string)$in['freq'] : 'off';
        $o['hour'] = max(0, min(23, (int)($in['hour'] ?? 3)));
        $o['weekday'] = max(1, min(7, (int)($in['weekday'] ?? 7)));
        $o['keepLocal'] = max(1, min(100, (int)($in['keepLocal'] ?? 7)));
        $d = is_array($in['dav'] ?? null) ? $in['dav'] : [];
        $o['dav']['enabled'] = !empty($d['enabled']);
        $o['dav']['address'] = mb_substr(trim((string)($d['address'] ?? '')), 0, 500);
        $o['dav']['port'] = max(0, min(65535, (int)($d['port'] ?? 0)));
        $o['dav']['user'] = mb_substr(trim((string)($d['user'] ?? '')), 0, 200);
        if (($d['pass'] ?? '') !== '') $o['dav']['pass'] = $secrets->encrypt((string)$d['pass']);
        if (!empty($d['clearPass'])) $o['dav']['pass'] = '';
        $o['dav']['folder'] = WebDav::cleanPath((string)($d['folder'] ?? ''));
        $o['dav']['keep'] = max(1, min(365, (int)($d['keep'] ?? 14)));
        if ($o['dav']['enabled']) new WebDav($o['dav']['address'], $o['dav']['port'], $o['dav']['user'], ''); // cím ellenőrzése
        if ($o['cronKey'] === '') $o['cronKey'] = bin2hex(random_bytes(16));
        $o['next'] = self::nextRun($o, time());
        $this->store($o);
    }

    public function cronKey(): string
    {
        $o = $this->options();
        if ($o['cronKey'] === '') {
            $o['cronKey'] = bin2hex(random_bytes(16));
            $this->store($o);
        }
        return $o['cronKey'];
    }

    /** @param array<string,mixed> $o */
    private function store(array $o): void
    {
        $this->settings->set(self::KEY, json_encode($o, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** A következő ütemezett futás ideje (0 = nincs ütemezés). @param array<string,mixed> $o */
    public static function nextRun(array $o, int $now): int
    {
        if (($o['freq'] ?? 'off') === 'off') return 0;
        $t = (new \DateTimeImmutable('@' . $now))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        $cand = $t->setTime((int)$o['hour'], 0);
        if ($o['freq'] === 'weekly') {
            $diff = ((int)$o['weekday'] - (int)$cand->format('N') + 7) % 7;
            $cand = $cand->modify("+{$diff} days");
            if ($cand->getTimestamp() <= $now) $cand = $cand->modify('+7 days');
        } elseif ($o['freq'] === 'monthly') {
            $cand = $cand->setDate((int)$cand->format('Y'), (int)$cand->format('n'), 1);
            if ($cand->getTimestamp() <= $now) $cand = $cand->modify('first day of next month')->setTime((int)$o['hour'], 0);
        } elseif ($cand->getTimestamp() <= $now) {
            $cand = $cand->modify('+1 day');
        }
        return $cand->getTimestamp();
    }

    public function webdav(Secrets $secrets, ?array $dav = null): WebDav
    {
        $d = $dav ?? $this->options()['dav'];
        return new WebDav((string)$d['address'], (int)$d['port'], (string)$d['user'], $secrets->decrypt((string)$d['pass']));
    }

    // ---- futtatás ----

    /** Ütemezett mentés, ha esedékes. Visszaadja az eredményt, vagy null-t, ha nem volt teendő. */
    public function runIfDue(Secrets $secrets, ?int $now = null): ?array
    {
        $now ??= time();
        $o = $this->options();
        if ($o['freq'] === 'off') return null;
        if ($o['next'] === 0) { $o['next'] = self::nextRun($o, $now); $this->store($o); return null; }
        if ($o['next'] > $now) return null;
        // azonnal léptetjük, hogy párhuzamos kérés ne indítson még egyet
        $o['next'] = self::nextRun($o, $now);
        $this->store($o);
        return $this->run($secrets, $o['dav']['enabled'], 'ütemezett');
    }

    /** @param array<string,bool>|null $parts mi kerüljön bele (null = a beállítás szerint) @return array{ok:bool,file:string,size:int,msg:string,ts:int,dav:?bool} */
    public function run(Secrets $secrets, bool $toDav, string $kind = 'kézi', bool $prune = true, ?array $parts = null): array
    {
        @set_time_limit(0);
        $o = $this->options();
        $res = ['ok' => false, 'file' => '', 'size' => 0, 'msg' => '', 'ts' => time(), 'dav' => null, 'kind' => $kind];
        $lock = fopen($this->root . '/storage/backup.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            $res['msg'] = 'Már fut egy mentés.';
            return $res;
        }
        try {
            $file = $this->create($parts ?? $o['parts']);
            $res['file'] = basename($file);
            $res['size'] = (int)filesize($file);
            $res['ok'] = true;
            $res['msg'] = 'Mentés kész.';
            if ($toDav) {
                try {
                    $dav = $this->webdav($secrets, $o['dav']);
                    $dav->mkdir($o['dav']['folder']);
                    $dav->upload($file, $o['dav']['folder'] . '/' . basename($file));
                    $res['dav'] = true;
                    $res['msg'] = 'Mentés kész, és feltöltve a WebDAV szerverre.';
                    $this->pruneRemote($dav, $o['dav']['folder'], $o['dav']['keep']);
                } catch (BackupException $e) {
                    $res['dav'] = false;
                    $res['ok'] = false;
                    $res['msg'] = 'A helyi mentés elkészült, de a WebDAV feltöltés nem sikerült: ' . $e->getMessage();
                }
            }
            if ($prune) $this->pruneLocal($o['keepLocal']);
        } catch (\Throwable $e) {
            $res['msg'] = 'A mentés nem sikerült: ' . $e->getMessage();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        $o = $this->options();
        $o['last'] = $res;
        $this->store($o);
        return $res;
    }

    /** @param array<string,bool> $parts @return string a kész fájl útvonala */
    public function create(array $parts): string
    {
        $this->ensureDir();
        $dir = $this->dir();
        if (!class_exists(\ZipArchive::class)) throw new BackupException('A szerveren nincs ZIP támogatás (PHP zip kiterjesztés).');
        $name = self::PREFIX . date('Y-m-d-His') . '-' . bin2hex(random_bytes(3)) . '.zip';
        $tmp = $dir . '/.' . $name . '.tmp';
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) throw new BackupException('A ZIP fájl nem hozható létre.');
        $cleanup = [];
        try {
            $manifest = ['app' => 'FlowCMS', 'format' => 2, 'version' => trim((string)@file_get_contents($this->root . '/VERSION')), 'created' => date('c'),
                'driver' => $this->db->driver(), 'url' => rtrim($this->appUrl, '/'), 'parts' => array_keys(array_filter($parts)),
                'migrations' => array_column($this->db->all('SELECT name FROM migrations ORDER BY name'), 'name')];
            $zip->addFromString('mentes.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            if (!empty($parts['db'])) {
                $dump = $this->dumpDatabase($dir);
                $cleanup[] = $dump;
                $zip->addFile($dump, $this->db->driver() === 'mysql' ? 'adatbazis/flowcms.sql' : 'adatbazis/flowcms.sqlite');
                // adatbázis-független másolat (visszaállításhoz / költöztetéshez, akár SQLite ↔ MySQL)
                foreach ($this->exportTables($dir) as $table => $file) {
                    $cleanup[] = $file;
                    $zip->addFile($file, 'adatbazis/tablak/' . $table . '.jsonl');
                }
            }
            if (!empty($parts['uploads'])) $this->addDir($zip, $this->root . '/public/uploads', 'public/uploads');
            // a webáruház letölthető termékeinek fájljai (a webgyökéren kívül) a feltöltésekkel együtt
            if (!empty($parts['uploads']) && is_dir($this->root . '/storage/shop-files')) $this->addDir($zip, $this->root . '/storage/shop-files', 'storage/shop-files');
            if (!empty($parts['fonts'])) $this->addDir($zip, $this->root . '/public/fonts', 'public/fonts');
            if (!empty($parts['config']) && is_file($this->root . '/config/config.php')) $zip->addFile($this->root . '/config/config.php', 'config/config.php');
            if (!$zip->close()) throw new BackupException('A ZIP fájl írása nem sikerült (elég hely van a tárhelyen?).');
        } catch (\Throwable $e) {
            @$zip->close();
            @unlink($tmp);
            throw $e;
        } finally {
            foreach ($cleanup as $f) @unlink($f);
        }
        rename($tmp, $dir . '/' . $name);
        return $dir . '/' . $name;
    }

    private function addDir(\ZipArchive $zip, string $dir, string $prefix): void
    {
        if (!is_dir($dir)) return;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (!$f->isFile() || $f->isLink()) continue;
            $rel = substr($f->getPathname(), strlen($dir) + 1);
            $zip->addFile($f->getPathname(), $prefix . '/' . str_replace('\\', '/', $rel));
        }
    }

    /** @return list<string> a felhasználói táblák (a migrációs napló kivételével) */
    public static function tables(Connection $db): array
    {
        $rows = $db->driver() === 'mysql'
            ? array_map(static fn($r) => (string)array_values($r)[0], $db->all("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"))
            : array_column($db->all("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"), 'name');
        return array_values(array_filter($rows, static fn($t) => $t !== 'migrations' && preg_match('/^[A-Za-z0-9_]+$/', $t)));
    }

    /**
     * Táblánként egy JSONL fájl: első sor az oszlopnevek, utána soronként az értékek.
     * @return array<string,string> tábla => ideiglenes fájl
     */
    private function exportTables(string $dir): array
    {
        $out = [];
        $q = $this->db->driver() === 'mysql' ? '`' : '"';
        foreach (self::tables($this->db) as $table) {
            $file = $dir . '/.tbl-' . bin2hex(random_bytes(6));
            $fh = fopen($file, 'wb');
            if ($fh === false) throw new BackupException('Az adatbázis-mentés nem írható.');
            $out[$table] = $file;
            $stmt = $this->db->pdo()->query("SELECT * FROM {$q}{$table}{$q}");
            $cols = [];
            for ($i = 0; $i < $stmt->columnCount(); $i++) $cols[] = (string)($stmt->getColumnMeta($i)['name'] ?? $i);
            fwrite($fh, json_encode($cols) . "\n");
            while (($r = $stmt->fetch(\PDO::FETCH_NUM)) !== false) {
                fwrite($fh, json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
            }
            fclose($fh);
        }
        return $out;
    }

    /** Adatbázis-másolat: SQLite esetén konzisztens fájlmásolat, MySQL esetén SQL dump. */
    private function dumpDatabase(string $dir): string
    {
        $out = $dir . '/.db-' . bin2hex(random_bytes(6));
        if ($this->db->driver() !== 'mysql') {
            try {
                $this->db->run('VACUUM INTO ?', [$out]);
            } catch (\PDOException) {
                // régebbi SQLite: sima fájlmásolat
                $src = (string)($this->dbConfig['path'] ?? '');
                if ($src === '' || !@copy($src, $out)) throw new BackupException('Az SQLite adatbázis nem másolható.');
            }
            return $out;
        }
        $fh = fopen($out, 'wb');
        if ($fh === false) throw new BackupException('Az adatbázis-mentés nem írható.');
        $pdo = $this->db->pdo();
        fwrite($fh, "-- FlowCMS adatbázis-mentés, " . date('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
        foreach ($this->db->all('SHOW FULL TABLES WHERE Table_type = \'BASE TABLE\'') as $row) {
            $table = (string)array_values($row)[0];
            $q = '`' . str_replace('`', '``', $table) . '`';
            $create = $this->db->one("SHOW CREATE TABLE {$q}");
            fwrite($fh, "DROP TABLE IF EXISTS {$q};\n" . array_values($create)[1] . ";\n\n");
            $stmt = $pdo->query("SELECT * FROM {$q}", \PDO::FETCH_NUM);
            $batch = [];
            foreach ($stmt as $r) {
                $batch[] = '(' . implode(',', array_map(static fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $r)) . ')';
                if (count($batch) >= 200) { fwrite($fh, "INSERT INTO {$q} VALUES\n" . implode(",\n", $batch) . ";\n"); $batch = []; }
            }
            if ($batch) fwrite($fh, "INSERT INTO {$q} VALUES\n" . implode(",\n", $batch) . ";\n");
            fwrite($fh, "\n");
        }
        fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($fh);
        return $out;
    }

    // ---- helyi mentések ----

    /** @return list<array{name:string,size:int,created:int}> */
    public function list(): array
    {
        $out = [];
        foreach (glob($this->dir() . '/' . self::PREFIX . '*.zip') ?: [] as $f) {
            $out[] = ['name' => basename($f), 'size' => (int)filesize($f), 'created' => (int)filemtime($f)];
        }
        usort($out, static fn($a, $b) => strcmp($b['name'], $a['name']));
        return $out;
    }

    /** Biztonságos fájlnév-ellenőrzés (csak a saját mentéseink). */
    public function path(string $name): ?string
    {
        if (!preg_match('/^' . preg_quote(self::PREFIX, '/') . '[0-9]{4}-[0-9]{2}-[0-9]{2}-[0-9]{6}-[a-f0-9]{6}\.zip$/', $name)) return null;
        $p = $this->dir() . '/' . $name;
        return is_file($p) ? $p : null;
    }

    /** Ideiglenes fájl egy beérkező (letöltött) mentésnek. */
    public function incoming(): string
    {
        $this->ensureDir();
        return $this->dir() . '/.in-' . bin2hex(random_bytes(8)) . '.part';
    }

    /** Darabolt feltöltés gyűjtőfájlja; az elsőnél a régi, félbehagyott feltöltéseket is takarítja. */
    public function partFile(string $id, bool $first): string
    {
        $this->ensureDir();
        $p = $this->dir() . '/.up-' . $id . '.part';
        if ($first) {
            foreach (array_merge(glob($this->dir() . '/.up-*.part') ?: [], glob($this->dir() . '/.in-*.part') ?: []) as $old) {
                if (filemtime($old) < time() - 86400) @unlink($old);
            }
            file_put_contents($p, '');
        }
        return $p;
    }

    /** Ellenőrzi a beérkezett fájlt, és felveszi a helyi mentések közé. @return string a mentés neve */
    public function adopt(string $tmp, Restorer $restorer): string
    {
        $info = $restorer->inspect($tmp);
        if (!$info['ok']) {
            @unlink($tmp);
            throw new BackupException($info['error']);
        }
        $ts = strtotime($info['created']) ?: time();
        do {
            $name = self::PREFIX . date('Y-m-d-His', $ts) . '-' . bin2hex(random_bytes(3)) . '.zip';
        } while (is_file($this->dir() . '/' . $name));
        rename($tmp, $this->dir() . '/' . $name);
        touch($this->dir() . '/' . $name);
        return $name;
    }

    private function ensureDir(): void
    {
        $dir = $this->dir();
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) throw new BackupException('A mentési mappa nem hozható létre (storage/site-backups).');
        if (!is_file($dir . '/.htaccess')) file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }

    public function delete(string $name): void
    {
        $p = $this->path($name) ?? throw new BackupException('A mentés nem található.');
        unlink($p);
    }

    private function pruneLocal(int $keep): void
    {
        foreach (array_slice($this->list(), $keep) as $b) @unlink($this->dir() . '/' . $b['name']);
    }

    private function pruneRemote(WebDav $dav, string $folder, int $keep): void
    {
        $files = array_values(array_filter($dav->list($folder, true), static fn($f) => !$f['dir'] && str_starts_with($f['name'], self::PREFIX)));
        usort($files, static fn($a, $b) => strcmp($b['name'], $a['name']));
        foreach (array_slice($files, $keep) as $f) $dav->delete($f['path']);
    }
}
