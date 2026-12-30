<?php
declare(strict_types=1);

use Flow\Database\Connection;

/** Médiatár: mappák és a fájlok elérési útja / mappája. */
return static function (Connection $db, string $driver): void {
    $id   = $driver === 'mysql' ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $fk   = $driver === 'mysql' ? 'BIGINT UNSIGNED' : 'INTEGER';
    $tail = $driver === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    $db->exec("CREATE TABLE media_folders (
        id {$id},
        parent_id {$fk} NULL,
        name VARCHAR(120) NOT NULL,
        created_at INTEGER NOT NULL,
        FOREIGN KEY (parent_id) REFERENCES media_folders(id) ON DELETE CASCADE
    ){$tail}");
    $db->exec('ALTER TABLE media ADD COLUMN folder_id ' . $fk . ' NULL');
    $db->exec("ALTER TABLE media ADD COLUMN path VARCHAR(255) NOT NULL DEFAULT ''");
    $db->exec('CREATE INDEX idx_media_folder ON media (folder_id)');
};
