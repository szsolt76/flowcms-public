<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Security\Escaper;

/**
 * Beágyazás elem: YouTube, Vimeo, Google Térkép, Spotify. Csak ismert szolgáltatók (a CSP frame-src is csak ezeket
 * engedi), a beillesztett linkből vagy <iframe> kódból a szerver állítja elő a biztonságos lejátszó-címet.
 * A lejátszó csak a sütihozzájárulás (marketing) után vagy kattintásra töltődik be – addig egy helyőrző látszik.
 */
final class EmbedBlock
{
    /** A CSP frame-src listához. */
    public const HOSTS = ['https://www.youtube-nocookie.com', 'https://player.vimeo.com', 'https://www.google.com', 'https://open.spotify.com'];
    public const RATIOS = ['16:9', '4:3', '1:1', '9:16', '21:9'];
    private const NAMES = ['youtube' => 'YouTube', 'vimeo' => 'Vimeo', 'map' => 'Google Térkép', 'spotify' => 'Spotify'];

    public function __construct(private readonly BlockRenderer $r, private readonly bool $editor = false) {}

    public function register(): void
    {
        $this->r->register('embed', fn(array $d): string => $this->render($d));
    }

    /**
     * Link vagy beágyazó kód → szolgáltató és lejátszó-cím.
     * @return array{provider:string,src:string,kind:string}|null
     */
    public static function parse(string $in, array $d = []): ?array
    {
        $in = trim($in);
        if (preg_match('~<iframe[^>]+src\s*=\s*["\']([^"\']+)["\']~i', $in, $m)) $in = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
        if ($in === '' || strlen($in) > 2000) return null;
        if (!preg_match('~^https?://~i', $in)) $in = 'https://' . $in;
        $u = parse_url($in);
        if (!is_array($u) || empty($u['host'])) return null;
        $host = strtolower(preg_replace('/^(www|m|music)\./i', '', (string)$u['host']));
        $path = (string)($u['path'] ?? '/');
        parse_str((string)($u['query'] ?? ''), $q);
        $autoplay = !empty($d['autoplay']);
        $loop = !empty($d['loop']);
        $start = max(0, min(86400, (int)($d['start'] ?? 0)));

        // YouTube
        $yt = null;
        if ($host === 'youtu.be') $yt = trim($path, '/');
        elseif (in_array($host, ['youtube.com', 'youtube-nocookie.com'], true)) {
            if ($path === '/watch') $yt = (string)($q['v'] ?? '');
            elseif (preg_match('~^/(?:embed|shorts|live|v)/([^/]+)~', $path, $m)) $yt = $m[1];
        }
        if ($yt !== null) {
            if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $yt)) return null;
            if ($start === 0) $start = self::time((string)($q['t'] ?? $q['start'] ?? ''));
            $p = ['rel' => '0', 'modestbranding' => '1'];
            if ($start > 0) $p['start'] = (string)$start;
            if ($autoplay) $p += ['autoplay' => '1', 'mute' => '1', 'playsinline' => '1'];
            if ($loop) $p += ['loop' => '1', 'playlist' => $yt];
            if (!empty($d['hideControls'])) $p['controls'] = '0';
            $short = str_starts_with($path, '/shorts/');
            return ['provider' => 'youtube', 'src' => 'https://www.youtube-nocookie.com/embed/' . $yt . '?' . http_build_query($p), 'kind' => $short ? 'short' : 'video'];
        }
        // Vimeo
        if ($host === 'vimeo.com' || $host === 'player.vimeo.com') {
            if (!preg_match('~^/(?:video/|channels/[^/]+/|groups/[^/]+/videos/)?(\d{3,12})(?:/([0-9a-f]{6,20}))?~', $path, $m)) return null;
            $p = [];
            if (!empty($m[2]) || !empty($q['h'])) $p['h'] = (string)($m[2] ?? '') !== '' ? $m[2] : preg_replace('/[^0-9a-f]/', '', (string)$q['h']);
            if ($autoplay) $p += ['autoplay' => '1', 'muted' => '1'];
            if ($loop) $p['loop'] = '1';
            $p['dnt'] = '1';
            $src = 'https://player.vimeo.com/video/' . $m[1] . '?' . http_build_query($p);
            if ($start > 0) $src .= '#t=' . $start . 's';
            return ['provider' => 'vimeo', 'src' => $src, 'kind' => 'video'];
        }
        // Spotify
        if ($host === 'open.spotify.com') {
            if (!preg_match('~^/(?:intl-[a-z-]+/)?(?:embed/)?(track|album|playlist|episode|show|artist)/([A-Za-z0-9]{10,40})~', $path, $m)) return null;
            return ['provider' => 'spotify', 'src' => 'https://open.spotify.com/embed/' . $m[1] . '/' . $m[2], 'kind' => in_array($m[1], ['track', 'episode'], true) ? 'audio-s' : 'audio-l'];
        }
        // Google Térkép beágyazó kód (Megosztás → Térkép beágyazása)
        if ($host === 'google.com' && str_starts_with($path, '/maps/embed') && isset($q['pb']) && is_string($q['pb'])) {
            return ['provider' => 'map', 'src' => 'https://www.google.com/maps/embed?pb=' . rawurlencode($q['pb']), 'kind' => 'map'];
        }
        return null;
    }

    /** Térkép cím alapján (kulcs nélküli Google Térkép). */
    public static function mapSrc(string $address, int $zoom): ?array
    {
        $address = trim(preg_replace('/[\x00-\x1F\x7F<>]/u', '', $address) ?? '');
        if ($address === '') return null;
        return ['provider' => 'map', 'src' => 'https://www.google.com/maps?' . http_build_query(['q' => $address, 'z' => (string)max(1, min(20, $zoom)), 'output' => 'embed']), 'kind' => 'map'];
    }

    /** „1:30”, „90”, „1m30s” → másodperc. */
    public static function time(string $t): int
    {
        $t = trim($t);
        if ($t === '') return 0;
        if (preg_match('/^\d+$/', $t)) return min(86400, (int)$t);
        if (preg_match('/^(?:(\d+):)?(\d{1,2}):(\d{2})$/', $t, $m)) return min(86400, (int)$m[1] * 3600 + (int)$m[2] * 60 + (int)$m[3]);
        if (preg_match('/^(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s)?$/', $t, $m)) return min(86400, (int)($m[1] ?? 0) * 3600 + (int)($m[2] ?? 0) * 60 + (int)($m[3] ?? 0));
        return 0;
    }

    public function render(array $d): string
    {
        $mode = ($d['source'] ?? 'link') === 'map' ? 'map' : 'link';
        $e = $mode === 'map' ? self::mapSrc((string)($d['address'] ?? ''), (int)($d['zoom'] ?? 14)) : self::parse((string)($d['url'] ?? ''), $d);
        if ($e === null) {
            return $this->editor ? '<div class="cl-empty">' . Escaper::html($mode === 'map'
                ? 'Írd be a címet (pl. Budapest, Andrássy út 1.).'
                : 'Másold be a videó vagy zene linkjét (YouTube, Vimeo, Spotify), vagy a Google Térkép beágyazó kódját.') . '</div>' : '';
        }
        $ratio = in_array($d['ratio'] ?? '', self::RATIOS, true) ? (string)$d['ratio'] : ($e['kind'] === 'short' ? '9:16' : '16:9');
        $vars = '';
        if (str_starts_with($e['kind'], 'audio')) {
            $vars .= '--emb-h:' . ($e['kind'] === 'audio-s' ? 152 : 352) . 'px;';
            $cls = 'b-embed b-embed--audio';
        } else {
            [$w, $h] = array_map('intval', explode(':', $ratio));
            $vars .= "--emb-ar:{$w}/{$h};";
            $cls = 'b-embed';
        }
        $width = in_array($d['width'] ?? '', ['full', 'l', 'm', 's'], true) ? (string)$d['width'] : 'full';
        $align = in_array($d['align'] ?? '', ['left', 'right'], true) ? (string)$d['align'] : 'center';
        $radius = max(0, min(40, (int)($d['radius'] ?? 12)));
        $vars .= "--emb-r:{$radius}px;";
        $shadow = in_array($d['shadow'] ?? '', ['s', 'm', 'l'], true) ? (string)$d['shadow'] : 'none';
        $cls .= " b-embed--{$e['provider']} b-embed-w-{$width} b-embed-a-{$align} b-embed-sh-{$shadow}" . $this->r->scoped('s-emb', $vars);
        $name = self::NAMES[$e['provider']];
        $title = trim((string)($d['title'] ?? '')) !== '' ? (string)$d['title'] : $name;
        $poster = BlockRenderer::safeImage((string)($d['poster'] ?? ''));
        $posterVar = $poster !== '' ? $this->r->scoped('s-embp', '--emb-poster:url("' . $poster . '");') : '';
        $caption = trim((string)($d['caption'] ?? ''));
        $play = $e['provider'] === 'map' ? 'Térkép betöltése' : ($e['provider'] === 'spotify' ? 'Lejátszó betöltése' : 'Videó lejátszása');
        $html = '<div class="b-embed-box' . ($poster !== '' ? ' has-poster' : '') . $posterVar . '" data-embed="' . Escaper::attr($e['src']) . '" data-embed-title="' . Escaper::attr($title) . '"'
            . (!empty($d['lite']) ? ' data-embed-lite="1"' : '') . '>'
            . '<button type="button" class="b-embed-play" aria-label="' . Escaper::attr($play . ': ' . $title) . '">' . self::icon($e['provider']) . '<span>' . Escaper::html($play) . '</span></button>'
            . '<p class="b-embed-note">' . Escaper::html($name) . ' · a betöltéskor a szolgáltató sütiket helyezhet el</p>'
            . '</div>';
        return '<figure class="' . $cls . '">' . $html . ($caption !== '' ? '<figcaption>' . Escaper::html($caption) . '</figcaption>' : '') . '</figure>';
    }

    private static function icon(string $provider): string
    {
        $path = match ($provider) {
            'map' => '<path d="M12 21s-6.5-6.1-6.5-11A6.5 6.5 0 0 1 18.5 10c0 4.9-6.5 11-6.5 11z" fill="currentColor"/><circle cx="12" cy="10" r="2.4" fill="#fff"/>',
            'spotify' => '<circle cx="12" cy="12" r="10" fill="currentColor"/><path d="M7 9.5c3.5-1 7.2-.7 10 1M7.6 12.6c3-.8 5.8-.5 8.2.9M8.2 15.4c2.4-.6 4.6-.4 6.4.7" stroke="#fff" stroke-width="1.6" fill="none" stroke-linecap="round"/>',
            default => '<circle cx="12" cy="12" r="11" fill="currentColor"/><path d="M10 8l6 4-6 4z" fill="#fff"/>',
        };
        return '<svg class="b-embed-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $path . '</svg>';
    }
}
