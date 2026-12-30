<?php
declare(strict_types=1);

namespace Flow\Core;

use Flow\Security\Escaper;

/**
 * PHP-sablon renderelő. A sablonban $e() = HTML-escape, $attr() = attribútum-escape.
 * Nyers HTML csak a már tisztított blokkimenetből kerülhet ki ($raw).
 */
final class View
{
    /** @var array<string,mixed> minden sablon számára elérhető adatok (pl. a bejelentkezett felhasználó menüje) */
    private static array $shared = [];

    public function __construct(private readonly string $themeDir, private readonly string $nonce = '') {}

    /** @param array<string,mixed> $data */
    public static function share(array $data): void
    {
        self::$shared = $data + self::$shared;
    }

    /** @param array<string,mixed> $data */
    public function render(string $template, array $data = []): string
    {
        $file = $this->themeDir . '/templates/' . basename($template) . '.php';
        if (!is_file($file)) $file = Pro::root() . '/pro/templates/' . basename($template) . '.php'; // a Pro kiegészítő sablonja
        if (!is_file($file)) {
            throw new \RuntimeException("Hiányzó sablon: {$template}");
        }
        $e     = static fn(mixed $v): string => Escaper::html((string)$v);
        $attr  = static fn(mixed $v): string => Escaper::attr((string)$v);
        $nonce = $this->nonce;
        // Gyorsítótár-törő verziózott asset URL (a fájl módosítási ideje alapján), így
        // frissítés után a böngésző biztosan az új CSS/JS fájlt tölti be.
        $asset = static function (string $path): string {
            static $cache = [];
            $file = dirname(__DIR__, 2) . '/public/' . ltrim($path, '/');
            $v = $cache[$path] ??= (is_file($file) ? substr(md5((string)filemtime($file)), 0, 8) : '0');
            return Escaper::attr($path . '?v=' . $v);
        };
        $hasAsset = static fn(string $path): bool => is_file(dirname(__DIR__, 2) . '/public/' . ltrim($path, '/'));
        $view  = $this;
        extract($data + self::$shared, EXTR_SKIP);
        ob_start();
        try {
            include $file;
            return (string)ob_get_clean();
        } catch (\Throwable $t) {
            ob_end_clean();
            throw $t;
        }
    }
}
