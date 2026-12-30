<?php
declare(strict_types=1);

namespace Flow\Backup;

use Flow\Core\Settings;
use Flow\Database\Connection;
use Flow\Database\Migrator;

/**
 * Mentés visszaállítása, ugyanarra vagy egy másik tárhelyre (költöztetés).
 * Az adatbázist a táblánkénti JSONL másolatból tölti vissza, így SQLite ↔ MySQL között is működik;
 * a régi webcímet közben kicseréli az újra. A beállításfájlhoz (config) nem nyúl.
 */
final class Restorer
{
    /** Ezek a beállítások a cél gépé maradnak (pl. a saját mentési ütemezése, titkosított jelszava). */
    private const KEEP_SETTINGS = ['backup'];
    /** Feltöltött fájlok közé ezek nem kerülhetnek vissza. */
    private const BLOCKED = '/\.(php\d?|phtml|phar|pht|phps|cgi|pl|py|sh|asp|aspx|jsp)$|^\.ht|^\.user\.ini$/i';
    private const DIRS = ['public/uploads', 'public/fonts', 'storage/shop-files'];

    public function __construct(
        private readonly string $root,
        private readonly Connection $db,
        private readonly Settings $settings,
    ) {}

    /**
     * Mit tartalmaz a mentés, és visszaállítható-e ide.
     * @return array{ok:bool,error:string,version:string,created:string,url:string,driver:string,hasDb:bool,hasUploads:bool,hasFonts:bool,tables:int,files:int}
     */
    public function inspect(string $zipFile): array
    {
        $info = ['ok' => false, 'error' => '', 'version' => '', 'created' => '', 'url' => '', 'driver' => '', 'hasDb' => false,
                 'hasUploads' => false, 'hasFonts' => false, 'tables' => 0, 'files' => 0];
        $zip = new \ZipArchive();
        if (!class_exists(\ZipArchive::class) || $zip->open($zipFile, \ZipArchive::RDONLY) !== true) {
            $info['error'] = 'A fájl nem olvasható ZIP mentés.';
            return $info;
        }
        try {
            $m = json_decode((string)$zip->getFromName('mentes.json'), true);
            if (!is_array($m) || ($m['app'] ?? '') !== 'FlowCMS') {
                $info['error'] = 'Ez nem FlowCMS mentés (hiányzik a mentes.json).';
                return $info;
            }
            $info['version'] = (string)($m['version'] ?? '');
            $info['created'] = (string)($m['created'] ?? '');
            $info['url'] = (string)($m['url'] ?? '');
            $info['driver'] = (string)($m['driver'] ?? '');
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $n = (string)$zip->getNameIndex($i);
                if (preg_match('#^adatbazis/tablak/[A-Za-z0-9_]+\.jsonl$#', $n)) $info['tables']++;
                elseif (str_starts_with($n, 'public/uploads/')) { $info['hasUploads'] = true; $info['files']++; }
                elseif (str_starts_with($n, 'public/fonts/')) { $info['hasFonts'] = true; $info['files']++; }
                elseif (str_starts_with($n, 'storage/shop-files/')) { $info['hasShopFiles'] = true; $info['files']++; }
            }
            $info['hasDb'] = $info['tables'] > 0;
            $missing = array_diff((array)($m['migrations'] ?? []), (new Migrator($this->db, $this->root . '/migrations'))->available());
            if ($info['hasDb'] && $missing && \Flow\Core\Pro::module() === null && !preg_grep('/_(booking|knowledge_base|shop_\w+|pro_\w+)$/', $missing, PREG_GREP_INVERT)) {
                $info['error'] = 'A mentésben a Pro kiegészítő (webáruház, időpontfoglaló, tudásbázis) adatai is benne vannak. Előbb telepítsd a Pro kiegészítőt a Beállítások → Licenc oldalon.';
                return $info;
            }
            if ($info['hasDb'] && $missing) {
                $info['error'] = 'A mentés újabb FlowCMS-ből készült (' . $info['version'] . '). Előbb frissítsd ezt a telepítést legalább erre a verzióra.';
                return $info;
            }
            if (!$info['hasDb'] && !$info['files']) {
                $info['error'] = $zip->locateName('adatbazis/flowcms.sqlite') !== false || $zip->locateName('adatbazis/flowcms.sql') !== false
                    ? 'Ez a mentés még a régi formátumú (0.24.0 előtti), automatikusan nem állítható vissza.'
                    : 'A mentésben nincs visszaállítható adat.';
                return $info;
            }
            $info['ok'] = true;
            return $info;
        } finally {
            $zip->close();
        }
    }

    /**
     * @param array{db?:bool,files?:bool,fromUrl?:string,toUrl?:string} $opt
     * @return array{tables:int,rows:int,files:int}
     */
    public function restore(string $zipFile, array $opt): array
    {
        @set_time_limit(0);
        $info = $this->inspect($zipFile);
        if (!$info['ok']) throw new BackupException($info['error']);
        $zip = new \ZipArchive();
        if ($zip->open($zipFile, \ZipArchive::RDONLY) !== true) throw new BackupException('A mentés nem nyitható meg.');
        $m = (array)json_decode((string)$zip->getFromName('mentes.json'), true);
        $replace = self::replacements((string)($opt['fromUrl'] ?? ''), (string)($opt['toUrl'] ?? ''));
        $stat = ['tables' => 0, 'rows' => 0, 'files' => 0];
        try {
            if (!empty($opt['db']) && $info['hasDb']) {
                [$stat['tables'], $stat['rows']] = $this->restoreDatabase($zip, (array)($m['migrations'] ?? []), $replace);
            }
            if (!empty($opt['files'])) $stat['files'] = $this->restoreFiles($zip, $info);
        } finally {
            $zip->close();
        }
        return $stat;
    }

    /**
     * A régi cím összes gyakori írásmódja → új cím (http/https, JSON-ban escape-elt perjel).
     * @return array<string,string>
     */
    public static function replacements(string $from, string $to): array
    {
        $from = rtrim(trim($from), '/');
        $to = rtrim(trim($to), '/');
        if ($from === '' || $to === '' || $from === $to || !preg_match('#^https?://[^/\s]+#i', $from)) return [];
        $host = (string)preg_replace('#^https?://#i', '', $from);
        $map = [];
        foreach (['https://', 'http://'] as $scheme) {
            $map[$scheme . $host] = $to;
            $map[str_replace('/', '\/', $scheme . $host)] = str_replace('/', '\/', $to);
        }
        // hosszabbak előre, hogy a részleges találat ne előzze meg
        uksort($map, static fn($a, $b) => strlen($b) <=> strlen($a));
        return $map;
    }

    /** @param array<string,string> $replace */
    private static function rewrite(mixed $v, array $replace): mixed
    {
        return is_string($v) && $replace ? strtr($v, $replace) : $v;
    }

    /** @param list<string> $migrations @param array<string,string> $replace @return array{0:int,1:int} */
    private function restoreDatabase(\ZipArchive $zip, array $migrations, array $replace): array
    {
        $mysql = $this->db->driver() === 'mysql';
        $q = $mysql ? '`' : '"';
        $keep = [];
        foreach (self::KEEP_SETTINGS as $k) $keep[$k] = $this->settings->get($k);

        $this->foreignKeys(false);
        try {
            // 1) tiszta lap: minden tábla eldobása, majd a séma felépítése pontosan a mentés állapotáig
            foreach ([...BackupManager::tables($this->db), 'migrations'] as $t) $this->db->exec("DROP TABLE IF EXISTS {$q}{$t}{$q}");
            $migrator = new Migrator($this->db, $this->root . '/migrations');
            $migrator->migrate($migrations);
            // a migrációk által beszúrt alapadatok (pl. szerepkörök) helyére a mentés adatai jönnek
            $tables = BackupManager::tables($this->db);
            foreach ($tables as $t) $this->db->exec("DELETE FROM {$q}{$t}{$q}");

            // 2) adatok
            $nTables = 0;
            $nRows = 0;
            foreach ($tables as $t) {
                $stream = $zip->getStream('adatbazis/tablak/' . $t . '.jsonl');
                if ($stream === false) continue;
                $nTables++;
                $nRows += $this->importTable($t, $stream, $q, $replace);
                fclose($stream);
            }
            // 3) a mentés óta érkezett migrációk lefuttatása
            $migrator->migrate();
            foreach ($keep as $k => $v) {
                if ($v !== null && $v !== '') $this->settings->set($k, $v);
            }
            if ($mysql) {
                foreach ($tables as $t) $this->resetAutoIncrement($t);
            }
        } finally {
            $this->foreignKeys(true);
        }
        return [$nTables, $nRows];
    }

    /** @param resource $stream @param array<string,string> $replace */
    private function importTable(string $table, $stream, string $q, array $replace): int
    {
        $cols = json_decode((string)fgets($stream), true);
        if (!is_array($cols) || !$cols) return 0;
        $have = array_flip($this->columns($table));
        $use = [];
        foreach ($cols as $i => $c) {
            if (is_string($c) && isset($have[$c])) $use[$i] = $c;
        }
        if (!$use) return 0;
        $sql = "INSERT INTO {$q}{$table}{$q} (" . implode(',', array_map(static fn($c) => $q . $c . $q, $use)) . ') VALUES ('
            . implode(',', array_fill(0, count($use), '?')) . ')';
        $pdo = $this->db->pdo();
        $st = $pdo->prepare($sql);
        $n = 0;
        $pdo->beginTransaction();
        try {
            while (($line = fgets($stream)) !== false) {
                $row = json_decode($line, true);
                if (!is_array($row)) continue;
                $vals = [];
                foreach ($use as $i => $_) $vals[] = self::rewrite($row[$i] ?? null, $replace);
                $st->execute($vals);
                if (++$n % 500 === 0) { $pdo->commit(); $pdo->beginTransaction(); }
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw new BackupException("A(z) {$table} tábla visszatöltése nem sikerült: " . $e->getMessage());
        }
        return $n;
    }

    /** @return list<string> */
    private function columns(string $table): array
    {
        if ($this->db->driver() === 'mysql') return array_column($this->db->all("SHOW COLUMNS FROM `{$table}`"), 'Field');
        return array_column($this->db->all("PRAGMA table_info(\"{$table}\")"), 'name');
    }

    private function resetAutoIncrement(string $table): void
    {
        try {
            $max = (int)$this->db->value("SELECT MAX(id) FROM `{$table}`");
            $this->db->exec("ALTER TABLE `{$table}` AUTO_INCREMENT = " . ($max + 1));
        } catch (\PDOException) {
            // nincs id oszlop – nem gond
        }
    }

    private function foreignKeys(bool $on): void
    {
        $this->db->exec($this->db->driver() === 'mysql' ? 'SET FOREIGN_KEY_CHECKS=' . ($on ? 1 : 0) : 'PRAGMA foreign_keys = ' . ($on ? 'ON' : 'OFF'));
    }

    /** Feltöltések és betűtípusok cseréje a mentésben lévőkre. @param array<string,mixed> $info */
    private function restoreFiles(\ZipArchive $zip, array $info): int
    {
        $n = 0;
        foreach (self::DIRS as $dir) {
            $has = match ($dir) { 'public/uploads' => $info['hasUploads'], 'public/fonts' => $info['hasFonts'], default => !empty($info['hasShopFiles']) };
            if (!$has) continue;
            $target = $this->root . '/' . $dir;
            $this->clearDir($target);
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string)$zip->getNameIndex($i);
                if (!str_starts_with($name, $dir . '/') || str_ends_with($name, '/')) continue;
                $rel = substr($name, strlen($dir) + 1);
                $parts = explode('/', str_replace('\\', '/', $rel));
                if (in_array('..', $parts, true) || in_array('', $parts, true) || preg_match(self::BLOCKED, end($parts))) continue;
                $dest = $target . '/' . implode('/', $parts);
                if (!is_dir(dirname($dest)) && !mkdir(dirname($dest), 0755, true) && !is_dir(dirname($dest))) {
                    throw new BackupException('A mappa nem hozható létre: ' . dirname($dest));
                }
                $in = $zip->getStream($name);
                $out = fopen($dest, 'wb');
                if ($in === false || $out === false) throw new BackupException('A fájl nem írható: ' . $dir . '/' . $rel);
                stream_copy_to_stream($in, $out);
                fclose($in);
                fclose($out);
                $n++;
            }
        }
        return $n;
    }

    /** A mappa tartalmának törlése (a védő .htaccess / index fájlok maradnak). */
    private function clearDir(string $dir): void
    {
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $isTop = dirname($f->getPathname()) === $dir;
            if ($isTop && in_array($f->getFilename(), ['.htaccess', 'index.html', 'index.php'], true)) continue;
            $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
    }
}
