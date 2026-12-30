<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Content\ContentRepository;
use Flow\Content\StaticCache;
use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\Security\Session;
use Flow\Theme\SamplePages;
use Flow\Theme\ThemeManager;

/** Admin → Megjelenés → Témák: választás, saját témák, témaszerkesztő élő előnézettel, export és import. */
final class ThemeController
{
    private ThemeManager $themes;

    public function __construct(private readonly App $app, private readonly string $admin)
    {
        $this->themes = new ThemeManager(new Settings($app->db()), $app->root . '/public');
    }

    public function page(Request $r): Response
    {
        $usage = [];
        try {
            foreach ($this->app->db()->all("SELECT theme, COUNT(*) AS n FROM content WHERE theme IS NOT NULL AND theme <> '' GROUP BY theme") as $row) $usage[(string)$row['theme']] = (int)$row['n'];
        } catch (\Throwable) {}
        return $this->render('admin-themes', [
            'themes' => $this->themes->all(), 'active' => $this->themes->activeId(), 'usage' => $usage,
            'installed' => $this->themes->installedStacks(), 'chromeOn' => $this->parts()->usesTheme(), 'info' => $this->themes->info(),
        ]);
    }

    /**
     * A téma fejléce és lábléce az Elrendezésben (chrome=1: a téma elemei kerülnek a fejlécbe és a láblécbe,
     * chrome=0: az előző saját fejléc és lábléc visszaállítása), illetve az alapadataik (elérhetőségek, gomb).
     */
    public function chrome(Request $r): Response
    {
        if ($r->input('info') === '1') {
            $info = $_POST['ti'] ?? [];
            $this->themes->saveInfo(is_array($info) ? $info : []);
        }
        $msg = 'A fejléc és a lábléc adatai mentve.';
        if ($r->input('chrome') === '1') {
            $this->parts()->apply($this->themes->tokensFor());
            $msg = 'A fejlécbe és a láblécbe a téma saját fejléce és lábléce került; szerkeszthető az Elrendezés oldalon. Az előző változat visszaállítható.';
        } elseif ($r->input('chrome') === '0') {
            $msg = $this->parts()->restore() ? 'Az előző saját fejléc és lábléc visszaállítva. Újabb témaválasztáskor ismét a téma sajátja kerül a helyére.' : 'Nincs visszaállítható előző fejléc és lábléc.';
        }
        $this->flush();
        $to = (string)$r->input('back', '') === 'parts' ? $this->admin . '/parts' : $this->admin . '/themes';
        Session::set('flash', ['kind' => 'success', 'msg' => $msg]);
        return Response::redirect($to);
    }

    private function parts(): \Flow\Theme\ThemeParts
    {
        return new \Flow\Theme\ThemeParts($this->app->db(), new Settings($this->app->db()));
    }

    public function edit(Request $r, array $a): Response
    {
        $t = $this->themes->get((string)$a['id']);
        if (!$t) return $this->back('error', 'Nincs ilyen téma.');
        if ($t['preset']) { // beépített téma: a szerkesztés egy másolaton történik
            $id = $this->themes->duplicate($t['id']);
            Session::set('flash', ['kind' => 'success', 'msg' => 'A beépített „' . $t['name'] . '” témáról másolat készült; ezt szerkesztheted.']);
            return Response::redirect($this->admin . '/themes/edit/' . $id);
        }
        return $this->render('admin-theme-edit', [
            'theme' => $t, 'active' => $this->themes->activeId() === $t['id'],
            'fontOptions' => $this->themes->fontOptions(), 'installed' => $this->themes->installedStacks(),
            'defaults' => ThemeManager::defaults(), 'tokens' => ThemeManager::TOKENS, 'stacks' => ThemeManager::STACKS,
            'previewUrl' => $this->admin . '/themes/preview/' . $t['id'],
            'pages' => $this->pages(), 'samples' => SamplePages::list(),
            'presets' => array_map(fn($id) => [$id, ThemeManager::PRESETS[$id][0], $this->themes->get($id)['tokens']], array_keys(ThemeManager::PRESETS)),
            'mediaConfig' => (new MediaController($this->app, $this->admin))->config(),
            'builtinImages' => self::builtinImages($this->app->root . '/public'),
        ]);
    }

    /**
     * Előnézet: a kezdőlap, a megadott oldal (?page=slug) vagy egy beépített mintaoldal (?sample=id) ezzel a témával,
     * a téma bekapcsolása nélkül; a szerkesztő élőben CSS-változókat állít rajta.
     */
    public function preview(Request $r, array $a): Response
    {
        $id = (string)$a['id'];
        if (!$this->themes->exists($id)) return Response::html('Nem található', 404);
        $this->app->themeOverride = $id;
        // fejléc és lábléc: alapból a téma sajátja (?chrome=site: a weboldal szerkesztett fejléce/lábléce)
        // (a bekapcsolt téma előnézetén a weboldal saját, a téma szerint összeállított fejléce látszik)
        $this->app->themeChrome = $r->query('chrome') !== 'site' && ($id !== $this->themes->activeId() || !$this->parts()->usesTheme());
        // a témaszerkesztő még nem mentett elrendezés-értékei (a szerver rajzolja őket)
        foreach (['hdLayout', 'ftLayout', 'profile', 'hero', 'sidebar', 'sbStyle'] as $k) {
            if (is_string($r->query($k)) && in_array($r->query($k), ThemeManager::TOKENS[$k][1], true)) $this->app->themeTokenPatch[$k] = (string)$r->query($k);
        }
        $this->app->withPopups = false; // előnézetben ne ugorjanak fel az ablakok
        $sample = (string)$r->query('sample', '');
        if (SamplePages::exists($sample)) {
            $this->app->themeSample = true;
            $tokens = $this->app->themeTokenPatch + $this->themes->get($id)['tokens'];
            // oldalsávos téma: a tartalmi mintaoldalakon (szolgáltatások, cikk) a téma oldalsávja is látszik
            if (($tokens['sidebar'] ?? 'none') !== 'none' && in_array($sample, ['szolg', 'cikk'], true)) {
                $profile = \Flow\Theme\ThemeProfiles::get((string)$tokens['profile']);
                $this->app->sampleSidebar = ['side' => (string)$tokens['sidebar'], 'style' => (string)($tokens['sbStyle'] ?: 'card'),
                    'blocks' => \Flow\Theme\ThemeLayouts::sidebar($tokens, \Flow\Theme\ThemeChrome::cleanInfo($profile), $profile)];
            }
            $html = $this->app->renderPage(SamplePages::title($sample), SamplePages::blocks($sample, $tokens), '/', 'none', null, '<meta name="robots" content="noindex">');
        } else {
            $repo = new ContentRepository($this->app->db());
            $slug = preg_match('/^[a-z0-9-]{1,120}$/', (string)$r->query('page', '')) ? (string)$r->query('page') : 'kezdolap';
            $item = $repo->findPublished('page', $slug) ?? $repo->findPublished('page', 'kezdolap');
            $blocks = $item ? json_decode((string)$item['blocks'], true, 64) : null;
            $html = $item
                ? $this->app->renderPage((string)$item['title'], is_array($blocks) ? $blocks : [], '/', (string)($item['layout'] ?? ''), null, '', '', (int)$item['id'])
                : $this->app->renderPage(SamplePages::title('nyito'), SamplePages::blocks('nyito', $this->themes->get($id)['tokens']), '/', 'none');
        }
        $resp = Response::html($html);
        $resp->frameSameOrigin = true;
        return $resp->withHeader('Cache-Control', 'no-store');
    }

    /** Téma megtekintése működés közben: mintaoldalakon és a weboldal saját oldalain, bekapcsolás nélkül. */
    public function view(Request $r, array $a): Response
    {
        $t = $this->themes->get((string)$a['id']);
        if (!$t) return $this->back('error', 'Nincs ilyen téma.');
        $page = (string)$r->query('page', '');
        $sample = (string)$r->query('sample', '');
        if (!SamplePages::exists($sample) && !preg_match('/^[a-z0-9-]{1,120}$/', $page)) $sample = 'nyito';
        $q = SamplePages::exists($sample) ? '?sample=' . $sample : '?page=' . $page;
        $chrome = $r->query('chrome') === 'site' ? 'site' : 'theme';
        if ($chrome === 'site') $q .= '&chrome=site';
        return $this->render('admin-theme-view', [
            'theme' => $t, 'themes' => $this->themes->all(), 'active' => $this->themes->activeId(),
            'samples' => SamplePages::list(), 'sample' => SamplePages::exists($sample) ? $sample : '', 'page' => SamplePages::exists($sample) ? '' : $page,
            'pages' => $this->pages(), 'previewUrl' => $this->admin . '/themes/preview/' . $t['id'] . $q, 'chrome' => $chrome,
            'chromeOn' => $this->parts()->usesTheme(),
        ]);
    }

    /** A weboldal közzétett oldalai az előnézet-választóhoz. @return list<array{slug:string,title:string}> */
    private function pages(): array
    {
        return $this->app->db()->all("SELECT slug, title FROM content WHERE type = 'page' AND status = 'published' AND (lang = '' OR lang IS NULL) ORDER BY title LIMIT 200");
    }

    public function save(Request $r, array $a): Response
    {
        $id = (string)$a['id'];
        $t = $this->themes->get($id);
        if (!$t || $t['preset']) return $this->back('error', 'Ez a téma nem szerkeszthető.');
        $tokens = $_POST['t'] ?? [];
        $this->themes->save($id, (string)$r->input('name', ''), is_array($tokens) ? $tokens : []);
        if ($r->input('activate') === '1') { $this->themes->activate($id); $this->parts()->apply($this->themes->tokensFor()); }
        $this->flush();
        Session::set('flash', ['kind' => 'success', 'msg' => $r->input('activate') === '1' ? 'Mentve és bekapcsolva: mostantól ez a weboldal témája.' : 'Téma mentve.']);
        return Response::redirect($this->admin . '/themes/edit/' . $id);
    }

    public function activate(Request $r): Response
    {
        $id = (string)$r->input('id', '');
        if (!$this->themes->exists($id)) return $this->back('error', 'Nincs ilyen téma.');
        $this->themes->activate($id);
        $this->parts()->apply($this->themes->tokensFor());
        $this->flush();
        return $this->back('success', 'Bekapcsolva: „' . $this->themes->get($id)['name'] . '” – a színek, betűk, elemek, a fejléc, a lábléc és a menü is ezt követi minden oldalon (kivéve, ahol egy oldal saját témát kapott). A fejléc és a lábléc az Elrendezés oldalon szerkeszthető.');
    }

    public function duplicate(Request $r): Response
    {
        try {
            $new = $this->themes->duplicate((string)$r->input('id', ''));
        } catch (\Throwable $e) {
            return $this->back('error', $e->getMessage());
        }
        Session::set('flash', ['kind' => 'success', 'msg' => 'Másolat elkészült.']);
        return Response::redirect($this->admin . '/themes/edit/' . $new);
    }

    public function delete(Request $r): Response
    {
        $id = (string)$r->input('id', '');
        try {
            $this->themes->delete($id);
            $this->app->db()->run('UPDATE content SET theme = NULL WHERE theme = ?', [$id]);
        } catch (\Throwable $e) {
            return $this->back('error', $e->getMessage());
        }
        $this->flush();
        return $this->back('success', 'Téma törölve.');
    }

    public function export(Request $r, array $a): Response
    {
        try {
            $data = $this->themes->export((string)$a['id']);
        } catch (\Throwable) {
            return $this->back('error', 'Nincs ilyen téma.');
        }
        $file = 'flowcms-tema-' . (trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $data['name']) ?: 'tema')), '-') ?: 'tema') . '.json';
        return new Response((string)json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $file . '"',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function import(Request $r): Response
    {
        $json = trim((string)$r->input('json', ''));
        $file = $r->files('file')[0] ?? null;
        if ($file && $file['error'] === UPLOAD_ERR_OK && is_uploaded_file($file['tmp_name'])) {
            if ($file['size'] > ThemeManager::MAX_IMPORT) return $this->back('error', 'A fájl túl nagy (legfeljebb 12 MB).');
            $json = (string)file_get_contents($file['tmp_name']);
        }
        if ($json === '') return $this->back('error', 'Válassz egy témafájlt (.json), vagy illeszd be a tartalmát.');
        try {
            $res = $this->themes->import($json);
        } catch (\Throwable $e) {
            return $this->back('error', 'Az importálás nem sikerült: ' . $e->getMessage());
        }
        $msg = 'Importálva: „' . $res['name'] . '”.';
        if ($res['images'] > 0) $msg .= ' ' . $res['images'] . ' kép a médiatárba került (uploads/themes).';
        if ($res['lostImages'] > 0) $msg .= ' ' . $res['lostImages'] . ' kép hibás volt, kimaradt.';
        if ($res['missing']) $msg .= ' Hiányzó betűtípus: ' . implode(', ', $res['missing']) . ' – helyette a rendszer betűje lett beállítva. A Betűtípusok oldalon letöltheted, majd a témában kiválaszthatod.';
        Session::set('flash', ['kind' => $res['missing'] ? 'warning' : 'success', 'msg' => $msg]);
        return Response::redirect($this->admin . '/themes/edit/' . $res['id']);
    }

    /** A beépített témaképek (public/assets/themes, a maszkok nélkül): [[url, név], ...] */
    public static function builtinImages(string $public): array
    {
        $out = [];
        foreach (glob($public . '/assets/themes/*.{svg,png,jpg,webp}', GLOB_BRACE) ?: [] as $f) {
            $b = basename($f);
            if ($b === 'wave.svg') continue;
            $out[] = ['/assets/themes/' . $b, ucfirst(str_replace('-', ' ', pathinfo($b, PATHINFO_FILENAME)))];
        }
        return $out;
    }

    private function flush(): void
    {
        (new StaticCache($this->app->root . '/public/static'))->flush();
    }

    /** @param array<string,mixed> $data */
    private function render(string $tpl, array $data): Response
    {
        $data += ['admin' => $this->admin, 'version' => App::version(), 'flash' => Session::get('flash'), 'user' => ['name' => $this->app->user()?->name]];
        Session::forget('flash');
        return Response::html($this->app->view()->render($tpl, $data));
    }

    private function back(string $kind, string $msg): Response
    {
        Session::set('flash', ['kind' => $kind, 'msg' => $msg]);
        return Response::redirect($this->admin . '/themes');
    }
}
