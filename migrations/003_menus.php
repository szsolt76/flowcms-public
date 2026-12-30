<?php
declare(strict_types=1);

use Flow\Database\Connection;

/** Menük: tetszőleges számú menü, saját stílussal és megjelenítési hellyel. A 0.7.0 fejléc/lábléc menüi átkerülnek. */
return static function (Connection $db, string $driver): void {
    $id   = $driver === 'mysql' ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $text = $driver === 'mysql' ? 'MEDIUMTEXT' : 'TEXT';
    $tail = $driver === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    // A 0.1.0 vázban létrehozott, soha nem használt (üres) menus tábla helyett új szerkezet.
    $db->exec('DROP TABLE IF EXISTS menus');
    $db->exec("CREATE TABLE menus (
        id {$id},
        name VARCHAR(120) NOT NULL,
        location VARCHAR(40) NOT NULL DEFAULT '',
        items {$text} NOT NULL,
        style {$text} NOT NULL,
        created_at INTEGER NOT NULL,
        updated_at INTEGER NOT NULL
    ){$tail}");
    $db->exec('CREATE INDEX idx_menus_location ON menus (location)');

    $now = time();
    foreach (['header' => 'Fő menü', 'footer' => 'Lábléc menü'] as $loc => $name) {
        $items = $db->value('SELECT value FROM settings WHERE name = ?', ['menu_' . $loc]);
        if (!is_string($items) || $items === '' || $items === '[]') continue;
        $db->run('INSERT INTO menus (name, location, items, style, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)', [$name, $loc, $items, '{}', $now, $now]);
        $db->run('DELETE FROM settings WHERE name = ?', ['menu_' . $loc]);
    }
};
