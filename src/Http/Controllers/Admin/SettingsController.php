<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Content\StaticCache;
use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\Security\Session;

/** Webhely-beállítások: oldal neve, lábléc. */
final class SettingsController
{
    public function __construct(private readonly App $app, private readonly string $admin) {}

    public function page(Request $r): Response
    {
        $s = new Settings($this->app->db());
        $flash = Session::get('flash');
        Session::forget('flash');
        return Response::html($this->app->view()->render('admin-settings', [
            'admin' => $this->admin, 'version' => App::version(), 'flash' => $flash,
            'user' => $this->app->db()->one('SELECT name FROM users WHERE id = ?', [Session::get('user_id')]),
            'siteName' => $s->get('site_name', 'FlowCMS'),
            'timezone' => \Flow\Content\Scheduler::timezone($s),
            'timezones' => \DateTimeZone::listIdentifiers(),
            'footerEnabled' => $s->get('footer_enabled', '1') === '1',
            'footerText' => $s->get('footer_text', '© {ev} {oldal}'),
        ]));
    }

    public function save(Request $r): Response
    {
        $s = new Settings($this->app->db());
        $name = mb_substr(trim((string)$r->input('site_name')), 0, 120);
        if ($name === '') {
            Session::set('flash', ['kind' => 'error', 'msg' => 'Az oldal neve nem lehet üres.']);
            return Response::redirect($this->admin . '/settings');
        }
        $s->set('site_name', $name);
        $tz = (string)$r->input('timezone', '');
        if (in_array($tz, \DateTimeZone::listIdentifiers(), true)) $s->set('timezone', $tz);
        (new StaticCache($this->app->root . '/public/static'))->flush();
        Session::set('flash', ['kind' => 'success', 'msg' => 'Beállítások mentve.']);
        return Response::redirect($this->admin . '/settings');
    }
}
