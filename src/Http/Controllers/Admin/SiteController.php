<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Content\ContentRepository;
use Flow\Content\SiteStyle;
use Flow\Content\StaticCache;
use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\Security\Session;

/** Megjelenés → Weboldal: szélesség, dobozos elrendezés, háttér és árnyék – élő előnézettel. */
final class SiteController
{
    private SiteStyle $style;

    public function __construct(private readonly App $app, private readonly string $admin)
    {
        $this->style = new SiteStyle(new Settings($app->db()));
    }

    public function edit(Request $r): Response
    {
        $data = [
            'style'       => $this->style->get(),
            'previewUrl'  => $this->admin . '/site/preview',
            'mediaConfig' => (new MediaController($this->app, $this->admin))->config(),
            'admin'       => $this->admin,
            'user'        => $this->app->db()->one('SELECT name FROM users WHERE id = ?', [Session::get('user_id')]),
            'flash'       => Session::get('flash'),
            'version'     => App::version(),
        ];
        Session::forget('flash');
        return Response::html($this->app->view()->render('admin-site', $data));
    }

    /** Előnézet: a kezdőlap (a mentett beállításokkal); a változásokat a szerkesztő élőben, CSS-változókkal mutatja. */
    public function preview(Request $r): Response
    {
        $this->app->withPopups = false; // előnézetben ne ugorjanak fel az ablakok
        $item = (new ContentRepository($this->app->db()))->findPublished('page', 'kezdolap');
        $blocks = $item ? json_decode((string)$item['blocks'], true, 64) : null;
        $html = $item
            ? $this->app->renderPage((string)$item['title'], is_array($blocks) ? $blocks : [], '/', (string)($item['layout'] ?? ''), null, '', '', (int)$item['id'])
            : $this->app->renderPage('Előnézet', null, '/', '', null, '', '<h1>Előnézet</h1><p>Itt jelenik meg az oldalad tartalma.</p>');
        $resp = Response::html($html);
        $resp->frameSameOrigin = true;
        return $resp->withHeader('Cache-Control', 'no-store');
    }

    public function save(Request $r): Response
    {
        $style = $_POST['site'] ?? [];
        $this->style->save(is_array($style) ? $style : []);
        (new StaticCache($this->app->root . '/public/static'))->flush();
        Session::set('flash', ['kind' => 'success', 'msg' => 'Mentve – minden oldalon érvényes.']);
        return Response::redirect($this->admin . '/site');
    }
}
