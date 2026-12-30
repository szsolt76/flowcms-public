<?php
declare(strict_types=1);

use Flow\Database\Connection;

/**
 * Szerepkörök (jogosultságokkal és saját admin menüvel), valamint a felhasználók
 * állapota (aktív / tiltott / megerősítésre vár) és utolsó belépése.
 */
return static function (Connection $db, string $driver): void {
    $id   = $driver === 'mysql' ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $text = $driver === 'mysql' ? 'MEDIUMTEXT' : 'TEXT';
    $tail = $driver === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    $db->exec("CREATE TABLE roles (
        id {$id},
        slug VARCHAR(40) NOT NULL,
        name VARCHAR(120) NOT NULL,
        permissions {$text} NOT NULL,
        menu {$text} NOT NULL,
        builtin INTEGER NOT NULL DEFAULT 0,
        created_at INTEGER NOT NULL,
        UNIQUE (slug)
    ){$tail}");

    $db->exec("ALTER TABLE users ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'active'");
    $db->exec('ALTER TABLE users ADD COLUMN last_login_at INTEGER NULL');
    $db->exec('ALTER TABLE users ADD COLUMN email_verified_at INTEGER NULL');

    $now = time();
    foreach (\Flow\Users\Permissions::defaultRoles() as $slug => $r) {
        $db->run('INSERT INTO roles (slug, name, permissions, menu, builtin, created_at) VALUES (?,?,?,?,?,?)', [
            $slug, $r['name'], json_encode($r['permissions']), json_encode($r['menu'], JSON_UNESCAPED_UNICODE), 1, $now,
        ]);
    }
    // Ismeretlen szerepkörű felhasználók (régi alapérték) szerkesztők lesznek.
    $db->run("UPDATE users SET role = 'editor' WHERE role NOT IN ('admin','editor','author','member')");
};
