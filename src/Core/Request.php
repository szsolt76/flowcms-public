<?php
declare(strict_types=1);

namespace Flow\Core;

final class Request
{
    /** @param array<string,mixed> $query @param array<string,mixed> $post @param array<string,string> $server @param array<string,string> $cookies */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        private readonly array $query = [],
        private readonly array $post = [],
        private readonly array $server = [],
        private readonly array $cookies = [],
        private readonly array $files = [],
        private readonly ?string $original = null,
    ) {}

    /** Ugyanez a kérés más útvonallal (pl. a nyelvi előtag levágása után); az eredeti megmarad. */
    public function withPath(string $path): self
    {
        return new self($this->method, $path, $this->query, $this->post, $this->server, $this->cookies, $this->files, $this->originalPath());
    }

    /** A böngészőben látott útvonal (a statikus gyorsítótár kulcsa). */
    public function originalPath(): string
    {
        return $this->original ?? $this->path;
    }

    public static function fromGlobals(): self
    {
        $uri  = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $path = '/' . trim((string)parse_url($uri, PHP_URL_PATH), '/');
        return new self(
            strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $path === '/' ? '/' : rtrim($path, '/'),
            $_GET,
            $_POST,
            array_map('strval', array_filter($_SERVER, 'is_scalar')),
            $_COOKIE,
            $_FILES,
        );
    }

    public function query(string $key, ?string $default = null): ?string
    {
        $v = $this->query[$key] ?? $default;
        return is_string($v) ? $v : $default;
    }

    public function input(string $key, ?string $default = null): ?string
    {
        $v = $this->post[$key] ?? $default;
        return is_string($v) ? $v : $default;
    }

    /**
     * Feltöltött fájl(ok) egységes listaként (a name[] többes feltöltést is kezeli).
     * @return list<array{name:string,type:string,tmp_name:string,error:int,size:int}>
     */
    /** Tömb típusú mező (pl. name="x[]") szöveges elemei. @return list<string> */
    public function inputList(string $key): array
    {
        $v = $this->post[$key] ?? [];
        return is_array($v) ? array_values(array_filter($v, 'is_string')) : [];
    }

    public function cookie(string $key): ?string
    {
        $v = $this->cookies[$key] ?? null;
        return is_string($v) ? $v : null;
    }

    public function files(string $key): array
    {
        $f = $this->files[$key] ?? null;
        if (!is_array($f) || !isset($f['name'])) return [];
        if (!is_array($f['name'])) return [$f];
        $out = [];
        foreach (array_keys($f['name']) as $i) {
            $out[] = ['name' => (string)$f['name'][$i], 'type' => (string)$f['type'][$i], 'tmp_name' => (string)$f['tmp_name'][$i],
                      'error' => (int)$f['error'][$i], 'size' => (int)$f['size'][$i]];
        }
        return $out;
    }

    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return $this->server[$key] ?? null;
    }

    public function ip(): string
    {
        // Proxy mögött a megbízható proxy beállítása külön feladat; alapból a közvetlen IP-t használjuk.
        return $this->server['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    public function isSecure(): bool
    {
        return ($this->server['HTTPS'] ?? '') !== '' && ($this->server['HTTPS'] ?? '') !== 'off';
    }
}
