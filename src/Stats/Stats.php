<?php
declare(strict_types=1);

namespace Flow\Stats;

use Flow\Core\Settings;
use Flow\Database\Connection;

/**
 * Süti nélküli, adatvédelmi szempontból kíméletes látogatásmérés.
 * - A látogató azonosítója: sha256(napi só + IP + böngésző) első 16 karaktere. A só naponta
 *   cserélődik és a régi törlődik, így az azonosító napokon át nem követhető és nem fejthető vissza.
 * - IP-címet, teljes böngészőazonosítót, sütit nem tárolunk; a hivatkozó oldalból csak a domain marad.
 * - Robotokat és előtöltést nem számolunk.
 */
final class Stats
{
    public const METRICS = ['views' => 'Összes megtekintés', 'visitors' => 'Összes látogató', 'today' => 'Mai megtekintés',
        'todayVisitors' => 'Mai látogató', 'online' => 'Most az oldalon', 'page' => 'Ennek az oldalnak a megtekintése'];

    private const BOTS = '/bot|crawl|spider|slurp|bingpreview|facebookexternalhit|embedly|quora|pinterest|whatsapp|telegram|discord|'
        . 'preview|curl|wget|python|httpclient|java\/|go-http|headless|phantom|lighthouse|pagespeed|gtmetrix|monitor|uptime|scan|axios|node-fetch/i';

    public function __construct(private readonly Connection $db, private readonly Settings $settings) {}

    public static function isBot(string $ua): bool
    {
        return $ua === '' || strlen($ua) < 20 || preg_match(self::BOTS, $ua) === 1;
    }

    /** @return array{0:string,1:string} [eszköz, böngésző] */
    public static function classify(string $ua): array
    {
        $device = preg_match('/iPad|Tablet|Nexus (7|9|10)|SM-T|Kindle|Silk/i', $ua) ? 'tablet'
            : (preg_match('/Mobi|iPhone|Android.*Mobile|Windows Phone/i', $ua) ? 'mobile' : 'desktop');
        $browser = match (true) {
            (bool)preg_match('/Edg\//', $ua) => 'Edge',
            (bool)preg_match('/OPR\/|Opera/', $ua) => 'Opera',
            (bool)preg_match('/SamsungBrowser/', $ua) => 'Samsung',
            (bool)preg_match('/Firefox\//', $ua) => 'Firefox',
            (bool)preg_match('/Chrome\//', $ua) => 'Chrome',
            (bool)preg_match('/Safari\//', $ua) => 'Safari',
            default => 'Egyéb',
        };
        return [$device, $browser];
    }

    /** Elérési út normalizálása (lekérdezés nélkül, legfeljebb 255 karakter, csak útvonal). */
    public static function normalizePath(string $path): string
    {
        if (!str_starts_with($path, '/') || str_starts_with($path, '//')) return '';
        $path = (string)parse_url($path, PHP_URL_PATH);
        if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//')) return '';
        $path = rtrim($path, '/') ?: '/';
        return preg_match('#^/[A-Za-z0-9/._~%-]*$#', $path) ? substr($path, 0, 255) : '';
    }

    /** Hivatkozó oldal: csak a (külső) domain. */
    public static function referrerHost(string $ref, string $ownHost): ?string
    {
        $host = strtolower((string)parse_url($ref, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?? '';
        $own = preg_replace('/^www\./', '', strtolower(explode(':', $ownHost)[0])) ?? '';
        if ($host === '' || $host === $own || !preg_match('/^[a-z0-9.-]{1,190}$/', $host)) return null;
        return $host;
    }

    private function salt(int $day): string
    {
        $raw = json_decode($this->settings->get('stats_salt', ''), true);
        if (!is_array($raw) || ($raw['day'] ?? 0) !== $day || !is_string($raw['salt'] ?? null)) {
            $raw = ['day' => $day, 'salt' => bin2hex(random_bytes(16))];
            $this->settings->set('stats_salt', (string)json_encode($raw));
        }
        return $raw['salt'];
    }

    /** Egy oldalmegtekintés rögzítése. false, ha nem számoltuk (robot, rossz útvonal, ismétlés). */
    public function hit(string $path, string $ip, string $ua, string $ref, string $ownHost, ?int $now = null): bool
    {
        $path = self::normalizePath($path);
        if ($path === '' || self::isBot($ua)) return false;
        $now ??= time();
        $day = (int)date('Ymd', $now);
        $visitor = substr(hash('sha256', $this->salt($day) . '|' . $ip . '|' . $ua), 0, 16);
        // dupla küldés / gyors frissítés ellen: ugyanaz a látogató, ugyanaz az oldal 10 másodpercen belül
        if ($this->db->value('SELECT id FROM visits WHERE day = ? AND visitor = ? AND path = ? AND ts > ?', [$day, $visitor, $path, $now - 10]) !== null) {
            return false;
        }
        $isNew = $this->db->value('SELECT id FROM visits WHERE day = ? AND visitor = ? LIMIT 1', [$day, $visitor]) === null;
        [$device, $browser] = self::classify($ua);
        $this->db->run('INSERT INTO visits (day, ts, path, visitor, is_new, referrer, device, browser) VALUES (?,?,?,?,?,?,?,?)',
            [$day, $now, $path, $visitor, $isNew ? 1 : 0, self::referrerHost($ref, $ownHost), $device, $browser]);
        $this->db->run("UPDATE stat_counters SET value = value + 1 WHERE name = 'views'");
        if ($isNew) $this->db->run("UPDATE stat_counters SET value = value + 1 WHERE name = 'visitors'");
        return true;
    }

    /** A számláló elem értékei. @return array<string,int> */
    public function counters(string $path = '', ?int $now = null): array
    {
        $now ??= time();
        $day = (int)date('Ymd', $now);
        $c = [];
        foreach ($this->db->all('SELECT name, value FROM stat_counters') as $r) $c[(string)$r['name']] = (int)$r['value'];
        $offset = $this->offsets();
        $path = self::normalizePath($path);
        return [
            'views' => ($c['views'] ?? 0) + $offset['views'],
            'visitors' => ($c['visitors'] ?? 0) + $offset['visitors'],
            'today' => (int)$this->db->value('SELECT COUNT(*) FROM visits WHERE day = ?', [$day]),
            'todayVisitors' => (int)$this->db->value('SELECT COUNT(DISTINCT visitor) FROM visits WHERE day = ?', [$day]),
            'online' => max(1, (int)$this->db->value('SELECT COUNT(DISTINCT visitor) FROM visits WHERE ts > ?', [$now - 300])),
            'page' => $path !== '' ? (int)$this->db->value('SELECT COUNT(*) FROM visits WHERE path = ?', [$path]) : 0,
        ];
    }

    /** Kezdőérték (pl. régi oldalról áthozott szám). @return array{views:int,visitors:int} */
    public function offsets(): array
    {
        $o = json_decode($this->settings->get('stats_offset', ''), true);
        return ['views' => max(0, (int)($o['views'] ?? 0)), 'visitors' => max(0, (int)($o['visitors'] ?? 0))];
    }

    public function setOffsets(int $views, int $visitors): void
    {
        $this->settings->set('stats_offset', (string)json_encode(['views' => max(0, min($views, 10**12)), 'visitors' => max(0, min($visitors, 10**12))]));
    }

    /**
     * Összesítés egy időszakra (napok száma, a mai nappal bezárólag).
     * @return array<string,mixed>
     */
    public function report(int $days, ?int $now = null): array
    {
        $now ??= time();
        $days = max(1, min(366, $days));
        $from = (int)date('Ymd', $now - ($days - 1) * 86400);
        $prevFrom = (int)date('Ymd', $now - (2 * $days - 1) * 86400);
        $daily = [];
        for ($i = $days - 1; $i >= 0; $i--) $daily[(int)date('Ymd', $now - $i * 86400)] = ['views' => 0, 'visitors' => 0];
        foreach ($this->db->all('SELECT day, COUNT(*) AS v, COUNT(DISTINCT visitor) AS u FROM visits WHERE day >= ? GROUP BY day', [$from]) as $r) {
            if (isset($daily[(int)$r['day']])) $daily[(int)$r['day']] = ['views' => (int)$r['v'], 'visitors' => (int)$r['u']];
        }
        $dv = $this->db->driver() === 'mysql' ? 'CONCAT(day, visitor)' : '(day || visitor)';
        $sum = fn(int $a, int $b) => $this->db->one("SELECT COUNT(*) AS v, COUNT(DISTINCT {$dv}) AS u FROM visits WHERE day >= ? AND day < ?", [$a, $b]);
        $cur = $this->db->one('SELECT COUNT(*) AS v FROM visits WHERE day >= ?', [$from]);
        $prev = $sum($prevFrom, $from);
        $top = fn(string $col, int $limit = 10) => $this->db->all(
            "SELECT {$col} AS k, COUNT(*) AS v FROM visits WHERE day >= ? AND {$col} IS NOT NULL GROUP BY {$col} ORDER BY v DESC LIMIT {$limit}", [$from]);
        return [
            'days' => $days,
            'daily' => $daily,
            'views' => (int)($cur['v'] ?? 0),
            'visitors' => array_sum(array_column($daily, 'visitors')),
            'prevViews' => (int)($prev['v'] ?? 0),
            'prevVisitors' => (int)($prev['u'] ?? 0),
            'pages' => $top('path'),
            'referrers' => $top('referrer'),
            'devices' => $top('device', 3),
            'browsers' => $top('browser', 8),
            'online' => (int)$this->db->value('SELECT COUNT(DISTINCT visitor) FROM visits WHERE ts > ?', [$now - 300]),
        ];
    }

    /** Régi nyers adatok törlése (az összesített számlálók megmaradnak). */
    public function prune(int $keepDays = 400): void
    {
        $this->db->run('DELETE FROM visits WHERE ts < ?', [time() - $keepDays * 86400]);
    }
}
