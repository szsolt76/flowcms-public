<?php
declare(strict_types=1);

namespace Flow\Core;

final class Response
{
    /** true: az oldal saját domainen belül iframe-be ágyazható (szerkesztő-vászon). */
    public bool $frameSameOrigin = false;

    /** Ha meg van adva, a törzs helyett ez a fájl kerül kiküldésre darabolva (nagy letöltésekhez). */
    public ?string $file = null;

    /** @param array<string,string> $headers */
    public function __construct(
        public string $body = '',
        public int $status = 200,
        public array $headers = [],
    ) {}

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self(
            json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP),
            $status,
            ['Content-Type' => 'application/json; charset=utf-8'],
        );
    }

    public static function redirect(string $to, int $status = 303): self
    {
        // Csak relatív (saját oldalon belüli) átirányítás engedett: open redirect ellen.
        if (!str_starts_with($to, '/') || str_starts_with($to, '//')) {
            $to = '/';
        }
        return new self('', $status, ['Location' => $to]);
    }

    /** Fájl letöltése memóriába olvasás nélkül. */
    public static function download(string $path, string $name, string $type = 'application/octet-stream'): self
    {
        $r = new self('', 200, [
            'Content-Type' => $type,
            'Content-Length' => (string)filesize($path),
            'Content-Disposition' => 'attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $name) . '"',
            'Cache-Control' => 'no-store',
        ]);
        $r->file = $path;
        return $r;
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . str_replace(["\r", "\n"], '', $value));
        }
        if ($this->file !== null) {
            while (ob_get_level() > 0) ob_end_clean();
            readfile($this->file);
            return;
        }
        echo $this->body;
    }
}
