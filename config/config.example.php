<?php
// Másold config.php néven, és töltsd ki. A config.php soha ne kerüljön a repóba.
return [
    'app' => [
        'url'   => 'https://example.com',
        'debug' => false,
        // Admin útvonal: érdemes egyedire állítani, hogy ne legyen kitalálható.
        'admin_path' => '/admin',
        'theme' => 'default',
        // Statikus HTML-gyorsítótár. 'public/static' => a webszerver PHP nélkül kiszolgálja.
        'static_cache' => true,
    ],
    'db' => [
        // 'sqlite' vagy 'mysql' (MariaDB is)
        'driver'   => 'sqlite',
        'path'     => __DIR__ . '/../storage/flowcms.sqlite',
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'database' => 'flowcms',
        'username' => 'flowcms',
        'password' => '',
        'charset'  => 'utf8mb4',
    ],
    'security' => [
        'session_name'   => '__Host-flow',   // __Host- előtag: csak HTTPS, csak saját domain
        'session_lifetime' => 7200,
        'login_max_attempts' => 5,
        'login_window_seconds' => 900,
    ],
];
