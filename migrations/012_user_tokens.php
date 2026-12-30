<?php
declare(strict_types=1);

use Flow\Database\Connection;

/** Egyszer használatos tokenek (e-mail megerősítés, elfelejtett jelszó); csak a kivonatuk tárolódik. */
return static function (Connection $db, string $driver): void {
    $id   = $driver === 'mysql' ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $fk   = $driver === 'mysql' ? 'BIGINT UNSIGNED' : 'INTEGER';
    $tail = $driver === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $db->exec("CREATE TABLE user_tokens (
        id {$id},
        user_id {$fk} NOT NULL,
        kind VARCHAR(20) NOT NULL,
        token_hash CHAR(64) NOT NULL,
        expires_at INTEGER NOT NULL,
        created_at INTEGER NOT NULL,
        UNIQUE (token_hash),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ){$tail}");
};
