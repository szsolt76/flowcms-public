<?php
declare(strict_types=1);

// Egyetlen belépési pont. Minden más (config, src, storage) a webrooton kívül van.
if (PHP_VERSION_ID < 80300) {
    http_response_code(500);
    exit('A FlowCMS futtatásához PHP 8.3 vagy újabb kell. Jelenlegi verzió: ' . PHP_VERSION);
}

// Hibák soha ne kerüljenek a kimenetre (információszivárgás, és elrontanák a HTTP-fejléceket);
// a naplóba mennek. Fejlesztéskor a config 'debug' => true visszakapcsolja a megjelenítést.
ini_set('display_errors', '0');
ini_set('log_errors', '1');

$root = dirname(__DIR__);
require $root . '/src/autoload.php';

$app = new Flow\Core\App($root);
$app->handle(Flow\Core\Request::fromGlobals())->send();
