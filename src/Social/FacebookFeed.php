<?php
declare(strict_types=1);

namespace Flow\Social;

use Flow\Content\StaticCache;
use Flow\Core\Settings;
use Flow\Fonts\FontManager;
use Flow\Security\Secrets;

/**
 * Facebook-oldal bejegyzései a Graph API-ból (a Facebook feed elemhez).
 *
 * Kapcsolódás: Meta alkalmazás (azonosító + titkos kulcs) és egy rövid életű felhasználói token alapján a rendszer
 * hosszú életű felhasználói tokent, abból pedig LEJÁRAT NÉLKÜLI oldaltokent kér minden kezelt oldalhoz
 * (vagy kézzel beilleszthető egy oldaltoken). A tokenek titkosítva kerülnek az adatbázisba (Secrets).
 *
 * A bejegyzések a storage/cache/facebook-{oldal}.json fájlba kerülnek, a képek letöltve a public/uploads/facebook/
 * mappába (a Facebook képcímei lejárnak, és a CSP is csak saját képet enged). Frissítés: beállított időközönként
 * (a látogatásszámláló jelzése / cron indítja), vagy gombnyomásra. Ha új bejegyzés jön, a statikus gyorsítótár ürül.
 */
final class FacebookFeed
{
    public const KEY = 'facebook';
    public const API = 'https://graph.facebook.com/';
    public const DEFAULT_VERSION = 'v25.0';
    public const TTLS = [15, 30, 60, 180, 720];
    public const MAX_POSTS = 30;
    public const IMG_MAX = 8_000_000;

    /** Tesztekhez: a valódi hálózat helyett hívódik. @var (callable(string):array{0:int,1:string})|null */
    public static $http = null;

    public function __construct(private readonly Settings $settings, private readonly Secrets $secrets, private readonly string $root) {}

    // ---------------------------------------------------------------- beállítások

    /** @return array{appId:string,appSecret:string,version:string,ttl:int,next:int,lastSync:int,lastError:string,pages:list<array{id:string,name:string,token:string}>} */
    public function config(): array
    {
        $c = json_decode($this->settings->get(self::KEY, '{}'), true);
        $c = is_array($c) ? $c : [];
        $pages = [];
        foreach (is_array($c['pages'] ?? null) ? $c['pages'] : [] as $p) {
            if (is_array($p) && preg_match('/^\d{5,25}$/', (string)($p['id'] ?? ''))) {
                $pages[] = ['id' => (string)$p['id'], 'name' => mb_substr((string)($p['name'] ?? ''), 0, 120), 'token' => (string)($p['token'] ?? '')];
            }
        }
        return [
            'appId' => preg_match('/^\d{5,25}$/', (string)($c['appId'] ?? '')) ? (string)$c['appId'] : '',
            'appSecret' => (string)($c['appSecret'] ?? ''),
            'version' => preg_match('/^v\d{1,2}\.\d$/', (string)($c['version'] ?? '')) ? (string)$c['version'] : self::DEFAULT_VERSION,
            'ttl' => in_array((int)($c['ttl'] ?? 0), self::TTLS, true) ? (int)$c['ttl'] : 30,
            'next' => (int)($c['next'] ?? 0), 'lastSync' => (int)($c['lastSync'] ?? 0),
            'lastError' => mb_substr((string)($c['lastError'] ?? ''), 0, 500),
            'pages' => $pages,
        ];
    }

    /** @param array<string,mixed> $c */
    private function store(array $c): void
    {
        $this->settings->set(self::KEY, (string)json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function saveOptions(string $appId, string $appSecret, string $version, int $ttl): void
    {
        $c = $this->config();
        $appId = trim($appId);
        if ($appId !== '' && !preg_match('/^\d{5,25}$/', $appId)) throw new \InvalidArgumentException('Az alkalmazásazonosító csak számjegyekből áll (Meta for Developers → az alkalmazás → Alkalmazásbeállítások → Alapvető).');
        $c['appId'] = $appId;
        $appSecret = trim($appSecret);
        if ($appSecret !== '') {
            if (!preg_match('/^[a-f0-9]{32}$/i', $appSecret)) throw new \InvalidArgumentException('A titkos alkalmazáskulcs 32 karakteres (0–9, a–f).');
            $c['appSecret'] = $this->secrets->encrypt($appSecret);
        }
        if (preg_match('/^v\d{1,2}\.\d$/', trim($version))) $c['version'] = trim($version);
        if (in_array($ttl, self::TTLS, true)) $c['ttl'] = $ttl;
        $this->store($c);
    }

    public function hasPages(): bool
    {
        return $this->config()['pages'] !== [];
    }

    /** @return list<array{0:string,1:string}> [oldalazonosító, név] a szerkesztőnek */
    public function pageOptions(): array
    {
        return array_map(static fn($p) => [$p['id'], $p['name']], $this->config()['pages']);
    }

    /**
     * Kapcsolódás felhasználói tokennel (Graph API Explorerből): hosszú életű tokenre cseréli, és eltárolja
     * az összes kezelt oldal lejárat nélküli oldaltokenjét. @return list<string> a kapcsolt oldalak nevei
     */
    public function connectWithUserToken(string $userToken): array
    {
        $c = $this->config();
        if ($c['appId'] === '' || $c['appSecret'] === '') throw new \InvalidArgumentException('Előbb add meg és mentsd el az alkalmazásazonosítót és a titkos kulcsot.');
        $userToken = trim($userToken);
        if (!preg_match('/^[A-Za-z0-9|_-]{20,1000}$/', $userToken)) throw new \InvalidArgumentException('Ez nem úgy néz ki, mint egy hozzáférési token.');
        $long = $this->get($c['version'] . '/oauth/access_token', ['grant_type' => 'fb_exchange_token', 'client_id' => $c['appId'],
            'client_secret' => $this->secrets->decrypt($c['appSecret']), 'fb_exchange_token' => $userToken]);
        $token = (string)($long['access_token'] ?? '');
        if ($token === '') throw new \RuntimeException('A Facebook nem adott hosszú életű tokent.');
        $acc = $this->get($c['version'] . '/me/accounts', ['fields' => 'id,name,access_token', 'limit' => '100', 'access_token' => $token]);
        $pages = [];
        foreach (is_array($acc['data'] ?? null) ? $acc['data'] : [] as $p) {
            if (!preg_match('/^\d{5,25}$/', (string)($p['id'] ?? '')) || empty($p['access_token'])) continue;
            $pages[] = ['id' => (string)$p['id'], 'name' => mb_substr((string)($p['name'] ?? ''), 0, 120), 'token' => $this->secrets->encrypt((string)$p['access_token'])];
        }
        if (!$pages) throw new \RuntimeException('Ehhez a tokenhez nem tartozik kezelt oldal. A token készítésekor válaszd ki az oldalt, és add meg a pages_show_list, pages_read_engagement engedélyt.');
        $c['pages'] = $pages;
        $c['next'] = 0;
        $c['lastError'] = '';
        $this->store($c);
        return array_column($pages, 'name');
    }

    /** Kapcsolódás közvetlenül oldaltokennel (és oldalazonosítóval). @return string az oldal neve */
    public function connectWithPageToken(string $pageId, string $pageToken): string
    {
        $pageId = trim($pageId);
        $pageToken = trim($pageToken);
        if (!preg_match('/^\d{5,25}$/', $pageId)) throw new \InvalidArgumentException('Az oldalazonosító csak számjegyekből áll (Facebook-oldal → Névjegy → Oldal átláthatósága → Oldalazonosító).');
        if (!preg_match('/^[A-Za-z0-9|_-]{20,1000}$/', $pageToken)) throw new \InvalidArgumentException('Ez nem úgy néz ki, mint egy hozzáférési token.');
        $info = $this->get($this->config()['version'] . '/' . $pageId, ['fields' => 'id,name', 'access_token' => $pageToken]);
        $c = $this->config();
        $c['pages'] = array_values(array_filter($c['pages'], static fn($p) => $p['id'] !== $pageId));
        $c['pages'][] = ['id' => $pageId, 'name' => mb_substr((string)($info['name'] ?? $pageId), 0, 120), 'token' => $this->secrets->encrypt($pageToken)];
        $c['next'] = 0;
        $c['lastError'] = '';
        $this->store($c);
        return (string)($info['name'] ?? $pageId);
    }

    public function disconnect(string $pageId = ''): void
    {
        $c = $this->config();
        foreach ($c['pages'] as $p) {
            if ($pageId === '' || $p['id'] === $pageId) @unlink($this->cacheFile($p['id']));
        }
        $c['pages'] = $pageId === '' ? [] : array_values(array_filter($c['pages'], static fn($p) => $p['id'] !== $pageId));
        $this->store($c);
    }

    // ---------------------------------------------------------------- frissítés

    public function isDue(?int $now = null): bool
    {
        $c = $this->config();
        return $c['pages'] !== [] && $c['next'] <= ($now ?? time());
    }

    /** Ha esedékes: frissítés (a látogatásszámláló jelzése és a cron hívja). */
    public function tickIfDue(?StaticCache $cache = null, ?int $now = null): bool
    {
        $c = $this->config();
        $now ??= time();
        if (!$c['pages'] || $c['next'] > $now) return false;
        // előbb a következő időpontot írjuk be, hogy párhuzamos kérések ne frissítsenek egyszerre
        $c['next'] = $now + $c['ttl'] * 60;
        $this->store($c);
        $this->refresh($cache);
        return true;
    }

    /** Minden kapcsolt oldal frissítése. @return array<string,string> oldal => eredmény */
    public function refresh(?StaticCache $cache = null): array
    {
        $c = $this->config();
        $out = [];
        $changed = false;
        $errors = [];
        foreach ($c['pages'] as $p) {
            try {
                $data = $this->fetchPage($p['id'], $this->secrets->decrypt($p['token']), $c['version']);
                $file = $this->cacheFile($p['id']);
                $old = is_file($file) ? (string)file_get_contents($file) : '';
                $json = (string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if (!is_dir(dirname($file))) mkdir(dirname($file), 0775, true);
                $oldSig = $old !== '' ? self::signature(json_decode($old, true) ?: []) : '';
                file_put_contents($file . '.tmp', $json, LOCK_EX);
                rename($file . '.tmp', $file);
                if ($oldSig !== self::signature($data)) $changed = true;
                $out[$p['id']] = count($data['posts']) . ' bejegyzés';
            } catch (\Throwable $t) {
                $errors[] = $p['name'] . ': ' . $t->getMessage();
                $out[$p['id']] = 'Hiba: ' . $t->getMessage();
            }
        }
        $c = $this->config(); // a tickIfDue által írt next megmarad
        $c['lastSync'] = time();
        $c['lastError'] = implode(' · ', $errors);
        $this->store($c);
        if ($changed) $cache?->flush();
        return $out;
    }

    /** @param array<string,mixed> $d */
    private static function signature(array $d): string
    {
        return md5(json_encode([array_map(static fn($p) => [$p['id'] ?? '', $p['message'] ?? '', $p['image'] ?? '', $p['reactions'] ?? 0, $p['comments'] ?? 0], $d['posts'] ?? []), $d['page'] ?? []]) ?: '');
    }

    /** @return array{page:array<string,mixed>,posts:list<array<string,mixed>>,fetched:int} */
    public function fetchPage(string $pageId, string $token, string $version): array
    {
        $page = $this->get("{$version}/{$pageId}", ['fields' => 'id,name,link,fan_count,followers_count,picture.width(160).height(160){url}', 'access_token' => $token]);
        $feed = $this->get("{$version}/{$pageId}/posts", ['limit' => (string)self::MAX_POSTS, 'access_token' => $token,
            'fields' => 'id,message,created_time,permalink_url,full_picture,status_type,attachments{media_type,type,title,url,unshimmed_url},reactions.summary(true).limit(0),comments.summary(true).limit(0),shares']);
        $posts = [];
        foreach (is_array($feed['data'] ?? null) ? $feed['data'] : [] as $p) {
            if (!is_array($p) || !preg_match('/^[\d_]{3,60}$/', (string)($p['id'] ?? ''))) continue;
            $att = $p['attachments']['data'][0] ?? [];
            $link = (string)($att['unshimmed_url'] ?? $att['url'] ?? '');
            $posts[] = [
                'id' => (string)$p['id'],
                'message' => mb_substr((string)($p['message'] ?? ''), 0, 5000),
                'time' => strtotime((string)($p['created_time'] ?? '')) ?: 0,
                'url' => self::fbUrl((string)($p['permalink_url'] ?? '')) ?: 'https://www.facebook.com/' . $p['id'],
                'image' => isset($p['full_picture']) ? $this->saveImage((string)$p['full_picture']) : '',
                'type' => in_array($att['media_type'] ?? '', ['photo', 'video', 'album', 'link', 'event'], true) ? (string)$att['media_type'] : 'status',
                'title' => mb_substr((string)($att['title'] ?? ''), 0, 200),
                'link' => preg_match('#^https://[^\s<>"\']+$#', $link) ? $link : '',
                'reactions' => (int)($p['reactions']['summary']['total_count'] ?? 0),
                'comments' => (int)($p['comments']['summary']['total_count'] ?? 0),
                'shares' => (int)($p['shares']['count'] ?? 0),
            ];
        }
        return [
            'page' => [
                'id' => (string)($page['id'] ?? $pageId), 'name' => mb_substr((string)($page['name'] ?? ''), 0, 120),
                'url' => self::fbUrl((string)($page['link'] ?? '')) ?: 'https://www.facebook.com/' . $pageId,
                'fans' => (int)($page['followers_count'] ?? $page['fan_count'] ?? 0),
                'picture' => isset($page['picture']['data']['url']) ? $this->saveImage((string)$page['picture']['data']['url']) : '',
            ],
            'posts' => $posts,
            'fetched' => time(),
        ];
    }

    private static function fbUrl(string $u): string
    {
        return preg_match('#^https://([a-z0-9-]+\.)*facebook\.com/[^\s<>"\']*$#i', $u) ? $u : '';
    }

    /** A kép letöltése helyi fájlba (név = a cím kivonata; meglévőt nem tölt le újra). @return string helyi URL vagy '' */
    private function saveImage(string $url): string
    {
        if (!preg_match('#^https://[a-z0-9.-]+\.(fbcdn\.net|facebook\.com)/#i', $url)) return '';
        $path = (string)parse_url($url, PHP_URL_PATH);
        $name = substr(hash('sha256', $path), 0, 24);
        $dir = $this->root . '/public/uploads/facebook';
        foreach (['jpg', 'png', 'webp', 'gif'] as $ext) if (is_file("{$dir}/{$name}.{$ext}")) return "/uploads/facebook/{$name}.{$ext}";
        try {
            [$code, $body] = $this->http($url);
        } catch (\Throwable) {
            return '';
        }
        if ($code !== 200 || $body === '' || strlen($body) > self::IMG_MAX) return '';
        $ext = match (true) {
            str_starts_with($body, "\xFF\xD8\xFF") => 'jpg', str_starts_with($body, "\x89PNG") => 'png',
            str_starts_with($body, 'RIFF') && substr($body, 8, 4) === 'WEBP' => 'webp', str_starts_with($body, 'GIF8') => 'gif', default => '',
        };
        if ($ext === '') return '';
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        file_put_contents("{$dir}/{$name}.{$ext}", $body, LOCK_EX);
        return "/uploads/facebook/{$name}.{$ext}";
    }

    /** Régi (már nem hivatkozott) letöltött képek törlése. */
    public function cleanupImages(): int
    {
        $keep = [];
        foreach ($this->config()['pages'] as $p) {
            $d = $this->cached($p['id']);
            if (!$d) continue;
            $keep[] = basename((string)$d['page']['picture']);
            foreach ($d['posts'] as $post) $keep[] = basename((string)$post['image']);
        }
        $n = 0;
        foreach (glob($this->root . '/public/uploads/facebook/*.{jpg,png,webp,gif}', GLOB_BRACE) ?: [] as $f) {
            if (!in_array(basename($f), $keep, true) && filemtime($f) < time() - 86400 && @unlink($f)) $n++;
        }
        return $n;
    }

    // ---------------------------------------------------------------- olvasás

    private function cacheFile(string $pageId): string
    {
        return $this->root . '/storage/cache/facebook-' . preg_replace('/\D/', '', $pageId) . '.json';
    }

    /** @return array{page:array<string,mixed>,posts:list<array<string,mixed>>,fetched:int}|null */
    public function cached(string $pageId = ''): ?array
    {
        $pages = $this->config()['pages'];
        if (!$pages) return null;
        if ($pageId === '' || !in_array($pageId, array_column($pages, 'id'), true)) $pageId = $pages[0]['id'];
        $f = $this->cacheFile($pageId);
        $d = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
        return is_array($d) && isset($d['page'], $d['posts']) ? $d : null;
    }

    // ---------------------------------------------------------------- HTTP

    /** @param array<string,string> $query @return array<string,mixed> */
    private function get(string $path, array $query): array
    {
        $url = self::API . $path . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        [$code, $body] = $this->http($url);
        $j = json_decode($body, true);
        if (!is_array($j)) throw new \RuntimeException("a Facebook érvénytelen választ adott (HTTP {$code})");
        if (isset($j['error'])) {
            $msg = (string)($j['error']['message'] ?? 'ismeretlen hiba');
            $codeFb = (int)($j['error']['code'] ?? 0);
            $hint = match ($codeFb) {
                190 => ' – a token lejárt vagy visszavonták; kapcsold össze újra az oldalt.',
                10, 200 => ' – hiányzó engedély (pages_read_engagement / pages_show_list).',
                4, 17, 32, 613 => ' – túl sok kérés, később újra próbálkozik.',
                default => '',
            };
            throw new \RuntimeException('Facebook: ' . mb_substr($msg, 0, 300) . $hint);
        }
        if ($code !== 200) throw new \RuntimeException("a Facebook nem érhető el (HTTP {$code})");
        return $j;
    }

    /** @return array{0:int,1:string} */
    private function http(string $url): array
    {
        if (self::$http !== null) return (self::$http)($url);
        if (!function_exists('curl_init')) throw new \RuntimeException('a PHP curl bővítménye nincs telepítve');
        $ch = curl_init($url);
        $body = '';
        curl_setopt_array($ch, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 25, CURLOPT_USERAGENT => 'FlowCMS-Facebook',
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > self::IMG_MAX) return 0;
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        if (($ca = FontManager::caBundle()) !== null) curl_setopt($ch, CURLOPT_CAINFO, $ca);
        $ok = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($ok === false) throw new \RuntimeException('kapcsolódási hiba: ' . curl_error($ch));
        return [$code, $body];
    }
}
