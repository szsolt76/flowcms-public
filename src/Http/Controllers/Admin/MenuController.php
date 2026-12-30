<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Content\StaticCache;
use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\Fonts\FontManager;
use Flow\Menu\MenuManager;
use Flow\Security\Session;

/** Menüszerkesztő: tetszőleges számú menü, saját stílussal, élő előnézettel. */
final class MenuController
{
    private MenuManager $menus;

    public function __construct(private readonly App $app, private readonly string $admin)
    {
        $this->menus = new MenuManager($app->db());
    }

    public function page(Request $r): Response
    {
        $list = $this->menus->all();
        $current = null;
        $wanted = (int)$r->query('menu', '0');
        foreach ($list as $m) if ($m['id'] === $wanted) $current = $this->menus->find($wanted);
        if ($current === null && $list) $current = $this->menus->find($list[0]['id']);

        $flash = Session::get('flash');
        Session::forget('flash');
        $content = [];
        $multi = \Flow\I18n\Languages::enabled();
        foreach ($this->app->db()->all('SELECT id, type, slug, title, status' . ($multi ? ', lang, tgroup' : '') . " FROM content ORDER BY type, CASE WHEN slug = 'kezdolap' THEN 0 ELSE 1 END, title") as $c) {
            $content[] = [
                'id' => (int)$c['id'], 'type' => (string)$c['type'],
                'title' => (string)$c['title'] . ($multi ? ' [' . strtoupper(\Flow\I18n\Languages::code((string)$c['lang'])) . ']' : ''),
                'published' => $c['status'] === 'published', 'url' => \Flow\I18n\Languages::url($c),
            ];
        }
        $settings = new Settings($this->app->db());
        $fonts = new FontManager($settings, $this->app->root . '/public');
        return Response::html($this->app->view()->render('admin-menus', [
            'admin' => $this->admin, 'version' => App::version(), 'flash' => $flash,
            'user' => $this->app->db()->one('SELECT name FROM users WHERE id = ?', [Session::get('user_id')]),
            'menus' => $list,
            'current' => $current,
            'locations' => MenuManager::LOCATIONS,
            'siteName' => $settings->get('site_name', 'FlowCMS'),
            'config' => $current === null ? null : [
                'id' => $current['id'], 'items' => $current['items'], 'style' => $current['style'], 'content' => $content,
                'fonts' => $fonts->options(),
                'categories' => array_merge([['0', 'Minden kategória']], array_map(static fn($c) => [(string)$c[0], (string)$c[1]], (new \Flow\Content\CategoryRepository($this->app->db()))->options())), 'vars' => MenuManager::STYLE_VARS,
                'themeStyle' => \Flow\Theme\ThemeManager::menuStyle((new \Flow\Theme\ThemeManager($settings))->tokensFor()), 'themesUrl' => $this->admin . '/themes',
                'maxDepth' => MenuManager::MAX_DEPTH, 'maxItems' => MenuManager::MAX_ITEMS,
                'icons' => array_map(static fn($i) => [$i[0], $i[1]], \Flow\Content\Icons::forEditor()),
                'megaParts' => (new \Flow\Content\PartRepository($this->app->db()))->megaOptions(),
                'partsUrl' => $this->admin . '/parts',
            ],
        ]));
    }

    public function create(Request $r): Response
    {
        try {
            $id = $this->menus->create((string)$r->input('name', ''));
            $this->flash('success', 'Menü létrehozva. Adj hozzá menüpontokat, állítsd be a stílusát és a helyét.');
            return Response::redirect($this->admin . '/menus?menu=' . $id);
        } catch (\RuntimeException $e) {
            $this->flash('error', $e->getMessage());
            return Response::redirect($this->admin . '/menus');
        }
    }

    public function save(Request $r): Response
    {
        $id = (int)$r->input('id', '0');
        if ($this->menus->find($id) === null) return Response::html('Nem található', 404);
        try {
            $items = json_decode((string)$r->input('items', '[]'), true, 16, JSON_THROW_ON_ERROR);
            $style = json_decode((string)$r->input('style', '{}'), true, 4, JSON_THROW_ON_ERROR);
            $lang = \Flow\I18n\Languages::enabled() ? \Flow\I18n\Languages::norm((string)$r->input('lang', '')) : null;
            $this->menus->update($id, (string)$r->input('name', ''), (string)$r->input('location', ''), $items, $style, $lang);
            $this->flushCache();
            $this->flash('success', 'Menü mentve.');
        } catch (\JsonException) {
            $this->flash('error', 'Hibás menüadat, a mentés nem sikerült.');
        }
        return Response::redirect($this->admin . '/menus?menu=' . $id);
    }

    public function delete(Request $r): Response
    {
        $menu = $this->menus->find((int)$r->input('id', '0'));
        if ($menu) {
            $this->menus->delete($menu['id']);
            $this->flushCache();
            $this->flash('success', '„' . $menu['name'] . '” törölve. Az ezt használó Menü blokkok üresen maradnak.');
        }
        return Response::redirect($this->admin . '/menus');
    }

    /** A szerkesztő-vászon Menü blokkjához: a menü HTML-je és a színváltozói. */
    public function render(Request $r, array $a): Response
    {
        $id = (int)$a['id'];
        $menu = match (true) { $id === -1 => $this->menus->forLocation('header'), $id === -2 => $this->menus->forLocation('footer'), default => $this->menus->find($id) };
        if (!$menu) return Response::json(['html' => '', 'vars' => []]);
        $themes = new \Flow\Theme\ThemeManager(new Settings($this->app->db()));
        $theme = (string)$r->query('theme', '');
        MenuManager::$theme = \Flow\Theme\ThemeManager::menuStyle($themes->tokensFor($theme !== '' ? $theme : null));
        [$html] = $this->menus->render($menu);
        $vars = [];
        foreach (MenuManager::STYLE_VARS as $key => $var) {
            if ($menu['style'][$key] !== '') foreach (explode(' ', $var) as $v) $vars[$v] = $menu['style'][$key];
        }
        return Response::json(['html' => $html, 'vars' => $vars, 'name' => $menu['name']]);
    }

    /** A szerkesztő Menü blokkjának választólistája. @return list<array{0:int,1:string}> */
    public function options(): array
    {
        return array_merge(
            [[-1, 'A fejléc helyre állított menü'], [-2, 'A lábléc helyre állított menü']],
            array_map(static fn($m) => [$m['id'], $m['name']], $this->menus->all()),
        );
    }

    private function flash(string $kind, string $msg): void
    {
        Session::set('flash', ['kind' => $kind, 'msg' => $msg]);
    }

    private function flushCache(): void
    {
        (new StaticCache($this->app->root . '/public/static'))->flush();
    }
}
