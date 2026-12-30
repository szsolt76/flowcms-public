<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Core\Settings;

/**
 * A teljes weboldal kerete: tartalomszélesség, dobozos elrendezés, a háttér (szín, színátmenet, kép) és az árnyék.
 * A beállítás a settings táblában van (site_style, JSON); a kimenet osztályok + CSS-változók,
 * így a szerkesztő élő előnézete (CSSOM) és a kiszolgált oldal ugyanazt a CSS-t használja.
 */
final class SiteStyle
{
    public const KEY = 'site_style';
    /** Az első érték az alapértelmezés. */
    public const STYLE = [
        'layout'    => ['enum', ['full', 'boxed']],
        'width'     => ['enum', ['1152', '960', '1040', '1280', '1440', '1600', '1920']],
        'bgType'    => ['enum', ['none', 'color', 'gradient', 'image']],
        'bgColor'   => ['color'],
        'gradFrom'  => ['color'], 'gradTo' => ['color'],
        'gradKind'  => ['enum', ['linear', 'radial']],
        'gradAngle' => ['enum', ['180', '135', '90', '45', '0']],
        'bgImage'   => ['url'],
        'bgSize'    => ['enum', ['cover', 'contain', 'repeat', 'auto']],
        'bgPos'     => ['enum', ['center', 'top', 'bottom']],
        'bgFixed'   => ['bool'],
        'bgOpacity' => ['int', [5, 100], 100],
        'bgBlur'    => ['int', [0, 20], 0],
        'bgMask'    => ['enum', ['none', 'fade-bottom', 'fade-top', 'fade-sides', 'vignette', 'diagonal']],
        'ovColor'   => ['color'],
        'ovOpacity' => ['int', [0, 90], 0],
        'pattern'   => ['enum', ['none', 'dots', 'grid', 'lines']],
        'patColor'  => ['color'],
        'boxBg'     => ['color'],
        'shadow'    => ['enum', ['m', 'none', 's', 'l']],
        'radius'    => ['enum', ['none', 's', 'm', 'l']],
        'margin'    => ['enum', ['m', 'none', 's', 'l']],
    ];
    /** A háttér beállításai: ezeket egy oldal felülírhatja (content.bg). */
    public const BG_KEYS = ['bgType', 'bgColor', 'gradFrom', 'gradTo', 'gradKind', 'gradAngle', 'bgImage', 'bgSize', 'bgPos', 'bgFixed',
        'bgOpacity', 'bgBlur', 'bgMask', 'ovColor', 'ovOpacity', 'pattern', 'patColor'];
    private const COLOR = '/^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/i';
    /** Saját feltöltés vagy https kép; csak CSS url("…")-be biztonságosan írható karakterek. */
    public const URL = '#^(/uploads/[A-Za-z0-9/._-]+|https://[A-Za-z0-9.-]+(/[A-Za-z0-9/._~%+=&-]*)?)$#';

    public function __construct(private readonly Settings $settings) {}

    /** @return array<string,mixed> */
    public function get(): array
    {
        return self::sanitize(json_decode($this->settings->get(self::KEY, '{}'), true));
    }

    public function save(mixed $style): void
    {
        $this->settings->set(self::KEY, json_encode(self::sanitize($style), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    /** @return array<string,mixed> */
    public static function sanitize(mixed $style): array
    {
        $style = is_array($style) ? $style : [];
        $out = [];
        foreach (self::STYLE as $k => $spec) {
            $v = $style[$k] ?? null;
            $out[$k] = match ($spec[0]) {
                'color' => is_string($v) && preg_match(self::COLOR, $v) ? strtolower($v) : '',
                'enum'  => is_scalar($v) && in_array((string)$v, $spec[1], true) ? (string)$v : $spec[1][0],
                'bool'  => (bool)$v,
                'url'   => is_string($v) && strlen($v) <= 2000 && preg_match(self::URL, $v) ? $v : '',
                'int'   => is_numeric($v) ? max($spec[1][0], min($spec[1][1], (int)$v)) : $spec[2],
            };
        }
        return $out;
    }

    /**
     * Egy oldal saját háttere (content.bg JSON): bgType 'inherit' (vagy üres) = a weboldal beállítása,
     * 'none' = a téma alapháttere; egyébként az oldal háttér-beállításai felülírják a weboldaléit.
     * @return array<string,mixed>|null
     */
    public static function sanitizePageBg(mixed $bg): ?array
    {
        if (!is_array($bg) || !in_array($bg['bgType'] ?? '', ['none', 'color', 'gradient', 'image'], true)) return null;
        return array_intersect_key(self::sanitize($bg), array_flip(self::BG_KEYS));
    }

    /** @param array<string,mixed> $site @param array<string,mixed>|null $page */
    public static function withPage(array $site, ?array $page): array
    {
        return $page === null ? $site : array_merge($site, $page);
    }

    /** A <body> osztályai. @param array<string,mixed> $s */
    public static function classes(array $s): string
    {
        $cls = ['site-' . $s['layout']];
        if ($s['layout'] === 'boxed') {
            $cls[] = 'site-sh-' . $s['shadow'];
            $cls[] = 'site-r-' . $s['radius'];
            $cls[] = 'site-m-' . $s['margin'];
        }
        $bg = self::background($s);
        if ($bg !== null) {
            $cls[] = 'site-has-bg';
            if ($bg[1] !== 'none') {
                // kép / színátmenet külön rétegen: átlátszóság, elmosás, maszk
                $cls[] = 'site-bg-layer';
                if ($s['bgType'] === 'gradient') $cls[] = 'site-bg-grad';
                else {
                    $cls[] = 'site-bg-' . $s['bgSize'];
                    $cls[] = 'site-bgp-' . $s['bgPos'];
                    if ($s['bgFixed']) $cls[] = 'site-bg-fixed';
                }
                if ($s['bgMask'] !== 'none') $cls[] = 'site-bgm-' . $s['bgMask'];
                if ($s['bgBlur'] > 0) $cls[] = 'site-bg-blur';
            }
            if ($s['ovOpacity'] > 0 || $s['pattern'] !== 'none') $cls[] = 'site-bg-ov';
            if ($s['pattern'] !== 'none') $cls[] = 'site-pat-' . $s['pattern'];
        }
        return implode(' ', $cls);
    }

    /** CSS-változók a <body>-ra (a nonce-os <style> blokkba). @param array<string,mixed> $s */
    public static function css(array $s): string
    {
        $w = (int)$s['width'];
        $vars = "--site-w:{$w}px;--max:" . ($s['layout'] === 'boxed' ? 'calc(var(--site-w) - 2.5rem)' : "{$w}px") . ';';
        if ($s['boxBg'] !== '') $vars .= "--site-box:{$s['boxBg']};";
        $bg = self::background($s);
        if ($bg !== null) {
            $vars .= "--site-bg-c:{$bg[0]};--site-bg-i:{$bg[1]};";
            if ($s['bgOpacity'] < 100) $vars .= '--site-bg-o:' . ($s['bgOpacity'] / 100) . ';';
            if ($s['bgBlur'] > 0) $vars .= "--site-bg-f:blur({$s['bgBlur']}px);";
            if ($s['ovOpacity'] > 0) $vars .= '--site-ov:color-mix(in srgb, ' . ($s['ovColor'] !== '' ? $s['ovColor'] : '#000000') . " {$s['ovOpacity']}%, transparent);";
            if ($s['pattern'] !== 'none' && $s['patColor'] !== '') $vars .= "--site-pat-c:{$s['patColor']};";
        }
        return "body{{$vars}}";
    }

    /**
     * A háttér: [szín, kép/színátmenet] – null, ha nincs (a téma alapértelmezése marad).
     * @param array<string,mixed> $s
     * @return array{0:string,1:string}|null
     */
    public static function background(array $s): ?array
    {
        return match ($s['bgType']) {
            'color'    => $s['bgColor'] !== '' ? [$s['bgColor'], 'none'] : null,
            'gradient' => $s['gradFrom'] !== '' || $s['gradTo'] !== '' ? ['transparent', self::gradient($s)] : null,
            'image'    => $s['bgImage'] !== '' ? [$s['bgColor'] !== '' ? $s['bgColor'] : 'transparent', 'url("' . $s['bgImage'] . '")'] : null,
            default    => null,
        };
    }

    /** @param array<string,mixed> $s */
    public static function gradient(array $s): string
    {
        $from = $s['gradFrom'] !== '' ? $s['gradFrom'] : '#ffffff';
        $to = $s['gradTo'] !== '' ? $s['gradTo'] : '#ffffff';
        return $s['gradKind'] === 'radial'
            ? "radial-gradient(circle at center, {$from}, {$to})"
            : "linear-gradient({$s['gradAngle']}deg, {$from}, {$to})";
    }
}
