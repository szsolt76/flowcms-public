<?php
declare(strict_types=1);

use Flow\Database\Connection;

/** Oldalankénti háttér (szín, színátmenet, kép, maszk, sötétítés…) JSON-ként; NULL = a weboldal beállítása. */
return static function (Connection $db, string $driver): void {
    $db->exec('ALTER TABLE content ADD COLUMN bg TEXT NULL');
};
