<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\Security\Session;
use Flow\Users\AdminPrefs;
use Flow\Users\DashboardWidgets;
use Flow\Users\UserRepository;

final class DashboardController
{
    public function __construct(private readonly App $app, private readonly string $admin) {}

    public function index(Request $r): Response
    {
        $me = $this->app->user();
        $db = $this->app->db();
        $layout = $me ? DashboardWidgets::layout($me) : [];
        $types = array_flip(array_column($layout, 'type'));
        $settings = new Settings($db);
        $data = [];
        if (isset($types['update'])) {
            $data['update'] = (new \Flow\Update\Updater($this->app->root, $settings, $this->app->config()))->lastCheck();
            $data['system'] = ['php' => PHP_VERSION, 'db' => $db->driver(), 'upload' => (string)ini_get('upload_max_filesize')];
        }
        if (isset($types['stats'])) {
            $data['stats'] = (new \Flow\Stats\Stats($db, $settings))->report(14);
        }
        if (isset($types['top'])) {
            $data['top'] = array_slice((new \Flow\Stats\Stats($db, $settings))->report(7)['pages'], 0, 6);
        }
        // a szerző csak a saját tartalmait látja a listákban
        $ownOnly = $me && !$me->can('pages.edit', 'posts.edit');
        $typeList = $me ? array_keys(array_filter(['page' => $me->can('pages.edit'), 'post' => $me->can('posts.edit', 'posts.own')])) : [];
        $where = $typeList ? 'type IN (' . implode(',', array_fill(0, count($typeList), '?')) . ')' : '1 = 0';
        $params = $typeList;
        if ($ownOnly) {
            $where .= ' AND author_id = ?';
            $params[] = $me->id;
        }
        if (isset($types['counts'])) {
            $data['counts'] = [
                'pages' => (int)$db->value("SELECT COUNT(*) FROM content WHERE type = 'page'"),
                'posts' => (int)$db->value("SELECT COUNT(*) FROM content WHERE type = 'post'" . ($ownOnly ? ' AND author_id = ?' : ''), $ownOnly ? [$me->id] : []),
                'drafts' => (int)$db->value("SELECT COUNT(*) FROM content WHERE {$where} AND status = 'draft'", $params),
                'media' => (int)$db->value('SELECT COUNT(*) FROM media'),
            ];
        }
        if (isset($types['recent'])) {
            $data['recent'] = $db->all("SELECT id, type, title, status, published_at, updated_at FROM content WHERE {$where} ORDER BY updated_at DESC LIMIT 6", $params);
        }
        if (isset($types['drafts'])) {
            $data['drafts'] = $db->all("SELECT id, type, title, updated_at FROM content WHERE {$where} AND status = 'draft' ORDER BY updated_at DESC LIMIT 6", $params);
        }
        if (isset($types['scheduled'])) {
            $data['scheduled'] = $db->all("SELECT id, type, title, published_at FROM content WHERE {$where} AND status = 'published' AND published_at > ? ORDER BY published_at LIMIT 6", [...$params, time()]);
        }
        if (isset($types['shop'])) {
            $data['shop'] = \Flow\Core\Pro::module()?->shopSummary($db);
        }
        if (isset($types['consent'])) {
            $data['consent'] = (new \Flow\Consent\ConsentLog($db))->summary(30);
        }
        return Response::html($this->app->view()->render('admin-dashboard', [
            'user'    => ['name' => $me?->name],
            'admin'   => $this->admin,
            'version' => App::version(),
            'layout'  => $layout,
            'dash'    => $data,
            'available' => $me ? DashboardWidgets::available($me) : [],
            'customized' => is_array($me?->prefs['dashboard'] ?? null),
            'nonce'   => \Flow\Security\Headers::nonce(),
        ]));
    }

    /** Vezérlőpult elrendezés mentése (JSON a 'layout' mezőben); 'reset' = alaphelyzet. */
    public function saveLayout(Request $r): Response
    {
        $me = $this->app->user();
        if ($me === null) return Response::json(['ok' => false], 401);
        $repo = new UserRepository($this->app->db());
        if ($r->input('reset') === '1') {
            $prefs = $me->prefs;
            unset($prefs['dashboard']);
            $this->app->db()->run('UPDATE users SET prefs = ? WHERE id = ?', [json_encode(AdminPrefs::sanitize($prefs)), $me->id]);
            return Response::json(['ok' => true]);
        }
        $list = json_decode((string)$r->input('layout', '[]'), true);
        if (!is_array($list)) return Response::json(['ok' => false, 'error' => 'Hibás adat.'], 422);
        // csak a felhasználó számára engedélyezett elemek kerülnek be
        $list = array_values(array_filter($list, static fn($w) => is_array($w) && DashboardWidgets::allowed($me, (string)($w['type'] ?? ''))));
        $prefs = $repo->savePrefs($me->id, ['dashboard' => $list]);
        return Response::json(['ok' => true, 'layout' => $prefs['dashboard'] ?? []]);
    }

    /** Színséma váltása (a felső sáv menüjéből vagy a profilból), majd vissza ugyanoda. */
    /** Kedvenc elemek az elemválasztóban (felhasználónként). */
    public function favorites(Request $r): Response
    {
        $me = $this->app->user();
        if ($me === null) return Response::json(['ok' => false], 403);
        $list = json_decode((string)$r->input('favorites', '[]'), true);
        $prefs = (new UserRepository($this->app->db()))->savePrefs($me->id, ['favorites' => is_array($list) ? $list : []]);
        return Response::json(['ok' => true, 'favorites' => $prefs['favorites'] ?? []]);
    }

    public function prefs(Request $r): Response
    {
        $me = $this->app->user();
        if ($me !== null) {
            $scheme = (string)$r->input('scheme', '');
            if (isset(AdminPrefs::SCHEMES[$scheme])) {
                (new UserRepository($this->app->db()))->savePrefs($me->id, ['scheme' => $scheme]);
            }
        }
        $back = (string)$r->input('back', '');
        $ok = $back === $this->admin || (str_starts_with($back, $this->admin . '/') || str_starts_with($back, $this->admin . '?'));
        return Response::redirect($ok && !preg_match('/[\x00-\x1f\\\\]/', $back) ? $back : $this->admin);
    }
}
