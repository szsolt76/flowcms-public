<?php
declare(strict_types=1);

use Flow\Database\Connection;

/**
 * Látogatottsági statisztika süti nélkül: oldalmegtekintések naponta váltott sóval
 * hash-elt (visszafejthetetlen) látogató-azonosítóval, plusz összesített számlálók.
 */
return static function (Connection $db, string $driver): void {
    $id   = $driver === 'mysql' ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $tail = $driver === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $db->exec("CREATE TABLE visits (
        id {$id},
        day INTEGER NOT NULL,
        ts INTEGER NOT NULL,
        path VARCHAR(255) NOT NULL,
        visitor CHAR(16) NOT NULL,
        is_new INTEGER NOT NULL DEFAULT 0,
        referrer VARCHAR(190) NULL,
        device VARCHAR(10) NOT NULL,
        browser VARCHAR(20) NOT NULL
    ){$tail}");
    $db->exec('CREATE INDEX idx_visits_day ON visits (day, visitor)');
    $db->exec('CREATE INDEX idx_visits_ts ON visits (ts)');
    $db->exec('CREATE INDEX idx_visits_path ON visits (path)');
    $db->exec("CREATE TABLE stat_counters (
        name VARCHAR(40) PRIMARY KEY,
        value BIGINT NOT NULL DEFAULT 0
    ){$tail}");
    $db->run("INSERT INTO stat_counters (name, value) VALUES ('views', 0), ('visitors', 0)");
    // a beépített Szerkesztő szerepkör megkapja az új „statisztika” jogot
    $perms = $db->value("SELECT permissions FROM roles WHERE slug = 'editor'");
    if (is_string($perms) && is_array($list = json_decode($perms, true)) && !in_array('stats', $list, true)) {
        $list[] = 'stats';
        $db->run("UPDATE roles SET permissions = ? WHERE slug = 'editor'", [json_encode($list)]);
    }
};
