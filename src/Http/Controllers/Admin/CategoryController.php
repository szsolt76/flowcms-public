<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Content\CategoryRepository;
use Flow\Content\StaticCache;
use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Security\Session;

/** Admin → Kategóriák: létrehozás, átnevezés, leírás, törlés. */
final class CategoryController
{
    private CategoryRepository $cats;

    public function __construct(private readonly App $app, private readonly string $admin)
    {
        $this->cats = new CategoryRepository($app->db());
    }

    public function index(Request $r): Response
    {
        $data = [
            'categories' => $this->cats->all(),
            'admin'   => $this->admin,
            'user'    => $this->app->db()->one('SELECT name FROM users WHERE id = ?', [Session::get('user_id')]),
            'flash'   => Session::get('flash'),
            'version' => App::version(),
        ];
        Session::forget('flash');
        return Response::html($this->app->view()->render('admin-categories', $data));
    }

    public function create(Request $r): Response
    {
        try {
            $this->cats->create((string)$r->input('name', ''), (string)$r->input('description', ''));
            $this->done('Kategória létrehozva.');
        } catch (\InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
        }
        return Response::redirect($this->admin . '/categories');
    }

    public function save(Request $r): Response
    {
        $id = (int)$r->input('id', '0');
        if ($this->cats->find($id)) {
            try {
                $this->cats->update($id, (string)$r->input('name', ''), (string)$r->input('slug', ''), (string)$r->input('description', ''));
                $this->done('Kategória mentve.');
            } catch (\InvalidArgumentException $e) {
                $this->flash('error', $e->getMessage());
            }
        }
        return Response::redirect($this->admin . '/categories');
    }

    public function delete(Request $r): Response
    {
        $id = (int)$r->input('id', '0');
        if ($c = $this->cats->find($id)) {
            $this->cats->delete($id);
            $this->done('„' . $c['name'] . '” törölve. A tartalmak megmaradtak, csak ebből a kategóriából kerültek ki.');
        }
        return Response::redirect($this->admin . '/categories');
    }

    private function done(string $msg): void
    {
        (new StaticCache($this->app->root . '/public/static'))->flush();
        $this->flash('success', $msg);
    }

    private function flash(string $kind, string $msg): void
    {
        Session::set('flash', ['kind' => $kind, 'msg' => $msg]);
    }
}
