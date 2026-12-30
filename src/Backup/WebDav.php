<?php
declare(strict_types=1);

namespace Flow\Backup;

use Flow\Fonts\FontManager;

/** Egyszerű WebDAV kliens (curl): mappák listázása, létrehozása, feltöltés, törlés. */
final class WebDav
{
    private string $base;      // https://host:port/alap/útvonal (perjel nélkül a végén)
    private string $basePath;  // /alap/útvonal
    /** A szerver által elfogadott hitelesítés (feltöltéshez kell előre tudni, mert a fájlfolyam nem tekerhető vissza). */
    private ?int $authAvail = null;

    public function __construct(string $address, int $port, private readonly string $user, private readonly string $pass)
    {
        $address = trim($address);
        if ($address === '') throw new BackupException('Add meg a WebDAV szerver címét.');
        if (str_contains($address, '://') && !preg_match('#^https?://#i', $address)) throw new BackupException('A WebDAV cím csak http:// vagy https:// lehet.');
        if (!preg_match('#^https?://#i', $address)) $address = 'https://' . $address;
        $p = parse_url($address);
        if ($p === false || empty($p['host']) || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true)
            || isset($p['user']) || isset($p['query']) || isset($p['fragment']) || preg_match('/[\s\x00-\x1f]/', $address)) {
            throw new BackupException('Érvénytelen WebDAV cím. Példa: https://felho.example.hu/remote.php/dav/files/nev');
        }
        $port = $port > 0 ? $port : (int)($p['port'] ?? 0);
        if ($port < 0 || $port > 65535) throw new BackupException('Érvénytelen port.');
        $this->basePath = '/' . trim((string)($p['path'] ?? ''), '/');
        if ($this->basePath === '/') $this->basePath = '';
        $this->base = strtolower($p['scheme']) . '://' . $p['host'] . ($port ? ':' . $port : '') . $this->basePath;
    }

    public function isSecure(): bool
    {
        return str_starts_with($this->base, 'https://');
    }

    /** Normalizált mappaútvonal: /a/b (gyökér: ''). */
    public static function cleanPath(string $path): string
    {
        $parts = array_filter(explode('/', str_replace('\\', '/', $path)), static fn($s) => $s !== '' && $s !== '.' && $s !== '..');
        return $parts ? '/' . implode('/', $parts) : '';
    }

    private function url(string $path): string
    {
        $path = self::cleanPath($path);
        return $this->base . implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    /**
     * Almappák (és ha kell, fájlok) egy mappában.
     * @return list<array{name:string,path:string,dir:bool,size:int,modified:int}>
     */
    public function list(string $folder, bool $files = false): array
    {
        $folder = self::cleanPath($folder);
        $body = '<?xml version="1.0" encoding="utf-8"?><d:propfind xmlns:d="DAV:"><d:prop><d:resourcetype/><d:getcontentlength/><d:getlastmodified/></d:prop></d:propfind>';
        [$status, $xml] = $this->request('PROPFIND', $this->url($folder) . '/', ['Depth: 1', 'Content-Type: application/xml; charset=utf-8'], $body);
        if ($status === 404) throw new BackupException('A mappa nem található a WebDAV szerveren: ' . ($folder ?: '/'));
        if ($status !== 207) throw new BackupException(self::statusMessage($status));
        $prev = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_use_internal_errors($prev);
        if ($doc === false) throw new BackupException('A WebDAV szerver válasza nem értelmezhető.');
        $doc->registerXPathNamespace('d', 'DAV:');
        $self = rtrim($this->basePath . implode('/', array_map('rawurlencode', explode('/', $folder))), '/');
        $out = [];
        foreach ($doc->xpath('//d:response') ?: [] as $r) {
            $r->registerXPathNamespace('d', 'DAV:');
            $href = (string)($r->xpath('d:href')[0] ?? '');
            $hrefPath = rtrim((string)parse_url($href, PHP_URL_PATH), '/');
            if ($hrefPath === '' || rawurldecode($hrefPath) === rawurldecode($self) || rawurldecode($hrefPath) === rawurldecode($self ?: '/')) continue;
            $isDir = (bool)$r->xpath('.//d:resourcetype/d:collection');
            if (!$isDir && !$files) continue;
            $name = rawurldecode(basename($hrefPath));
            if ($name === '') continue;
            $out[] = [
                'name' => $name, 'path' => $folder . '/' . $name, 'dir' => $isDir,
                'size' => (int)($r->xpath('.//d:getcontentlength')[0] ?? 0),
                'modified' => (int)strtotime((string)($r->xpath('.//d:getlastmodified')[0] ?? '')),
            ];
        }
        usort($out, static fn($a, $b) => [$b['dir'], mb_strtolower($a['name'])] <=> [$a['dir'], mb_strtolower($b['name'])]);
        return $out;
    }

    /** Mappa létrehozása (a hiányzó szülőkkel együtt). */
    public function mkdir(string $folder): void
    {
        $cur = '';
        foreach (explode('/', ltrim(self::cleanPath($folder), '/')) as $part) {
            if ($part === '') continue;
            $cur .= '/' . $part;
            [$st] = $this->request('MKCOL', $this->url($cur) . '/');
            // 405: már létezik
            if (!in_array($st, [201, 405, 301], true)) throw new BackupException('A mappa nem hozható létre (' . $cur . '): ' . self::statusMessage($st));
        }
    }

    public function upload(string $localFile, string $remotePath): void
    {
        $fh = fopen($localFile, 'rb');
        if ($fh === false) throw new BackupException('A mentésfájl nem olvasható.');
        try {
            // Alap (basic) hitelesítésnél a jelszó rögtön megy; digestnél a 100-continue miatt a szerver a tartalom előtt kér hitelesítést.
            $headers = ['Content-Type: application/octet-stream'];
            if (!($this->probeAuth() & CURLAUTH_BASIC)) $headers[] = 'Expect: 100-continue';
            [$st] = $this->request('PUT', $this->url($remotePath), $headers, null, $fh, (int)filesize($localFile));
        } finally {
            fclose($fh);
        }
        if (!in_array($st, [200, 201, 204], true)) throw new BackupException('A feltöltés nem sikerült: ' . self::statusMessage($st));
    }

    /** Milyen hitelesítést fogad el a szerver (egyszer kérdezzük le). */
    private function probeAuth(): int
    {
        if ($this->authAvail === null) {
            $this->authAvail = 0;
            $this->request('PROPFIND', $this->base . '/', ['Depth: 0', 'Content-Type: application/xml; charset=utf-8'],
                '<?xml version="1.0" encoding="utf-8"?><d:propfind xmlns:d="DAV:"><d:prop><d:resourcetype/></d:prop></d:propfind>');
        }
        return $this->authAvail;
    }

    /** Fájl letöltése a WebDAV szerverről egy helyi fájlba. */
    public function download(string $remotePath, string $localFile, int $maxBytes = 4_000_000_000): void
    {
        $fh = fopen($localFile, 'wb');
        if ($fh === false) throw new BackupException('A letöltött fájl nem írható.');
        try {
            [$st] = $this->request('GET', $this->url($remotePath), [], null, null, 0, $fh, $maxBytes);
        } finally {
            fclose($fh);
        }
        if ($st !== 200) {
            @unlink($localFile);
            throw new BackupException('A letöltés nem sikerült: ' . self::statusMessage($st));
        }
    }

    public function delete(string $remotePath): void
    {
        $this->request('DELETE', $this->url($remotePath));
    }

    /**
     * @param resource|null $in feltöltendő adat
     * @param resource|null $out ide íródik a válasz (letöltés)
     * @return array{0:int,1:string}
     */
    private function request(string $method, string $url, array $headers = [], ?string $body = null, $in = null, int $size = 0, $out = null, int $maxBytes = 0): array
    {
        $written = 0;
        $ch = curl_init($url);
        $resp = '';
        $opts = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => ($in !== null || $out !== null) ? 0 : 60,
            CURLOPT_USERAGENT => 'FlowCMS-Backup',
            CURLOPT_HTTPAUTH => $in !== null && $this->authAvail ? (($this->authAvail & CURLAUTH_BASIC) ?: CURLAUTH_DIGEST) : CURLAUTH_BASIC | CURLAUTH_DIGEST,
            CURLOPT_USERPWD => $this->user . ':' . $this->pass,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$resp, &$written, $out, $maxBytes): int {
                if ($out !== null && (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200) {
                    $written += strlen($chunk);
                    if ($maxBytes > 0 && $written > $maxBytes) return 0; // túl nagy: megszakítjuk
                    return (int)fwrite($out, $chunk);
                }
                if (strlen($resp) < 4_000_000) $resp .= $chunk;
                return strlen($chunk);
            },
        ];
        if ($body !== null) $opts[CURLOPT_POSTFIELDS] = $body;
        if ($in !== null) {
            $opts[CURLOPT_UPLOAD] = true;
            $opts[CURLOPT_INFILE] = $in;
            $opts[CURLOPT_INFILESIZE] = $size;
            unset($opts[CURLOPT_CUSTOMREQUEST]);
        }
        curl_setopt_array($ch, $opts);
        if (($ca = FontManager::caBundle()) !== null) curl_setopt($ch, CURLOPT_CAINFO, $ca);
        $ok = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($this->authAvail === 0) $this->authAvail = (int)curl_getinfo($ch, CURLINFO_HTTPAUTH_AVAIL);
        if ($ok === false && $status === 0) {
            $err = curl_error($ch);
            $errno = curl_errno($ch);
            throw new BackupException(in_array($errno, [60, 77], true)
                ? 'A WebDAV szerver tanúsítványa nem ellenőrizhető (' . $err . ').'
                : 'A WebDAV szerver nem érhető el: ' . $err);
        }
        return [$status, $resp];
    }

    private static function statusMessage(int $st): string
    {
        return match (true) {
            $st === 401 => 'Hibás felhasználónév vagy jelszó (401).',
            $st === 403 => 'Nincs jogosultság ehhez a mappához (403).',
            $st === 404 => 'Nem található (404). Ellenőrizd a címet.',
            $st === 405 => 'A szerver ezen a címen nem fogad WebDAV kérést (405).',
            $st === 507 => 'Elfogyott a tárhely a WebDAV szerveren (507).',
            $st >= 300 && $st < 400 => "A szerver átirányít ({$st}). Add meg a pontos WebDAV címet (pl. https://… a végén perjel nélkül).",
            default => "A WebDAV szerver hibát adott ({$st}).",
        };
    }
}
