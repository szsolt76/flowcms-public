<?php
// Csak fejlesztéshez: php -S 127.0.0.1:8000 -t public bin/dev-router.php
// A létező fájlokat (CSS, JS, képek) a beépített szerver adja ki, minden mást a front controller.
$file = __DIR__ . '/../public' . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($_SERVER['REQUEST_URI'] !== '/' && is_file($file) && !str_ends_with($file, '.php')) {
    // a beépített szerver nem minden verzióban ismeri ezeket (a pdf.js modulja enélkül nem tölt be)
    $types = ['mjs' => 'text/javascript', 'wasm' => 'application/wasm'];
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if (isset($types[$ext])) {
        header('Content-Type: ' . $types[$ext]);
        readfile($file);
        return true;
    }
    return false;
}
require __DIR__ . '/../public/index.php';
