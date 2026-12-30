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
        ];
        Session::forget('flash');
        return Response::html($this->app->view()->render('admin-licence', $data));
    }

    public function save(Request $r): Response
    {
        $res = $this->licence->save((string)$r->input('key', ''));
        return $this->back($res['ok'] ? 'success' : 'error', $res['msg']);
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
