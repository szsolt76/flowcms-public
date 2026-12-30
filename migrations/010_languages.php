<?php
declare(strict_types=1);

use Flow\Database\Connection;

/**
 * Többnyelvűség: a tartalom, a sablonrészek (fejléc, lábléc, oldalsáv) és a menük nyelvet kapnak.
 * Az üres nyelv ('') az alapnyelvet jelenti (sablonrésznél és menünél: minden nyelvre érvényes tartalék).
 * A fordítások egy csoportot alkotnak: tgroup = az eredeti tartalom azonosítója.
 */
return static function (Connection $db, string $driver): void {
    $db->exec("ALTER TABLE content ADD COLUMN lang VARCHAR(10) NOT NULL DEFAULT ''");
    $db->exec('ALTER TABLE content ADD COLUMN tgroup INTEGER NULL');
    $db->exec('CREATE INDEX idx_content_lang ON content (lang)');
    $db->exec('CREATE INDEX idx_content_tgroup ON content (tgroup)');
    $db->exec("ALTER TABLE parts ADD COLUMN lang VARCHAR(10) NOT NULL DEFAULT ''");
    $db->exec("ALTER TABLE menus ADD COLUMN lang VARCHAR(10) NOT NULL DEFAULT ''");
};
