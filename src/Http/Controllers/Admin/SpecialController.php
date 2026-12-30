<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Content\ContentRepository;
use Flow\Content\SpecialPages;
use Flow\Content\StaticCache;
use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\Security\Session;

/** Admin → Megjelenés → Különleges oldalak: 404, karbantartás (be/ki), belépés. */
final class SpecialController
{
    public function __construct(private readonly App $app, private readonly string $admin) {}

    private function special(): SpecialPages
    {
        return new SpecialPages(new Settings($this->app->db()), $this->app->db());
    }

    public function page(Request $r): Response
    {
        $sp = $this->special();
        $pages = $this->app->db()->all("SELECT id, title, slug, status FROM content WHERE type = 'page' AND (lang = '' OR lang IS NULL) ORDER BY title");
        $current = [];
        foreach (array_keys(SpecialPages::ROLES) as $role) $current[$role] = $sp->page($role);
        return $this->render('admin-special', ['cfg' => $sp->get(), 'pages' => $pages, 'current' => $current, 'roles' => SpecialPages::ROLES]);
    }

    public function save(Request $r): Response
    {
        $sp = $this->special();
        $before = $sp->get();
        $ids = array_column($this->app->db()->all("SELECT id FROM content WHERE type = 'page'"), 'id');
        $pick = static fn(string $k) => in_array((int)$r->input($k, '0'), array_map('intval', $ids), true) ? (int)$r->input($k, '0') : 0;
        $cfg = $sp->save([
            'notFound' => $pick('notFound'), 'maintenance' => $pick('maintenance'), 'login' => $pick('login'),
            'maintenanceOn' => $r->input('maintenanceOn') === '1', 'bare' => $r->input('bare') === '1', 'until' => (string)$r->input('until', ''),
        ]);
        (new StaticCache($this->app->root . '/public/static'))->flush();
        $msg = 'Különleges oldalak mentve.';
        if ($cfg['maintenanceOn'] !== $before['maintenanceOn']) {
            $msg = $cfg['maintenanceOn']
                ? 'Karbantartás bekapcsolva: a látogatók most a karbantartási oldalt látják. Te belépve a teljes oldalt látod.'
                : 'Karbantartás kikapcsolva: az oldal újra mindenkinek elérhető.';
        }
        return $this->back('success', $msg);
    }

    /** Új oldal kész sablonból, a szerephez rendelve, majd a szerkesztő. */
    public function create(Request $r): Response
    {
        $role = (string)$r->input('role', '');
        if (!isset(SpecialPages::ROLES[$role])) return $this->back('error', 'Ismeretlen oldaltípus.');
        $sp = $this->special();
        [$title, $slug, $blocks] = SpecialPages::template($role, $sp->get()['until']);
        $blocks = \Flow\Content\BlockSchema::sanitize($blocks);
        // a belépési oldal közzétett (linkelhető), a 404 és a karbantartás piszkozat (csak a szerepében jelenik meg)
        $status = $role === 'login' ? 'published' : 'draft';
        $id = (new ContentRepository($this->app->db()))->save(null, 'page', $slug, $title, $blocks, $status, $this->app->user()?->id, $role === 'login' ? '' : 'none');
        $sp->save([$role => $id]);
        (new StaticCache($this->app->root . '/public/static'))->flush();
        Session::set('flash', ['kind' => 'success', 'msg' => 'Elkészült a(z) „' . $title . '” oldal a mintából. Alakítsd át kedved szerint, majd mentsd.']);
        return Response::redirect($this->admin . '/content/edit/' . $id);
    }

    /** @param array<string,mixed> $data */
    private function render(string $tpl, array $data): Response
    {
        $data += ['admin' => $this->admin, 'version' => App::version(), 'flash' => Session::get('flash'), 'user' => ['name' => $this->app->user()?->name]];
        Session::forget('flash');
        return Response::html($this->app->view()->render($tpl, $data));
    }

    private function back(string $kind, string $msg): Response
    {
        Session::set('flash', ['kind' => $kind, 'msg' => $msg]);
        return Response::redirect($this->admin . '/special');
    }
}
