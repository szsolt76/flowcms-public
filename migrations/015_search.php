<?php
declare(strict_types=1);

use Flow\Database\Connection;

/** Kereső: a tartalom kereshető szövege (kisbetűs, ékezet nélküli); a meglévő tartalmakat a kereső tölti fel első használatkor. */
return static function (Connection $db, string $driver): void {
    $db->exec('ALTER TABLE content ADD COLUMN search_text ' . ($driver === 'mysql' ? 'MEDIUMTEXT' : 'TEXT') . ' NULL');
};
