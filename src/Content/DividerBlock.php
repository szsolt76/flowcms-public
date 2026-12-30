<?php
declare(strict_types=1);

namespace Flow\Content;

/**
 * Elválasztó (0.51): vonaltípus (sima, szaggatott, pontozott, dupla, színátmenetes, elhalványuló, hullám, cikcakk, ferde csíkos),
 * vastagság, szélesség, igazítás, szín(ek), árnyék / ragyogás, térköz, középen szöveg vagy ikon.
 * Alapbeállítással a kimenet a régi <hr class="b-divider">, így a meglévő oldalak nem változnak.
 */
final class DividerBlock
{
    public const LINES = ['solid', 'dashed', 'dotted', 'double', 'gradient', 'fade', 'wave', 'zigzag', 'stripes'];
    public const SHADOWS = ['none', 's', 'm', 'l', 'glow'];
    public const SPACES = ['m', 'none', 's', 'l', 'xl'];

    public const SCHEMA = [
        'line' => ['enum', self::LINES], 'weight' => ['int', [1, 24], 1], 'width' => ['int', [5, 100], 100],
        'align' => ['enum', ['center', 'left', 'right']], 'round' => ['bool'],
        'color' => ['color'], 'color2' => ['color'],
        'shadow' => ['enum', self::SHADOWS], 'shColor' => ['color'],
        'space' => ['enum', self::SPACES],
        'content' => ['enum', ['none', 'text', 'icon']], 'text' => ['string', 120], 'icon' => ['icon'],
        'pos' => ['enum', ['center', 'left', 'right']], 'fg' => ['color'], 'size' => ['enum', ['m', 's', 'l']],
    ];

    /** @param array<string,mixed> $d */
    public static function render(BlockRenderer $r, array $d): string
    {
        $pick = static fn(string $k, array $ok) => in_array($d[$k] ?? null, $ok, true) ? $d[$k] : $ok[0];
        $line = $pick('line', self::LINES);
        $weight = max(1, min(24, (int)($d['weight'] ?? 1)));
        $width = max(5, min(100, (int)($d['width'] ?? 100)));
        $shadow = $pick('shadow', self::SHADOWS);
        $space = $pick('space', self::SPACES);
        $content = $pick('content', ['none', 'text', 'icon']);
        $text = trim((string)($d['text'] ?? ''));
        $icon = (string)($d['icon'] ?? '');
        if ($content === 'text' && $text === '') $content = 'none';
        if ($content === 'icon' && !isset(Icons::SET[$icon])) $content = 'none';
        $plain = $line === 'solid' && $weight === 1 && $width === 100 && $shadow === 'none' && $space === 'm' && $content === 'none'
            && empty($d['round']) && ($d['color'] ?? '') === '';
        if ($plain) return '<hr class="b-divider">';

        $cls = ['b-dv', 'b-dv--' . $line, 'b-dv-sp-' . $space];
        if ($width < 100) $cls[] = 'b-dv-al-' . $pick('align', ['center', 'left', 'right']);
        if (!empty($d['round'])) $cls[] = 'b-dv-round';
        if ($shadow !== 'none') $cls[] = 'b-dv-sh-' . $shadow;
        $vars = '--dv-h:' . $weight . 'px;';
        if ($width < 100) $vars .= '--dv-w:' . $width . '%;';
        $vars .= $r->colorVars(['--dv-c' => (string)($d['color'] ?? ''), '--dv-c2' => (string)($d['color2'] ?? ''),
            '--dv-shc' => $shadow !== 'none' ? (string)($d['shColor'] ?? '') : '', '--dv-fg' => $content !== 'none' ? (string)($d['fg'] ?? '') : '']);
        $bar = '<span class="b-dv-line"></span>';
        $mid = '';
        if ($content !== 'none') {
            $cls[] = 'b-dv-has b-dv-pos-' . $pick('pos', ['center', 'left', 'right']) . ' b-dv-sz-' . $pick('size', ['m', 's', 'l']);
            $mid = '<span class="b-dv-mid">' . ($content === 'icon' ? Icons::svg($icon, 'b-icon') : htmlspecialchars($text, ENT_QUOTES)) . '</span>';
        }
        return '<div class="' . implode(' ', $cls) . $r->scoped('dv', $vars) . '" role="separator">' . ($mid !== '' ? $bar . $mid . $bar : $bar) . '</div>';
    }
}
