<?php
declare(strict_types=1);

use Flow\Database\Connection;

/**
 * Események (Eseménynaptár elem): saját események és iCal-hivatkozásból (pl. Google Naptár) átvettek.
 * Az időpontok a webhely időzónájában, „ÉÉÉÉ-HH-NN óó:pp” szövegként (SQLite és MySQL alatt is ugyanúgy rendezhető).
 * Ismétlődés: repeat_freq (day|week|month|year), repeat_interval, repeat_until (ÉÉÉÉ-HH-NN, üres = nincs vége).
 */
return static function (Connection $db, string $driver): void {
    $id   = $driver === 'mysql' ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $text = $driver === 'mysql' ? 'MEDIUMTEXT' : 'TEXT';
    $tail = $driver === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $db->exec("CREATE TABLE events (
        id {$id},
        title VARCHAR(200) NOT NULL,
        description {$text} NOT NULL,
        location VARCHAR(200) NOT NULL DEFAULT '',
        url VARCHAR(500) NOT NULL DEFAULT '',
        image VARCHAR(500) NOT NULL DEFAULT '',
        color VARCHAR(9) NOT NULL DEFAULT '',
        category VARCHAR(80) NOT NULL DEFAULT '',
        starts_at VARCHAR(16) NOT NULL,
        ends_at VARCHAR(16) NOT NULL,
        all_day INTEGER NOT NULL DEFAULT 0,
        repeat_freq VARCHAR(10) NOT NULL DEFAULT '',
        repeat_interval INTEGER NOT NULL DEFAULT 1,
        repeat_until VARCHAR(10) NOT NULL DEFAULT '',
        status VARCHAR(20) NOT NULL DEFAULT 'published',
        lang VARCHAR(10) NOT NULL DEFAULT '',
        feed VARCHAR(40) NOT NULL DEFAULT '',
        uid VARCHAR(255) NOT NULL DEFAULT '',
        created_at INTEGER NOT NULL,
        updated_at INTEGER NOT NULL
    ){$tail}");
    $db->exec('CREATE INDEX idx_events_start ON events (starts_at)');
    $db->exec('CREATE INDEX idx_events_feed ON events (feed)');
    // a beépített Szerkesztő szerepkör kezelheti az eseményeket
    foreach ($db->all("SELECT id, permissions FROM roles WHERE slug = 'editor'") as $r) {
        $p = json_decode((string)$r['permissions'], true);
        if (is_array($p) && !in_array('events', $p, true)) {
            $p[] = 'events';
            $db->run('UPDATE roles SET permissions = ? WHERE id = ?', [json_encode(array_values($p)), $r['id']]);
        }
    }
};
