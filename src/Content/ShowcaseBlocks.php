<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Security\Escaper;

/**
 * Bemutató elemek: csapattagok, vélemények, árazótábla, interaktív kör.
 * Képek csak a médiatárból vagy https-ről; színek és szögek blokkra szűkített CSS-változók (CSP: nincs inline style).
 */
final class ShowcaseBlocks
{
    private static int $seq = 0;

    public function __construct(private readonly BlockRenderer $r) {}

    public function register(): void
    {
        $this->r->register('team', fn(array $d): string => $this->team($d));
        $this->r->register('testimonials', fn(array $d): string => $this->testimonials($d));
        $this->r->register('pricing', fn(array $d): string => $this->pricing($d));
        $this->r->register('circle', fn(array $d): string => $this->circle($d));
    }

    private static function pick(array $d, string $k, array $ok): string
    {
        return in_array($d[$k] ?? null, $ok, true) ? (string)$d[$k] : (string)$ok[0];
    }

    /** @return list<array<string,mixed>> */
    private static function items(array $d): array
    {
        return array_values(array_filter(is_array($d['items'] ?? null) ? $d['items'] : [], 'is_array'));
    }

    private function colors(array $d, array $map): string
    {
        $vars = [];
        foreach ($map as $key => $var) $vars[$var] = (string)($d[$key] ?? '');
        return $this->r->scoped('s-sc', $this->r->colorVars($vars));
    }

    private static function initials(string $name): string
    {
        $out = '';
        foreach (preg_split('/\s+/', trim($name)) ?: [] as $w) if ($w !== '' && mb_strlen($out) < 2) $out .= mb_strtoupper(mb_substr($w, 0, 1));
        return $out !== '' ? $out : '?';
    }

    private static function avatar(string $img, string $name, string $cls): string
    {
        $src = BlockRenderer::safeImage($img);
        return $src !== ''
            ? '<img class="' . $cls . '" src="' . Escaper::url($src) . '" alt="' . Escaper::attr($name) . '" loading="lazy">'
            : '<span class="' . $cls . ' is-initials" aria-hidden="true">' . Escaper::html(self::initials($name)) . '</span>';
    }

    // ------------------------------------------------------------------ csapattagok

    private function team(array $d): string
    {
        $items = self::items($d);
        if (!$items) return '';
        $style = self::pick($d, 'style', ['card', 'overlay', 'minimal']);
        $shape = self::pick($d, 'shape', ['square', 'round', 'portrait']);
        $cols = self::pick($d, 'columns', ['3', '2', '4']);
        $cls = "b-team b-team--{$style} b-team-sh-{$shape} b-cols-{$cols}" . $this->colors($d, ['accent' => '--tm-ac', 'bg' => '--tm-bg']);
        $out = '';
        foreach ($items as $it) {
            $name = (string)($it['name'] ?? '');
            $links = '';
            $mail = (string)($it['email'] ?? '');
            if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL)) $links .= '<a href="mailto:' . Escaper::attr($mail) . '" aria-label="E-mail: ' . Escaper::attr($name) . '">' . Icons::svg('mail', 'b-team-ic') . '</a>';
            $url = (string)($it['url'] ?? '');
            if (preg_match('#^https://[^\s<>"]+$#', $url)) $links .= '<a href="' . Escaper::attr($url) . '" target="_blank" rel="noopener" aria-label="Weboldal: ' . Escaper::attr($name) . '">' . Icons::svg('globe', 'b-team-ic') . '</a>';
            $bio = (string)($it['bio'] ?? '');
            $out .= '<article class="b-member"><div class="b-member-media">' . self::avatar((string)($it['image'] ?? ''), $name, 'b-member-img') . '</div>'
                . '<div class="b-member-info"><h3 class="b-member-name">' . Escaper::html($name) . '</h3>'
                . (($it['role'] ?? '') !== '' ? '<p class="b-member-role">' . Escaper::html((string)$it['role']) . '</p>' : '')
                . ($bio !== '' ? '<p class="b-member-bio">' . Escaper::html($bio) . '</p>' : '')
                . ($links !== '' ? '<p class="b-member-links">' . $links . '</p>' : '') . '</div></article>';
        }
        return '<div class="' . $cls . '">' . $out . '</div>';
    }

    // ------------------------------------------------------------------ vélemények

    private function testimonials(array $d): string
    {
        $items = self::items($d);
        if (!$items) return '';
        $layout = self::pick($d, 'layout', ['grid', 'slider', 'single']);
        $style = self::pick($d, 'style', ['card', 'bubble', 'plain']);
        $stars = !empty($d['rating']);
        $cls = "b-testi b-testi--{$layout} b-testi-st-{$style}" . $this->colors($d, ['accent' => '--ts-ac', 'bg' => '--ts-bg']);
        $out = '';
        foreach ($items as $it) {
            $name = (string)($it['name'] ?? '');
            $rate = max(0, min(5, (int)($it['rating'] ?? 5)));
            $starHtml = $stars && $rate > 0 ? '<p class="b-testi-stars" aria-label="' . $rate . ' / 5 csillag">' . str_repeat('<span class="on">★</span>', $rate) . str_repeat('<span>★</span>', 5 - $rate) . '</p>' : '';
            $out .= '<figure class="b-testi-item">' . $starHtml . '<blockquote class="b-testi-text">' . BlockRenderer::inline((string)($it['text'] ?? '')) . '</blockquote>'
                . '<figcaption class="b-testi-who">' . self::avatar((string)($it['image'] ?? ''), $name, 'b-testi-img')
                . '<span><strong>' . Escaper::html($name) . '</strong>' . (($it['role'] ?? '') !== '' ? '<small>' . Escaper::html((string)$it['role']) . '</small>' : '') . '</span></figcaption></figure>';
        }
        $nav = $layout === 'slider' && count($items) > 1
            ? '<div class="b-testi-nav"><button type="button" class="b-testi-prev" aria-label="Előző vélemény">‹</button><button type="button" class="b-testi-next" aria-label="Következő vélemény">›</button></div>' : '';
        return '<div class="' . $cls . '"' . ($layout === 'slider' ? ' data-testi' : '') . '><div class="b-testi-track">' . $out . '</div>' . $nav . '</div>';
    }

    // ------------------------------------------------------------------ árazótábla

    private function pricing(array $d): string
    {
        $items = self::items($d);
        if (!$items) return '';
        $style = self::pick($d, 'style', ['cards', 'outline', 'flat']);
        $cls = "b-pricing b-price--{$style} b-cols-" . min(4, count($items)) . $this->colors($d, ['accent' => '--pr-ac', 'bg' => '--pr-bg']);
        $out = '';
        foreach ($items as $it) {
            $feats = '';
            foreach (preg_split('/\R/', (string)($it['features'] ?? '')) ?: [] as $line) {
                $line = trim($line);
                if ($line === '') continue;
                $off = str_starts_with($line, '-');
                $txt = ltrim($line, "-+ \t");
                $feats .= '<li class="' . ($off ? 'is-off' : 'is-on') . '">' . Icons::svg($off ? 'x' : 'check', 'b-price-ic') . '<span>' . Escaper::html($txt) . '</span>'
                    . ($off ? '<span class="b-sr"> (nem része)</span>' : '') . '</li>';
            }
            $href = (string)($it['href'] ?? '');
            $href = preg_match('#^(/[A-Za-z0-9/_.~%\#-]*|https://[^\s<>"]+|mailto:[^\s<>"]+|tel:[0-9+ ()-]+|\#[A-Za-z0-9_-]*)$#', $href) ? $href : '';
            $feat = !empty($it['featured']);
            $badge = trim((string)($it['badge'] ?? ''));
            $out .= '<article class="b-plan' . ($feat ? ' is-featured' : '') . '">'
                . ($badge !== '' ? '<span class="b-plan-badge">' . Escaper::html($badge) . '</span>' : '')
                . '<h3 class="b-plan-name">' . Escaper::html((string)($it['name'] ?? '')) . '</h3>'
                . (($it['desc'] ?? '') !== '' ? '<p class="b-plan-desc">' . Escaper::html((string)$it['desc']) . '</p>' : '')
                . '<p class="b-plan-price"><strong>' . Escaper::html((string)($it['price'] ?? '')) . '</strong>' . (($it['period'] ?? '') !== '' ? '<span>' . Escaper::html((string)$it['period']) . '</span>' : '') . '</p>'
                . ($feats !== '' ? '<ul class="b-plan-feats">' . $feats . '</ul>' : '')
                . (($it['button'] ?? '') !== '' ? '<a class="b-button ' . ($feat ? 'b-button--primary' : 'b-button--secondary') . ' b-plan-btn" href="' . Escaper::attr($href !== '' ? $href : '#') . '">' . Escaper::html((string)$it['button']) . '</a>' : '')
                . '</article>';
        }
        return '<div class="' . $cls . '">' . $out . '</div>';
    }

    // ------------------------------------------------------------------ interaktív kör

    private function circle(array $d): string
    {
        $items = array_slice(self::items($d), 0, 8);
        if (!$items) return '';
        $uid = 'ic' . (++self::$seq);
        $style = self::pick($d, 'style', ['icons', 'numbers']);
        $trigger = self::pick($d, 'trigger', ['hover', 'click']);
        $cls = "b-circle b-circle--{$style}" . $this->colors($d, ['accent' => '--ic-ac', 'bg' => '--ic-bg']);
        $n = count($items);
        $nodes = '';
        $panels = '';
        foreach ($items as $i => $it) {
            $angle = (int)round(360 / $n * $i);
            $pos = $this->r->scoped('s-ica', '--a:' . $angle . 'deg;');
            $mark = $style === 'numbers' ? '<span class="b-circle-num">' . ($i + 1) . '</span>' : Icons::svg((string)(($it['icon'] ?? '') !== '' ? $it['icon'] : 'star'), 'b-circle-ic');
            $on = $i === 0;
            $nodes .= '<li class="b-circle-node' . $pos . '"><button type="button" class="b-circle-btn' . ($on ? ' is-active' : '') . '" id="' . $uid . '-b' . $i . '" aria-controls="' . $uid . '-p' . $i . '" aria-pressed="' . ($on ? 'true' : 'false') . '">'
                . $mark . '<span class="b-circle-lbl">' . Escaper::html((string)($it['title'] ?? '')) . '</span></button></li>';
            $panels .= '<div class="b-circle-panel" id="' . $uid . '-p' . $i . '"' . ($on ? '' : ' hidden') . '><h3>' . Escaper::html((string)($it['title'] ?? '')) . '</h3>'
                . '<div class="b-rich">' . BlockRenderer::inline((string)($it['text'] ?? '')) . '</div></div>';
        }
        return '<div class="' . $cls . '" data-circle="' . $trigger . '"' . (!empty($d['autoplay']) ? ' data-autoplay' : '') . '>'
            . '<ul class="b-circle-ring">' . $nodes . '</ul><div class="b-circle-center" aria-live="polite">' . $panels . '</div></div>';
    }
}
