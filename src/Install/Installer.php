<?php
declare(strict_types=1);

namespace Flow\Install;

use Flow\Content\ContentRepository;
use Flow\Database\Connection;
use Flow\Database\Migrator;
use Flow\Security\Password;

/** A telepítés tényleges lépései – a webes varázsló és a CLI is ezt használja. */
final class Installer
{
    public function __construct(private readonly string $root) {}

    /** @return list<array{label:string, ok:bool, hint:string}> */
    public function checkRequirements(): array
    {
        $checks = [
            ['label' => 'PHP 8.3 vagy újabb (jelenleg ' . PHP_VERSION . ')', 'ok' => version_compare(PHP_VERSION, '8.3.0', '>='), 'hint' => 'Állíts be újabb PHP-t a tárhelyen.'],
            ['label' => 'PDO kiterjesztés', 'ok' => extension_loaded('pdo'), 'hint' => 'Kapcsold be a pdo kiterjesztést.'],
            ['label' => 'PDO SQLite vagy PDO MySQL meghajtó', 'ok' => extension_loaded('pdo_sqlite') || extension_loaded('pdo_mysql'), 'hint' => 'Legalább az egyik kell.'],
            ['label' => 'mbstring kiterjesztés', 'ok' => extension_loaded('mbstring'), 'hint' => 'Kapcsold be az mbstring kiterjesztést.'],
            ['label' => 'Argon2id jelszóhash', 'ok' => defined('PASSWORD_ARGON2ID'), 'hint' => 'Nem kötelező: hiányában bcrypt lesz.'],
            ['label' => 'OPcache bekapcsolva', 'ok' => function_exists('opcache_get_status') && (bool)@ini_get('opcache.enable'), 'hint' => 'Nem kötelező, de sokkal gyorsabb vele.'],
        ];
        foreach (['config', 'storage', 'public'] as $dir) {
            $checks[] = ['label' => "Írható mappa: {$dir}/", 'ok' => is_writable($this->root . '/' . $dir), 'hint' => "Adj írási jogot a webszervernek a(z) {$dir}/ mappára."];
        }
        return $checks;
    }

    public function requirementsMet(): bool
    {
        foreach ($this->checkRequirements() as $c) {
            if (!$c['ok'] && !str_starts_with($c['hint'], 'Nem kötelező')) return false;
        }
        return true;
    }

    /** @return list<string> elérhető meghajtók */
    public function availableDrivers(): array
    {
        $d = [];
        if (extension_loaded('pdo_sqlite')) $d[] = 'sqlite';
        if (extension_loaded('pdo_mysql')) $d[] = 'mysql';
        return $d;
    }

    /** @param array<string,mixed> $db @return string|null hibaüzenet */
    public function testDatabase(array $db): ?string
    {
        try {
            $conn = new Connection($db);
            $exists = $conn->driver() === 'sqlite'
                ? $conn->value("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'content'")
                : $conn->value("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'content'");
            return $exists ? 'Az adatbázisban már van FlowCMS-telepítés. Használj üres adatbázist.' : null;
        } catch (\Throwable $e) {
            return 'Nem sikerült csatlakozni: ' . $e->getMessage();
        }
    }

    /** Egy friss telepítés alapadatai: az oldal neve és a kezdőlap (a gyári visszaállítás is ezt használja). */
    public static function seed(Connection $conn, int $adminId, string $siteName): void
    {
        $conn->run('INSERT INTO settings (name, value) VALUES (?, ?)', ['site_name', $siteName]);
        (new ContentRepository($conn))->save(null, 'page', 'kezdolap', 'Kezdőlap', [
            ['type' => 'hero', 'data' => ['title' => $siteName, 'subtitle' => 'Az oldalad elkészült a FlowCMS-sel.']],
        ], 'published', $adminId);
    }

    /**
     * @param array<string,mixed> $db
     * @param array{site_name:string, url:string, admin_path:string, name:string, email:string, password:string} $site
     */
    public function install(array $db, array $site): void
    {
        $config = [
            'app' => [
                'url' => rtrim($site['url'], '/'),
                'debug' => false,
                'admin_path' => '/' . trim($site['admin_path'], '/'),
                'theme' => 'default',
                'static_cache' => true,
            ],
            'db' => $db,
            'security' => [
                'session_name' => '__Host-flow',
                'session_lifetime' => 7200,
                'login_max_attempts' => 5,
                'login_window_seconds' => 900,
            ],
        ];

        $conn = new Connection($db);
        (new Migrator($conn, $this->root . '/migrations'))->migrate();

        $now = time();
        $conn->run('INSERT INTO users (email, name, password_hash, role, created_at, updated_at) VALUES (?,?,?,?,?,?)',
            [mb_strtolower(trim($site['email'])), $site['name'], Password::hash($site['password']), 'admin', $now, $now]);
        $adminId = $conn->lastInsertId();
        self::seed($conn, $adminId, $site['site_name']);

        $file = $this->root . '/config/config.php';
        $php  = "<?php\n// A telepítő varázsló hozta létre: " . date('Y-m-d H:i') . "\nreturn " . var_export($config, true) . ";\n";
        if ($db['driver'] === 'sqlite') {
            $php = str_replace(var_export($db['path'], true), "__DIR__ . '/../storage/" . basename((string)$db['path']) . "'", $php);
        }
        file_put_contents($file, $php, LOCK_EX);
        @chmod($file, 0640);
        file_put_contents($this->root . '/storage/installed.lock', date(DATE_ATOM));
    }
}
