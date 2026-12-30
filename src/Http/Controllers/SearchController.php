<?php
declare(strict_types=1);

namespace Flow\Http\Controllers;

use Flow\Content\BlockRenderer;
use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\I18n\Languages;
use Flow\Search\SearchBlock;
use Flow\Search\SearchService;
use Flow\Security\Escaper;

/** Keresés: találati oldal (/kereses, /en/kereses) és élő javaslatok (GET /_search, JSON). */
final class SearchController
{
    public function __construct(private readonly App $app) {}

    private function lang(Request $r, array $args): ?string
    {
        if (!Languages::enabled()) return null;
        $code = (string)($args['lang'] ?? '');
        if ($code !== '' && isset(Languages::all()[$code])) Languages::setCurrent($code);
        elseif (($q = (string)$r->query('l', '')) !== '' && isset(Languages::all()[$q])) Languages::setCurrent($q);
        return Languages::current();
    }

    public function page(Request $r, array $args = []): Response
    {
        $lang = $this->lang($r, $args);
        $q = trim(mb_substr((string)$r->query('q', ''), 0, 200));
        $source = in_array($r->query('t', ''), SearchService::SOURCES, true) ? (string)$r->query('t') : 'any';
        $cat = max(0, (int)$r->query('c', '0'));
        $per = 10;
        $page = max(1, min(30, (int)$r->query('oldal', '1')));
        $res = (new SearchService($this->app->db()))->search($q, $source, $cat, $page, $per, $lang);
        $e = Escaper::html(...);
        $form = (new SearchBlock(new BlockRenderer()))->render(['style' => 'bar', 'source' => $source, 'category' => $cat, 'button' => 'Keresés', 'live' => false], $q);
        $body = '<header class="search-head"><h1>' . ($q === '' ? 'Keresés' : 'Keresés: „' . $e($q) . '”') . '</h1>' . $form;
        if ($q !== '') {
            $body .= '<p class="search-count">' . ($res['total'] === 0 ? 'Nincs találat. Próbálj kevesebb vagy más szót.' : $res['total'] . ' találat') . '</p>';
        }
        $body .= '</header>';
        if ($res['items']) {
            $body .= '<ol class="search-results" start="' . (($page - 1) * $per + 1) . '">';
            foreach ($res['items'] as $it) {
                $meta = (SearchService::LABELS[$it['type']] ?? 'Oldal') . ($it['type'] === 'post' && $it['date'] ? ' · ' . date('Y.m.d.', $it['date']) : '');
                $body .= '<li class="search-hit"><a class="search-title" href="' . Escaper::attr($it['url']) . '">' . $e($it['title']) . '</a>'
                    . '<span class="search-meta">' . $e($meta) . '</span>'
                    . ($it['snippet'] !== '' ? '<p class="search-snip">' . $it['snippet'] . '</p>' : '') . '</li>';
            }
            $body .= '</ol>';
            $pages = (int)ceil($res['total'] / $per);
            if ($pages > 1) {
                $qs = static fn(int $p) => '?' . http_build_query(array_filter(['q' => $q, 't' => $source !== 'any' ? $source : null, 'c' => $cat ?: null, 'oldal' => $p > 1 ? $p : null]));
                $body .= '<nav class="pager" aria-label="Lapozás">';
                if ($page > 1) $body .= '<a href="' . Escaper::attr($qs($page - 1)) . '" rel="prev">← Előző</a>';
                $body .= '<span>' . $page . ' / ' . min($pages, 30) . '</span>';
                if ($page < min($pages, 30)) $body .= '<a href="' . Escaper::attr($qs($page + 1)) . '" rel="next">Következő →</a>';
                $body .= '</nav>';
            }
        }
        $html = $this->app->renderPage($q === '' ? 'Keresés' : 'Keresés: ' . $q, null, $r->path, '', null, '<meta name="robots" content="noindex">', '<div class="search-page">' . $body . '</div>');
        return Response::html($html)->withHeader('Cache-Control', 'no-store');
    }

    public function suggest(Request $r): Response
    {
        $lang = $this->lang($r, []);
        $source = in_array($r->query('t', ''), SearchService::SOURCES, true) ? (string)$r->query('t') : 'any';
        $res = (new SearchService($this->app->db()))->search((string)$r->query('q', ''), $source, max(0, (int)$r->query('c', '0')), 1, 6, $lang);
        $items = array_map(static fn($it) => ['title' => $it['title'], 'url' => $it['url'], 'type' => SearchService::LABELS[$it['type']] ?? 'Oldal', 'snippet' => $it['snippet']], $res['items']);
        return Response::json(['total' => $res['total'], 'items' => $items])->withHeader('Cache-Control', 'no-store');
    }
}
