<?php
declare(strict_types=1);

namespace Flow\Social;

use Flow\Content\BlockRenderer;
use Flow\Security\Escaper;

/** Facebook feed elem: a kapcsolt oldal bejegyzései a gyorsítótárból (a renderelés sosem vár a Facebookra). */
final class FacebookBlock
{
    public function __construct(private readonly BlockRenderer $r, private readonly ?FacebookFeed $feed, private readonly bool $editor = false) {}

    public function register(): void
    {
        $this->r->register('fbfeed', fn(array $d): string => $this->render($d));
    }

    private function note(string $msg): string
    {
        return $this->editor ? '<div class="cl-empty">' . Escaper::html($msg) . '</div>' : '';
    }

    public function render(array $d): string
    {
        if (($d['source'] ?? 'api') === 'embed') return $this->embed($d);
        if ($this->feed === null || !$this->feed->hasPages()) return $this->note('A saját dizájnhoz előbb kapcsold össze az oldalt (Admin → Beállítások → Facebook), vagy válaszd az egyszerű módot: ott elég az oldal linkje.');
        $data = $this->feed->cached((string)($d['page'] ?? ''));
        if ($data === null) return $this->note('Még nincs letöltött bejegyzés. Admin → Beállítások → Facebook → Frissítés most.');
        $layout = in_array($d['layout'] ?? '', ['cards', 'list', 'masonry', 'compact'], true) ? (string)$d['layout'] : 'cards';
        $count = max(1, min(FacebookFeed::MAX_POSTS, (int)($d['count'] ?? 6)));
        $len = max(0, min(2000, (int)($d['textLength'] ?? 220)));
        $posts = array_values(array_filter($data['posts'], static fn($p) => empty($d['onlyWithImage']) || (string)$p['image'] !== ''));
        $posts = array_slice($posts, 0, $count);
        $cls = 'b-fb b-fb--' . $layout . ' b-fb-c' . max(1, min(4, (int)($d['columns'] ?? 3)))
            . $this->r->scoped('s-fb', $this->r->colorVars(['--fb-ac' => (string)($d['accent'] ?? ''), '--fb-bg' => (string)($d['bg'] ?? ''), '--fb-fg' => (string)($d['fg'] ?? '')]));
        $page = $data['page'];
        $head = '';
        if (!empty($d['showHeader'])) {
            $pic = (string)$page['picture'] !== '' ? '<img class="b-fb-avatar" src="' . Escaper::url((string)$page['picture']) . '" alt="" width="56" height="56" loading="lazy">' : '<span class="b-fb-avatar b-fb-avatar--none" aria-hidden="true">f</span>';
            $fans = (int)$page['fans'] > 0 ? '<span class="b-fb-fans">' . number_format((int)$page['fans'], 0, ',', "\u{00A0}") . ' követő</span>' : '';
            $head = '<header class="b-fb-head">' . $pic . '<div class="b-fb-page"><a class="b-fb-name" href="' . Escaper::attr((string)$page['url']) . '" target="_blank" rel="noopener">' . Escaper::html((string)$page['name']) . '</a>' . $fans . '</div>'
                . '<a class="b-fb-follow" href="' . Escaper::attr((string)$page['url']) . '" target="_blank" rel="noopener">' . self::logo() . 'Követés</a></header>';
        }
        $items = '';
        foreach ($posts as $p) {
            $text = trim((string)$p['message']);
            if ($text === '' && (string)$p['title'] !== '') $text = (string)$p['title'];
            if ($len > 0 && mb_strlen($text) > $len) $text = rtrim(mb_substr($text, 0, $len)) . '…';
            $img = !empty($d['showImage']) && (string)$p['image'] !== ''
                ? '<a class="b-fb-media' . ($p['type'] === 'video' ? ' is-video' : '') . '" href="' . Escaper::attr((string)$p['url']) . '" target="_blank" rel="noopener" tabindex="-1" aria-hidden="true"><img src="' . Escaper::url((string)$p['image']) . '" alt="" loading="lazy" decoding="async"></a>' : '';
            $date = !empty($d['showDate']) && (int)$p['time'] > 0 ? '<time class="b-fb-date" datetime="' . date('c', (int)$p['time']) . '">' . Escaper::html(self::date((int)$p['time'])) . '</time>' : '';
            $stats = '';
            if (!empty($d['showStats'])) {
                $stats = '<p class="b-fb-stats"><span title="Reakciók">♥ ' . (int)$p['reactions'] . '</span><span title="Hozzászólások">💬 ' . (int)$p['comments'] . '</span>'
                    . ((int)$p['shares'] > 0 ? '<span title="Megosztások">↗ ' . (int)$p['shares'] . '</span>' : '') . '</p>';
            }
            $more = !empty($d['showLink']) ? '<a class="b-fb-more" href="' . Escaper::attr((string)$p['url']) . '" target="_blank" rel="noopener">Megnézem a Facebookon</a>' : '';
            $items .= '<article class="b-fb-post">' . $img . '<div class="b-fb-body">' . $date
                . (!empty($d['showText']) && $text !== '' ? '<p class="b-fb-text">' . nl2br(Escaper::html($text), false) . '</p>' : '')
                . $stats . $more . '</div></article>';
        }
        if ($items === '') return $this->note('Nincs megjeleníthető bejegyzés.');
        return '<section class="' . $cls . '" aria-label="' . Escaper::attr('Facebook: ' . (string)$page['name']) . '">' . $head . '<div class="b-fb-list">' . $items . '</div></section>';
    }

    /**
     * Facebook-oldal linkjének egységesítése: https://www.facebook.com/<oldal> (vagy profile.php?id=N).
     * Elfogad teljes linket (www., m., web., fb.com) és puszta oldalnevet is; minden mást elutasít.
     */
    public static function pageUrl(string $in): ?string
    {
        $in = trim($in);
        if ($in === '') return null;
        if (preg_match('~^[A-Za-z0-9.\-]{2,80}$~', $in) && !str_contains($in, '.com')) $in = 'https://www.facebook.com/' . $in;
        if (!preg_match('~^(?:https?://)?(?:(?:www|m|web|business|mbasic)\.)?(?:facebook|fb)\.com(/[^\s#]*)?$~i', $in, $m)) return null;
        $parts = parse_url('https://x' . ($m[1] ?? '/'));
        $path = trim((string)($parts['path'] ?? ''), '/');
        parse_str((string)($parts['query'] ?? ''), $q);
        if (strtolower($path) === 'profile.php') {
            $id = (string)($q['id'] ?? '');
            return preg_match('/^\d{3,25}$/', $id) ? 'https://www.facebook.com/profile.php?id=' . $id : null;
        }
        if (!preg_match('~^(?:pg/)?((?:people|pages)/[^/?]{1,100}/\d{3,25}|[^/?]{1,100}-\d{3,25}(?=/|$)|[A-Za-z0-9.\-]{2,80}(?=/|$))~u', $path, $pm)) return null;
        $seg = $pm[1];
        if (in_array(strtolower($seg), ['plugins', 'sharer', 'sharer.php', 'login', 'login.php', 'dialog', 'share', 'groups', 'events', 'watch', 'home.php', 'people', 'pages'], true)) return null;
        return 'https://www.facebook.com/' . implode('/', array_map('rawurlencode', explode('/', $seg)));
    }

    /** A Facebook oldal-beépülő (Page Plugin) iframe címe; a szélességet a böngésző a tárolóhoz igazítja. */
    public static function embedSrc(string $pageUrl, array $d, ?int $width = null): string
    {
        $tabs = in_array($d['tabs'] ?? '', ['timeline', 'events', 'timeline,events'], true) ? (string)$d['tabs'] : 'timeline';
        return 'https://www.facebook.com/plugins/page.php?' . http_build_query([
            'href' => $pageUrl, 'tabs' => $tabs,
            'width' => $width ?? max(180, min(500, (int)($d['width'] ?? 500))),
            'height' => max(200, min(1500, (int)($d['height'] ?? 600))),
            'small_header' => !empty($d['smallHeader']) ? 'true' : 'false',
            'adapt_container_width' => 'true',
            'hide_cover' => !empty($d['hideCover']) ? 'true' : 'false',
            'show_facepile' => !empty($d['facepile']) ? 'true' : 'false',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Kulcs nélküli mód: a Facebook saját oldal-beépülője. Nem tölt be semmit a Facebookról, amíg a látogató
     * nem járul hozzá (marketing sütik) vagy nem kattint a betöltés gombra – a theme.js FlowFbEmbed cseréli iframe-re.
     */
    private function embed(array $d): string
    {
        $url = self::pageUrl((string)($d['url'] ?? ''));
        if ($url === null) return $this->note('Add meg a Facebook-oldal linkjét (pl. https://www.facebook.com/oldalneved) – kulcs és beállítás nem kell hozzá.');
        $w = max(180, min(500, (int)($d['width'] ?? 500)));
        $h = max(200, min(1500, (int)($d['height'] ?? 600)));
        $align = in_array($d['align'] ?? '', ['left', 'right'], true) ? (string)$d['align'] : 'center';
        $name = preg_replace('~^https://www\.facebook\.com/~', '', $url);
        $seg = explode('/', $name);
        $name = str_starts_with($name, 'profile.php') ? 'Facebook-oldal'
            : str_replace('-', ' ', rawurldecode(in_array($seg[0], ['people', 'pages'], true) ? ($seg[1] ?? '') : preg_replace('/-\d{3,25}$/', '', $seg[0])));
        $cls = 'b-fbe b-fbe--' . $align . $this->r->scoped('s-fbe', "--fbe-w:{$w}px;--fbe-h:{$h}px;");
        return '<div class="' . $cls . '" data-fbe="' . Escaper::attr(self::embedSrc($url, $d)) . '" data-fbe-w="' . $w . '">'
            . '<div class="b-fbe-ph">' . self::logo()
            . '<p class="b-fbe-name">' . Escaper::html($name) . '</p>'
            . '<p class="b-fbe-info">A bejegyzéseket a Facebook jeleníti meg. Betöltéskor a Facebook sütiket helyezhet el a böngésződben.</p>'
            . '<button type="button" class="b-fbe-load">Facebook-bejegyzések megjelenítése</button>'
            . '<a class="b-fbe-open" href="' . Escaper::attr($url) . '" target="_blank" rel="noopener">Megnyitás a Facebookon</a>'
            . '</div></div>';
    }

    private static function date(int $t): string
    {
        $m = ['jan.', 'febr.', 'márc.', 'ápr.', 'máj.', 'jún.', 'júl.', 'aug.', 'szept.', 'okt.', 'nov.', 'dec.'];
        $diff = time() - $t;
        if ($diff < 3600) return max(1, intdiv($diff, 60)) . ' perce';
        if ($diff < 86400) return intdiv($diff, 3600) . ' órája';
        if ($diff < 7 * 86400) return intdiv($diff, 86400) . ' napja';
        return date('Y', $t) . '. ' . $m[(int)date('n', $t) - 1] . ' ' . date('j', $t) . '.';
    }

    private static function logo(): string
    {
        return '<svg class="b-fb-logo" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="11" fill="currentColor"/><path d="M13.4 21v-6.9h2.3l.4-2.7h-2.7V9.7c0-.8.3-1.3 1.4-1.3h1.4V6c-.3 0-1.1-.1-2.1-.1-2.1 0-3.5 1.3-3.5 3.6v1.9H8.3v2.7h2.3V21" fill="#fff"/></svg>';
    }
}
