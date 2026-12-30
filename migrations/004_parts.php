<?php
declare(strict_types=1);

use Flow\Database\Connection;

/**
 * Sablonrészek: fejléc, lábléc és tetszőleges számú oldalsáv, blokkokból (élő szerkesztővel).
 * Az alapértelmezett fejléc és lábléc ugyanazt adja, mint korábban (oldalnév + menü, menü + lábléc szöveg).
 * Az oldalakhoz elrendezés (oldalsáv balra/jobbra) tartozhat.
 */
return static function (Connection $db, string $driver): void {
    $id   = $driver === 'mysql' ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $text = $driver === 'mysql' ? 'MEDIUMTEXT' : 'TEXT';
    $tail = $driver === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    $db->exec("CREATE TABLE parts (
        id {$id},
        kind VARCHAR(20) NOT NULL,
        name VARCHAR(120) NOT NULL,
        blocks {$text} NOT NULL,
        style {$text} NOT NULL,
        created_at INTEGER NOT NULL,
        updated_at INTEGER NOT NULL
    ){$tail}");
    $db->exec('CREATE INDEX idx_parts_kind ON parts (kind)');
    $db->exec("ALTER TABLE content ADD COLUMN layout VARCHAR(40) NOT NULL DEFAULT ''");

    $common = ['anim' => 'none', 'animDur' => 600, 'animDelay' => 0];
    $cols = static fn(array $a, array $b) => ['type' => 'columns', 'data' => ['layout' => 'auto', 'valign' => 'center', 'gap' => 'm'] + $common,
        'children' => [['children' => $a], ['children' => $b]]];
    $header = [$cols(
        [['type' => 'logo', 'data' => ['image' => '', 'text' => '', 'size' => 'm', 'showText' => true] + $common]],
        [['type' => 'menu', 'data' => ['menu' => -1] + $common]],
    )];
    $settings = array_column($db->all('SELECT name, value FROM settings'), 'value', 'name');
    $footer = [];
    if (($settings['footer_enabled'] ?? '1') === '1') {
        $text = htmlspecialchars((string)($settings['footer_text'] ?? '© {ev} {oldal}'), ENT_QUOTES, 'UTF-8');
        $footer = [$cols(
            [['type' => 'paragraph', 'data' => ['text' => $text, 'tag' => 'p', 'align' => 'left', 'font' => ''] + $common]],
            [['type' => 'menu', 'data' => ['menu' => -2] + $common]],
        )];
    }
    $now = time();
    foreach ([['header', 'Fejléc', $header, '{"sticky":false}'], ['footer', 'Lábléc', $footer, '{}']] as [$kind, $name, $blocks, $style]) {
        $db->run('INSERT INTO parts (kind, name, blocks, style, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$kind, $name, json_encode($blocks, JSON_UNESCAPED_UNICODE), $style, $now, $now]);
    }
};
