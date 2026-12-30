<?php
declare(strict_types=1);

namespace Flow\Content;

/**
 * Teljes oldalas statikus gyorsítótár: public/static/<útvonal>/index.html.
 * Az Apache (.htaccess) és az Nginx (try_files) PHP nélkül kiszolgálja, ha létezik.
 */
final class StaticCache
{
    public function __construct(private readonly string $root, private readonly bool $enabled = true) {}

    public function store(string $path, string $html): void
    {
        if (!$this->enabled) return;
        $file = $this->fileFor($path);
        if ($file === null) return;
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) return;
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        file_put_contents($tmp, $html, LOCK_EX);
        rename($tmp, $file); // atomikus csere
    }

    public function forget(string $path): void
    {
        $file = $this->fileFor($path);
        if ($file !== null && is_file($file)) unlink($file);
    }

    public function flush(): void
    {
        if (!is_dir($this->root)) return;
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
    }

    /**
     * Verzióváltáskor (pl. git pull vagy kézi frissítés után) a régi kóddal készült oldalak törlése.
     * A jelzőfájl a gyorsítótár mappájában van; a látogatásszámláló kérése (/_stat) is lefuttatja, így a webszerver
     * által PHP nélkül kiszolgált régi oldalak is az első látogatás után eltűnnek.
     */
    public function flushIfVersionChanged(string $version): bool
    {
        $mark = rtrim($this->root, '/') . '/.version';
        $cur = is_file($mark) ? trim((string)@file_get_contents($mark)) : '';
        if ($cur === $version) return false;
        $this->flush();
        if (!is_dir($this->root)) @mkdir($this->root, 0755, true);
        @file_put_contents($mark, $version);
        return true;
    }

    private function fileFor(string $path): ?string
    {
        // Csak biztonságos útvonalak: nincs .., nincs query, csak [a-z0-9-/]
        if (preg_match('#^/[a-z0-9/-]*$#', $path) !== 1 || str_contains($path, '..')) return null;
        return rtrim($this->root, '/') . rtrim($path, '/') . '/index.html';
    }
}
