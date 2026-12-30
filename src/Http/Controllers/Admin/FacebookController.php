<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Content\StaticCache;
use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\Security\Secrets;
use Flow\Security\Session;
use Flow\Social\FacebookFeed;

/** Admin → Beállítások → Facebook: Meta alkalmazás, oldalak összekapcsolása, frissítés. */
final class FacebookController
{
    private FacebookFeed $fb;

    public function __construct(private readonly App $app, private readonly string $admin)
    {
        $this->fb = new FacebookFeed(new Settings($app->db()), new Secrets($app->root), $app->root);
    }

    public function index(Request $r): Response
    {
        $cfg = $this->fb->config();
        $cached = [];
        foreach ($cfg['pages'] as $p) $cached[$p['id']] = $this->fb->cached($p['id']);
        $data = [
            'cfg' => $cfg, 'cached' => $cached, 'ttls' => FacebookFeed::TTLS,
            'siteUrl' => rtrim((string)($this->app->config()['app']['url'] ?? ''), '/'),
            'admin' => $this->admin, 'version' => App::version(), 'flash' => Session::get('flash'),
            'user' => $this->app->db()->one('SELECT name FROM users WHERE id = ?', [Session::get('user_id')]),
        ];
        Session::forget('flash');
        return Response::html($this->app->view()->render('admin-facebook', $data));
    }

    public function options(Request $r): Response
    {
        return $this->run(function () use ($r): string {
            $this->fb->saveOptions((string)$r->input('appId', ''), (string)$r->input('appSecret', ''), (string)$r->input('apiVersion', ''), (int)$r->input('ttl', '30'));
            return 'Beállítások mentve.';
        });
    }

    public function connect(Request $r): Response
    {
        return $this->run(function () use ($r): string {
            $names = $this->fb->connectWithUserToken((string)$r->input('userToken', ''));
            $res = $this->fb->refresh(new StaticCache($this->app->root . '/public/static'));
            return 'Összekapcsolva: ' . implode(', ', $names) . '. ' . self::summary($res);
        });
    }

    public function pageToken(Request $r): Response
    {
        return $this->run(function () use ($r): string {
            $name = $this->fb->connectWithPageToken((string)$r->input('pageId', ''), (string)$r->input('pageToken', ''));
            $res = $this->fb->refresh(new StaticCache($this->app->root . '/public/static'));
            return "Összekapcsolva: {$name}. " . self::summary($res);
        });
    }

    public function refresh(Request $r): Response
    {
        return $this->run(function (): string {
            $res = $this->fb->refresh(new StaticCache($this->app->root . '/public/static'));
            $this->fb->cleanupImages();
            return self::summary($res);
        });
    }

    public function disconnect(Request $r): Response
    {
        $this->fb->disconnect((string)$r->input('page', ''));
        (new StaticCache($this->app->root . '/public/static'))->flush();
        Session::set('flash', ['kind' => 'success', 'msg' => 'Kapcsolat bontva. A Facebook feed elemek nem jelennek meg, amíg újra össze nem kapcsolod.']);
        return Response::redirect($this->admin . '/facebook');
    }

    /** @param array<string,string> $res */
    private static function summary(array $res): string
    {
        return $res ? 'Frissítés: ' . implode(' · ', $res) . '.' : '';
    }

    /** @param callable():string $fn */
    private function run(callable $fn): Response
    {
        try {
            $msg = $fn();
            Session::set('flash', ['kind' => str_contains($msg, 'Hiba') ? 'error' : 'success', 'msg' => $msg]);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            Session::set('flash', ['kind' => 'error', 'msg' => $e->getMessage()]);
        }
        return Response::redirect($this->admin . '/facebook');
    }
}
