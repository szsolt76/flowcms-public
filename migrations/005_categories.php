<?php
declare(strict_types=1);

use Flow\Database\Connection;

/** Kategóriák oldalakhoz és bejegyzésekhez (egy tartalom több kategóriában is lehet). */
return static function (Connection $db, string $driver): void {
    $id   = $driver === 'mysql' ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $fk   = $driver === 'mysql' ? 'BIGINT UNSIGNED' : 'INTEGER';
    $tail = $driver === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    $db->exec("CREATE TABLE categories (
        id {$id},
        name VARCHAR(120) NOT NULL,
        slug VARCHAR(140) NOT NULL,
        description TEXT NULL,
        created_at INTEGER NOT NULL,
        UNIQUE (slug)
    ){$tail}");
    $db->exec("CREATE TABLE content_categories (
        content_id {$fk} NOT NULL,
        category_id {$fk} NOT NULL,
        PRIMARY KEY (content_id, category_id),
        FOREIGN KEY (content_id) REFERENCES content(id) ON DELETE CASCADE,
        FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
    ){$tail}");
    $db->exec('CREATE INDEX idx_cc_category ON content_categories (category_id)');
};
