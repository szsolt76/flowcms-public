<?php
declare(strict_types=1);

/**
 * Beépített autoloader: a FlowCMS futtatásához NEM kell Composer.
 * A Flow\ névtér osztályai a src/ mappában vannak, a Pro kiegészítőé (ha telepítve van) a pro/src/ mappában.
 * Ha van vendor/autoload.php (pl. fejlesztéshez PHPUnit), az is betöltődik.
 */
$vendor = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($vendor)) require $vendor;

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'Flow\\')) return;
    $rel = str_replace('\\', '/', substr($class, 5)) . '.php';
    foreach ([__DIR__ . '/', dirname(__DIR__) . '/pro/src/'] as $dir) {
        if (is_file($dir . $rel)) {
            require $dir . $rel;
            return;
        }
    }
});
