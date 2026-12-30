<?php
declare(strict_types=1);

namespace Flow\Media;

use Flow\Content\ContentRepository;
use Flow\Database\Connection;

/**
 * Médiatár: biztonságos feltöltés, mappák, fájlkezelés.
 *
 * Biztonság:
 *  - csak engedélyezett kiterjesztés, és a fájl TARTALMÁNAK (bájt-aláírás) egyeznie kell vele;
 *  - SVG, HTML, PHP és minden futtatható tiltott;
 *  - a raszterképeket a getimagesize() is ellenőrzi;
 *  - a fájlnév véletlen utótagot kap, a felhasználó nem írhat felül meglévő fájlt;
 *  - a public/uploads mappában a szkriptfuttatás tiltott (.htaccess, Nginx minta).
 */
final class MediaLibrary
{
    /** kiterjesztés => [MIME, fajta] */
    public const TYPES = [
        'jpg' => ['image/jpeg', 'image'], 'jpeg' => ['image/jpeg', 'image'], 'png' => ['image/png', 'image'],
        'gif' => ['image/gif', 'image'], 'webp' => ['image/webp', 'image'], 'avif' => ['image/avif', 'image'],
        'pdf' => ['application/pdf', 'pdf'],
        'mp4' => ['video/mp4', 'video'], 'webm' => ['video/webm', 'video'], 'mp3' => ['audio/mpeg', 'audio'],
        'zip' => ['application/zip', 'file'], 'txt' => ['text/plain', 'text'], 'csv' => ['text/csv', 'text'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'file'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'file'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'file'],
    ];
    public const MAX_BYTES = 20 * 1024 * 1024;

    public function __construct(private readonly Connection $db, private readonly string $publicDir) {}

    // ------------------------------------------------------------------ mappák

    /** @return list<array{id:int,parent_id:?int,name:string}> */
    public function folders(): array
    {
        return array_map(static fn(array $f) => ['id' => (int)$f['id'], 'parent_id' => $f['parent_id'] === null ? null : (int)$f['parent_id'], 'name' => (string)$f['name']],
            $this->db->all('SELECT id, parent_id, name FROM media_folders ORDER BY name'));
    }

    public function createFolder(string $name, ?int $parentId): int
    {
        $name = self::cleanName($name);
        if ($name === '') throw new MediaException('Adj nevet a mappának.');
        if ($parentId !== null) $this->requireFolder($parentId);
        $this->db->run('INSERT INTO media_folders (parent_id, name, created_at) VALUES (?, ?, ?)', [$parentId, $name, time()]);
        return $this->db->lastInsertId();
    }

    public function renameFolder(int $id, string $name): void
    {
        $this->requireFolder($id);
        $name = self::cleanName($name);
        if ($name === '') throw new MediaException('Adj nevet a mappának.');
        $this->db->run('UPDATE media_folders SET name = ? WHERE id = ?', [$name, $id]);
    }

    public function moveFolder(int $id, ?int $parentId): void
    {
        $this->requireFolder($id);
        // körkörös áthelyezés tiltása (mappa nem kerülhet önmagába vagy a saját almappájába)
        for ($p = $parentId; $p !== null; $p = $this->parentOf($p)) {
            if ($p === $id) throw new MediaException('A mappa nem helyezhető át önmagába.');
        }
        $this->db->run('UPDATE media_folders SET parent_id = ? WHERE id = ?', [$parentId, $id]);
    }

    /** Törléskor a mappa tartalma (fájlok, almappák) a szülő mappába kerül, semmi nem vész el. */
    public function deleteFolder(int $id): void
    {
        $parent = $this->parentOf($this->requireFolder($id));
        $this->db->transaction(function (Connection $db) use ($id, $parent): void {
            $db->run('UPDATE media SET folder_id = ? WHERE folder_id = ?', [$parent, $id]);
            $db->run('UPDATE media_folders SET parent_id = ? WHERE parent_id = ?', [$parent, $id]);
            $db->run('DELETE FROM media_folders WHERE id = ?', [$id]);
        });
    }

    // ------------------------------------------------------------------ fájlok

    /** @return list<array<string,mixed>> */
    public function files(?int $folderId, string $search = ''): array
    {
        $sql = 'SELECT * FROM media WHERE ' . ($folderId === null ? 'folder_id IS NULL' : 'folder_id = ?');
        $params = $folderId === null ? [] : [$folderId];
        if ($search !== '') {
            // keresés minden mappában
            $sql = 'SELECT * FROM media WHERE original_name LIKE ?';
            $params = ['%' . addcslashes($search, '%_') . '%'];
        }
        return array_map([$this, 'present'], $this->db->all($sql . ' ORDER BY created_at DESC, id DESC LIMIT 1000', $params));
    }

    /** @return array<string,mixed> */
    public function file(int $id): array
    {
        $row = $this->db->one('SELECT * FROM media WHERE id = ?', [$id]);
        if (!$row) throw new MediaException('A fájl nem található.');
        return $this->present($row);
    }

    /**
     * @param array{name:string,type:string,tmp_name:string,error:int,size:int} $upload
     * @return array<string,mixed>
     */
    public function store(array $upload, ?int $folderId, bool $isUploaded = true): array
    {
        if ($upload['error'] !== UPLOAD_ERR_OK) throw new MediaException(self::uploadError($upload['error']));
        if ($isUploaded && !is_uploaded_file($upload['tmp_name'])) throw new MediaException('Érvénytelen feltöltés.');
        if ($upload['size'] <= 0 || $upload['size'] > self::MAX_BYTES) throw new MediaException('A fájl túl nagy (legfeljebb 20 MB).');
        if ($folderId !== null) $this->requireFolder($folderId);

        $original = self::cleanName(basename(str_replace('\\', '/', $upload['name'])));
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        if (!isset(self::TYPES[$ext])) {
            throw new MediaException('Ez a fájltípus nem tölthető fel. Engedélyezett: ' . implode(', ', array_keys(self::TYPES)) . '.');
        }
        if (!self::contentMatches($upload['tmp_name'], $ext)) {
            throw new MediaException('A fájl tartalma nem egyezik a kiterjesztésével (.' . $ext . ').');
        }
        [$mime, $kind] = self::TYPES[$ext];
        $w = $h = null;
        if ($kind === 'image' && $ext !== 'avif') {
            $info = @getimagesize($upload['tmp_name']);
            if (!$info || $info[0] < 1 || $info[1] < 1) throw new MediaException('A kép sérült vagy nem olvasható.');
            [$w, $h] = [$info[0], $info[1]];
        }

        $rel = 'uploads/' . date('Y/m');
        $dir = $this->publicDir . '/' . $rel;
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) throw new MediaException('A feltöltési mappa nem hozható létre (jogosultság?).');
        $base = ContentRepository::slugify(pathinfo($original, PATHINFO_FILENAME));
        $file = substr($base, 0, 80) . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        $target = $dir . '/' . $file;
        $ok = $isUploaded ? move_uploaded_file($upload['tmp_name'], $target) : copy($upload['tmp_name'], $target);
        if (!$ok) throw new MediaException('A fájl mentése nem sikerült.');
        @chmod($target, 0644);

        $this->db->run(
            'INSERT INTO media (filename, original_name, mime, size, width, height, alt, created_at, folder_id, path) VALUES (?,?,?,?,?,?,?,?,?,?)',
            [$file, $original, $mime, $upload['size'], $w, $h, '', time(), $folderId, $rel . '/' . $file],
        );
        return $this->file($this->db->lastInsertId());
    }

    public function updateFile(int $id, ?string $name, ?string $alt, bool $setFolder = false, ?int $folderId = null): void
    {
        $this->file($id);
        if ($name !== null) {
            $name = self::cleanName($name);
            if ($name === '') throw new MediaException('A név nem lehet üres.');
            $this->db->run('UPDATE media SET original_name = ? WHERE id = ?', [$name, $id]);
        }
        if ($alt !== null) $this->db->run('UPDATE media SET alt = ? WHERE id = ?', [mb_substr(trim($alt), 0, 255), $id]);
        if ($setFolder) {
            if ($folderId !== null) $this->requireFolder($folderId);
            $this->db->run('UPDATE media SET folder_id = ? WHERE id = ?', [$folderId, $id]);
        }
    }

    public static function canResize(): bool
    {
        return function_exists('imagecreatetruecolor') && function_exists('imagecopyresampled');
    }

    /** @return list<string> a szerveren elérhető kimeneti formátumok */
    public static function resizeFormats(): array
    {
        if (!self::canResize()) return [];
        $all = ['jpg' => 'imagejpeg', 'png' => 'imagepng', 'webp' => 'imagewebp', 'avif' => 'imageavif'];
        return array_keys(array_filter($all, 'function_exists'));
    }

    /**
     * Kézi átméretezés: az eredetit NEM módosítja, hanem új fájlt készít ugyanabba a mappába.
     * @return array<string,mixed> az új fájl
     */
    public function resize(int $id, int $width, string $format, int $quality = 82): array
    {
        $f = $this->file($id);
        [$tmp, $format] = $this->renderResized($f, $width, $format, $quality);
        $name = pathinfo((string)$f['name'], PATHINFO_FILENAME) . "-{$width}w.{$format}";
        try {
            $new = $this->store(['name' => $name, 'type' => '', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => (int)filesize($tmp)], $f['folder_id'], false);
            if ($f['alt'] !== '') { $this->updateFile($new['id'], null, (string)$f['alt']); $new['alt'] = $f['alt']; }
            return $new;
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * Automatikus átméretezés (csak ha a beállításokban be van kapcsolva): ha a kép szélesebb
     * a megadottnál, a feltöltött fájlt kicseréli a kisebb változatra (formátum változatlan).
     * @return array<string,mixed>
     */
    public function shrinkInPlace(int $id, int $maxWidth): array
    {
        $f = $this->file($id);
        if ($f['kind'] !== 'image' || !self::canResize() || !in_array($f['ext'], ['jpg', 'jpeg', 'png', 'webp'], true)
            || (int)$f['width'] <= $maxWidth) {
            return $f;
        }
        [$tmp] = $this->renderResized($f, $maxWidth, 'original', 85);
        $path = $this->publicDir . '/' . ltrim((string)$f['url'], '/');
        if (!rename($tmp, $path) && !(copy($tmp, $path) && @unlink($tmp))) { @unlink($tmp); return $f; }
        @chmod($path, 0644);
        $info = @getimagesize($path);
        $this->db->run('UPDATE media SET size = ?, width = ?, height = ? WHERE id = ?', [(int)filesize($path), $info[0] ?? null, $info[1] ?? null, $id]);
        return $this->file($id);
    }

    /** @param array<string,mixed> $f @return array{0:string,1:string} [ideiglenes fájl, formátum] */
    private function renderResized(array $f, int $width, string $format, int $quality): array
    {
        if (!self::canResize()) throw new MediaException('Az átméretezéshez a PHP GD kiterjesztése szükséges (pl. sudo apt install php-gd).');
        if ($f['kind'] !== 'image' || !in_array($f['ext'], ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) throw new MediaException('Csak JPG, PNG, GIF és WebP kép méretezhető át.');
        $format = $format === 'original' ? ($f['ext'] === 'jpeg' ? 'jpg' : $f['ext']) : $format;
        if ($format === 'gif') $format = 'png';
        if (!in_array($format, self::resizeFormats(), true)) throw new MediaException('Ez a kimeneti formátum ezen a szerveren nem érhető el.');
        $srcW = (int)$f['width']; $srcH = (int)$f['height'];
        if ($width < 16 || $width > 8000) throw new MediaException('A szélesség 16 és 8000 képpont között lehet.');
        if ($width > $srcW) throw new MediaException("Nagyítani nem lehet (az eredeti szélesség {$srcW} px).");
        $height = max(1, (int)round($srcH * $width / $srcW));
        $quality = max(30, min(100, $quality));

        $path = $this->publicDir . '/' . ltrim((string)$f['url'], '/');
        $src = match ($f['ext']) {
            'jpg', 'jpeg' => @imagecreatefromjpeg($path), 'png' => @imagecreatefrompng($path),
            'gif' => @imagecreatefromgif($path), 'webp' => @imagecreatefromwebp($path), default => false,
        };
        if (!$src) throw new MediaException('A kép nem olvasható be.');
        $dst = imagecreatetruecolor($width, $height);
        if ($format !== 'jpg') { imagealphablending($dst, false); imagesavealpha($dst, true); imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127)); }
        else imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $width, $height, $srcW, $srcH);

        $tmp = (string)tempnam(sys_get_temp_dir(), 'flowimg');
        $ok = match ($format) {
            'jpg' => imagejpeg($dst, $tmp, $quality), 'png' => imagepng($dst, $tmp, 6),
            'webp' => imagewebp($dst, $tmp, $quality), 'avif' => imageavif($dst, $tmp, $quality),
        };
        if (!$ok) { @unlink($tmp); throw new MediaException('A kép mentése nem sikerült.'); }
        return [$tmp, $format];
    }

    public function deleteFile(int $id): void
    {
        $f = $this->file($id);
        $path = realpath($this->publicDir . '/' . $f['path']);
        $uploads = realpath($this->publicDir . '/uploads');
        // csak az uploads mappán belüli fájl törölhető
        if ($path && $uploads && str_starts_with($path, $uploads . DIRECTORY_SEPARATOR)) @unlink($path);
        $this->db->run('DELETE FROM media WHERE id = ?', [$id]);
    }

    // ------------------------------------------------------------------ segédek

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function present(array $row): array
    {
        $ext = strtolower(pathinfo((string)$row['filename'], PATHINFO_EXTENSION));
        return [
            'id' => (int)$row['id'], 'name' => (string)$row['original_name'], 'url' => '/' . $row['path'],
            'mime' => (string)$row['mime'], 'kind' => self::TYPES[$ext][1] ?? 'file', 'ext' => $ext,
            'size' => (int)$row['size'], 'width' => $row['width'] === null ? null : (int)$row['width'],
            'height' => $row['height'] === null ? null : (int)$row['height'], 'alt' => (string)($row['alt'] ?? ''),
            'folder_id' => $row['folder_id'] === null ? null : (int)$row['folder_id'], 'created_at' => (int)$row['created_at'],
        ];
    }

    private function requireFolder(int $id): int
    {
        if (!$this->db->value('SELECT id FROM media_folders WHERE id = ?', [$id])) throw new MediaException('A mappa nem található.');
        return $id;
    }

    private function parentOf(int $id): ?int
    {
        $p = $this->db->value('SELECT parent_id FROM media_folders WHERE id = ?', [$id]);
        return $p === null ? null : (int)$p;
    }

    private static function cleanName(string $s): string
    {
        $s = preg_replace('/[\x00-\x1F\x7F<>:"\/\\\\|?*]+/u', '', mb_scrub($s, 'UTF-8')) ?? '';
        return mb_substr(trim($s), 0, 120);
    }

    /** Bájt-aláírás ellenőrzés (nem kell hozzá a fileinfo kiterjesztés). */
    public static function contentMatches(string $file, string $ext): bool
    {
        $h = @file_get_contents($file, false, null, 0, 64);
        if ($h === false || $h === '') return false;
        return match ($ext) {
            'jpg', 'jpeg' => str_starts_with($h, "\xFF\xD8\xFF"),
            'png'  => str_starts_with($h, "\x89PNG\r\n\x1A\n"),
            'gif'  => str_starts_with($h, 'GIF87a') || str_starts_with($h, 'GIF89a'),
            'webp' => str_starts_with($h, 'RIFF') && substr($h, 8, 4) === 'WEBP',
            'avif' => substr($h, 4, 4) === 'ftyp' && in_array(substr($h, 8, 4), ['avif', 'avis'], true),
            'pdf'  => str_starts_with($h, '%PDF-'),
            'mp4'  => substr($h, 4, 4) === 'ftyp',
            'webm' => str_starts_with($h, "\x1A\x45\xDF\xA3"),
            'mp3'  => str_starts_with($h, 'ID3') || (ord($h[0]) === 0xFF && (ord($h[1] ?? "\0") & 0xE0) === 0xE0),
            'zip', 'docx', 'xlsx', 'pptx' => str_starts_with($h, "PK\x03\x04"),
            'txt', 'csv' => self::isText($file),
            default => false,
        };
    }

    private static function isText(string $file): bool
    {
        $chunk = (string)@file_get_contents($file, false, null, 0, 65536);
        return !str_contains($chunk, "\0") && mb_check_encoding($chunk, 'UTF-8') && !preg_match('/<\s*(script|html|\?php)/i', $chunk);
    }

    private static function uploadError(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'A fájl nagyobb, mint amit a szerver enged (upload_max_filesize = ' . ini_get('upload_max_filesize') . ').',
            UPLOAD_ERR_PARTIAL => 'A feltöltés megszakadt, próbáld újra.',
            UPLOAD_ERR_NO_FILE => 'Nem választottál fájlt.',
            default => 'A feltöltés nem sikerült (hibakód: ' . $code . ').',
        };
    }
}
