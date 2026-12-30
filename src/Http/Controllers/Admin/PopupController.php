<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Content\PartRepository;
use Flow\Content\Popups;
use Flow\Content\Scheduler;
use Flow\Content\StaticCache;
use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\Security\Session;

/** Megjelenés → Felugró ablakok: lista, létrehozás, be-/kikapcsolás, másolat. A szerkesztés a sablonrészek élő szerkesztőjében. */
final class PopupController
{
    private Popups $popups;

    public function __construct(private readonly App $app, private readonly string $admin)
    {
        $this->popups = new Popups($app->db());
    }

    public function index(Request $r): Response
    {
        $tz = Scheduler::timezone(new Settings($this->app->db()));
        $titles = array_column($this->app->db()->all("SELECT id, title FROM content WHERE type IN ('page', 'post')"), 'title', 'id');
        $list = array_map(static fn($p) => $p + ['status' => Popups::status($p, $tz)], $this->popups->all());
        $data = ['popups' => $list, 'tz' => $tz, 'titles' => $titles, 'admin' => $this->admin,
            'user' => $this->app->db()->one('SELECT name FROM users WHERE id = ?', [Session::get('user_id')]),
            'flash' => Session::get('flash'), 'version' => App::version()];
        Session::forget('flash');
        return Response::html($this->app->view()->render('admin-popups', $data));
    }

    public function create(Request $r): Response
    {
        try {
            $id = (new PartRepository($this->app->db()))->createPopup((string)$r->input('name', ''));
            return Response::redirect($this->admin . '/parts/edit/' . $id);
        } catch (\RuntimeException $e) {
            Session::set('flash', ['kind' => 'error', 'msg' => $e->getMessage()]);
            return Response::redirect($this->admin . '/popups');
        }
    }

    public function toggle(Request $r): Response
    {
        $on = (string)$r->input('on', '0') === '1';
        if ($this->popups->setOn((int)$r->input('id', '0'), $on)) {
            $this->flush();
            Session::set('flash', ['kind' => 'success', 'msg' => $on ? 'Felugró ablak bekapcsolva.' : 'Felugró ablak kikapcsolva.']);
        }
        return Response::redirect($this->admin . '/popups');
    }

    public function duplicate(Request $r): Response
    {
        $id = $this->popups->duplicate((int)$r->input('id', '0'));
        if ($id !== null) Session::set('flash', ['kind' => 'success', 'msg' => 'Másolat elkészült (kikapcsolva). Szerkeszd, majd kapcsold be.']);
        return Response::redirect($this->admin . '/popups');
    }

    public function delete(Request $r): Response
    {
        $repo = new PartRepository($this->app->db());
        $part = $repo->find((int)$r->input('id', '0'));
        if ($part && $part['kind'] === 'popup' && $repo->deleteSidebar($part['id'])) {
            $this->flush();
            Session::set('flash', ['kind' => 'success', 'msg' => 'Felugró ablak törölve.']);
        }
        return Response::redirect($this->admin . '/popups');
    }

    private function flush(): void
    {
        (new StaticCache($this->app->root . '/public/static'))->flush();
    }
}
