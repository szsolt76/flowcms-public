<?php
declare(strict_types=1);

use Flow\Database\Connection;

/** Süti-hozzájárulások naplója (GDPR: igazolható legyen, ki mikor mibe egyezett bele) – személyes adat nélkül. */
return static function (Connection $db, string $driver): void {
    $id   = $driver === 'mysql' ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $tail = $driver === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $db->exec("CREATE TABLE consent_log (
        id {$id},
        ts INTEGER NOT NULL,
        consent_id CHAR(32) NOT NULL,
        version INTEGER NOT NULL,
        action VARCHAR(10) NOT NULL,
        categories VARCHAR(100) NOT NULL,
        page VARCHAR(255) NOT NULL
    ){$tail}");
    $db->exec('CREATE INDEX idx_consent_ts ON consent_log (ts)');
    $db->exec('CREATE INDEX idx_consent_id ON consent_log (consent_id)');
};
