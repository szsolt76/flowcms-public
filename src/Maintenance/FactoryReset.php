<?php
declare(strict_types=1);

namespace Flow\Maintenance;

use Flow\Backup\BackupManager;
use Flow\Content\StaticCache;
use Flow\Core\Settings;
use Flow\Database\Connection;
use Flow\Database\Migrator;
use Flow\Install\Installer;

/**
 * Gyári visszaállítás (0.51): a weboldal olyan állapotba kerül, mint egy friss telepítés után.
 * Minden tábla eldobásra kerül és a séma újraépül; csak a visszaállítást végző adminisztrátor fiókja
 * (ugyanazzal az azonosítóval, e-mail címmel és jelszóval), az oldal neve (ha kéred) és a biztonsági
 * mentés beállításai maradnak meg. A médiatár, a letöltött betűtípusok és a gyorsítótárak kiürülnek.
 * A config.php és a mentések (storage/site-backups) érintetlenek, így a telepítő nem nyílik meg újra
 * (azt bárki elérhetné), és az előtte készült mentésből minden visszaállítható.
 */
final class FactoryReset
{
    /** A megerősítéshez begépelendő szó. */
    public const PHRASE = 'VISSZAÁLLÍTÁS';
    /** Ezek a beállítások megmaradnak (a mentések elérése és ütemezése). */
    private const KEEP_SETTINGS = ['backup'];
    /** Kiürülő mappák (a védő .htaccess / index fájlok maradnak). */
    private const DIRS = ['public/uploads', 'public/fonts', 'storage/cache'];

    public function __construct(private readonly Connection $db, private readonly string $root) {}

    /**
     * @param array{keepName?:bool} $opt
     * @return array{tables:int,files:int}
     */
    public function run(int $adminId, array $opt = []): array
    {
        $admin = $this->db->one('SELECT * FROM users WHERE id = ?', [$adminId]);
        if (!$admin) throw new \RuntimeException('A visszaállítást végző felhasználó nem található.');
        $settings = new Settings($this->db);
        $siteName = !empty($opt['keepName']) ? $settings->get('site_name', 'FlowCMS') : 'FlowCMS';
        if (trim($siteName) === '') $siteName = 'FlowCMS';
        $keep = [];
        foreach (self::KEEP_SETTINGS as $k) $keep[$k] = $settings->get($k);

        $mysql = $this->db->driver() === 'mysql';
        $q = $mysql ? '`' : '"';
        $tables = BackupManager::tables($this->db);
        $this->foreignKeys(false);
        try {
            foreach ([...$tables, 'migrations'] as $t) $this->db->exec("DROP TABLE IF EXISTS {$q}{$t}{$q}");
            (new Migrator($this->db, $this->root . '/migrations'))->migrate();
        } finally {
            $this->foreignKeys(true);
        }

        // az adminisztrátor fiókja ugyanazzal az azonosítóval (a nyitott munkamenete érvényes marad,
        // más, régi munkamenetek pedig nem létező felhasználóra mutatnak, így kijelentkeznek)
        $have = array_flip($this->columns('users'));
        $row = ['id' => (int)$admin['id'], 'role' => 'admin', 'status' => 'active'];
        foreach (['email', 'name', 'password_hash', 'created_at', 'email_verified_at'] as $c) {
            if (array_key_exists($c, $admin)) $row[$c] = $admin[$c];
        }
        $row['updated_at'] = time();
        $row = array_intersect_key($row, $have);
        $this->db->run('INSERT INTO users (' . implode(',', array_map(static fn($c) => $q . $c . $q, array_keys($row))) . ') VALUES ('
            . implode(',', array_fill(0, count($row), '?')) . ')', array_values($row));
        if ($mysql) $this->db->exec('ALTER TABLE `users` AUTO_INCREMENT = ' . ((int)$admin['id'] + 1));

        Installer::seed($this->db, (int)$admin['id'], $siteName);
        foreach ($keep as $k => $v) {
            if ($v !== '') $settings->set($k, $v);
        }

        $files = 0;
        foreach (self::DIRS as $d) $files += self::clearDir($this->root . '/' . $d);
        (new StaticCache($this->root . '/public/static'))->flush();
        @unlink($this->root . '/storage/maintenance.flag');
        return ['tables' => count($tables), 'files' => $files];
    }

    /** A mappa tartalmának törlése (a felső szintű .htaccess / index / .gitkeep fájlok maradnak). @return int törölt fájlok */
    public static function clearDir(string $dir): int
    {
        if (!is_dir($dir)) return 0;
        $n = 0;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            if (dirname($f->getPathname()) === $dir && in_array($f->getFilename(), ['.htaccess', 'index.html', 'index.php', '.gitkeep'], true)) continue;
            if ($f->isDir() && !$f->isLink()) { @rmdir($f->getPathname()); continue; }
            if (@unlink($f->getPathname())) $n++;
        }
        return $n;
    }

    /** @return list<string> */
    private function columns(string $table): array
    {
        if ($this->db->driver() === 'mysql') return array_column($this->db->all("SHOW COLUMNS FROM `{$table}`"), 'Field');
        return array_column($this->db->all("PRAGMA table_info(\"{$table}\")"), 'name');
    }

    private function foreignKeys(bool $on): void
    {
        $this->db->exec($this->db->driver() === 'mysql' ? 'SET FOREIGN_KEY_CHECKS=' . ($on ? 1 : 0) : 'PRAGMA foreign_keys = ' . ($on ? 'ON' : 'OFF'));
    }

    /** Mi fog törlődni (a megerősítő oldalhoz). @return array<string,int> */
    public function overview(): array
    {
        $count = function (string $sql): int {
            try { return (int)$this->db->value($sql); } catch (\Throwable) { return 0; }
        };
        $files = 0;
        foreach (['public/uploads', 'public/fonts'] as $d) {
            if (!is_dir($this->root . '/' . $d)) continue;
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root . '/' . $d, \FilesystemIterator::SKIP_DOTS)) as $f) {
                if ($f->isFile() && $f->getFilename() !== '.htaccess') $files++;
            }
        }
        return [
            'pages' => $count("SELECT COUNT(*) FROM content WHERE type = 'page'"),
            'posts' => $count("SELECT COUNT(*) FROM content WHERE type <> 'page'"),
            'users' => $count('SELECT COUNT(*) FROM users'),
            'menus' => $count('SELECT COUNT(*) FROM menus'),
            'forms' => $count('SELECT COUNT(*) FROM forms'),
            'files' => $files,
        ];
    }
}
