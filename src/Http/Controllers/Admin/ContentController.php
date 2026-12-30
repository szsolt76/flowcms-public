<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Content\BlockSchema;
use Flow\Content\ContentRepository;
use Flow\Content\StaticCache;
use Flow\Core\App;
use Flow\Core\Pro;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Security\Session;

/** Oldalak és bejegyzések kezelése, blokkszerkesztő. */
final class ContentController
{
    private const LABELS = ['page' => ['Oldalak', 'oldal'], 'post' => ['Bejegyzések', 'bejegyzés'], 'doc' => ['Súgócikkek', 'súgócikk'], 'product' => ['Termékleírások', 'termékleírás']];

    private ContentRepository $repo;

    public function __construct(private readonly App $app, private readonly string $admin)
    {
        $this->repo = new ContentRepository($app->db());
    }

    public function index(Request $r, array $a): Response
    {
        $type = $this->type($a['type'] ?? '');
        if ($locked = $this->proGate($type)) return $locked;
        if (!$this->canType($type)) return $this->denied();
        $me = $this->app->user();
        // csak saját bejegyzésekre jogosult (vagy a „Saját bejegyzéseim” menüpontból jön): csak a sajátjai
        $mine = $type === 'post' && ($r->query('mine') === '1' || !$me?->can('posts.edit'));
        return $this->page('admin-content-list', [
            'type'  => $type,
            'label' => $mine ? ['Saját bejegyzéseim', 'bejegyzés'] : self::LABELS[$type],
            'items' => $this->repo->listByType($type, $mine ? $me?->id : null),
            'mine'  => $mine,
            'canDelete' => (bool)$me?->can('content.delete'),
            'kbCats' => $type === 'doc' ? array_column(Pro::module()?->docCategories() ?? [], 'name', 'id') : [],
            'kbDocCats' => $type === 'doc' ? array_column($this->app->db()->all("SELECT id, kb_cat FROM content WHERE type = 'doc'"), 'kb_cat', 'id') : [],
            'special' => $type === 'page' ? (new \Flow\Content\SpecialPages(new \Flow\Core\Settings($this->app->db()), $this->app->db()))->labels() : [],
        ]);
    }

    public function create(Request $r, array $a): Response
    {
        $type = $this->type($a['type'] ?? '');
        if ($locked = $this->proGate($type)) return $locked;
        if (!$this->canType($type)) return $this->denied();
        return $this->editor(['id' => null, 'type' => $type, 'title' => '', 'slug' => '', 'status' => 'draft', 'blocks' => '[]', 'excerpt' => '',
            'kb_cat' => $type === 'doc' ? max(0, (int)$r->query('cat', '0')) : 0]);
    }

    public function edit(Request $r, array $a): Response
    {
        $item = $this->repo->find((int)$a['id']);
        if (!$item) return Response::html('Nem található', 404);
        if ($locked = $this->proGate((string)$item['type'])) return $locked;
        return $this->canEdit($item) ? $this->editor($item) : $this->denied($this->editDeniedMessage($item));
    }

    /** Súgócikk és termékleírás: csak a Pro kiegészítővel (és érvényes licenccel) szerkeszthető. */
    private function proGate(string $type): ?Response
    {
        if (!in_array($type, ['doc', 'product'], true)) return null;
        $pro = Pro::module();
        return $pro === null ? Response::html('Nem található', 404) : $pro->contentGate($this->app, $this->admin, $type);
    }

    /**
     * Szerkesztő-vászon: a téma valódi oldalsablonja üres tartalommal; a szerkesztő ebbe
     * rendereli a blokkokat, így pontosan úgy látszanak, mint a kész oldalon.
     */
    public function canvas(Request $r): Response
    {
        $layout = \Flow\Content\SiteLayout::validLayout((string)$r->query('layout', ''));
        \Flow\I18n\Languages::setCurrent((string)$r->query('lang', ''));
        $cid = (int)$r->query('id', '0');
        if ($r->query('theme') !== null) $this->app->themeOverride = (string)$r->query('theme');
        $html = $this->app->renderPage('Szerkesztés', [], '', $layout, ['kind' => 'content'], self::canvasHead($this->app->root), '', $cid > 0 ? $cid : null);
        $resp = Response::html($html);
        $resp->frameSameOrigin = true;
        return $resp;
    }

    public function save(Request $r): Response
    {
        $id     = (int)$r->input('id', '0') ?: null;
        $type   = $this->type((string)$r->input('type'));
        $title  = mb_substr(trim((string)$r->input('title')), 0, 255);
        $status = $r->input('status') === 'published' ? 'published' : 'draft';
        $raw    = (string)$r->input('blocks', '[]');

        if ($id !== null && ($existing = $this->repo->find($id)) !== null) {
            $type = (string)$existing['type'];
            if (!$this->canEdit($existing)) return $this->denied($this->editDeniedMessage($existing));
        } elseif ($id !== null) {
            return Response::html('Nem található', 404);
        } elseif (!$this->canType($type)) {
            return $this->denied();
        }
        if ($locked = $this->proGate($type)) return $locked;
        if ($type === 'product') {
            // termékleírás: csak meglévő (a termékhez létrehozott) tartalom; mindig „közzétett”, a látszást a termék állapota adja
            if ($id === null) return $this->denied();
            $status = 'published';
            $title = (string)$existing['title'];
        } elseif (!$this->app->user()?->can('content.publish')) {
            $status = 'draft'; // közzétételi jog nélkül csak piszkozat menthető
        }
        if ($title === '') {
            $this->flash('error', 'A cím nem lehet üres.');
            return Response::redirect($id ? $this->admin . "/content/edit/{$id}" : $this->admin . "/content/{$type}/new");
        }
        if (strlen($raw) > 2_000_000) {
            return Response::html('A tartalom túl nagy.', 413);
        }
        try {
            $blocks = BlockSchema::sanitize(json_decode($raw, true, 32, JSON_THROW_ON_ERROR));
        } catch (\JsonException) {
            $this->flash('error', 'Hibás tartalomformátum, a mentés nem sikerült.');
            return Response::redirect($id ? $this->admin . "/content/edit/{$id}" : $this->admin . "/content/{$type}");
        }

        $publishAt = \Flow\Content\Scheduler::parseLocal((string)$r->input('publish_at', ''));
        $newId = $this->repo->save($id, $type, (string)$r->input('slug', ''), $title, $blocks, $status, (int)Session::get('user_id'), (string)$r->input('layout', ''),
            $publishAt, $status === 'published' && $publishAt === null);
        if (\Flow\I18n\Languages::enabled() && $r->input('lang') !== null) {
            if (!$this->repo->setLang($newId, \Flow\I18n\Languages::norm((string)$r->input('lang')))) {
                $this->flash('error', 'Ezen a nyelven már van fordítása ennek a tartalomnak, ezért a nyelve nem változott.');
            }
        }
        if ($r->input('bg_sent', '') === '1') {
            $this->repo->setBg($newId, json_decode((string)$r->input('bg', ''), true));
            $theme = (string)$r->input('theme', '');
            $this->repo->setTheme($newId, $theme !== '' && (new \Flow\Theme\ThemeManager(new \Flow\Core\Settings($this->app->db())))->exists($theme) ? $theme : null);
        }
        if ($type === 'doc' && $r->input('kb_sent', '') === '1') {
            $cat = max(0, (int)$r->input('kb_cat', '0'));
            if ($cat > 0 && !in_array($cat, array_column(Pro::module()?->docCategories() ?? [], 'id'), true)) $cat = 0;
            $db = $this->app->db();
            $old = $db->one('SELECT kb_cat, kb_sort FROM content WHERE id = ?', [$newId]);
            // új cikk vagy másik témába került: a téma végére
            if ($id === null || (int)($old['kb_cat'] ?? 0) !== $cat || (int)($old['kb_sort'] ?? 0) === 0) {
                $sort = (int)$db->value("SELECT COALESCE(MAX(kb_sort), 0) FROM content WHERE type = 'doc' AND kb_cat = ? AND id <> ?", [$cat, $newId]) + 1;
                $db->run('UPDATE content SET kb_cat = ?, kb_sort = ? WHERE id = ?', [$cat, $sort, $newId]);
            }
            $excerpt = mb_substr(trim(strip_tags(str_replace(["\r", "\0"], '', (string)$r->input('excerpt', '')))), 0, 500);
            $db->run('UPDATE content SET excerpt = ? WHERE id = ?', [$excerpt === '' ? null : $excerpt, $newId]);
            try { (new \Flow\Search\SearchIndex($db))->update($newId); } catch (\Throwable) { /* a kereső később pótolja */ }
        }
        if ($type !== 'doc' && $r->input('categories_sent', '') === '1') {
            $cats = new \Flow\Content\CategoryRepository($this->app->db());
            $ids = array_map('intval', $r->inputList('categories'));
            $new = $this->app->user()?->can('categories') ? trim((string)$r->input('new_category', '')) : '';
            if ($new !== '') {
                try { $ids[] = $cats->create($new); } catch (\InvalidArgumentException $e) { $this->flash('error', $e->getMessage()); }
            }
            $cats->setForContent($newId, $ids);
        }
        $this->clearCache();
        (new \Flow\Content\Scheduler($this->app->db(), new \Flow\Core\Settings($this->app->db())))->recompute();
        $msg = $status === 'published' ? 'Mentve és közzétéve.' : 'Piszkozat mentve.';
        if ($status === 'published' && $publishAt !== null && $publishAt > time()) {
            $msg = 'Mentve. Időzítve: ' . date('Y.m.d. H:i', $publishAt) . ' – addig a látogatók nem látják.';
        }
        $this->flash('success', $msg);
        return Response::redirect($this->admin . "/content/edit/{$newId}");
    }

    /** Fordítás készítése (vagy a meglévő megnyitása) egy nyelvre. */
    public function translate(Request $r): Response
    {
        $item = $this->repo->find((int)$r->input('id', '0'));
        if (!$item) return Response::html('Nem található', 404);
        if (!$this->canEdit($item) || $item['type'] === 'product') return $this->denied($this->editDeniedMessage($item));
        $code = (string)$r->input('lang', '');
        if (!\Flow\I18n\Languages::enabled() || !isset(\Flow\I18n\Languages::all()[$code])) return Response::redirect($this->admin . '/content/edit/' . $item['id']);
        $id = $this->repo->createTranslation((int)$item['id'], \Flow\I18n\Languages::norm($code), (int)Session::get('user_id'));
        $this->flash('success', 'Fordítás (' . strtoupper($code) . ') létrehozva piszkozatként. Írd át a szövegeket, majd tedd közzé.');
        return Response::redirect($this->admin . '/content/edit/' . $id);
    }

    /** Előnézet: a tartalom úgy, ahogy a weboldalon látszana – piszkozatnál és időzítettnél is. */
    public function preview(Request $r, array $a): Response
    {
        $item = $this->repo->find((int)$a['id']);
        if (!$item) return Response::html('Nem található', 404);
        if (!$this->canEdit($item)) return $this->denied($this->editDeniedMessage($item));
        \Flow\I18n\Languages::setCurrent((string)($item['lang'] ?? ''));
        $blocks = json_decode((string)$item['blocks'], true, 64);
        $html = $this->app->renderPage((string)$item['title'], is_array($blocks) ? $blocks : [], \Flow\I18n\Languages::url($item), (string)($item['layout'] ?? ''), null, '', '', (int)$item['id']);
        return Response::html($html)->withHeader('Cache-Control', 'no-store')->withHeader('X-Robots-Tag', 'noindex');
    }

    /** Klónozás: másolat ugyanazon a nyelven, vagy (lang megadásával) fordításként egy másik nyelvre. */
    public function duplicate(Request $r, array $a): Response
    {
        $item = $this->repo->find((int)$a['id']);
        if (!$item) return Response::html('Nem található', 404);
        if (!$this->canEdit($item) || $item['type'] === 'product') return $this->denied($this->editDeniedMessage($item));
        $code = (string)$r->input('lang', '');
        if ($code !== '' && \Flow\I18n\Languages::enabled() && isset(\Flow\I18n\Languages::all()[$code])) {
            $lang = \Flow\I18n\Languages::norm($code);
            foreach ($this->repo->translations($item) as $t) {
                if ((string)$t['lang'] === $lang) {
                    $this->flash('success', 'Ennek már van ' . strtoupper($code) . ' nyelvű változata – azt nyitottam meg.');
                    return Response::redirect($this->admin . '/content/edit/' . $t['id']);
                }
            }
            $id = $this->repo->createTranslation((int)$item['id'], $lang, (int)Session::get('user_id'));
            $this->flash('success', 'Klónozva ' . strtoupper($code) . ' nyelvre (fordításként, piszkozatként). Írd át a szövegeket, majd tedd közzé.');
            return Response::redirect($this->admin . '/content/edit/' . $id);
        }
        $id = $this->repo->duplicate((int)$item['id'], (int)Session::get('user_id'));
        $this->flash('success', 'Másolat elkészült piszkozatként: „' . $item['title'] . ' (másolat)”.');
        return Response::redirect($this->admin . '/content/edit/' . $id);
    }

    public function delete(Request $r, array $a): Response
    {
        $item = $this->repo->find((int)$a['id']);
        if ($item && (!$this->canEdit($item) || $item['type'] === 'product')) return $this->denied($item['type'] === 'product' ? 'A termékleírás a termékkel együtt törölhető.' : $this->editDeniedMessage($item));
        if ($item) {
            $this->repo->delete((int)$item['id']);
            $this->clearCache();
            $this->flash('success', '„' . $item['title'] . '” törölve.');
        }
        return Response::redirect($this->admin . '/content/' . ($item['type'] ?? 'page'));
    }

    public function restore(Request $r, array $a): Response
    {
        $item = $this->repo->find((int)$a['id']);
        $rev  = $item ? $this->repo->revision((int)$item['id'], (int)$a['rev']) : null;
        if (!$item || !$rev) return Response::html('Nem található', 404);
        if (!$this->canEdit($item)) return $this->denied($this->editDeniedMessage($item));
        $blocks = BlockSchema::sanitize(json_decode((string)$rev['blocks'], true) ?? []);
        $this->repo->save((int)$item['id'], (string)$item['type'], (string)$item['slug'], (string)$rev['title'], $blocks, (string)$item['status'], (int)Session::get('user_id'));
        $this->clearCache();
        $this->flash('success', 'A ' . date('Y.m.d. H:i', (int)$rev['created_at']) . '-i változat visszaállítva.');
        return Response::redirect($this->admin . '/content/edit/' . $item['id']);
    }

    /** @param array<string,mixed> $item */
    private function editor(array $item): Response
    {
        $type = (string)$item['type'];
        $pro = Pro::module()?->editorData($this->app, $item) ?? [];
        return $this->page('admin-editor', [
            'siteStyle'   => (new \Flow\Content\SiteStyle(new \Flow\Core\Settings($this->app->db())))->get(),
            'mediaConfig' => (new MediaController($this->app, $this->admin))->config(),
            'sidebars'    => (new \Flow\Content\PartRepository($this->app->db()))->sidebarOptions(),
            'canvasUrl'   => $this->admin . '/content/canvas?layout=' . rawurlencode(\Flow\Content\SiteLayout::validLayout((string)($item['layout'] ?? '')))
                . (($item['lang'] ?? '') !== '' ? '&lang=' . rawurlencode((string)$item['lang']) : '')
                . (!empty($item['id']) ? '&id=' . (int)$item['id'] : ''),
            'menuBlocks'  => ['menus' => (new MenuController($this->app, $this->admin))->options(), 'api' => $this->admin . '/menus/api/render', 'siteName' => (new \Flow\Core\Settings($this->app->db()))->get('site_name', 'FlowCMS')],
            'fontOptions' => (new \Flow\Fonts\FontManager(new \Flow\Core\Settings($this->app->db()), $this->app->root . '/public'))->options(),
            'themeOptions' => (new \Flow\Theme\ThemeManager(new \Flow\Core\Settings($this->app->db())))->options(),
            'contentBlocks' => self::contentConfig($this->app, $this->admin) + ['ctx' => (int)($item['id'] ?? 0)],
            'categories'    => (new \Flow\Content\CategoryRepository($this->app->db()))->options(),
            'itemCategories' => $item['id'] ? (new \Flow\Content\CategoryRepository($this->app->db()))->forContent((int)$item['id']) : [],
            'kbCategories' => $pro['kbCategories'] ?? [],
            'kbBase' => $pro['kbBase'] ?? '',
            'productRef' => $pro['productRef'] ?? null,
            'item'      => $item,
            'canPublish' => (bool)$this->app->user()?->can('content.publish'),
            'canCategories' => (bool)$this->app->user()?->can('categories'),
            'label'     => self::LABELS[$type],
            'revisions' => $item['id'] ? $this->repo->revisions((int)$item['id']) : [],
            'translations' => $item['id'] && \Flow\I18n\Languages::enabled() ? $this->repo->translations($item) : [],
            'publicUrl' => $type === 'product' ? ($pro['productUrl'] ?? null)
                : ($item['id'] && $item['status'] === 'published'
                ? \Flow\I18n\Languages::url($item)
                : null),
        ]);
    }

    /** A Lista és a Tartalom blokk választólistái a szerkesztőnek. @return array<string,mixed> */
    public static function contentConfig(App $app, string $admin): array
    {
        $items = array_map(static fn($r) => [(int)$r['id'], ($r['type'] === 'post' ? 'Bejegyzés: ' : 'Oldal: ') . $r['title'] . ($r['status'] === 'published' ? '' : ' (piszkozat)')],
            $app->db()->all("SELECT id, type, title, status FROM content ORDER BY type, title LIMIT 1000"));
        return (Pro::module()?->blockOptions($app) ?? ['bookingServices' => [], 'kbCategories' => [], 'shopCategories' => []]) + [
            'categories' => (new \Flow\Content\CategoryRepository($app->db()))->options(),
            'items'      => $items,
            'api'        => $admin . '/content/api/block',
            'forms'      => (new \Flow\Forms\FormRepository($app->db()))->options(),
            'formsUrl'   => $admin . '/forms',
            'eventCategories' => (static function () use ($app): array {
                try {
                    return (new \Flow\Events\EventRepository($app->db()))->categories();
                } catch (\PDOException) {
                    return [];
                }
            })(),
            'eventsUrl'  => $admin . '/events',
            'bookingUrl' => $admin . '/bookings/services',
            'kbUrl'      => $admin . '/kb',
            'shopUrl'    => $admin . '/shop/products',
            'paid'       => \Flow\Licence\Gate::paid(),
            'fbPages'    => (new \Flow\Social\FacebookFeed(new \Flow\Core\Settings($app->db()), new \Flow\Security\Secrets($app->root), $app->root))->pageOptions(),
            'fbUrl'      => $admin . '/facebook',
            'themeInfo'  => (new \Flow\Theme\ThemeManager(new \Flow\Core\Settings($app->db())))->info(),
        ];
    }

    /** Élő előnézet a Lista / Tartalom blokkhoz: a blokk ugyanúgy renderelve, mint a kész oldalon. */
    public function blockApi(Request $r): Response
    {
        $raw = (string)$r->query('b', '');
        if (strlen($raw) > 10000) return Response::json(['html' => ''], 413);
        $data = json_decode($raw, true);
        $block = is_array($data) ? BlockSchema::sanitize([$data])[0] ?? null : null;
        if (!$block || !in_array($block['type'], ['posts', 'content', 'form', 'login', 'register', 'tabs', 'accordion', 'progress', 'features', 'breadcrumbs', 'team', 'testimonials', 'pricing', 'circle', 'gallery', 'imgaccordion', 'timeline', 'ticker', 'calendar', 'booking', 'fbfeed', 'embed', 'search', 'tilt', 'compare', 'imagebox', 'slider', 'carousel', 'blog', 'imagecycle', 'stackcards', 'textscroll', 'marquee', 'vtabs', 'teamgrid', 'logogrid', 'lightbox', 'pdf', 'hours', 'code', 'map', 'divider', 'themeheader', 'themefooter', 'icards', 'promo', 'onepage', 'hotspots', 'imgscroll', 'chart', 'flipcarousel', 'svgdraw', 'kbsearch', 'kbcats', 'kbdocs', 'shoplist', 'shopcats', 'shopcart'], true)) return Response::json(['html' => '']);
        $renderer = new \Flow\Content\BlockRenderer();
        $renderer->contentId = (int)$r->query('ctx', '0') ?: null;
        (new \Flow\Content\ContentBlocks($this->app->db(), $renderer, true))->register();
        $tokens = (new \Flow\Theme\ThemeManager(new \Flow\Core\Settings($this->app->db())))->tokensFor();
        \Flow\Theme\ThemeChrome::$tokens = $tokens;
        \Flow\Menu\MenuManager::$theme = \Flow\Theme\ThemeManager::menuStyle($tokens);
        $block['data']['anim'] = 'none';
        $block['data']['show'] = 'always';
        $block['data']['pin'] = 'none';
        // az elrendezés és stílus (bx*) a szerkesztőben a blokk burkolóján van
        foreach (array_keys($block['data']) as $k) if (preg_match('/^bx[A-Z]/', (string)$k)) unset($block['data'][$k]);
        $html = $renderer->renderAll([$block]);
        return Response::json(['html' => $html, 'css' => $renderer->styles()]);
    }

    /** @param array<string,mixed> $data */
    private function page(string $template, array $data): Response
    {
        $data += [
            'admin'   => $this->admin,
            'user'    => $this->app->db()->one('SELECT name FROM users WHERE id = ?', [Session::get('user_id')]),
            'flash'   => Session::get('flash'),
            'version' => App::version(),
        ];
        Session::forget('flash');
        return Response::html($this->app->view()->render($template, $data));
    }

    /** Láthatja-e a felhasználó az adott típusú tartalmak listáját / hozhat-e létre ilyet. */
    private function canType(string $type): bool
    {
        $me = $this->app->user();
        if ($type === 'doc') return (bool)$me?->can('docs');
        return $type === 'page' ? (bool)$me?->can('pages.edit') : (bool)$me?->can('posts.edit', 'posts.own');
    }

    /**
     * Szerkesztheti-e az adott tartalmat: oldalnál pages.edit, bejegyzésnél posts.edit vagy
     * (posts.own esetén) a saját bejegyzése. Közzétett tartalmat csak közzétételi joggal.
     * @param array<string,mixed> $item
     */
    private function canEdit(array $item): bool
    {
        $me = $this->app->user();
        if ($me === null) return false;
        if ($item['type'] === 'product') return $me->can('shop.products');
        $ok = $item['type'] === 'doc' ? $me->can('docs') : ($item['type'] === 'page'
            ? $me->can('pages.edit')
            : ($me->can('posts.edit') || ($me->can('posts.own') && (int)($item['author_id'] ?? 0) === $me->id)));
        return $ok && ($item['status'] !== 'published' || $me->can('content.publish'));
    }

    /** @param array<string,mixed> $item */
    private function editDeniedMessage(array $item): string
    {
        return $item['status'] === 'published' && !$this->app->user()?->can('content.publish')
            ? 'Ez a tartalom már közzé van téve: csak közzétételi joggal módosítható.'
            : 'Ezt a tartalmat nem szerkesztheted.';
    }

    private function denied(string $msg = 'Ehhez a részhez nincs jogosultságod.'): Response
    {
        return AuthController::denied($this->app, $this->admin, $msg);
    }

    private function flash(string $kind, string $msg): void
    {
        Session::set('flash', ['kind' => $kind, 'msg' => $msg]);
    }

    private function type(string $t): string
    {
        return isset(self::LABELS[$t]) ? $t : 'page';
    }

    private function clearCache(): void
    {
        (new StaticCache($this->app->root . '/public/static'))->flush();
    }

    /** A szerkesztő-vászon saját stíluslapja (verziózott URL). */
    public static function canvasHead(string $root): string
    {
        return '<link rel="stylesheet" href="/assets/canvas.css?v=' . substr(md5((string)@filemtime($root . '/public/assets/canvas.css')), 0, 8) . '">';
    }
}
