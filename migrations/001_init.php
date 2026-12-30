<?php
declare(strict_types=1);

use Flow\Database\Connection;

return static function (Connection $db, string $driver): void {
    $id   = $driver === 'mysql' ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $fk   = $driver === 'mysql' ? 'BIGINT UNSIGNED' : 'INTEGER';
    $text = $driver === 'mysql' ? 'LONGTEXT' : 'TEXT';
    $tail = $driver === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    $db->exec("CREATE TABLE users (
        id {$id},
        email VARCHAR(190) NOT NULL UNIQUE,
        name VARCHAR(190) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        role VARCHAR(20) NOT NULL DEFAULT 'editor',
        totp_secret VARCHAR(255) NULL,
        created_at INTEGER NOT NULL,
        updated_at INTEGER NOT NULL
    ){$tail}");

    // Oldalak és bejegyzések közös táblában; a tartalom blokk-JSON.
    $db->exec("CREATE TABLE content (
        id {$id},
        type VARCHAR(20) NOT NULL DEFAULT 'page',
        slug VARCHAR(190) NOT NULL,
        title VARCHAR(255) NOT NULL,
        blocks {$text} NOT NULL,
        excerpt TEXT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'draft',
        author_id {$fk} NULL,
        published_at INTEGER NULL,
        created_at INTEGER NOT NULL,
        updated_at INTEGER NOT NULL,
        UNIQUE (type, slug),
        FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL
    ){$tail}");
    $db->exec('CREATE INDEX idx_content_status ON content (type, status, published_at)');

    $db->exec("CREATE TABLE content_revisions (
        id {$id},
        content_id {$fk} NOT NULL,
        title VARCHAR(255) NOT NULL,
        blocks {$text} NOT NULL,
        author_id {$fk} NULL,
        created_at INTEGER NOT NULL,
        FOREIGN KEY (content_id) REFERENCES content(id) ON DELETE CASCADE
    ){$tail}");

    $db->exec("CREATE TABLE media (
        id {$id},
        filename VARCHAR(255) NOT NULL,
        original_name VARCHAR(255) NOT NULL,
        mime VARCHAR(100) NOT NULL,
        size INTEGER NOT NULL,
        width INTEGER NULL,
        height INTEGER NULL,
        alt VARCHAR(255) NULL,
        created_at INTEGER NOT NULL
    ){$tail}");

    $db->exec("CREATE TABLE menus (
        id {$id},
        handle VARCHAR(100) NOT NULL UNIQUE,
        items {$text} NOT NULL,
        updated_at INTEGER NOT NULL
    ){$tail}");

    $db->exec("CREATE TABLE settings (
        name VARCHAR(190) PRIMARY KEY,
        value TEXT NULL
    ){$tail}");

    $db->exec("CREATE TABLE login_attempts (
        id {$id},
        attempt_key CHAR(64) NOT NULL,
        created_at INTEGER NOT NULL
    ){$tail}");
    $db->exec('CREATE INDEX idx_login_attempts ON login_attempts (attempt_key, created_at)');
};
