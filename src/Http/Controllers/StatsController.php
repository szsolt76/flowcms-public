<?php
declare(strict_types=1);

namespace Flow\Http\Controllers;

use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\Stats\Stats;

/** Nyilvános mérőpont: a statikus (gyorsítótárazott) oldalakról a theme.js küldi. */
final class StatsController
{
    public function __construct(private readonly App $app) {}

    public function beacon(Request $r): Response
    {
        // csak saját oldalról, JSON-ként (más oldalról a böngésző CORS-előkérése ezt eleve megakadályozza)
        $host = (string)($r->header('Host') ?? '');
        $origin = (string)($r->header('Origin') ?? '');
        if ($origin !== '' && strtolower((string)parse_url($origin, PHP_URL_HOST)) !== strtolower(explode(':', $host)[0])) {
            return Response::json(['ok' => false], 403);
        }
        if (!str_starts_with((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) return Response::json(['ok' => false], 415);
        $raw = (string)file_get_contents('php://input', false, null, 0, 4096);
        $in = json_decode($raw, true);
        if (!is_array($in)) return Response::json(['ok' => false], 400);
        $stats = new Stats($this->app->db(), new Settings($this->app->db()));
        $path = (string)($in['p'] ?? '');
        $ua = substr((string)($r->header('User-Agent') ?? ''), 0, 500);
        $prefetch = in_array(strtolower((string)($r->header('Sec-Purpose') ?? $r->header('Purpose') ?? '')), ['prefetch', 'prerender'], true);
        if (!$prefetch && empty($in['n'])) {
            $stats->hit($path, $r->ip(), $ua, (string)($in['r'] ?? ''), $host);
        }
        $out = empty($in['c']) ? ['ok' => true] : ['ok' => true] + $stats->counters($path);
        $this->backupWhenDue();
        return Response::json($out)->withHeader('Cache-Control', 'no-store');
    }

    /**
     * Cron nélküli tárhelyen az esedékes ütemezett mentést egy látogatás indítja el: a válasz
     * elküldése UTÁN fut (a látogató nem vár rá); a futás idejét a mentés előtt léptetjük.
     */
    private function backupWhenDue(): void
    {
        $m = \Flow\Http\Controllers\Admin\BackupController::manager($this->app);
        $o = $m->options();
        if ($o['freq'] === 'off' || $o['next'] === 0 || $o['next'] > time()) return;
        $root = $this->app->root;
        register_shutdown_function(static function () use ($m, $root): void {
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            ignore_user_abort(true);
            try { $m->runIfDue(new \Flow\Security\Secrets($root)); } catch (\Throwable) { /* az eredmény a mentés oldalán látszik */ }
        });
    }

    /** Süti-hozzájárulás naplózása (a consent.js küldi döntéskor). */
    public function consent(Request $r): Response
    {
        $host = (string)($r->header('Host') ?? '');
        $origin = (string)($r->header('Origin') ?? '');
        if ($origin !== '' && strtolower((string)parse_url($origin, PHP_URL_HOST)) !== strtolower(explode(':', $host)[0])) {
            return Response::json(['ok' => false], 403);
        }
        if (!str_starts_with((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) return Response::json(['ok' => false], 415);
        $in = json_decode((string)file_get_contents('php://input', false, null, 0, 2048), true);
        if (!is_array($in)) return Response::json(['ok' => false], 400);
        $ok = (new \Flow\Consent\ConsentLog($this->app->db()))->add((string)($in['id'] ?? ''), (int)($in['v'] ?? 1), (string)($in['a'] ?? ''),
            array_map('strval', is_array($in['c'] ?? null) ? $in['c'] : []), (string)($in['p'] ?? '/'));
        return Response::json(['ok' => $ok])->withHeader('Cache-Control', 'no-store');
    }
}
