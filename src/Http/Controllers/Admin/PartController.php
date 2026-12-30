<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Content\BlockSchema;
use Flow\Content\PartRepository;
use Flow\Content\StaticCache;
use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Fonts\FontManager;
use Flow\Core\Settings;
use Flow\Security\Session;

/** Megjelenés: a fejléc, a lábléc és az oldalsávok élő szerkesztése blokkokból. */
final class PartController
{
    private PartRepository $parts;

    public function __construct(private readonly App $app, private readonly string $admin)
    {
        $this->parts = new PartRepository($app->db());
    }

    public function index(Request $r): Response
    {
        \Flow\Theme\ThemeParts::migrate($this->app->db());
        $tp = new \Flow\Theme\ThemeParts($this->app->db(), new \Flow\Core\Settings($this->app->db()));
        return $this->page('admin-parts', ['parts' => array_values(array_filter($this->parts->all(), static fn($p) => $p['kind'] !== 'popup')), 'themeChrome' => $tp->usesTheme(), 'themeBackup' => $tp->hasBackup()]);
    }

    public function edit(Request $r, array $a): Response
    {
        \Flow\Theme\ThemeParts::migrate($this->app->db());
        $part = $this->parts->find((int)$a['id']);
        if (!$part) return Response::html('Nem található', 404);
        $menus = new MenuController($this->app, $this->admin);
        return $this->page('admin-editor', [
            'part'        => $part,
            'item'        => ['id' => $part['id'], 'type' => 'part', 'title' => $part['name'], 'slug' => '', 'status' => 'published',
                              'blocks' => json_encode($part['blocks'], JSON_UNESCAPED_UNICODE)],
            'label'       => ['Megjelenés', $part['name']],
            'revisions'   => [],
            'publicUrl'   => '/',
            'sidebars'    => [],
            'canvasUrl'   => $this->admin . '/parts/canvas/' . $part['id'],
            'translations' => [],
            'popupTz'     => \Flow\Content\Scheduler::timezone(new Settings($this->app->db())),
            'langOptions' => \Flow\I18n\Languages::enabled() ? \Flow\I18n\Languages::all() : [],
            'pageOptions' => in_array($part['kind'], ['sidebar', 'popup'], true) ? $this->app->db()->all("SELECT id, type, title, lang FROM content WHERE type IN ('page', 'post') ORDER BY type, title") : [],
            'mediaConfig' => (new MediaController($this->app, $this->admin))->config(),
            'fontOptions' => (new FontManager(new Settings($this->app->db()), $this->app->root . '/public'))->options(),
            'contentBlocks' => ContentController::contentConfig($this->app, $this->admin),
            'menuBlocks'  => ['menus' => $menus->options(), 'api' => $this->admin . '/menus/api/render', 'siteName' => (new \Flow\Core\Settings($this->app->db()))->get('site_name', 'FlowCMS')],
        ]);
    }

    /** Vászon: a teljes oldal, amelyben csak a szerkesztett rész szerkeszthető (a tartalom helyén minta). */
    public function canvas(Request $r, array $a): Response
    {
        $part = $this->parts->find((int)$a['id']);
        if (!$part) return Response::html('Nem található', 404);
        $sample = '<div class="flow-part-sample"><h1>Az oldalak tartalma</h1><p>Itt jelenik meg az egyes oldalak saját tartalma. Most a(z) <b>'
            . htmlspecialchars($part['name']) . '</b> részt szerkeszted – ez minden oldalon közös.</p></div>';
        \Flow\I18n\Languages::setCurrent($part['lang']);
        $html = $this->app->renderPage($part['name'], null, '/', '', ['kind' => $part['kind'], 'id' => $part['id']],
            ContentController::canvasHead($this->app->root), $sample);
        $resp = Response::html($html);
        $resp->frameSameOrigin = true;
        return $resp;
    }

    public function save(Request $r): Response
    {
        $part = $this->parts->find((int)$r->input('id', '0'));
        if (!$part) return Response::html('Nem található', 404);
        $raw = (string)$r->input('blocks', '[]');
        try {
            if (strlen($raw) > 2_000_000) throw new \JsonException('túl nagy');
            $blocks = BlockSchema::sanitize(json_decode($raw, true, 32, JSON_THROW_ON_ERROR));
        } catch (\JsonException) {
            Session::set('flash', ['kind' => 'error', 'msg' => 'Hibás tartalomformátum, a mentés nem sikerült.']);
            return Response::redirect($this->admin . '/parts/edit/' . $part['id']);
        }
        $style = $_POST['style'] ?? [];
        $this->parts->save($part['id'], (string)$r->input('title', ''), $blocks, is_array($style) ? $style : []);
        (new StaticCache($this->app->root . '/public/static'))->flush();
        Session::set('flash', ['kind' => 'success', 'msg' => 'Mentve – minden oldalon érvényes.']);
        return Response::redirect($this->admin . '/parts/edit/' . $part['id']);
    }

    public function createSidebar(Request $r): Response
    {
        try {
            $id = $this->parts->createSidebar((string)$r->input('name', ''));
            return Response::redirect($this->admin . '/parts/edit/' . $id);
        } catch (\RuntimeException $e) {
            Session::set('flash', ['kind' => 'error', 'msg' => $e->getMessage()]);
            return Response::redirect($this->admin . '/parts');
        }
    }

    public function createMega(Request $r): Response
    {
        try {
            $id = $this->parts->createMega((string)$r->input('name', ''));
            return Response::redirect($this->admin . '/parts/edit/' . $id);
        } catch (\RuntimeException $e) {
            Session::set('flash', ['kind' => 'error', 'msg' => $e->getMessage()]);
            return Response::redirect($this->admin . '/parts');
        }
    }

    /** Fejléc / lábléc nyelvi változata. */
    public function translate(Request $r): Response
    {
        $code = (string)$r->input('lang', '');
        try {
            if (!\Flow\I18n\Languages::enabled() || \Flow\I18n\Languages::norm($code) === '') throw new \InvalidArgumentException('Válassz egy nem alapértelmezett nyelvet.');
            $id = $this->parts->createTranslation((int)$r->input('id', '0'), \Flow\I18n\Languages::norm($code));
            (new StaticCache($this->app->root . '/public/static'))->flush();
            Session::set('flash', ['kind' => 'success', 'msg' => 'Nyelvi változat létrehozva (' . strtoupper($code) . '). Írd át a szövegeit; a nyelv menüjét a Menük oldalon állíthatod be.']);
            return Response::redirect($this->admin . '/parts/edit/' . $id);
        } catch (\InvalidArgumentException $e) {
            Session::set('flash', ['kind' => 'error', 'msg' => $e->getMessage()]);
            return Response::redirect($this->admin . '/parts');
        }
    }

    public function delete(Request $r): Response
    {
        $part = $this->parts->find((int)$r->input('id', '0'));
        if ($part && $this->parts->deleteSidebar($part['id'])) {
            (new StaticCache($this->app->root . '/public/static'))->flush();
            Session::set('flash', ['kind' => 'success', 'msg' => $part['kind'] === 'mega' ? 'Mega menü panel törölve. Az ezt használó menüpontok a szokásos almenüjüket mutatják.' : ($part['kind'] === 'sidebar' ? 'Oldalsáv törölve. Az ezt használó oldalak oldalsáv nélkül jelennek meg.' : 'Nyelvi változat törölve; ezen a nyelven az alap ' . ($part['kind'] === 'header' ? 'fejléc' : 'lábléc') . ' látszik.')]);
        }
        return Response::redirect($this->admin . '/parts');
    }

    /** @param array<string,mixed> $data */
    private function page(string $template, array $data): Response
    {
        $data += [
            'admin'   => $this->admin,
            'user'    => $this->app->db()->one('SELECT name FROM users WHERE id = ?', [Session::get('user_id')]),
            'flash'   => Session::get('flash'),
            'version' => App::version(),
        ];
        Session::forget('flash');
        return Response::html($this->app->view()->render($template, $data));
    }
}
