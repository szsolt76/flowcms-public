<?php
declare(strict_types=1);

namespace Flow\Http\Controllers;

use Flow\Content\BlockRenderer;
use Flow\Content\ContentRepository;
use Flow\Content\StaticCache;
use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\I18n\Languages;

final class PageController
{
    public function __construct(
        private readonly App $app,
        private readonly ContentRepository $content,
        private readonly BlockRenderer $blocks,
        private readonly StaticCache $cache,
    ) {}

    public function home(Request $r): Response
    {
        $lang = Languages::current();
        if ($lang === '') return $this->renderContent('page', Languages::HOME_SLUG, $r->originalPath());
        // másik nyelv kezdőlapja: az alapnyelvi kezdőlap fordítása
        $item = $this->content->findHomeTranslation($lang);
        return $item ? $this->renderItem($item, $r->originalPath()) : Response::redirect('/', 302);
    }

    public function page(Request $r, array $args): Response
    {
        return $this->renderContent('page', (string)$args['slug'], $r->originalPath());
    }

    public function post(Request $r, array $args): Response
    {
        return $this->renderContent('post', (string)$args['slug'], $r->originalPath());
    }

    /** Kategóriaoldal: a kategória közzétett tartalmai kártyákon, lapozással (?oldal=2). Nem kerül a statikus gyorsítótárba. */
    public function category(Request $r, array $args): Response
    {
        $cats = new \Flow\Content\CategoryRepository($this->app->db());
        $cat = $cats->findBySlug((string)$args['slug']);
        if (!$cat) {
            return $this->app->notFound($r->path, 'Ez a kategória nem található.');
        }
        $per = 12;
        $q = new \Flow\Content\ContentBlocks($this->app->db(), new BlockRenderer());
        $total = $q->count($cat['id'], 'any');
        $pages = max(1, (int)ceil($total / $per));
        $page = max(1, min($pages, (int)$r->query('oldal', '1')));
        $cards = array_map(\Flow\Content\ContentBlocks::card(...), $q->query($cat['id'], 'any', $per, ($page - 1) * $per));
        $e = \Flow\Security\Escaper::html(...);
        $body = '<header class="cat-head"><p class="cat-kicker">Kategória</p><h1>' . $e($cat['name']) . '</h1>'
            . ($cat['description'] !== '' ? '<p class="cat-desc">' . $e($cat['description']) . '</p>' : '') . '</header>';
        $body .= $cards ? \Flow\Content\ContentBlocks::renderList($cards, 'cards', ['columns' => 3]) : '<p class="cat-empty">Ebben a kategóriában még nincs tartalom.</p>';
        if ($pages > 1) {
            $base = '/kategoria/' . rawurlencode($cat['slug']);
            $body .= '<nav class="pager" aria-label="Lapozás">';
            if ($page > 1) $body .= '<a href="' . $base . ($page > 2 ? '?oldal=' . ($page - 1) : '') . '" rel="prev">← Újabbak</a>';
            $body .= '<span>' . $page . ' / ' . $pages . '</span>';
            if ($page < $pages) $body .= '<a href="' . $base . '?oldal=' . ($page + 1) . '" rel="next">Régebbiek →</a>';
            $body .= '</nav>';
        }
        return Response::html($this->app->renderPage($cat['name'], null, $r->path, '', null, '', $body))->withHeader('Cache-Control', 'public, max-age=120');
    }

    private function renderContent(string $type, string $slug, string $path): Response
    {
        $item = $this->content->findPublished($type, basename($slug));
        if ($item === null) {
            return $this->app->notFound($path);
        }
        return $this->renderItem($item, $path);
    }

    /** @param array<string,mixed> $item */
    private function renderItem(array $item, string $path): Response
    {
        $head = '';
        if (Languages::enabled()) {
            // rossz nyelvi előtaggal (vagy a kezdőlap saját slugjával) érkezett: a helyes címre irányítunk
            $canonical = Languages::url($item);
            if ($canonical !== $path) return Response::redirect($canonical, 301);
            $head = $this->alternates($item);
        }
        $blocks = json_decode((string)$item['blocks'], true, 64);
        $html = $this->app->renderPage((string)$item['title'], is_array($blocks) ? $blocks : [], $path, (string)($item['layout'] ?? ''), null, $head, '', (int)$item['id']);
        $this->cache->store($path, $html);
        return Response::html($html)->withHeader('Cache-Control', 'public, max-age=300');
    }

    /** A közzétett nyelvi változatok: hreflang a keresőknek, és a nyelvváltó blokk adatai. @param array<string,mixed> $item */
    private function alternates(array $item): string
    {
        $base = rtrim((string)($this->app->config()['app']['url'] ?? ''), '/');
        $alt = [];
        foreach ($this->content->translations($item, true) as $t) $alt[Languages::code((string)$t['lang'])] = Languages::url($t);
        Languages::$alternates = $alt;
        if (count($alt) < 2) return '';
        $out = '';
        foreach ($alt as $code => $url) $out .= '<link rel="alternate" hreflang="' . $code . '" href="' . \Flow\Security\Escaper::attr($base . $url) . '">' . "\n";
        if (isset($alt[Languages::default()])) $out .= '<link rel="alternate" hreflang="x-default" href="' . \Flow\Security\Escaper::attr($base . $alt[Languages::default()]) . '">' . "\n";
        return $out;
    }
}
