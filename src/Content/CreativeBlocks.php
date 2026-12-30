<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Security\Escaper;

/**
 * Látványos blokkok: kétszínű címsor, animált szöveg, felhívás (CTA), valamint a kreatív gomb belseje.
 * Színek csak ellenőrzött #rrggbb(aa) értékekből, a blokkra szűkített CSS-változóként (CSP: nincs inline style).
 */
final class CreativeBlocks
{
    public function __construct(private readonly BlockRenderer $r) {}

    public function register(): void
    {
        $this->r->register('dualhead', fn(array $d): string => $this->dualhead($d));
        $this->r->register('fancytext', fn(array $d): string => $this->fancytext($d));
        $this->r->register('cta', fn(array $d): string => $this->cta($d));
        $this->r->register('langswitch', fn(array $d): string => self::langSwitch($d));
    }

    private static function pick(array $d, string $k, array $ok): string
    {
        return in_array($d[$k] ?? null, $ok, true) ? (string)$d[$k] : (string)$ok[0];
    }

    private static function font(array $d): string
    {
        $f = (string)($d['font'] ?? '');
        return $f !== '' && preg_match('/^[a-z0-9-]{1,60}$/', $f) ? ' ff-' . $f : '';
    }

    /** Gomb belseje: ikon, felirat, másodlagos szöveg. @return array{0:string,1:string} [osztályok, HTML] */
    public static function buttonInner(array $d, string $labelKey = 'label', ?string $sub = null, string $icon = '', string $iconPos = 'left', string $subMode = 'below'): array
    {
        $cls = [];
        $label = '<span class="b-btn-label">' . Escaper::html((string)($d[$labelKey] ?? '')) . '</span>';
        $txt = $label;
        if ($sub !== null && trim($sub) !== '') {
            $txt .= '<span class="b-btn-sub">' . Escaper::html($sub) . '</span>';
            $cls[] = 'has-sub sub-' . ($subMode === 'swap' ? 'swap' : 'below');
        }
        $html = '<span class="b-btn-txt">' . $txt . '</span>';
        if ($icon !== '' && ($svg = Icons::svg($icon, 'b-btn-ic')) !== '') {
            $cls[] = 'has-icon icon-' . ($iconPos === 'right' ? 'right' : 'left');
            $html = $iconPos === 'right' ? $html . $svg : $svg . $html;
        }
        return [implode(' ', $cls), '<span class="b-btn-in">' . $html . '</span>'];
    }

    public static function effectClass(array $d): string
    {
        $fx = self::pick($d, 'effect', BlockSchema::BUTTON_EFFECTS);
        return $fx === 'none' ? '' : 'fxb fxb-' . $fx;
    }

    /** Kétszínű címsor. */
    private function dualhead(array $d): string
    {
        $style = self::pick($d, 'style', ['color', 'gradient', 'marker', 'underline', 'outline', 'pill']);
        $layout = self::pick($d, 'layout', ['inline', 'stacked']);
        $align = self::pick($d, 'align', ['center', 'left', 'right']);
        $level = max(1, min(6, (int)($d['level'] ?? 2)));
        $cls = "b-dh b-dh--{$style} b-dh--{$layout} b-align-{$align}";
        $cls .= $this->r->scoped('s-dh', $this->r->colorVars(['--dh-1' => $d['c1'] ?? '', '--dh-2' => $d['c2'] ?? '', '--dh-3' => $d['c3'] ?? '', '--dh-sub' => $d['cSub'] ?? '']));
        $parts = '';
        foreach (['before' => 'a', 'mark' => 'm', 'after' => 'c'] as $k => $c) {
            $t = trim((string)($d[$k] ?? ''));
            if ($t !== '') $parts .= ($parts !== '' && $layout === 'inline' ? ' ' : '') . "<span class=\"b-dh-{$c}\">" . Escaper::html($t) . '</span>';
        }
        if ($parts === '') return '';
        $out = '';
        if (($svg = Icons::svg((string)($d['icon'] ?? ''), 'b-dh-icon')) !== '') $out .= $svg;
        if (($k = trim((string)($d['kicker'] ?? ''))) !== '') $out .= '<p class="b-dh-kicker">' . Escaper::html($k) . '</p>';
        $out .= "<h{$level} class=\"b-dh-title" . self::font($d) . "\">{$parts}</h{$level}>";
        if (!empty($d['line'])) $out .= '<span class="b-dh-line" aria-hidden="true"></span>';
        if (($s = trim((string)($d['sub'] ?? ''))) !== '') $out .= '<p class="b-dh-sub">' . nl2br(Escaper::html($s), false) . '</p>';
        return "<div class=\"{$cls}\">{$out}</div>";
    }

    /** @return list<string> */
    public static function words(string $raw): array
    {
        $w = array_values(array_filter(array_map('trim', preg_split('/\R/u', $raw) ?: []), static fn($x) => $x !== ''));
        return array_slice(array_map(static fn($x) => mb_substr($x, 0, 120), $w), 0, 20);
    }

    /** Animált szöveg: a szavakat a theme.js (FlowFancy) váltogatja; JS nélkül / csökkentett mozgásnál az első látszik. */
    private function fancytext(array $d): string
    {
        $words = self::words((string)($d['words'] ?? ''));
        if (!$words) return '';
        $tag = self::pick($d, 'tag', ['h2', 'h1', 'h3', 'h4', 'p']);
        $effect = self::pick($d, 'effect', ['typing', 'fade-up', 'fade-down', 'fade', 'zoom', 'flip', 'blur', 'slide']);
        $align = self::pick($d, 'align', ['center', 'left', 'right']);
        $cls = "b-fancy b-fancy--{$effect} b-align-{$align}" . self::font($d);
        $cls .= $this->r->scoped('s-fy', $this->r->colorVars(['--fy-fg' => $d['fg'] ?? '', '--fy-ac' => $d['accent'] ?? '', '--fy-acbg' => $d['accentBg'] ?? '']));
        if (preg_match('/^#[0-9a-f]{6}/i', (string)($d['accentBg'] ?? ''))) $cls .= ' has-bg';
        $attrs = ' data-fancy="' . $effect . '" data-pause="' . max(500, min(10000, (int)($d['pause'] ?? 2200)))
            . '" data-speed="' . max(20, min(300, (int)($d['speed'] ?? 70))) . '" data-loop="' . (($d['loop'] ?? true) ? '1' : '0')
            . '" data-words="' . Escaper::attr((string)json_encode($words, JSON_UNESCAPED_UNICODE)) . '"';
        $pre = trim((string)($d['prefix'] ?? ''));
        $suf = trim((string)($d['suffix'] ?? ''));
        $cursor = $effect === 'typing' && !empty($d['cursor']) ? '<span class="b-fancy-cursor" aria-hidden="true"></span>' : '';
        $html = ($pre !== '' ? Escaper::html($pre) . ' ' : '')
            . '<span class="b-fancy-sr">' . Escaper::html(implode(', ', $words)) . '</span>'
            . '<span class="b-fancy-words" aria-hidden="true"><span class="b-fancy-w">' . Escaper::html($words[0]) . '</span>' . $cursor . '</span>'
            . ($suf !== '' ? ' ' . Escaper::html($suf) : '');
        return "<{$tag} class=\"{$cls}\"{$attrs}>{$html}</{$tag}>";
    }

    /** Nyelvváltó. Egynyelvű oldalon nem jelenik meg. */
    public static function langSwitch(array $d): string
    {
        if (!\Flow\I18n\Languages::enabled()) return '';
        $style = self::pick($d, 'style', ['inline', 'pills', 'dropdown']);
        $label = self::pick($d, 'label', ['name', 'code', 'both']);
        $align = self::pick($d, 'align', ['left', 'center', 'right']);
        $flag = self::pick($d, 'flag', ['none', 'before', 'only']);
        $shape = self::pick($d, 'flagShape', ['rect', 'round']);
        $cur = \Flow\I18n\Languages::htmlLang();
        $text = static function (string $code, string $name) use ($label, $flag): string {
            $txt = match ($label) {
                'code' => strtoupper($code), 'both' => Escaper::html($name) . ' <span class="b-ls-code">' . strtoupper($code) . '</span>', default => Escaper::html($name),
            };
            if ($flag === 'none') return $txt;
            $svg = \Flow\I18n\Flags::svg(\Flow\I18n\Languages::flag($code), 'b-ls-flag');
            if ($svg === '') return $txt; // nincs hozzá zászló: marad a felirat
            return $flag === 'only' ? $svg . '<span class="b-ls-sr">' . Escaper::html($name) . '</span>' : $svg . '<span class="b-ls-txt">' . $txt . '</span>';
        };
        $items = '';
        foreach (\Flow\I18n\Languages::all() as $code => $name) {
            $isCur = $code === $cur;
            if ($isCur && !empty($d['hideCurrent']) && $style !== 'dropdown') continue;
            $url = \Flow\I18n\Languages::$alternates[$code] ?? (\Flow\I18n\Languages::hasHome($code) ? \Flow\I18n\Languages::homeUrl($code) : null);
            if ($url === null && !$isCur) continue; // ezen a nyelven még nincs mit mutatni
            $url ??= \Flow\I18n\Languages::homeUrl($code);
            $items .= '<li><a href="' . Escaper::attr($url) . '" hreflang="' . $code . '" lang="' . $code . '"' . ($isCur ? ' aria-current="true" class="is-current"' : '')
                . ($label === 'code' || $flag === 'only' ? ' title="' . Escaper::attr($name) . '"' : '') . '>' . $text($code, $name) . '</a></li>';
        }
        $all = \Flow\I18n\Languages::all();
        $fx = $flag === 'none' ? '' : ' b-ls--flag-' . $flag . ' b-ls--' . $shape;
        if ($style === 'dropdown') {
            return '<div class="b-ls b-ls--dropdown' . $fx . ' b-align-' . $align . '"><details><summary aria-label="Nyelv">' . $text($cur, $all[$cur] ?? $cur)
                . '</summary><ul>' . $items . '</ul></details></div>';
        }
        return '<nav class="b-ls b-ls--' . $style . $fx . ' b-align-' . $align . '" aria-label="Nyelv"><ul>' . $items . '</ul></nav>';
    }

    /** Felhívás (call to action). */
    private function cta(array $d): string
    {
        $layout = self::pick($d, 'layout', ['banner', 'center', 'image-left', 'image-right', 'cover']);
        $pad = self::pick($d, 'pad', ['m', 's', 'l']);
        $shadow = self::pick($d, 'shadow', ['none', 's', 'm', 'l']);
        $vars = $this->r->colorVars(['--cta-bg' => $d['bg'] ?? '', '--cta-bg2' => $d['bg2'] ?? '', '--cta-fg' => $d['fg'] ?? '',
            '--cta-ac' => $d['accent'] ?? '', '--cta-acfg' => $d['accentFg'] ?? '']);
        if ((int)($d['radius'] ?? 16) !== 16) $vars .= '--cta-r:' . max(0, min(60, (int)$d['radius'])) . 'px;';
        $img = BlockRenderer::safeImage((string)($d['image'] ?? ''));
        if ($layout === 'cover' && $img !== '') $vars .= '--cta-img:url("' . $img . '");--cta-ov:' . (max(0, min(90, (int)($d['overlay'] ?? 50))) / 100) . ';';
        $cls = "b-cta b-cta--{$layout} b-cta-pad-{$pad} b-cta-shadow-{$shadow}";
        if (preg_match('/^#[0-9a-f]{6}/i', (string)($d['bg2'] ?? ''))) $cls .= ' has-grad';
        if ($layout === 'cover' && $img !== '') $cls .= ' has-img';
        $cls .= $this->r->scoped('s-cta', $vars);

        $body = '';
        if (($svg = Icons::svg((string)($d['icon'] ?? ''), 'b-cta-icon')) !== '') $body .= $svg;
        if (($k = trim((string)($d['kicker'] ?? ''))) !== '') $body .= '<p class="b-cta-kicker">' . Escaper::html($k) . '</p>';
        if (($t = trim((string)($d['title'] ?? ''))) !== '') $body .= '<h2 class="b-cta-title">' . Escaper::html($t) . '</h2>';
        if (($d['text'] ?? '') !== '') $body .= '<p class="b-cta-text">' . BlockRenderer::inline((string)$d['text']) . '</p>';
        $btns = '';
        $fx = self::effectClass($d);
        foreach ([1 => 'primary', 2 => 'secondary'] as $i => $style) {
            $label = trim((string)($d['btn' . $i] ?? ''));
            if ($label === '') continue;
            $href = Escaper::url((string)($d['href' . $i] ?? '') ?: '#');
            $btns .= "<a class=\"b-button b-button--{$style} b-cta-btn{$i}" . ($fx !== '' ? " {$fx}" : '') . "\" href=\"{$href}\"><span class=\"b-btn-in\"><span class=\"b-btn-txt\"><span class=\"b-btn-label\">" . Escaper::html($label) . '</span></span></span></a>';
        }
        $content = "<div class=\"b-cta-body\">{$body}</div>" . ($btns !== '' ? "<div class=\"b-cta-actions\">{$btns}</div>" : '');
        $media = '';
        if (in_array($layout, ['image-left', 'image-right'], true)) {
            $media = $img !== '' ? '<div class="b-cta-media"><img src="' . Escaper::url($img) . '" alt="" loading="lazy" decoding="async"></div>' : '';
            if ($media === '') $cls .= ' no-media';
        }
        return "<section class=\"{$cls}\">{$media}<div class=\"b-cta-content\">{$content}</div></section>";
    }
}
