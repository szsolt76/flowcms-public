<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Consent\ConsentLog;
use Flow\Consent\ConsentSettings;
use Flow\Consent\PrivacyTemplate;
use Flow\Content\ContentRepository;
use Flow\Content\StaticCache;
use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\Security\Session;

/** Beállítások → Süti-kezelés: szövegek, kategóriák, megjelenés (élő előnézettel), szkriptek, napló. */
final class ConsentController
{
    public function __construct(private readonly App $app, private readonly string $admin) {}

    public function page(Request $r): Response
    {
        $cfg = (new ConsentSettings(new Settings($this->app->db())))->get();
        $db = $this->app->db();
        $pages = $db->all("SELECT id, title, slug, status FROM content WHERE type = 'page' AND (lang = '' OR lang IS NULL) ORDER BY title");
        $policy = $cfg['policyPage'] > 0 ? (new ContentRepository($db))->find($cfg['policyPage']) : null;
        $data = [
            'cfg' => $cfg,
            'pages' => $pages,
            'policy' => $policy,
            'policyLive' => $policy !== null && ConsentSettings::policyRow($db, (int)$policy['id']) !== null,
            'features' => $this->features(),
            'sampleExists' => $db->value("SELECT id FROM content WHERE type = 'page' AND slug = ?", [PrivacyTemplate::SLUG]),
            'log' => (new ConsentLog($this->app->db()))->summary(30),
            'fonts' => (new \Flow\Fonts\FontManager(new Settings($this->app->db()), $this->app->root . '/public'))->options(),
            'admin' => $this->admin,
            'user' => ['name' => $this->app->user()?->name],
            'flash' => Session::get('flash'),
            'version' => App::version(),
        ];
        Session::forget('flash');
        return Response::html($this->app->view()->render('admin-consent', $data));
    }

    public function save(Request $r): Response
    {
        $in = $_POST['consent'] ?? [];
        $in = is_array($in) ? $in : [];
        $scripts = [];
        foreach ((array)($in['scripts'] ?? []) as $s) if (is_array($s) && trim((string)($s['id'] ?? '')) !== '') $scripts[] = $s;
        $in['scripts'] = $scripts;
        $before = count($scripts);
        (new ConsentSettings(new Settings($this->app->db())))->save($in, $r->input('ask_again') === '1');
        $after = count((new ConsentSettings(new Settings($this->app->db())))->get()['scripts']);
        (new StaticCache($this->app->root . '/public/static'))->flush();
        Session::set('flash', $after < $before
            ? ['kind' => 'error', 'msg' => 'Mentve, de ' . ($before - $after) . ' szkript azonosítója hibás volt, ezért kimaradt.']
            : ['kind' => 'success', 'msg' => 'Mentve – minden oldalon érvényes.']);
        return Response::redirect($this->admin . '/consent');
    }

    /** Minta adatkezelési tájékoztató létrehozása piszkozatként; a süti-ablak linkje erre az oldalra mutat. */
    public function privacyPage(Request $r): Response
    {
        $db = $this->app->db();
        $settings = new ConsentSettings(new Settings($db));
        $cfg = $settings->get();
        $feat = [];
        foreach (['forms', 'members', 'booking', 'stats'] as $k) $feat[$k] = $r->input('f_' . $k) === '1';
        $blocks = PrivacyTemplate::blocks((array)($_POST['co'] ?? []), $cfg, $feat);
        $repo = new ContentRepository($db);
        $id = $repo->save(null, 'page', PrivacyTemplate::SLUG, PrivacyTemplate::TITLE, $blocks, 'draft', $this->app->user()?->id);
        $cfg['policyPage'] = $id;
        $settings->save($cfg);
        (new StaticCache($this->app->root . '/public/static'))->flush();
        Session::set('flash', ['kind' => 'success', 'msg' => 'Elkészült a minta adatkezelési tájékoztató piszkozatként, és a süti-ablak erre hivatkozik. Töltsd ki a [szögletes zárójeles] részeket, majd tedd közzé – addig a link nem jelenik meg.']);
        return Response::redirect($this->admin . '/content/edit/' . $id);
    }

    /** @return array{forms:bool,members:bool,booking:bool,stats:bool} a weboldalon használt funkciók (a mintához) */
    private function features(): array
    {
        $db = $this->app->db();
        $has = static function (callable $fn): bool { try { return (bool)$fn(); } catch (\Throwable) { return false; } };
        return [
            'forms' => $has(fn() => (int)$db->value('SELECT COUNT(*) FROM forms') > 0),
            'members' => $has(fn() => (new \Flow\Members\MemberSettings(new Settings($db), $db))->get()['register']),
            'booking' => $has(fn() => (int)$db->value('SELECT COUNT(*) FROM booking_services') > 0),
            'stats' => true,
        ];
    }

    public function export(Request $r): Response
    {
        return (new Response((new ConsentLog($this->app->db()))->csv(), 200, ['Content-Type' => 'text/csv; charset=utf-8']))
            ->withHeader('Content-Disposition', 'attachment; filename="suti-hozzajarulasok-' . date('Y-m-d') . '.csv"');
    }
}
