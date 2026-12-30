<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Backup\BackupException;
use Flow\Backup\BackupManager;
use Flow\Backup\Restorer;
use Flow\Backup\WebDav;
use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\Security\Secrets;
use Flow\Security\Session;

/** Admin → Beállítások → Mentés: kézi és ütemezett biztonsági mentés, helyben és WebDAV-ra. */
final class BackupController
{
    /** Darabolt feltöltés darabmérete: a szokásos 2 MB-os PHP feltöltési korlát alatt marad. */
    public const CHUNK = 1_048_576;
    private BackupManager $backups;
    private Secrets $secrets;

    public function __construct(private readonly App $app, private readonly string $admin)
    {
        $this->backups = self::manager($app);
        $this->secrets = new Secrets($app->root);
    }

    public static function manager(App $app): BackupManager
    {
        return new BackupManager($app->root, $app->db(), new Settings($app->db()), (array)($app->config()['db'] ?? []), self::siteUrl($app));
    }

    public static function siteUrl(App $app): string
    {
        return rtrim((string)($app->config()['app']['url'] ?? ''), '/');
    }

    public function page(Request $r): Response
    {
        $o = $this->backups->options();
        $data = [
            'o' => $o,
            'hasPass' => $o['dav']['pass'] !== '',
            'list' => $this->backups->list(),
            'cronUrl' => self::siteUrl($this->app) . '/_cron/' . $this->backups->cronKey(),
            'chunk' => self::CHUNK,
            'admin' => $this->admin,
            'user' => ['name' => $this->app->user()?->name],
            'flash' => Session::get('flash'),
            'version' => App::version(),
            'nonce' => \Flow\Security\Headers::nonce(),
            'zip' => class_exists(\ZipArchive::class),
        ];
        Session::forget('flash');
        return Response::html($this->app->view()->render('admin-backup', $data));
    }

    public function save(Request $r): Response
    {
        try {
            $this->backups->saveOptions($this->form($r), $this->secrets);
            $this->flash('success', 'Mentési beállítások elmentve.');
        } catch (BackupException $e) {
            $this->flash('error', $e->getMessage());
        }
        return Response::redirect($this->admin . '/backup');
    }

    public function run(Request $r): Response
    {
        $res = $this->backups->run($this->secrets, $r->input('dav') === '1');
        $this->flash($res['ok'] ? 'success' : 'error', $res['msg']);
        return Response::redirect($this->admin . '/backup');
    }

    public function download(Request $r): Response
    {
        $p = $this->backups->path((string)$r->query('f', ''));
        return $p === null ? Response::html('Nem található', 404) : Response::download($p, basename($p), 'application/zip');
    }

    public function delete(Request $r): Response
    {
        try {
            $this->backups->delete((string)$r->input('f', ''));
            $this->flash('success', 'Mentés törölve.');
        } catch (BackupException $e) {
            $this->flash('error', $e->getMessage());
        }
        return Response::redirect($this->admin . '/backup');
    }

    /** WebDAV mappák listázása a tallózóhoz (az űrlap aktuális értékeivel; üres jelszó = a mentett). */
    public function browse(Request $r): Response
    {
        try {
            $dav = $this->davFromForm($r);
            $folder = WebDav::cleanPath((string)$r->input('path', ''));
            if (($new = trim((string)$r->input('mkdir', ''))) !== '') {
                $new = str_replace(['/', '\\'], '', $new);
                if ($new === '' || mb_strlen($new) > 120) throw new BackupException('Érvénytelen mappanév.');
                $dav->mkdir($folder . '/' . $new);
            }
            $dirs = array_map(static fn($d) => ['name' => $d['name'], 'path' => $d['path']], $dav->list($folder));
            return Response::json(['ok' => true, 'path' => $folder, 'dirs' => $dirs, 'secure' => $dav->isSecure()]);
        } catch (BackupException $e) {
            return Response::json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    /** A beállított WebDAV mappában lévő mentések (visszaállításhoz). */
    public function davFiles(Request $r): Response
    {
        try {
            $o = $this->backups->options()['dav'];
            $dav = $this->backups->webdav($this->secrets, $o);
            $files = array_values(array_filter($dav->list($o['folder'], true), static fn($f) => !$f['dir'] && preg_match('/^flowcms-mentes-.*\.zip$/', $f['name'])));
            usort($files, static fn($a, $b) => strcmp($b['name'], $a['name']));
            return Response::json(['ok' => true, 'folder' => $o['folder'] ?: '/', 'files' => array_map(static fn($f) => ['name' => $f['name'], 'size' => $f['size']], $files)]);
        } catch (BackupException $e) {
            return Response::json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    /** Mentés letöltése a WebDAV szerverről ide, majd a visszaállítás oldala. */
    public function davFetch(Request $r): Response
    {
        $name = basename((string)$r->input('name', ''));
        try {
            if (!preg_match('/^flowcms-mentes-[A-Za-z0-9_.-]+\.zip$/', $name)) throw new BackupException('Érvénytelen fájlnév.');
            $o = $this->backups->options()['dav'];
            $tmp = $this->backups->incoming();
            $this->backups->webdav($this->secrets, $o)->download($o['folder'] . '/' . $name, $tmp);
            $file = $this->backups->adopt($tmp, new Restorer($this->app->root, $this->app->db(), new Settings($this->app->db())));
            return Response::redirect($this->admin . '/backup/restore?f=' . rawurlencode($file));
        } catch (BackupException $e) {
            $this->flash('error', $e->getMessage());
            return Response::redirect($this->admin . '/backup');
        }
    }

    /** Darabolt feltöltés (így a szerver 2 MB-os feltöltési korlátja sem akadály). */
    public function upload(Request $r): Response
    {
        $id = (string)$r->input('id', '');
        $index = (int)$r->input('index', '-1');
        $total = (int)$r->input('total', '0');
        $f = $r->files('chunk')[0] ?? null;
        try {
            if (!preg_match('/^[a-f0-9]{32}$/', $id) || $index < 0 || $total < 1 || $index >= $total || $total > 8000) throw new BackupException('Hibás feltöltési kérés.');
            if ($f === null || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || $f['size'] > self::CHUNK) throw new BackupException('A fájldarab nem érkezett meg.');
            $part = $this->backups->partFile($id, $index === 0);
            if ($index > 0 && !is_file($part)) throw new BackupException('A feltöltés megszakadt, kezdd újra.');
            if ((int)filesize($part) !== $index * self::CHUNK) throw new BackupException('A feltöltés sorrendje felborult, kezdd újra.');
            $out = fopen($part, 'ab');
            $in = fopen($f['tmp_name'], 'rb');
            if ($out === false || $in === false) throw new BackupException('A feltöltött fájl nem írható.');
            stream_copy_to_stream($in, $out);
            fclose($in);
            fclose($out);
            if ($index < $total - 1) return Response::json(['ok' => true, 'done' => false]);
            $file = $this->backups->adopt($part, new Restorer($this->app->root, $this->app->db(), new Settings($this->app->db())));
            return Response::json(['ok' => true, 'done' => true, 'next' => $this->admin . '/backup/restore?f=' . rawurlencode($file)]);
        } catch (BackupException $e) {
            if (isset($part) && is_file($part)) @unlink($part);
            return Response::json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    /** Visszaállítás előtti áttekintés. */
    public function restorePage(Request $r): Response
    {
        $name = (string)$r->query('f', '');
        $p = $this->backups->path($name);
        if ($p === null) {
            $this->flash('error', 'A mentés nem található.');
            return Response::redirect($this->admin . '/backup');
        }
        $info = (new Restorer($this->app->root, $this->app->db(), new Settings($this->app->db())))->inspect($p);
        $resp =  Response::html($this->app->view()->render('admin-backup-restore', [
            'name' => $name, 'info' => $info, 'here' => self::siteUrl($this->app),
            'admin' => $this->admin, 'version' => App::version(), 'nonce' => \Flow\Security\Headers::nonce(),
            'user' => ['name' => $this->app->user()?->name], 'flash' => Session::get('flash'),
        ]));
        Session::forget('flash');
        return $resp;
    }

    public function restore(Request $r): Response
    {
        $name = (string)$r->input('f', '');
        $p = $this->backups->path($name);
        $back = $this->admin . '/backup/restore?f=' . rawurlencode($name);
        if ($p === null) {
            $this->flash('error', 'A mentés nem található.');
            return Response::redirect($this->admin . '/backup');
        }
        $db = $r->input('restore_db') === '1';
        $files = $r->input('restore_files') === '1';
        if (!$db && !$files) {
            $this->flash('error', 'Válaszd ki, mit állítsak vissza.');
            return Response::redirect($back);
        }
        // biztonsági háló: a mostani állapotról előbb mentés készül
        $pre = $this->backups->run($this->secrets, false, 'visszaállítás előtti', false);
        if (!$pre['ok']) {
            $this->flash('error', 'A visszaállítás előtti mentés nem sikerült, ezért nem folytattam. ' . $pre['msg']);
            return Response::redirect($back);
        }
        try {
            $stat = (new Restorer($this->app->root, $this->app->db(), new Settings($this->app->db())))->restore($p, [
                'db' => $db, 'files' => $files, 'fromUrl' => (string)$r->input('from_url', ''), 'toUrl' => (string)$r->input('to_url', ''),
            ]);
        } catch (\Throwable $e) {
            $this->flash('error', 'A visszaállítás nem sikerült: ' . $e->getMessage() . ' A korábbi állapot mentése: ' . $pre['file']);
            return Response::redirect($back);
        }
        (new \Flow\Content\StaticCache($this->app->root . '/public/static'))->flush();
        $msg = 'Visszaállítás kész: ' . ($db ? $stat['tables'] . ' tábla, ' . $stat['rows'] . ' sor' : '') . ($db && $files ? ', ' : '')
            . ($files ? $stat['files'] . ' fájl' : '') . '. A korábbi állapot mentése: ' . $pre['file'] . '.';
        if ($db) {
            // a felhasználók is a mentésből jöttek: újra be kell lépni
            Session::regenerate();
            Session::forget('user_id');
            Session::set('login_notice', $msg . ' Lépj be a mentésben szereplő fiókkal.');
            return Response::redirect($this->admin . '/login');
        }
        $this->flash('success', $msg);
        return Response::redirect($this->admin . '/backup');
    }

    private function davFromForm(Request $r): WebDav
    {
        $o = $this->backups->options()['dav'];
        $pass = (string)$r->input('dav_pass', '');
        if ($pass === '') $pass = $this->secrets->decrypt($o['pass']);
        return new WebDav((string)$r->input('dav_address', ''), (int)$r->input('dav_port', '0'), (string)$r->input('dav_user', ''), $pass);
    }

    /** @return array<string,mixed> */
    private function form(Request $r): array
    {
        return [
            'parts' => ['db' => $r->input('part_db') === '1', 'uploads' => $r->input('part_uploads') === '1', 'fonts' => $r->input('part_fonts') === '1', 'config' => $r->input('part_config') === '1'],
            'freq' => $r->input('freq'), 'hour' => $r->input('hour'), 'weekday' => $r->input('weekday'), 'keepLocal' => $r->input('keep_local'),
            'dav' => [
                'enabled' => $r->input('dav_enabled') === '1', 'address' => $r->input('dav_address', ''), 'port' => $r->input('dav_port', '0'),
                'user' => $r->input('dav_user', ''), 'pass' => $r->input('dav_pass', ''), 'clearPass' => $r->input('dav_clear') === '1',
                'folder' => $r->input('dav_folder', ''), 'keep' => $r->input('dav_keep', '14'),
            ],
        ];
    }

    private function flash(string $kind, string $msg): void
    {
        Session::set('flash', ['kind' => $kind, 'msg' => $msg]);
    }
}
