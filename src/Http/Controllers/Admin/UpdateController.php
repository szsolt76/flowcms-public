<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\Security\Session;
use Flow\Update\UpdateException;
use Flow\Update\Updater;

/** Admin → Frissítés: új verzió keresése, egy kattintásos frissítés, mentések és visszaállítás. */
final class UpdateController
{
    private Updater $updater;

    public function __construct(private readonly App $app, private readonly string $admin)
    {
        $this->updater = new Updater($app->root, new Settings($app->db()), $app->config());
    }

    public function page(Request $r): Response
    {
        $data = [
            'last'      => $this->updater->lastCheck(),
            'current'   => Updater::currentVersion($this->app->root),
            'backups'   => $this->updater->backups(),
            'problems'  => $this->updater->preflight(),
            'git'       => $this->updater->isGitCheckout(),
            'result'    => Session::get('update_result'),
            'admin'     => $this->admin,
            'user'      => $this->app->db()->one('SELECT name FROM users WHERE id = ?', [Session::get('user_id')]),
            'flash'     => Session::get('flash'),
            'version'   => App::version(),
        ];
        Session::forget('flash');
        Session::forget('update_result');
        return Response::html($this->app->view()->render('admin-update', $data));
    }

    public function check(Request $r): Response
    {
        try {
            $c = $this->updater->check();
            $this->flash('success', $c['available'] ? "Új verzió érhető el: {$c['label']}." : 'A FlowCMS naprakész.');
        } catch (UpdateException $e) {
            $this->flash('error', $e->getMessage());
        }
        return Response::redirect($this->admin . '/update');
    }

    public function run(Request $r): Response
    {
        try {
            $res = $this->updater->update();
            Session::set('update_result', $res);
            // a migrációk a következő admin-kéréskor, már az új kóddal futnak le
            $this->flash('success', "Frissítve: {$res['from']} → {$res['to']}. Az esetleges adatbázis-módosítások most lefutottak.");
        } catch (UpdateException $e) {
            $this->flash('error', 'A frissítés nem sikerült: ' . $e->getMessage());
        } catch (\Throwable $t) {
            error_log('[FlowCMS update] ' . $t);
            $this->flash('error', 'A frissítés váratlan hibával leállt; a részletek a PHP hibanaplóban vannak.');
        }
        return Response::redirect($this->admin . '/update');
    }

    public function rollback(Request $r): Response
    {
        try {
            $v = $this->updater->rollback((string)$r->input('id', ''));
            $this->flash('success', "Visszaállítva a(z) {$v} verzió fájljai.");
        } catch (UpdateException $e) {
            $this->flash('error', $e->getMessage());
        }
        return Response::redirect($this->admin . '/update');
    }

    private function flash(string $kind, string $msg): void
    {
        Session::set('flash', ['kind' => $kind, 'msg' => $msg]);
    }
}
