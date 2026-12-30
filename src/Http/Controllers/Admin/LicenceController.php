<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Core\App;
use Flow\Core\Pro;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\Licence\Licence;
use Flow\Security\Session;
use Flow\Update\ProInstaller;
use Flow\Update\UpdateException;

/** Admin → Beállítások → Licenc: a licenckulcs megadása, állapota, eltávolítása. */
final class LicenceController
{
    private Licence $licence;

    public function __construct(private readonly App $app, private readonly string $admin)
    {
        $this->licence = Licence::current() ?? new Licence(new Settings($app->db()), Licence::requestHost());
    }

    public function page(Request $r): Response
    {
        $l = $this->licence;
        $data = [
            'lic' => $l,
            'state' => $l->state(),
            'host' => Licence::requestHost(),
            'admin' => $this->admin,
            'user' => ['name' => $this->app->user()?->name],
            'flash' => Session::get('flash'),
            'version' => App::version(),
            'pro' => Pro::info(),
            'proOutdated' => Pro::outdated(),
            'proProblems' => $this->installer()->preflight(),
            'proMax' => (string)ini_get('upload_max_filesize'),
        ];
        Session::forget('flash');
        return Response::html($this->app->view()->render('admin-licence', $data));
    }

    public function save(Request $r): Response
    {
        $res = $this->licence->save((string)$r->input('key', ''));
        return $this->back($res['ok'] ? 'success' : 'error', $res['msg']);
    }

    /** A feltöltött Pro csomag telepítése vagy frissítése (csak a kiadott, változatlan csomag; lásd ProInstaller). */
    public function installPro(Request $r): Response
    {
        $f = $r->files('package')[0] ?? null;
        if ($f === null || $f['error'] === UPLOAD_ERR_NO_FILE) return $this->back('error', 'Válaszd ki a Pro csomagot (flowcms-pro-….zip).');
        if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) return $this->back('error', 'A fájl nagyobb a szerver feltöltési korlátjánál (upload_max_filesize).');
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) return $this->back('error', 'A feltöltés nem sikerült, próbáld újra.');
        try {
            $had = Pro::info() !== null;
            $v = $this->installer()->install($f['tmp_name']);
            return $this->back('success', $had ? "A Pro kiegészítő frissült: {$v}." : "A Pro kiegészítő telepítve ({$v}). A webáruház, az időpontfoglaló és a tudásbázis a menüben van.");
        } catch (UpdateException $e) {
            return $this->back('error', $e->getMessage());
        } catch (\Throwable $t) {
            error_log('[FlowCMS pro] ' . $t);
            return $this->back('error', 'A telepítés váratlan hibával leállt; a részletek a PHP hibanaplóban vannak.');
        }
    }

    private function installer(): ProInstaller
    {
        return new ProInstaller($this->app->root, new Settings($this->app->db()), $this->licence);
    }

    public function remove(Request $r): Response
    {
        $this->licence->remove();
        return $this->back('success', 'A licenckulcs eltávolítva – a FlowCMS ingyenes módban fut.');
    }

    private function back(string $kind, string $msg): Response
    {
        // a licenchez kötött nyilvános részek (pl. tudásbázis) a gyorsítótárban is frissüljenek
        (new \Flow\Content\StaticCache($this->app->root . '/public/static'))->flush();
        Session::set('flash', ['kind' => $kind, 'msg' => $msg]);
        return Response::redirect($this->admin . '/licence');
    }
}
