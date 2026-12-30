<?php
declare(strict_types=1);

/**
 * Opcionális ütemezett feladat (pl. 5 percenként):  php bin/cron.php
 * Érvényesíti a lejárt időzített közzétételeket (üríti a statikus gyorsítótárat), és elkészíti
 * az esedékes ütemezett biztonsági mentést, akkor is, ha éppen senki nem nézi az oldalt.
 */
if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
require $root . '/src/autoload.php';
if (!is_file($root . '/config/config.php')) { fwrite(STDERR, "Nincs telepítve.\n"); exit(1); }
$config = require $root . '/config/config.php';
$db = new Flow\Database\Connection($config['db']);
$settings = new Flow\Core\Settings($db);
date_default_timezone_set(Flow\Content\Scheduler::timezone($settings));
$done = (new Flow\Content\Scheduler($db, $settings))->tick(new Flow\Content\StaticCache($root . '/public/static'));
echo $done ? "Időzített tartalom megjelent, gyorsítótár ürítve.\n" : "Nincs időzített tartalom.\n";
try {
    $sync = (new Flow\Events\EventFeeds($db, $settings))->syncIfDue();
    if ($sync !== null) echo 'Naptárak: ' . implode('; ', $sync) . "\n";
} catch (Throwable $t) {
    echo 'Naptárak: ' . $t->getMessage() . "\n";
}
try {
    $fb = new Flow\Social\FacebookFeed($settings, new Flow\Security\Secrets($root), $root);
    if ($fb->tickIfDue(new Flow\Content\StaticCache($root . '/public/static'))) { echo "Facebook feed frissítve.\n"; $fb->cleanupImages(); }
} catch (Throwable $t) {
    echo 'Facebook: ' . $t->getMessage() . "\n";
}
try {
    $clean = (new Flow\Maintenance\Cleanup($db, $settings))->autoIfDue();
    if ($clean !== null) echo 'Takarítás: ' . json_encode($clean) . "\n";
} catch (Throwable $t) {
    echo 'Takarítás: ' . $t->getMessage() . "\n";
}
Flow\Licence\Licence::setCurrent(new Flow\Licence\Licence($settings, null));
$pro = Flow\Core\Pro::module();
if ($pro !== null) {
    $pro->boot($db, $settings);
    foreach ($pro->tick($db, $root, $config) as $line) echo $line . "\n";
}
$backup = (new Flow\Backup\BackupManager($root, $db, $settings, (array)$config['db'], (string)($config['app']['url'] ?? '')))->runIfDue(new Flow\Security\Secrets($root));
echo $backup === null ? "Nincs esedékes mentés.\n" : 'Mentés: ' . $backup['msg'] . "\n";
if ($backup !== null && !$backup['ok']) exit(2);
