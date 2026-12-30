<?php
declare(strict_types=1);

use Flow\Database\Connection;

/** Űrlapok (mezők és beállítások JSON-ban) és a beérkezett kitöltések. */
return static function (Connection $db, string $driver): void {
    $id   = $driver === 'mysql' ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $fk   = $driver === 'mysql' ? 'BIGINT UNSIGNED' : 'INTEGER';
    $text = $driver === 'mysql' ? 'MEDIUMTEXT' : 'TEXT';
    $tail = $driver === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $db->exec("CREATE TABLE forms (
        id {$id},
        name VARCHAR(120) NOT NULL,
        fields {$text} NOT NULL,
        settings TEXT NOT NULL,
        created_at INTEGER NOT NULL,
        updated_at INTEGER NOT NULL
    ){$tail}");
    $db->exec("CREATE TABLE form_entries (
        id {$id},
        form_id {$fk} NOT NULL,
        data {$text} NOT NULL,
        page VARCHAR(255) NOT NULL DEFAULT '',
        is_read INTEGER NOT NULL DEFAULT 0,
        created_at INTEGER NOT NULL,
        FOREIGN KEY (form_id) REFERENCES forms(id) ON DELETE CASCADE
    ){$tail}");
    $db->exec('CREATE INDEX idx_form_entries ON form_entries (form_id, created_at)');
};
