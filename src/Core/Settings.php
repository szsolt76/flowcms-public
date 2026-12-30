<?php
declare(strict_types=1);

namespace Flow\Core;

use Flow\Database\Connection;

/** Egyszerű kulcs–érték beállítások a settings táblában. */
final class Settings
{
    /** @var array<string,string>|null */
    private ?array $cache = null;

    public function __construct(private readonly Connection $db) {}

    public function get(string $name, string $default = ''): string
    {
        $this->cache ??= array_column($this->db->all('SELECT name, value FROM settings'), 'value', 'name');
        return isset($this->cache[$name]) ? (string)$this->cache[$name] : $default;
    }

    public function set(string $name, string $value): void
    {
        $this->db->run('DELETE FROM settings WHERE name = ?', [$name]);
        $this->db->run('INSERT INTO settings (name, value) VALUES (?, ?)', [$name, $value]);
        if ($this->cache !== null) $this->cache[$name] = $value;
    }

    /** A téma lábléce: ki-/bekapcsolható, a szöveg szerkeszthető ({ev} = aktuális év, {oldal} = oldal neve). */
    public function footer(): ?string
    {
        if ($this->get('footer_enabled', '1') !== '1') return null;
        return strtr($this->get('footer_text', '© {ev} {oldal}'), ['{ev}' => date('Y'), '{oldal}' => $this->get('site_name', 'FlowCMS')]);
    }
}
