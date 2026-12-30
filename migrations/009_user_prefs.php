<?php
declare(strict_types=1);

use Flow\Database\Connection;

/** Felhasználónkénti admin beállítások (színséma, vezérlőpult elrendezése) JSON-ban. */
return static function (Connection $db, string $driver): void {
    $text = $driver === 'mysql' ? 'MEDIUMTEXT' : 'TEXT';
    $db->exec("ALTER TABLE users ADD COLUMN prefs {$text} NULL");
};
