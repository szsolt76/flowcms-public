<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Media\MediaException;
use Flow\Media\MediaLibrary;
use Flow\Security\Csrf;
use Flow\Security\Session;

/** Médiatár oldal és JSON API (a szerkesztő képválasztója is ezt használja). */
final class MediaController
{
    private MediaLibrary $lib;

    public function __construct(private readonly App $app, private readonly string $admin)
    {
        $this->lib = new MediaLibrary($app->db(), $app->root . '/public');
    }

    public function page(Request $r): Response
    {
        $flash = Session::get('flash');
        Session::forget('flash');
        return Response::html($this->app->view()->render('admin-media', [
            'admin' => $this->admin, 'version' => App::version(), 'flash' => $flash,
            'user' => $this->app->db()->one('SELECT name FROM users WHERE id = ?', [Session::get('user_id')]),
            'config' => $this->config(),
        ]));
    }

    /** A médiatár JS-nek szükséges beállítások. @return array<string,mixed> */
    public function config(): array
    {
        return [
            'api' => $this->admin . '/media/api', 'csrf' => Csrf::token(),
            'maxBytes' => self::maxUpload(),
            // ha a PHP beállítása kisebb, mint a FlowCMS saját korlátja, megmutatjuk, mit kell átállítani
            'limitBy' => self::maxUpload() < MediaLibrary::MAX_BYTES ? 'php' : 'app',
            'phpLimits' => ['upload_max_filesize' => (string)ini_get('upload_max_filesize'), 'post_max_size' => (string)ini_get('post_max_size')],
            'accept' => '.' . implode(',.', array_keys(MediaLibrary::TYPES)),
            'resizeFormats' => MediaLibrary::resizeFormats(),
            'settings' => $this->settings(),
        ];
    }

    /** Médiatár-beállítások. Az automatikus átméretezés alapból KI van kapcsolva. @return array{autoResize:bool,maxWidth:int} */
    private function settings(): array
    {
        $rows = $this->app->db()->all("SELECT name, value FROM settings WHERE name IN ('media_auto_resize', 'media_max_width')");
        $v = array_column($rows, 'value', 'name');
        return ['autoResize' => ($v['media_auto_resize'] ?? '0') === '1', 'maxWidth' => max(320, min(8000, (int)($v['media_max_width'] ?? 1920)))];
    }

    public function saveSettings(Request $r): Response
    {
        $auto = $r->input('autoResize') === '1' ? '1' : '0';
        $max = (string)max(320, min(8000, (int)$r->input('maxWidth', '1920')));
        if ($auto === '1' && !MediaLibrary::canResize()) {
            return Response::json(['ok' => false, 'error' => 'Az automatikus átméretezéshez a PHP GD kiterjesztése szükséges (sudo apt install php-gd).'], 422);
        }
        foreach (['media_auto_resize' => $auto, 'media_max_width' => $max] as $k => $v) {
            $this->app->db()->run('DELETE FROM settings WHERE name = ?', [$k]);
            $this->app->db()->run('INSERT INTO settings (name, value) VALUES (?, ?)', [$k, $v]);
        }
        return Response::json(['ok' => true, 'settings' => $this->settings()]);
    }

    public function list(Request $r): Response
    {
        $folder = $this->folderParam($r->query('folder'));
        return Response::json([
            'folders' => $this->lib->folders(),
            'files' => $this->lib->files($folder, trim((string)$r->query('q', ''))),
        ]);
    }

    public function upload(Request $r): Response
    {
        $folder = $this->folderParam($r->input('folder'));
        $done = []; $errors = [];
        $settings = $this->settings();
        foreach ($r->files('files') as $f) {
            try {
                $item = $this->lib->store($f, $folder);
                if ($settings['autoResize']) $item = $this->lib->shrinkInPlace((int)$item['id'], $settings['maxWidth']);
                $done[] = $item;
            } catch (MediaException $e) {
                $errors[] = $f['name'] . ': ' . $e->getMessage();
            }
        }
        if (!$done && !$errors) $errors[] = 'Nem érkezett fájl. Lehet, hogy túl nagy (post_max_size = ' . ini_get('post_max_size') . ').';
        return Response::json(['files' => $done, 'errors' => $errors], $done ? 200 : 422);
    }

    public function action(Request $r, array $a): Response
    {
        try {
            $id = (int)($a['id'] ?? 0);
            $result = match ($a['action']) {
                'folder-create' => ['id' => $this->lib->createFolder((string)$r->input('name'), $this->folderParam($r->input('parent')))],
                'folder-rename' => $this->lib->renameFolder($id, (string)$r->input('name')),
                'folder-move'   => $this->lib->moveFolder($id, $this->folderParam($r->input('parent'))),
                'folder-delete' => $this->lib->deleteFolder($id),
                'file-update'   => $this->lib->updateFile($id, $r->input('name'), $r->input('alt'), $r->input('folder') !== null, $this->folderParam($r->input('folder'))),
                'file-delete'   => $this->lib->deleteFile($id),
                'file-resize'   => $this->lib->resize($id, (int)$r->input('width'), (string)$r->input('format', 'original'), (int)$r->input('quality', '82')),
                default => throw new MediaException('Ismeretlen művelet.'),
            };
            return Response::json(['ok' => true, 'result' => $result]);
        } catch (MediaException $e) {
            return Response::json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    private function folderParam(?string $v): ?int
    {
        return ($v === null || $v === '' || $v === 'root') ? null : (int)$v;
    }

    /** A ténylegesen feltölthető legnagyobb fájlméret: a FlowCMS és a PHP korlátai közül a legkisebb. */
    public static function maxUpload(): int
    {
        return min(MediaLibrary::MAX_BYTES, self::iniBytes((string)ini_get('upload_max_filesize')), self::iniBytes((string)ini_get('post_max_size')));
    }

    public static function iniBytes(string $v): int
    {
        $n = (int)$v;
        return match (strtolower(substr(trim($v), -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n ?: PHP_INT_MAX };
    }
}
