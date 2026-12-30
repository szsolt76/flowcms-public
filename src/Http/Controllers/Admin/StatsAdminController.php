<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\Security\Session;
use Flow\Stats\Stats;

/** Admin → Statisztika: látogatottság időszakonként, népszerű oldalak, hivatkozók, eszközök. */
final class StatsAdminController
{
    public const RANGES = [7 => '7 nap', 30 => '30 nap', 90 => '90 nap', 365 => '1 év'];

    public function __construct(private readonly App $app, private readonly string $admin) {}

    public function page(Request $r): Response
    {
        $days = (int)$r->query('d', '30');
        if (!isset(self::RANGES[$days])) $days = 30;
        $stats = new Stats($this->app->db(), new Settings($this->app->db()));
        if (random_int(1, 20) === 1) $stats->prune();
        $data = [
            'admin' => $this->admin,
            'user' => ['name' => $this->app->user()?->name],
            'flash' => Session::get('flash'),
            'version' => App::version(),
            'report' => $stats->report($days),
            'totals' => $stats->counters(),
            'offsets' => $stats->offsets(),
            'ranges' => self::RANGES,
        ];
        Session::forget('flash');
        return Response::html($this->app->view()->render('admin-stats', $data));
    }

    public function settings(Request $r): Response
    {
        (new Stats($this->app->db(), new Settings($this->app->db())))->setOffsets((int)$r->input('offset_views', '0'), (int)$r->input('offset_visitors', '0'));
        Session::set('flash', ['kind' => 'success', 'msg' => 'Kezdőértékek mentve.']);
        return Response::redirect($this->admin . '/stats');
    }
}
