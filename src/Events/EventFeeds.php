<?php
declare(strict_types=1);

namespace Flow\Events;

use Flow\Core\Settings;
use Flow\Database\Connection;
use Flow\Fonts\FontManager;

/**
 * Külső naptárak (iCal / .ics hivatkozás, pl. Google Naptár, Outlook, Apple) átvétele.
 * Beállítás: settings 'events' = {feeds: [{id, name, url, color, category}], lastSync}.
 * Szinkronizáláskor a csatorna korábbi eseményei lecserélődnek (az átvett események az adminban csak olvashatók).
 */
final class EventFeeds
{
    public const KEY = 'events';
    public const MAX_FEEDS = 10;
    public const MAX_BYTES = 5_000_000;
    public const SYNC_EVERY = 6 * 3600;

    /** Tesztekhez: a valódi letöltés helyett hívódik. @var (callable(string):array{0:int,1:string})|null */
    public static $fetch = null;

    public function __construct(private readonly Connection $db, private readonly Settings $settings) {}

    /** @return array{feeds:list<array{id:string,name:string,url:string,color:string,category:string}>,lastSync:int,results:array<string,string>} */
    public function get(): array
    {
        $raw = json_decode($this->settings->get(self::KEY, '{}'), true);
        $raw = is_array($raw) ? $raw : [];
        return ['feeds' => self::sanitizeFeeds($raw['feeds'] ?? []), 'lastSync' => (int)($raw['lastSync'] ?? 0),
            'results' => array_map('strval', array_filter(is_array($raw['results'] ?? null) ? $raw['results'] : [], 'is_scalar'))];
    }

    /** @param mixed $feeds */
    public function saveFeeds(mixed $feeds): void
    {
        $cur = $this->get();
        $clean = self::sanitizeFeeds($feeds);
        // a törölt csatornák eseményei is törlődnek
        $keep = array_column($clean, 'id');
        foreach ($cur['feeds'] as $f) if (!in_array($f['id'], $keep, true)) $this->db->run('DELETE FROM events WHERE feed = ?', [$f['id']]);
        $this->store(['feeds' => $clean] + $cur);
    }

    /** @return list<array{id:string,name:string,url:string,color:string,category:string}> */
    public static function sanitizeFeeds(mixed $feeds): array
    {
        $out = [];
        foreach (is_array($feeds) ? $feeds : [] as $f) {
            if (!is_array($f)) continue;
            $url = trim((string)($f['url'] ?? ''));
            if (str_starts_with($url, 'webcal://')) $url = 'https://' . substr($url, 9);
            if (!preg_match('#^https://[^\s<>"\']+$#i', $url) || strlen($url) > 1000) continue;
            $id = preg_match('/^[a-f0-9]{12}$/', (string)($f['id'] ?? '')) ? (string)$f['id'] : substr(hash('sha256', $url . random_bytes(8)), 0, 12);
            $color = strtolower((string)($f['color'] ?? ''));
            $out[] = [
                'id' => $id,
                'name' => mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F]/u', '', (string)($f['name'] ?? ''))), 0, 80) ?: 'Naptár',
                'url' => $url,
                'color' => preg_match('/^#[0-9a-f]{6}$/', $color) ? $color : '',
                'category' => mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F]/u', '', (string)($f['category'] ?? ''))), 0, 80),
            ];
            if (count($out) >= self::MAX_FEEDS) break;
        }
        return $out;
    }

    /** Szinkronizálás, ha régebben volt, mint SYNC_EVERY (cron). */
    public function syncIfDue(?int $now = null): ?array
    {
        $cfg = $this->get();
        if (!$cfg['feeds'] || ($now ?? time()) - $cfg['lastSync'] < self::SYNC_EVERY) return null;
        return $this->sync();
    }

    /** @return array<string,string> csatorna-azonosító => eredmény szövege */
    public function sync(): array
    {
        $cfg = $this->get();
        $tz = date_default_timezone_get();
        $repo = new EventRepository($this->db);
        $results = [];
        foreach ($cfg['feeds'] as $f) {
            try {
                [$code, $body] = self::$fetch !== null ? (self::$fetch)($f['url']) : self::download($f['url']);
                if ($code !== 200) throw new \RuntimeException("a naptár nem érhető el (HTTP {$code})");
                if (!str_contains($body, 'BEGIN:VCALENDAR')) throw new \RuntimeException('a cím nem iCal (.ics) naptárt ad vissza');
                $limit = (new \DateTimeImmutable())->modify('-1 year')->format('Y-m-d');
                $rows = [];
                foreach (Ics::parse($body, $tz) as $ev) {
                    // a régi, nem ismétlődő események nem kellenek
                    if (empty($ev['repeat']) && ($ev['endDate'] ?? $ev['startDate']) < $limit) continue;
                    try {
                        $rows[] = EventRepository::sanitize($ev + ['category' => $f['category'], 'color' => $f['color']]) + ['feed' => $f['id'], 'uid' => (string)$ev['uid']];
                    } catch (\InvalidArgumentException) {
                        // hibás esemény: kimarad
                    }
                }
                $this->db->transaction(function () use ($repo, $f, $rows): void {
                    $this->db->run('DELETE FROM events WHERE feed = ?', [$f['id']]);
                    foreach ($rows as $row) $repo->save(null, $row);
                });
                $results[$f['id']] = count($rows) . ' esemény átvéve (' . date('Y-m-d H:i') . ')';
            } catch (\Throwable $t) {
                $results[$f['id']] = 'Hiba: ' . $t->getMessage() . ' (' . date('Y-m-d H:i') . ')';
            }
        }
        $this->store(['lastSync' => time(), 'results' => $results] + $cfg);
        return $results;
    }

    /** @param array<string,mixed> $cfg */
    private function store(array $cfg): void
    {
        $this->settings->set(self::KEY, (string)json_encode(['feeds' => $cfg['feeds'], 'lastSync' => (int)$cfg['lastSync'], 'results' => $cfg['results'] ?? []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @return array{0:int,1:string} */
    private static function download(string $url): array
    {
        if (!function_exists('curl_init')) throw new \RuntimeException('a PHP curl bővítménye nincs telepítve');
        $ch = curl_init($url);
        $body = '';
        curl_setopt_array($ch, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 30, CURLOPT_USERAGENT => 'FlowCMS-Calendar',
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > self::MAX_BYTES) return 0; // túl nagy: megszakítás
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        if (($ca = FontManager::caBundle()) !== null) curl_setopt($ch, CURLOPT_CAINFO, $ca);
        $ok = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($ok === false) throw new \RuntimeException(strlen($body) >= self::MAX_BYTES ? 'a naptár túl nagy (legfeljebb 5 MB)' : 'letöltési hiba: ' . curl_error($ch));
        return [$code, $body];
    }
}
