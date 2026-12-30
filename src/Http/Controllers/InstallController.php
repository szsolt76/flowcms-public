<?php
declare(strict_types=1);

namespace Flow\Http\Controllers;

use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Install\Installer;
use Flow\Security\Password;
use Flow\Security\Session;

/**
 * Telepítő varázsló, 4 lépés:
 *  1. Rendszerkövetelmények  2. Adatbázis  3. Oldal és admin fiók  4. Kész
 * Csak addig érhető el, amíg nincs installed.lock; utána a route nem is létezik.
 */
final class InstallController
{
    private Installer $installer;

    public function __construct(private readonly App $app)
    {
        $this->installer = new Installer($app->root);
    }

    public function show(Request $r, array $args = [], ?string $error = null): Response
    {
        $step = (int)Session::get('install_step', 1);
        $data = (array)Session::get('install_data', []);
        return Response::html($this->app->view()->render('install', [
            'step'     => $step,
            'error'    => $error,
            'checks'   => $this->installer->checkRequirements(),
            'canGo'    => $this->installer->requirementsMet(),
            'drivers'  => $this->installer->availableDrivers(),
            'old'      => $data,
            'url'      => ($r->isSecure() ? 'https://' : 'http://') . preg_replace('#[^a-z0-9.:-]#i', '', (string)$r->header('Host')),
        ]), $error ? 422 : 200);
    }

    public function submit(Request $r): Response
    {
        $step = (int)Session::get('install_step', 1);
        $data = (array)Session::get('install_data', []);

        if ($r->input('back') !== null && $step > 1 && $step < 4) {
            Session::set('install_step', $step - 1);
            return Response::redirect('/install');
        }

        switch ($step) {
            case 1:
                if (!$this->installer->requirementsMet()) {
                    return $this->show($r, [], 'Előbb javítsd a pirossal jelölt hibákat.');
                }
                Session::set('install_step', 2);
                break;

            case 2:
                $driver = (string)$r->input('driver');
                if (!in_array($driver, $this->installer->availableDrivers(), true)) {
                    return $this->show($r, [], 'Válassz adatbázis-típust.');
                }
                $db = $driver === 'sqlite'
                    ? ['driver' => 'sqlite', 'path' => $this->app->root . '/storage/' . $this->safeFile((string)$r->input('sqlite_file', 'flowcms.sqlite'))]
                    : [
                        'driver' => 'mysql',
                        'host' => trim((string)$r->input('host', '127.0.0.1')),
                        'port' => (int)$r->input('port', '3306'),
                        'database' => trim((string)$r->input('database')),
                        'username' => trim((string)$r->input('username')),
                        'password' => (string)$r->input('password'),
                        'charset' => 'utf8mb4',
                    ];
                Session::set('install_data', ['db' => $db] + $data);
                if ($err = $this->installer->testDatabase($db)) {
                    return $this->show($r, [], $err);
                }
                Session::set('install_step', 3);
                break;

            case 3:
                $site = [
                    'site_name'  => trim((string)$r->input('site_name')),
                    'url'        => trim((string)$r->input('url')),
                    'admin_path' => trim((string)$r->input('admin_path', 'admin')),
                    'name'       => trim((string)$r->input('name')),
                    'email'      => trim((string)$r->input('email')),
                    'password'   => (string)$r->input('password'),
                ];
                Session::set('install_data', ['site' => array_diff_key($site, ['password' => 1])] + $data);
                $err = match (true) {
                    $site['site_name'] === '' => 'Add meg az oldal nevét.',
                    !filter_var($site['url'], FILTER_VALIDATE_URL) || !preg_match('#^https?://#', $site['url']) => 'Érvénytelen webcím.',
                    !preg_match('#^[a-z0-9-]{3,40}$#', trim($site['admin_path'], '/')) => 'Az admin útvonal 3–40 karakter lehet (a-z, 0-9, kötőjel).',
                    $site['name'] === '' => 'Add meg a neved.',
                    !filter_var($site['email'], FILTER_VALIDATE_EMAIL) => 'Érvénytelen e-mail cím.',
                    !Password::isStrongEnough($site['password']) => 'A jelszó legalább 12 karakter legyen.',
                    $site['password'] !== (string)$r->input('password_confirm') => 'A két jelszó nem egyezik.',
                    default => null,
                };
                if ($err) return $this->show($r, [], $err);
                if (!isset($data['db'])) {
                    Session::set('install_step', 2);
                    return $this->show($r, [], 'Hiányoznak az adatbázis adatai.');
                }
                try {
                    $this->installer->install($data['db'], $site);
                } catch (\Throwable $e) {
                    error_log('[FlowCMS install] ' . $e);
                    return $this->show($r, [], 'A telepítés nem sikerült: ' . $e->getMessage());
                }
                Session::set('install_step', 4);
                Session::set('install_data', ['admin_path' => '/' . trim($site['admin_path'], '/')]);
                // A 4. lépést már a telepített rendszer nem szolgálja ki, ezért itt rendereljük.
                $html = $this->app->view()->render('install', [
                    'step' => 4, 'error' => null, 'checks' => [], 'canGo' => true, 'drivers' => [],
                    'old' => ['admin_path' => '/' . trim($site['admin_path'], '/')], 'url' => $site['url'],
                ]);
                Session::destroy();
                return Response::html($html);
        }
        return Response::redirect('/install');
    }

    private function safeFile(string $name): string
    {
        $name = preg_replace('#[^a-z0-9_.-]#i', '', basename($name)) ?: 'flowcms.sqlite';
        return str_ends_with($name, '.sqlite') ? $name : $name . '.sqlite';
    }
}
