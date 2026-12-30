<?php
declare(strict_types=1);

namespace Flow\Core;

use Flow\Content\BlockRenderer;
use Flow\Content\ContentRepository;
use Flow\Content\StaticCache;
use Flow\Database\Connection;
use Flow\Http\Controllers\Admin\AuthController;
use Flow\Http\Controllers\Admin\ContentController;
use Flow\Http\Controllers\Admin\FontController;
use Flow\Http\Controllers\Admin\MenuController;
use Flow\Http\Controllers\Admin\PartController;
use Flow\Http\Controllers\Admin\MediaController;
use Flow\Http\Controllers\Admin\SettingsController;
use Flow\Database\Migrator;
use Flow\Http\Controllers\Admin\DashboardController;
use Flow\Http\Controllers\InstallController;
use Flow\Http\Controllers\PageController;
use Flow\Security\Csrf;
use Flow\Security\Headers;
use Flow\Security\Session;

final class App
{
    public static function version(): string
    {
        static $v = null;
        return $v ??= trim((string)@file_get_contents(dirname(__DIR__, 2) . '/VERSION')) ?: 'dev';
    }

    /** @var array<string,mixed> */
    private array $config = [];
    private ?Connection $db = null;

    public function __construct(public readonly string $root) {}

    public function isInstalled(): bool
    {
        return is_file($this->root . '/config/config.php') && is_file($this->root . '/storage/installed.lock');
    }

    /** @return array<string,mixed> */
    public function config(): array
    {
        return $this->config;
    }

    private ?\Flow\Users\CurrentUser $user = null;
    private bool $userLoaded = false;

    /** A munkamenet bejelentkezett (aktív) felhasználója, ha van. */
    public function user(): ?\Flow\Users\CurrentUser
    {
        if (!$this->userLoaded) {
            $this->userLoaded = true;
            $id = Session::get('user_id');
            $this->user = $id !== null ? (new \Flow\Users\UserRepository($this->db()))->current((int)$id) : null;
        }
        return $this->user;
    }

    public function db(): Connection
    {
        return $this->db ??= new Connection($this->config['db']);
    }

    /**
     * Teljes oldal a témával: keret (fejléc, lábléc, oldalsáv – blokkokból) és a tartalom.
     * @param list<array<string,mixed>>|null $blocks a tartalom blokkjai (null: $bodyHtml kerül ki)
     * @param array{kind:string,id?:int}|null $edit szerkesztő-vászonhoz: melyik terület szerkeszthető
     */
    /** Téma felülírása egy kérésre (szerkesztő vászna, témaszerkesztő előnézete); '' = az aktív téma. */
    public ?string $themeOverride = null;
    /** A téma saját fejléce/lábléce erre a kérésre (előnézet): null = a Témák oldal beállítása szerint. */
    public ?bool $themeChrome = null;
    /** Mintaoldal előnézete: a fejléc és a lábléc a téma profiljának minta-adataival (minta-cég, minta-menü). */
    public bool $themeSample = false;
    /** A téma egyes értékeinek felülírása erre a kérésre (a témaszerkesztő nem mentett elrendezése). @var array<string,string> */
    public array $themeTokenPatch = [];
    /** Mintaoldal oldalsávja (a téma oldalsáv-beállítása szerint): ['side' => left|right, 'style' => card|line|plain, 'blocks' => [...]] */
    public ?array $sampleSidebar = null;
    /** Felugró ablakok a renderelt oldalon (a téma- és weboldal-előnézet kikapcsolja). */
    public bool $withPopups = true;
    /** A tartalom (renderelt blokkok) utólagos keretezése erre a kérésre (pl. tudásbázis-cikk: navigáció, tartalomjegyzék). */
    public ?\Closure $bodyFilter = null;
    /** Erre a kérésre szóló további, ellenőrzött értékekből épített CSS. */
    public string $extraCss = '';

    public function renderPage(string $title, ?array $blocks, string $path = '', string $layout = '', ?array $edit = null, string $head = '', string $bodyHtml = '', ?int $contentId = null, bool $bare = false): string
    {
        $renderer = new \Flow\Content\BlockRenderer();
        (new \Flow\Content\ContentBlocks($this->db(), $renderer))->register();
        // a téma még a fejléc/lábléc előtt: a menük a téma menüstílusát kapják (MenuManager::$theme)
        $themes = new \Flow\Theme\ThemeManager(new Settings($this->db()));
        $themeTokens = $themes->tokensFor($this->themeOverride ?? ($contentId !== null ? (new \Flow\Content\ContentRepository($this->db()))->pageTheme($contentId) : null));
        if ($this->themeTokenPatch) $themeTokens = \Flow\Theme\ThemeManager::sanitize($this->themeTokenPatch + $themeTokens);
        \Flow\Menu\MenuManager::$theme = \Flow\Theme\ThemeManager::menuStyle($themeTokens);
        \Flow\Theme\ThemeChrome::$tokens = $themeTokens;
        \Flow\Theme\ThemeChrome::$path = $path;
        if (!$themes->partsMigrated()) \Flow\Theme\ThemeParts::migrate($this->db()); // egyszeri átállás: a téma fejléce/lábléce az Elrendezés részeibe kerül
        $site = new \Flow\Content\SiteLayout($this->db(), $renderer, new \Flow\Menu\MenuManager($this->db()), (new Settings($this->db()))->get('site_name', 'FlowCMS'));
        $site->contentId = $contentId;
        $site->timezone = \Flow\Content\Scheduler::timezone(new Settings($this->db()));
        $renderer->contentId = $contentId;
        $chrome = $site->build($path, $layout, $edit);
        $editKind = (string)($edit['kind'] ?? '');
        if (!$bare && !in_array($editKind, ['header', 'footer', 'mega', 'sidebar', 'popup'], true) && ($this->themeSample || $this->themeChrome === true)) {
            // a téma saját fejléce és lábléce (a téma menüstílusával); mintaoldalon a téma profiljának minta-adataival
            $profile = $this->themeSample ? \Flow\Theme\ThemeProfiles::get((string)$themeTokens['profile']) : null;
            $logo = $profile === null ? \Flow\Theme\ThemeChrome::findLogo((new \Flow\Content\PartRepository($this->db()))->get('header')['blocks'] ?? []) : null;
            $tc = new \Flow\Theme\ThemeChrome($renderer, new \Flow\Menu\MenuManager($this->db()), (new Settings($this->db()))->get('site_name', 'FlowCMS'), $logo);
            $info = $profile !== null ? \Flow\Theme\ThemeChrome::cleanInfo($profile) : $themes->info();
            $chrome['header'] = $tc->header($themeTokens, $info, $profile, $path);
            $chrome['footer'] = $tc->footer($themeTokens, $info, $profile, $path);
        }
        if ($this->sampleSidebar !== null && !$bare) {
            $sb = $this->sampleSidebar;
            $chrome['sidebar'] = '<aside class="site-sidebar site-part part-pad-m part-size-m part-edge-content part-fill-content tl-' . \Flow\Security\Escaper::attr((string)$sb['style']) . '"><div class="part-inner">'
                . $renderer->renderAll($sb['blocks']) . '</div></aside>';
            $chrome['sidebarSide'] = $sb['side'] === 'left' ? 'left' : 'right';
        }
        if ($bare) $chrome = ['header' => '', 'footer' => '', 'sidebar' => '', 'sidebarSide' => ''] + $chrome;
        $body = $chrome['megaCanvas'] ?? ($blocks !== null ? $renderer->renderAll($blocks) : $bodyHtml);
        unset($chrome['megaCanvas']);
        if ($this->bodyFilter !== null && $edit === null) $body = ($this->bodyFilter)($body);
        if ($this->extraCss !== '') $renderer->addStyle($this->extraCss);
        // felugró ablakok a nyilvános oldalon (szerkesztőben, előnézetekben és csupasz oldalon nem)
        if ($edit === null && !$bare && $this->withPopups && !$this->themeSample) {
            $chrome['popups'] = (new \Flow\Content\Popups($this->db()))->render($renderer, $contentId, \Flow\I18n\Languages::htmlLang(), $site->timezone);
        }
        $siteStyle = (new \Flow\Content\SiteStyle(new Settings($this->db())))->get();
        if ($contentId !== null) $siteStyle = \Flow\Content\SiteStyle::withPage($siteStyle, (new \Flow\Content\ContentRepository($this->db()))->pageBg($contentId));
        $renderer->addStyle(\Flow\Content\SiteStyle::css($siteStyle));
        $renderer->addStyle($themes->css($themeTokens));
        $consent = (new \Flow\Consent\ConsentSettings(new Settings($this->db())))->get();
        $consentJson = null;
        if ($consent['enabled'] && $edit === null) {
            $consentJson = json_encode(\Flow\Consent\ConsentSettings::publicConfig(\Flow\Consent\ConsentSettings::withPolicy($consent, $this->db())), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            \Flow\Security\Headers::$extraHosts = \Flow\Consent\ConsentSettings::hosts($consent);
        }
        return $this->view()->render('page', $chrome + [
            'consent' => $consentJson,
            'title' => $title, 'body' => $body, 'styles' => $renderer->styles(), 'head' => $head,
            'bodyClass' => trim(\Flow\Content\SiteStyle::classes($siteStyle) . ' ' . \Flow\Theme\ThemeManager::bodyClasses($themeTokens)),
            'lang' => \Flow\I18n\Languages::htmlLang(),
        ]);
    }

    /** Különleges oldal (404, karbantartás) a szerkesztőben épített tartalommal; null, ha nincs beállítva. */
    public function renderSpecial(string $role, string $path, bool $bare = false): ?string
    {
        $p = (new \Flow\Content\SpecialPages(new Settings($this->db()), $this->db()))->page($role);
        if (!$p) return null;
        $blocks = json_decode((string)$p['blocks'], true, 64);
        $html = $this->renderPage((string)$p['title'], is_array($blocks) ? $blocks : [], $path, 'none', null, '<meta name="robots" content="noindex">', '', (int)$p['id'], $bare);
        return $html;
    }

    /** 404-es válasz: a beállított különleges oldal, vagy egy egyszerű alapértelmezett. */
    public function notFound(string $path, string $default = 'Ez az oldal nem található.'): Response
    {
        $html = $this->renderSpecial('notFound', $path);
        if ($html === null) {
            $html = $this->renderPage('Nem található', null, $path, '', null, '',
                '<h1>404</h1><p>' . htmlspecialchars($default) . '</p><p><a href="' . \Flow\I18n\Languages::homeUrl(\Flow\I18n\Languages::current()) . '">Vissza a kezdőlapra</a></p>');
        }
        return Response::html($html, 404)->withHeader('Cache-Control', 'no-store');
    }

    /** Elem-előnézet az elemválasztóhoz: csak a blokk(ok), a téma stílusaival, fejléc és lábléc nélkül. */
    public function renderBlockPreview(array $blocks): string
    {
        $renderer = new \Flow\Content\BlockRenderer();
        (new \Flow\Content\ContentBlocks($this->db(), $renderer))->register();
        $themes = new \Flow\Theme\ThemeManager(new Settings($this->db()));
        $tokens = $themes->tokensFor();
        \Flow\Menu\MenuManager::$theme = \Flow\Theme\ThemeManager::menuStyle($tokens);
        new \Flow\Content\SiteLayout($this->db(), $renderer, new \Flow\Menu\MenuManager($this->db()), (new Settings($this->db()))->get('site_name', 'FlowCMS'));
        $body = $renderer->renderAll($blocks);
        $renderer->addStyle($themes->css($tokens));
        return $this->view()->render('block-preview', ['body' => $body, 'styles' => $renderer->styles(), 'lang' => \Flow\I18n\Languages::htmlLang()]);
    }

    /** Levélküldő a beállításokkal (Admin → Beállítások → E-mail küldés). */
    public function mailer(): \Flow\Mail\Mailer
    {
        return new \Flow\Mail\Mailer(new Settings($this->db()), new \Flow\Security\Secrets($this->root),
            (string)parse_url((string)($this->config['app']['url'] ?? ''), PHP_URL_HOST));
    }

    public function view(): View
    {
        $theme = basename((string)($this->config['app']['theme'] ?? 'default'));
        return new View($this->root . '/themes/' . $theme, Headers::nonce());
    }

    public function handle(Request $request): Response
    {
        try {
            $response = $this->route($request);
        } catch (\Throwable $t) {
            error_log('[FlowCMS] ' . $t);
            $debug = (bool)($this->config['app']['debug'] ?? false);
            $response = Response::html($debug ? '<pre>' . htmlspecialchars((string)$t) . '</pre>' : '<h1>Hiba történt</h1>', 500);
        }
        return Headers::apply($response, $request->isSecure());
    }

    private function route(Request $request): Response
    {
        $router = new Router();

        if (!$this->isInstalled()) {
            Session::start('flow_install', 3600, $request->isSecure());
            $install = new InstallController($this);
            $router->get('/install', $install->show(...));
            $router->post('/install', $install->submit(...));
            if (!str_starts_with($request->path, '/install')) {
                return Response::redirect('/install', 302);
            }
            return $this->guardCsrf($request) ?? $router->dispatch($request);
        }

        $this->config = require $this->root . '/config/config.php';
        $this->bootSite();
        // licenc: lusta – a kulcs csak akkor töltődik be és ellenőrződik, ha valami rákérdez
        \Flow\Licence\Licence::setCurrent(new \Flow\Licence\Licence(new Settings($this->db()), \Flow\Licence\Licence::requestHost()));
        if (!empty($this->config['app']['debug'])) {
            ini_set('display_errors', '1');
        }
        $admin = '/' . trim((string)($this->config['app']['admin_path'] ?? '/admin'), '/');

        $isAdmin = $request->path === $admin || str_starts_with($request->path, $admin . '/');
        // frissítés közben a látogatók rövid karbantartási oldalt kapnak (az admin felület működik)
        if (!$isAdmin && \Flow\Update\Updater::inMaintenance($this->root)) {
            return Response::html('<!doctype html><html lang="hu"><meta charset="utf-8"><title>Karbantartás</title><h1>Frissítés folyamatban</h1><p>Néhány másodperc, és újra elérhető az oldal.</p></html>', 503)
                ->withHeader('Retry-After', '30');
        }
        if ($isAdmin) {
            $this->migrateIfNeeded();
            $sec = $this->config['security'];
            Session::start((string)$sec['session_name'], (int)$sec['session_lifetime'], $request->isSecure());
            $auth = new AuthController($this, $admin);
            $dash = new DashboardController($this, $admin);
            $router->get($admin . '/login', $auth->showLogin(...));
            $router->post($admin . '/login', $auth->login(...));
            $router->post($admin . '/logout', $auth->logout(...));
            $guard = static fn(callable $h, string ...$perm): \Closure => static fn(Request $r, array $a = []) => $auth->authorize(...$perm) ?? $h($r, $a);
            $editPerms = ['pages.edit', 'posts.edit', 'posts.own', 'docs', 'shop.products'];
            $router->get($admin . '/blocks/preview', $guard(function (Request $r): Response {
                $b = json_decode((string)$r->query('b', ''), true, 16);
                $blocks = \Flow\Content\BlockSchema::sanitize(is_array($b) ? [$b] : []);
                $resp = Response::html($this->renderBlockPreview($blocks));
                $resp->frameSameOrigin = true;
                return $resp->withHeader('Cache-Control', 'private, max-age=300');
            }, ...[...$editPerms, 'appearance']));
            $router->get($admin, fn(Request $r) => $auth->requireUser()
                ?? ($this->user()?->can('dashboard') ? $dash->index($r) : Response::redirect($this->user()?->home($admin) ?? '/')));
            $router->post($admin . '/prefs', $guard(fn($r) => $dash->prefs($r)));
            $router->post($admin . '/prefs/favorites', $guard(fn($r) => $dash->favorites($r)));
            $router->post($admin . '/dashboard/layout', $guard(fn($r) => $dash->saveLayout($r), 'dashboard'));
            $content = fn() => new ContentController($this, $admin);
            $router->get($admin . '/content/{type:page|post|doc}', $guard(fn($r, $a) => $content()->index($r, $a), ...$editPerms));
            $router->get($admin . '/content/{type:page|post|doc}/new', $guard(fn($r, $a) => $content()->create($r, $a), ...$editPerms));
            $router->get($admin . '/content/canvas', $guard(fn($r) => $content()->canvas($r), ...$editPerms));
            $router->get($admin . '/content/api/block', $guard(fn($r) => $content()->blockApi($r), ...$editPerms));
            $router->get($admin . '/content/edit/{id:\d+}', $guard(fn($r, $a) => $content()->edit($r, $a), ...$editPerms));
            $router->post($admin . '/content/save', $guard(fn($r) => $content()->save($r), ...$editPerms));
            $router->post($admin . '/content/translate', $guard(fn($r) => $content()->translate($r), ...$editPerms));
            $router->get($admin . '/content/preview/{id:\d+}', $guard(fn($r, $a) => $content()->preview($r, $a), ...$editPerms));
            $router->post($admin . '/content/duplicate/{id:\d+}', $guard(fn($r, $a) => $content()->duplicate($r, $a), ...$editPerms));
            $router->post($admin . '/content/delete/{id:\d+}', $guard(fn($r, $a) => $content()->delete($r, $a), 'content.delete'));
            $router->post($admin . '/content/restore/{id:\d+}/{rev:\d+}', $guard(fn($r, $a) => $content()->restore($r, $a), ...$editPerms));
            $cats = fn() => new \Flow\Http\Controllers\Admin\CategoryController($this, $admin);
            $forms = fn() => new \Flow\Http\Controllers\Admin\FormController($this, $admin);
            $router->get($admin . '/forms', $guard(fn($r) => $forms()->index($r), 'forms'));
            $router->post($admin . '/forms/create', $guard(fn($r) => $forms()->create($r), 'forms'));
            $router->get($admin . '/forms/edit/{id:\d+}', $guard(fn($r, $a) => $forms()->edit($r, $a), 'forms'));
            $router->post($admin . '/forms/save', $guard(fn($r) => $forms()->save($r), 'forms'));
            $router->post($admin . '/forms/duplicate', $guard(fn($r) => $forms()->duplicate($r), 'forms'));
            $router->post($admin . '/forms/delete', $guard(fn($r) => $forms()->delete($r), 'forms'));
            $router->get($admin . '/forms/entries/{id:\d+}', $guard(fn($r, $a) => $forms()->entries($r, $a), 'forms'));
            $router->get($admin . '/forms/export/{id:\d+}', $guard(fn($r, $a) => $forms()->export($r, $a), 'forms'));
            $router->post($admin . '/forms/entry-delete', $guard(fn($r) => $forms()->deleteEntry($r), 'forms'));
            $router->get($admin . '/mail', $guard(fn($r) => $forms()->mailPage($r), 'settings'));
            $router->post($admin . '/mail', $guard(fn($r) => $forms()->mailSave($r), 'settings'));
            $events = fn() => new \Flow\Http\Controllers\Admin\EventController($this, $admin);
            $router->get($admin . '/events', $guard(fn($r) => $events()->index($r), 'events'));
            $router->get($admin . '/events/new', $guard(fn($r) => $events()->edit($r, []), 'events'));
            $router->get($admin . '/events/edit/{id:\d+}', $guard(fn($r, $a) => $events()->edit($r, $a), 'events'));
            foreach (['save', 'delete', 'duplicate', 'feeds', 'sync'] as $act) {
                $router->post($admin . '/events/' . $act, $guard(fn($r) => $events()->{$act}($r), 'events'));
            }
            // Pro kiegészítő: időpontfoglaló, webáruház, tudásbázis
            Pro::module()?->adminRoutes($this, $router, $admin, $guard);
            $fb = fn() => new \Flow\Http\Controllers\Admin\FacebookController($this, $admin);
            $router->get($admin . '/facebook', $guard(fn($r) => $fb()->index($r), 'settings'));
            foreach (['options', 'connect', 'page-token', 'refresh', 'disconnect'] as $act) {
                $router->post($admin . '/facebook/' . $act, $guard(fn($r) => $fb()->{lcfirst(str_replace('-', '', ucwords($act, '-')))}($r), 'settings'));
            }
            $router->get($admin . '/categories', $guard(fn($r) => $cats()->index($r), 'categories'));
            $router->post($admin . '/categories/create', $guard(fn($r) => $cats()->create($r), 'categories'));
            $router->post($admin . '/categories/save', $guard(fn($r) => $cats()->save($r), 'categories'));
            $router->post($admin . '/categories/delete', $guard(fn($r) => $cats()->delete($r), 'categories'));
            $settings = fn() => new SettingsController($this, $admin);
            $router->get($admin . '/settings', $guard(fn($r) => $settings()->page($r), 'settings'));
            $router->post($admin . '/settings', $guard(fn($r) => $settings()->save($r), 'settings'));
            $langs = fn() => new \Flow\Http\Controllers\Admin\LanguageController($this, $admin);
            $router->get($admin . '/languages', $guard(fn($r) => $langs()->page($r), 'settings'));
            $router->post($admin . '/languages', $guard(fn($r) => $langs()->save($r), 'settings'));
            $mt = fn() => new \Flow\Http\Controllers\Admin\TranslateController($this, $admin);
            $router->post($admin . '/languages/translator', $guard(fn($r) => $mt()->saveSettings($r), 'settings'));
            $router->post($admin . '/content/machine-translate', $guard(fn($r) => $mt()->content($r), ...$editPerms));
            $router->post($admin . '/parts/machine-translate', $guard(fn($r) => $mt()->part($r), 'appearance'));
            $parts = fn() => new PartController($this, $admin);
            $router->get($admin . '/parts', $guard(fn($r) => $parts()->index($r), 'appearance'));
            $router->get($admin . '/parts/edit/{id:\d+}', $guard(fn($r, $a) => $parts()->edit($r, $a), 'appearance'));
            $router->get($admin . '/parts/canvas/{id:\d+}', $guard(fn($r, $a) => $parts()->canvas($r, $a), 'appearance'));
            $router->post($admin . '/parts/save', $guard(fn($r) => $parts()->save($r), 'appearance'));
            $router->post($admin . '/parts/sidebar', $guard(fn($r) => $parts()->createSidebar($r), 'appearance'));
            $router->post($admin . '/parts/mega', $guard(fn($r) => $parts()->createMega($r), 'appearance'));
            $router->post($admin . '/parts/delete', $guard(fn($r) => $parts()->delete($r), 'appearance'));
            $popups = fn() => new \Flow\Http\Controllers\Admin\PopupController($this, $admin);
            $router->get($admin . '/popups', $guard(fn($r) => $popups()->index($r), 'appearance'));
            foreach (['create', 'toggle', 'duplicate', 'delete'] as $act) {
                $router->post($admin . '/popups/' . $act, $guard(fn($r) => $popups()->{$act}($r), 'appearance'));
            }

            $router->post($admin . '/parts/translate', $guard(fn($r) => $parts()->translate($r), 'appearance'));
            $lic = fn() => new \Flow\Http\Controllers\Admin\LicenceController($this, $admin);
            $router->get($admin . '/licence', $guard(fn($r) => $lic()->page($r), 'settings'));
            $router->post($admin . '/licence/save', $guard(fn($r) => $lic()->save($r), 'settings'));
            // PHP-kódot telepít: csak adminisztrátor
            $router->post($admin . '/licence/pro', $guard(fn($r) => $lic()->installPro($r), '*'));
            $router->post($admin . '/licence/remove', $guard(fn($r) => $lic()->remove($r), 'settings'));
            $upd = fn() => new \Flow\Http\Controllers\Admin\UpdateController($this, $admin);
            $router->get($admin . '/update', $guard(fn($r) => $upd()->page($r), 'update'));
            $router->post($admin . '/update/check', $guard(fn($r) => $upd()->check($r), 'update'));
            $router->post($admin . '/update/run', $guard(fn($r) => $upd()->run($r), 'update'));
            $router->post($admin . '/update/rollback', $guard(fn($r) => $upd()->rollback($r), 'update'));
            $site = fn() => new \Flow\Http\Controllers\Admin\SiteController($this, $admin);
            $router->get($admin . '/site', $guard(fn($r) => $site()->edit($r), 'appearance'));
            $router->get($admin . '/site/preview', $guard(fn($r) => $site()->preview($r), 'appearance'));
            $router->post($admin . '/site/save', $guard(fn($r) => $site()->save($r), 'appearance'));
            $themes = fn() => new \Flow\Http\Controllers\Admin\ThemeController($this, $admin);
            $router->get($admin . '/themes', $guard(fn($r) => $themes()->page($r), 'appearance'));
            $router->get($admin . '/themes/edit/{id:[a-z0-9]+}', $guard(fn($r, $a) => $themes()->edit($r, $a), 'appearance'));
            $router->get($admin . '/themes/view/{id:[a-z0-9]+}', $guard(fn($r, $a) => $themes()->view($r, $a), 'appearance'));
            $router->get($admin . '/themes/preview/{id:[a-z0-9]+}', $guard(fn($r, $a) => $themes()->preview($r, $a), 'appearance'));
            $router->get($admin . '/themes/export/{id:[a-z0-9]+}', $guard(fn($r, $a) => $themes()->export($r, $a), 'appearance'));
            $router->post($admin . '/themes/save/{id:[a-z0-9]+}', $guard(fn($r, $a) => $themes()->save($r, $a), 'appearance'));
            $router->post($admin . '/themes/chrome', $guard(fn($r) => $themes()->chrome($r), 'appearance'));
            $router->post($admin . '/themes/activate', $guard(fn($r) => $themes()->activate($r), 'appearance'));
            $router->post($admin . '/themes/duplicate', $guard(fn($r) => $themes()->duplicate($r), 'appearance'));
            $router->post($admin . '/themes/delete', $guard(fn($r) => $themes()->delete($r), 'appearance'));
            $router->post($admin . '/themes/import', $guard(fn($r) => $themes()->import($r), 'appearance'));
            $special = fn() => new \Flow\Http\Controllers\Admin\SpecialController($this, $admin);
            $router->get($admin . '/special', $guard(fn($r) => $special()->page($r), 'appearance'));
            $router->post($admin . '/special', $guard(fn($r) => $special()->save($r), 'appearance'));
            $router->post($admin . '/special/create', $guard(fn($r) => $special()->create($r), 'appearance'));
            $menus = fn() => new MenuController($this, $admin);
            $router->get($admin . '/menus', $guard(fn($r) => $menus()->page($r), 'menus'));
            $router->post($admin . '/menus/create', $guard(fn($r) => $menus()->create($r), 'menus'));
            $router->post($admin . '/menus/save', $guard(fn($r) => $menus()->save($r), 'menus'));
            $router->post($admin . '/menus/delete', $guard(fn($r) => $menus()->delete($r), 'menus'));
            $router->get($admin . '/menus/api/render/{id:-?\d+}', $guard(fn($r, $a) => $menus()->render($r, $a), 'menus', 'appearance', ...$editPerms));
            $fonts = fn() => new FontController($this, $admin);
            $router->get($admin . '/fonts', $guard(fn($r) => $fonts()->page($r), 'fonts'));
            $router->post($admin . '/fonts/install', $guard(fn($r) => $fonts()->install($r), 'fonts'));
            $router->post($admin . '/fonts/remove', $guard(fn($r) => $fonts()->remove($r), 'fonts'));
            $media = fn() => new MediaController($this, $admin);
            $router->get($admin . '/media', $guard(fn($r) => $media()->page($r), 'media'));
            $router->get($admin . '/media/api/list', $guard(fn($r) => $media()->list($r), 'media'));
            $router->post($admin . '/media/api/upload', $guard(fn($r) => $media()->upload($r), 'media'));
            $router->post($admin . '/media/api/settings', $guard(fn($r) => $media()->saveSettings($r), 'media'));
            $router->post($admin . '/media/api/{action:[a-z-]+}', $guard(fn($r, $a) => $media()->action($r, $a), 'media'));
            $router->post($admin . '/media/api/{action:[a-z-]+}/{id:\d+}', $guard(fn($r, $a) => $media()->action($r, $a), 'media'));
            $stats = fn() => new \Flow\Http\Controllers\Admin\StatsAdminController($this, $admin);
            $router->get($admin . '/stats', $guard(fn($r) => $stats()->page($r), 'stats'));
            $router->post($admin . '/stats/settings', $guard(fn($r) => $stats()->settings($r), 'stats'));
            $consent = fn() => new \Flow\Http\Controllers\Admin\ConsentController($this, $admin);
            $bk = fn() => new \Flow\Http\Controllers\Admin\BackupController($this, $admin);
            $clean = fn() => new \Flow\Http\Controllers\Admin\CleanupController($this, $admin);
            $router->get($admin . '/cleanup', $guard(fn($r) => $clean()->page($r), '*'));
            $router->post($admin . '/cleanup/run', $guard(fn($r) => $clean()->run($r), '*'));
            $router->post($admin . '/cleanup/save', $guard(fn($r) => $clean()->save($r), '*'));
            $router->post($admin . '/cleanup/factory-reset', $guard(fn($r) => $clean()->factoryReset($r), '*'));
            $router->get($admin . '/backup', $guard(fn($r) => $bk()->page($r), 'backup'));
            $router->post($admin . '/backup/save', $guard(fn($r) => $bk()->save($r), 'backup'));
            $router->post($admin . '/backup/run', $guard(fn($r) => $bk()->run($r), 'backup'));
            $router->get($admin . '/backup/download', $guard(fn($r) => $bk()->download($r), 'backup'));
            $router->post($admin . '/backup/delete', $guard(fn($r) => $bk()->delete($r), 'backup'));
            $router->post($admin . '/backup/browse', $guard(fn($r) => $bk()->browse($r), 'backup'));
            $router->post($admin . '/backup/dav-files', $guard(fn($r) => $bk()->davFiles($r), 'backup'));
            // visszaállítás / költöztetés: a teljes adatbázist (a felhasználókat is) lecseréli, ezért csak adminnak
            $router->post($admin . '/backup/dav-fetch', $guard(fn($r) => $bk()->davFetch($r), '*'));
            $router->post($admin . '/backup/upload', $guard(fn($r) => $bk()->upload($r), '*'));
            $router->get($admin . '/backup/restore', $guard(fn($r) => $bk()->restorePage($r), '*'));
            $router->post($admin . '/backup/restore', $guard(fn($r) => $bk()->restore($r), '*'));

            $router->get($admin . '/consent', $guard(fn($r) => $consent()->page($r), 'settings'));
            $router->post($admin . '/consent', $guard(fn($r) => $consent()->save($r), 'settings'));
            $router->post($admin . '/consent/privacy-page', $guard(fn($r) => $consent()->privacyPage($r), 'settings'));
            $router->get($admin . '/consent/export', $guard(fn($r) => $consent()->export($r), 'settings'));
            $users = fn() => new \Flow\Http\Controllers\Admin\UserController($this, $admin);
            $router->get($admin . '/profile', $guard(fn($r) => $users()->profile($r)));
            $router->post($admin . '/profile', $guard(fn($r) => $users()->saveProfile($r)));
            $router->get($admin . '/users', $guard(fn($r) => $users()->index($r), 'users'));
            $router->post($admin . '/users/create', $guard(fn($r) => $users()->create($r), 'users'));
            $router->get($admin . '/users/edit/{id:\d+}', $guard(fn($r, $a) => $users()->edit($r, $a), 'users'));
            $router->post($admin . '/users/save', $guard(fn($r) => $users()->save($r), 'users'));
            $router->post($admin . '/users/delete', $guard(fn($r) => $users()->delete($r), 'users'));
            $router->post($admin . '/users/approve', $guard(fn($r) => $users()->approve($r), 'users'));
            $router->get($admin . '/members', $guard(fn($r) => $users()->members($r), 'users'));
            $router->post($admin . '/members', $guard(fn($r) => $users()->saveMembers($r), 'users'));
            // a szerepkörök (jogosultságok) csak adminisztrátornak szerkeszthetők
            $router->get($admin . '/roles', $guard(fn($r) => $users()->roles($r), '*'));
            $router->post($admin . '/roles/create', $guard(fn($r) => $users()->createRole($r), '*'));
            $router->get($admin . '/roles/edit/{id:\d+}', $guard(fn($r, $a) => $users()->editRole($r, $a), '*'));
            $router->post($admin . '/roles/save', $guard(fn($r) => $users()->saveRole($r), '*'));
            $router->post($admin . '/roles/delete', $guard(fn($r) => $users()->deleteRole($r), '*'));
            return ($this->guardCsrf($request) ?? $router->dispatch($request))
                ->withHeader('Cache-Control', 'no-store')
                ->withHeader('X-Robots-Tag', 'noindex, nofollow');
        }

        // Karbantartás mód (Admin → Megjelenés → Különleges oldalak): a látogatók a karbantartási oldalt kapják,
        // a belépett, admin felülethez hozzáférő felhasználók a teljes oldalt (gyorsítótár nélkül).
        $special = (new \Flow\Content\SpecialPages(new Settings($this->db()), $this->db()))->get();
        $maintenance = $special['maintenanceOn'];
        if ($maintenance && !preg_match('#^/(_account/|fiok/|_cron/)#', $request->path)) {
            $sec = $this->config['security'];
            $staff = false;
            if (Session::hasCookie((string)$sec['session_name'], $request->isSecure())) {
                Session::start((string)$sec['session_name'], (int)$sec['session_lifetime'], $request->isSecure());
                $staff = (bool)$this->user()?->can('admin.access');
            }
            $loginPage = $special['login'] ? $this->db()->value('SELECT slug FROM content WHERE id = ?', [$special['login']]) : null;
            $isLogin = $loginPage !== null && trim($request->path, '/') === (string)$loginPage;
            if (!$staff && !$isLogin && $request->method === 'GET') {
                $html = $this->renderSpecial('maintenance', $request->path, $special['bare'])
                    ?? $this->renderPage('Karbantartás', null, $request->path, 'none', null, '<meta name="robots" content="noindex">',
                        '<div class="b-acc-page"><h1>Hamarosan visszajövünk!</h1><p>Az oldal karbantartás miatt rövid ideig nem érhető el.</p></div>', null, true);
                $retry = $special['until'] !== '' ? max(60, (int)strtotime($special['until']) - time()) : 3600;
                return Response::html($html, 503)->withHeader('Retry-After', (string)min($retry, 86400 * 7))->withHeader('Cache-Control', 'no-store');
            }
        }

        // Publikus oldalak: nincs munkamenet, nincs süti → cache-elhető.
        $pages = new PageController(
            $this,
            new ContentRepository($this->db()),
            new BlockRenderer(),
            new StaticCache($this->root . '/public/static', !$maintenance && (bool)($this->config['app']['static_cache'] ?? true)),
        );
        $router->post('/_consent', fn(Request $r) => (new \Flow\Http\Controllers\StatsController($this))->consent($r));
        $router->get('/_cron/{key:[a-f0-9]{32}}', fn(Request $r, array $a) => $this->webCron((string)$a['key']));
        $router->post('/_stat', fn(Request $r) => (new \Flow\Http\Controllers\StatsController($this))->beacon($r));
        // látogatói fiókok (Belépés / Regisztráció elemek): csak ezeken a címeken van munkamenet
        $acc = function () use ($admin): \Flow\Http\Controllers\AccountController {
            $this->migrateIfNeeded();
            return new \Flow\Http\Controllers\AccountController($this, $admin);
        };
        $router->get('/_account/me', fn(Request $r) => $acc()->me($r));
        foreach (['login', 'logout', 'register', 'forgot', 'reset'] as $act) {
            $router->post('/_account/' . $act, fn(Request $r) => $acc()->{$act}($r));
        }
        $router->get('/fiok/megerosites', fn(Request $r) => $acc()->verifyPage($r));
        $router->get('/fiok/uj-jelszo', fn(Request $r) => $acc()->resetPage($r));
        $router->get('/_events', fn(Request $r) => (new \Flow\Http\Controllers\EventsController($this))->month($r));
        $router->get('/_events/{id:\d+}\.ics', fn(Request $r, array $a) => (new \Flow\Http\Controllers\EventsController($this))->ics($r, $a));
        $router->post('/_form/{id:\d+}', fn(Request $r, array $a) => (new \Flow\Http\Controllers\FormSubmitController($this))->submit($r, $a));
        // nyelvi előtag (/en/…): levágjuk, és a kérés nyelve ez lesz
        [$lang, $stripped] = \Flow\I18n\Languages::detect($request->path);
        \Flow\I18n\Languages::setCurrent($lang);
        if ($lang !== '') $request = $request->withPath($stripped);
        // Pro kiegészítő: foglalás, tudásbázis, webáruház (a licencet csak a saját címeiken kérdezi le)
        Pro::module()?->publicRoutes($this, $router, $request, $lang, fn() => new StaticCache($this->root . '/public/static', !$maintenance && (bool)($this->config['app']['static_cache'] ?? true)));
        $router->get('/', $pages->home(...));
        $router->get('/blog/{slug}', $pages->post(...));
        $router->get('/kategoria/{slug:[a-z0-9-]+}', $pages->category(...));
        $search = fn() => new \Flow\Http\Controllers\SearchController($this);
        $router->get('/kereses', fn(Request $r) => $search()->page($r));
        $router->get('/{lang:[a-z]{2}(?:-[a-z]{2})?}/kereses', fn(Request $r, array $a) => $search()->page($r, $a));
        $router->get('/_search', fn(Request $r) => $search()->suggest($r));
        $router->get('/{slug:[a-z0-9-]+(?:/[a-z0-9-]+)*}', $pages->page(...));
        $router->notFound = fn(Request $r) => $this->notFound($r->path);
        return $router->dispatch($request);
    }

    /** Webes cron (pl. cron-job.org) megosztott tárhelyhez: ütemezett mentés, ha esedékes. */
    private function webCron(string $key): Response
    {
        $m = \Flow\Http\Controllers\Admin\BackupController::manager($this);
        if (!hash_equals($m->options()['cronKey'], $key) || $m->options()['cronKey'] === '') return Response::html('Nem található', 404);
        $res = $m->runIfDue(new \Flow\Security\Secrets($this->root));
        try {
            (new \Flow\Events\EventFeeds($this->db(), new Settings($this->db())))->syncIfDue();
            (new \Flow\Social\FacebookFeed(new Settings($this->db()), new \Flow\Security\Secrets($this->root), $this->root))->tickIfDue(new StaticCache($this->root . '/public/static'));
            (new \Flow\Maintenance\Cleanup($this->db(), new Settings($this->db())))->autoIfDue();
        } catch (\Throwable $t) {
            error_log('[FlowCMS] naptár-szinkron: ' . $t->getMessage());
        }
        Pro::module()?->tick($this->db(), $this->root, $this->config);
        return Response::json(['ok' => true, 'backup' => $res === null ? 'nincs esedékes' : $res['msg']])->withHeader('Cache-Control', 'no-store');
    }

    /** Időzóna a beállításokból, és a lejárt időzített közzétételek érvényesítése (gyorsítótár-ürítés). */
    private function bootSite(): void
    {
        try {
            $settings = new Settings($this->db());
            \Flow\I18n\Languages::load($settings, $this->db());
            Pro::module()?->boot($this->db(), $settings);
            date_default_timezone_set(\Flow\Content\Scheduler::timezone($settings));
            (new \Flow\Content\Scheduler($this->db(), $settings))->tick(new StaticCache($this->root . '/public/static'));
            (new StaticCache($this->root . '/public/static'))->flushIfVersionChanged(self::version());
            // Facebook feed: esedékes frissítés (csak a látogatásszámláló jelzésénél, hogy oldalbetöltést ne lassítson)
            if (($_SERVER['REQUEST_URI'] ?? '') === '/_stat') {
                // napi automatikus adatbázis-takarítás (ha be van állítva)
                try { (new \Flow\Maintenance\Cleanup($this->db(), $settings))->autoIfDue(); } catch (\Throwable $t) { error_log('[FlowCMS] takarítás: ' . $t->getMessage()); }
                // Pro kiegészítő: foglalási emlékeztetők, webáruház-teendők (5 percenként, a válasz elküldése után)
                if (Pro::module() !== null) register_shutdown_function(function (): void {
                    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
                    Pro::module()?->tick($this->db(), $this->root, $this->config);
                });
                $fb = new \Flow\Social\FacebookFeed($settings, new \Flow\Security\Secrets($this->root), $this->root);
                if ($fb->isDue()) {
                    $root = $this->root;
                    // a válasz elküldése után (PHP-FPM), hogy a látogató ne várjon a Facebookra
                    register_shutdown_function(static function () use ($fb, $root): void {
                        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
                        try { $fb->tickIfDue(new StaticCache($root . '/public/static')); } catch (\Throwable $t) { error_log('[FlowCMS] Facebook: ' . $t->getMessage()); }
                    });
                }
            }
        } catch (\Throwable $t) {
            error_log('[FlowCMS] ütemező: ' . $t->getMessage());
        }
    }

    /** Frissítés után az új migrációk automatikusan lefutnak (csak az admin felületen, olcsó ellenőrzéssel). */
    public function migrateIfNeeded(): void
    {
        $migrator = new Migrator($this->db(), $this->root . '/migrations');
        if ($migrator->pending()) $migrator->migrate();
    }

    /** Minden POST kérésnél kötelező az érvényes CSRF-token. */
    private function guardCsrf(Request $request): ?Response
    {
        // Ha a kérés nagyobb a PHP post_max_size értékénél, a PHP eldobja a teljes törzset (a CSRF-tokent is):
        // ilyenkor érthető hibát adunk az „érvénytelen űrlap” helyett.
        $len = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        $post = \Flow\Http\Controllers\Admin\MediaController::iniBytes((string)ini_get('post_max_size'));
        if ($request->method === 'POST' && $len > 0 && $len > $post) {
            $msg = 'A feltöltés túl nagy: a szerver legfeljebb ' . ini_get('post_max_size') . ' adatot fogad egy kérésben (PHP post_max_size). A korlát emeléséről a README „Feltöltési méretkorlát” része szól.';
            return str_contains((string)$request->header('Accept'), 'application/json')
                ? Response::json(['ok' => false, 'error' => $msg], 413)
                : Response::html('<h1>' . htmlspecialchars($msg) . '</h1>', 413);
        }
        if ($request->method === 'POST' && !Csrf::verify($request->input('_csrf'))) {
            return Response::html('<h1>Érvénytelen vagy lejárt űrlap. Töltsd újra az oldalt.</h1>', 419);
        }
        return null;
    }
}
