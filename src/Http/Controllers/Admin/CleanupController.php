<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\Maintenance\Cleanup;
use Flow\Maintenance\FactoryReset;
use Flow\Security\Password;
use Flow\Security\Secrets;
use Flow\Security\Session;

/** Admin → Beállítások → Tisztítás: előzmények, űrlap-bejegyzések, naplók törlése, tömörítés (csak adminisztrátor). */
final class CleanupController
{
    private Cleanup $cleanup;

    public function __construct(private readonly App $app, private readonly string $admin)
    {
        $this->cleanup = new Cleanup($app->db(), new Settings($app->db()));
    }

    public function page(Request $r): Response
    {
        $data = [
            'ov' => $this->cleanup->overview(),
            'reset' => (new FactoryReset($this->app->db(), $this->app->root))->overview(),
            'siteName' => (new Settings($this->app->db()))->get('site_name', ''),
            'o' => $this->cleanup->options(),
            'zip' => class_exists(\ZipArchive::class),
            'admin' => $this->admin,
            'user' => ['name' => $this->app->user()?->name],
            'flash' => Session::get('flash'),
            'version' => App::version(),
        ];
        Session::forget('flash');
        return Response::html($this->app->view()->render('admin-cleanup', $data));
    }

    public function run(Request $r): Response
    {
        $what = (string)$r->input('what', '');
        $days = static fn(string $k) => array_key_exists((int)$r->input($k, '0'), Cleanup::DAYS) ? (int)$r->input($k, '0') : 0;
        $note = '';
        if ($r->input('backup') === '1') {
            $res = BackupController::manager($this->app)->run(new Secrets($this->app->root), false, 'takarítás előtti');
            if (!$res['ok']) return $this->back('error', 'A takarítás elmaradt, mert a mentés nem sikerült: ' . $res['msg']);
            $note = ' Előtte mentés készült (Biztonsági mentés oldal).';
        }
        $c = $this->cleanup;
        switch ($what) {
            case 'revisions':
                $mode = (string)$r->input('mode', 'keep');
                $n = $mode === 'keep' ? max(1, min(100, (int)$r->input('keep', '5'))) : ($mode === 'older' ? max(1, $days('days')) : 0);
                if ($mode === 'older' && $days('days') === 0) $mode = 'all';
                $count = $c->pruneRevisions(in_array($mode, ['all', 'keep', 'older'], true) ? $mode : 'keep', $n);
                $msg = $count . ' előzmény törölve.';
                break;
            case 'entries':
                $count = $c->deleteEntries((int)$r->input('form', '0'), $days('days'), $r->input('onlyRead') === '1');
                $msg = $count . ' űrlap-bejegyzés törölve.';
                break;
            case 'visits':
                $count = $c->deleteVisits($days('days'));
                $msg = $count . ' látogatási sor törölve.';
                break;
            case 'consent':
                $count = $c->deleteConsent($days('days'));
                $msg = $count . ' hozzájárulási naplósor törölve.';
                break;
            case 'junk':
                $count = $c->deleteJunk();
                $msg = $count . ' lejárt technikai sor törölve.';
                break;
            case 'optimize':
                [$before, $after] = $c->optimize();
                $msg = $before !== null && $after !== null
                    ? 'Adatbázis tömörítve: ' . self::size($before) . ' → ' . self::size($after) . '.'
                    : 'Adatbázis tömörítve.';
                break;
            default:
                return $this->back('error', 'Ismeretlen művelet.');
        }
        return $this->back('success', $msg . $note);
    }

    public function save(Request $r): Response
    {
        $pick = static fn(string $k, array $allowed) => array_key_exists((int)$r->input($k, '0'), $allowed) ? (int)$r->input($k, '0') : 0;
        $this->cleanup->saveOptions([
            'keepRevisions' => $pick('keepRevisions', Cleanup::KEEP),
            'formsDays' => $pick('formsDays', Cleanup::AUTO_DAYS),
            'statsDays' => $pick('statsDays', Cleanup::AUTO_DAYS),
            'consentDays' => $pick('consentDays', Cleanup::AUTO_DAYS),
            'last' => 0,
        ]);
        return $this->back('success', 'Automatikus takarítás beállítva.');
    }

    /**
     * Gyári visszaállítás: csak adminisztrátornak, a megerősítő szó begépelésével és a saját jelszóval,
     * és csak akkor, ha előtte elkészült a teljes biztonsági mentés (adatbázis, médiatár, betűtípusok, config).
     */
    public function factoryReset(Request $r): Response
    {
        $user = $this->app->user();
        if (!$user) return $this->back('error', 'Jelentkezz be újra.');
        $phrase = mb_strtoupper(trim((string)$r->input('phrase', '')));
        if ($phrase !== FactoryReset::PHRASE) return $this->back('error', 'A gyári visszaállítás elmaradt: a megerősítéshez pontosan ezt kell beírnod: ' . FactoryReset::PHRASE);
        $hash = (string)$this->app->db()->value('SELECT password_hash FROM users WHERE id = ?', [$user->id]);
        if ($hash === '' || !Password::verify((string)$r->input('password', ''), $hash)) return $this->back('error', 'A gyári visszaállítás elmaradt: hibás jelszó.');
        if (!class_exists(\ZipArchive::class)) return $this->back('error', 'A gyári visszaállítás elmaradt: a szerveren nincs ZIP támogatás, ezért előtte nem készülhet mentés.');

        $bm = BackupController::manager($this->app);
        $res = $bm->run(new Secrets($this->app->root), false, 'gyári visszaállítás előtti', false, ['db' => true, 'uploads' => true, 'fonts' => true, 'config' => true]);
        if (!$res['ok']) return $this->back('error', 'A gyári visszaállítás elmaradt, mert a mentés nem sikerült: ' . $res['msg']);

        @set_time_limit(0);
        try {
            (new FactoryReset($this->app->db(), $this->app->root))->run($user->id, ['keepName' => $r->input('keepName') === '1']);
        } catch (\Throwable $e) {
            return $this->back('error', 'A gyári visszaállítás nem sikerült: ' . $e->getMessage() . ' A teljes mentés megvan: ' . $res['file'] . ' (Biztonsági mentés → Visszaállítás).');
        }
        Session::regenerate();
        Session::set('flash', ['kind' => 'success', 'msg' => 'Gyári visszaállítás kész: a weboldal olyan, mint egy friss telepítés után. Előtte teljes mentés készült: '
            . $res['file'] . ' – innen bármikor visszaállíthatod.']);
        return Response::redirect($this->admin . '/backup');
    }

    public static function size(int $b): string
    {
        foreach (['B', 'KB', 'MB', 'GB'] as $u) {
            if ($b < 1024 || $u === 'GB') return ($u === 'B' ? (string)$b : number_format($b, 1, ',', ' ')) . ' ' . $u;
            $b /= 1024;
        }
        return '';
    }

    private function back(string $kind, string $msg): Response
    {
        Session::set('flash', ['kind' => $kind, 'msg' => $msg]);
        return Response::redirect($this->admin . '/cleanup');
    }
}
