<?php
declare(strict_types=1);

namespace Flow\Database;

/** Migrációk: migrations/NNN_nev.php, amely callable(Connection, string $driver) értéket ad vissza. */
final class Migrator
{
    public function __construct(private readonly Connection $db, private readonly string $dir) {}

    /**
     * @param list<string>|null $only csak ezek (pl. visszaállításkor a mentés sémájáig)
     * @return list<string> lefuttatott migrációk
     */
    public function migrate(?array $only = null): array
    {
        $this->db->exec('CREATE TABLE IF NOT EXISTS migrations (name VARCHAR(190) PRIMARY KEY, ran_at INTEGER NOT NULL)');
        $done = array_column($this->db->all('SELECT name FROM migrations'), 'name');
        $files = $this->files();
        $ran = [];
        foreach ($files as $name => $file) {
            if (in_array($name, $done, true) || ($only !== null && !in_array($name, $only, true))) continue;
            $fn = require $file;
            $fn($this->db, $this->db->driver());
            $this->db->run('INSERT INTO migrations (name, ran_at) VALUES (?, ?)', [$name, time()]);
            $ran[] = $name;
        }
        return $ran;
    }

    /** @return list<string> az összes elérhető migráció neve */
    public function available(): array
    {
        return array_keys($this->files());
    }

    /** @return list<string> a még le nem futott migrációk neve (a Pro kiegészítő telepítése után az övéi is) */
    public function pending(): array
    {
        try {
            $done = array_column($this->db->all('SELECT name FROM migrations'), 'name');
        } catch (\Throwable) {
            $done = [];
        }
        return array_values(array_diff($this->available(), $done));
    }

    /** A mag és a Pro kiegészítő (pro/migrations) migrációi név szerinti sorrendben. @return array<string,string> név => fájl */
    private function files(): array
    {
        $out = [];
        foreach ([$this->dir, dirname($this->dir) . '/pro/migrations'] as $dir) {
            foreach (glob($dir . '/*.php') ?: [] as $f) $out[basename($f, '.php')] = $f;
        }
        ksort($out, SORT_STRING);
        return $out;
    }
}
