<?php
declare(strict_types=1);

use Flow\Database\Connection;

/** A frissítések innentől a nyilvános FlowCMS-tárolóból jönnek: a régi forrásbeállítások és a hozzáférési kulcs törlése. */
return static function (Connection $db, string $driver): void {
    $db->exec("DELETE FROM settings WHERE name IN ('update_repo', 'update_channel', 'update_branch', 'update_token', 'update_installed_ref', 'update_last_check')");
};
