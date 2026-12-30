<?php
declare(strict_types=1);

use Flow\Database\Connection;

/** Oldalankénti téma (Megjelenés → Témák azonosítója); NULL = a weboldal aktív témája. */
return static function (Connection $db, string $driver): void {
    $db->exec('ALTER TABLE content ADD COLUMN theme VARCHAR(40) NULL');
};
