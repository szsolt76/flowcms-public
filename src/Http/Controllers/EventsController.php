<?php
declare(strict_types=1);

namespace Flow\Http\Controllers;

use Flow\Content\BlockRenderer;
use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Events\CalendarBlock;
use Flow\Events\EventRepository;
use Flow\Events\Ics;

/** Nyilvános esemény-végpontok: a naptár egy hónapja (lapozáshoz) és egy esemény .ics fájlja. Nincs munkamenet. */
final class EventsController
{
    public function __construct(private readonly App $app) {}

    public function month(Request $r): Response
    {
        $ym = (string)$r->query('m', '');
        if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $ym, $m) || (int)$m[1] < 1970 || (int)$m[1] > 2200) return Response::json(['error' => 'hibás hónap'], 400);
        \Flow\I18n\Languages::setCurrent((string)$r->query('lang', ''));
        $block = new CalendarBlock(new BlockRenderer(), $this->app->db());
        try {
            $html = $block->month($ym, mb_substr((string)$r->query('cat', ''), 0, 80), $r->query('ws', '') === 'sun' ? 'sun' : 'mon', $r->query('add', '') === '1');
        } catch (\PDOException) {
            return Response::json(['error' => 'nem elérhető'], 503);
        }
        return Response::json(['html' => $html, 'label' => $block->monthLabel($ym)])->withHeader('Cache-Control', 'public, max-age=300');
    }

    public function ics(Request $r, array $a): Response
    {
        try {
            $e = (new EventRepository($this->app->db()))->find((int)$a['id']);
        } catch (\PDOException) {
            $e = null;
        }
        if (!$e || $e['status'] !== 'published') return Response::html('Nem található', 404);
        $host = (string)parse_url((string)($this->app->config()["app"]["url"] ?? ''), PHP_URL_HOST);
        $name = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower((string)iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string)$e['title']))), '-') ?: 'esemeny';
        return (new Response(Ics::export($e, $host, date_default_timezone_get()), 200, ['Content-Type' => 'text/calendar; charset=utf-8']))
            ->withHeader('Content-Disposition', 'attachment; filename="' . $name . '.ics"')
            ->withHeader('Cache-Control', 'public, max-age=600');
    }
}
