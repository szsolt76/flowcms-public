<?php
declare(strict_types=1);

namespace Flow\Theme;

use Flow\Content\BlockSchema;

/**
 * A téma fejléce és lábléce rendes elemekből (oszlopok, logó, menü, gombok, szöveg), mintha kézzel raktuk volna össze:
 * így az Elrendezés szerkesztőjében elemenként módosítható. A sorok „téma-sávos” oszlopblokkok (band: main, top, bar,
 * bottom, cta), a rész pedig a téma elrendezésének osztályát kapja (stílus: tlayout), ettől néz ki a téma szerint.
 */
final class ThemeLayouts
{
    /**
     * @param array<string,mixed> $t a téma értékei
     * @param array<string,string> $info elérhetőségek (ThemeChrome::cleanInfo)
     * @param array<string,mixed>|null $logo a weboldal logó-blokkjának adatai
     * @return list<array<string,mixed>>
     */
    public static function header(array $t, array $info, ?array $logo = null, string $btnUrl = '/'): array
    {
        $layout = ThemeChrome::headerLayout($t);
        $logoB = self::logo($logo, $layout === 'news' ? 'l' : 'm');
        $menu = self::b('menu', ['menu' => -1]);
        $btn = self::button($t, $info, $btnUrl, 's');
        $tag = $info['tagline'] !== '' ? self::b('paragraph', ['text' => self::esc($info['tagline'])]) : null;
        $rows = match ($layout) {
            'cta' => [self::row('main', 'auto', [[$logoB], [$menu, $btn]])],
            'center' => [self::row('main', 'auto', [array_values(array_filter([$logoB, $tag, $menu]))])],
            'topbar' => array_values(array_filter([
                self::topRow($info, ['phone', 'email', 'hours'], $tag),
                self::row('main', 'auto', [[$logoB], [$menu, $btn]]),
            ])),
            'news' => array_values(array_filter([
                self::topRow($info, ['phone', 'email'], null),
                self::row('main', 'auto', [array_values(array_filter([$logoB, $tag]))]),
                self::row('bar', 'auto', [[$menu]]),
            ])),
            'split' => [self::row('main', 'auto', [[$logoB], [$menu], [self::b('search', ['style' => 'icon', 'placeholder' => 'Keresés…', 'live' => true]), $btn]])],
            default => [self::row('main', 'auto', [[$logoB], [$menu]])],
        };
        return BlockSchema::sanitize($rows);
    }

    /** @param array<string,mixed> $t @param array<string,string> $info @return list<array<string,mixed>> */
    public static function footer(array $t, array $info, ?array $logo = null, string $btnUrl = '/'): array
    {
        $layout = ThemeChrome::footerLayout($t);
        $name = trim((string)($logo['text'] ?? ''));
        $copy = self::b('paragraph', ['text' => '© {ev} ' . ($name !== '' ? self::esc($name) : '{oldal}')]);
        $fmenu = self::b('menu', ['menu' => -2]);
        $about = $info['about'] !== '' ? self::b('paragraph', ['text' => self::esc($info['about'])]) : null;
        $cols = function () use ($info, $logo, $about): array {
            $c = [array_values(array_filter([self::logo($logo, 'm'), $about]))];
            $c[] = [self::h('Oldalak'), self::b('menu', ['menu' => -1])];
            $contact = self::contacts($info, ['address', 'phone', 'email'], false);
            if ($contact) $c[] = array_merge([self::h('Elérhetőség')], $contact);
            if ($info['hours'] !== '' || $info['tagline'] !== '') {
                $c[] = array_values(array_filter([
                    self::h($info['hours'] !== '' ? 'Nyitvatartás' : 'Rólunk'),
                    $info['hours'] !== '' ? self::b('paragraph', ['text' => self::esc($info['hours'])]) : null,
                    $info['tagline'] !== '' ? self::b('paragraph', ['text' => '<em>' . self::esc($info['tagline']) . '</em>']) : null,
                ]));
            }
            return self::row('main', 'equal', $c, 'l');
        };
        $bottom = fn() => self::row('bottom', 'auto', [[$copy], [$fmenu]]);
        $rows = match ($layout) {
            'center' => [self::row('main', 'auto', [array_values(array_filter([self::logo($logo, 'm'), $about, $fmenu, $copy]))])],
            'columns' => [$cols(), $bottom()],
            'cta' => [
                self::row('cta', 'auto', [[self::h($info['ctaTitle'] !== '' ? $info['ctaTitle'] : 'Kérdése van? Keressen minket!', 2)], [self::button($t, $info, $btnUrl, 'l', 'Kapcsolat')]]),
                $cols(), $bottom(),
            ],
            default => [self::row('main', 'auto', [[$copy], [$fmenu]])],
        };
        return BlockSchema::sanitize($rows);
    }

    /**
     * A téma oldalsávja: kereső, bemutatkozás, legfrissebb bejegyzések (mintaoldalon a profil címei), elérhetőség, gomb.
     * @param array<string,mixed>|null $profile mintaoldalon a témaprofil
     * @return list<array<string,mixed>>
     */
    public static function sidebar(array $t, array $info, ?array $profile = null, string $btnUrl = '/'): array
    {
        $about = $info['about'] !== '' ? $info['about'] : (string)($profile['about'] ?? '');
        $b = [self::b('search', ['style' => 'bar', 'placeholder' => 'Keresés…', 'button' => 'Keresés', 'width' => 'full', 'live' => true])];
        if ($about !== '') array_push($b, self::h('Rólunk'), self::b('paragraph', ['text' => self::esc($about)]));
        $b[] = self::h('Legfrissebb');
        $b[] = $profile !== null
            ? self::b('list', ['items' => array_map(static fn($c) => '<a href="#">' . self::esc((string)$c[1]) . '</a>', $profile['cards'])])
            : self::b('posts', ['source' => 'post', 'count' => 4, 'style' => 'compact', 'showImage' => false, 'showExcerpt' => false, 'showDate' => true, 'more' => false]);
        $contact = self::contacts($info, ['phone', 'email', 'address']);
        if ($contact) $b = array_merge($b, [self::h('Elérhetőség')], $contact);
        $b[] = self::button($t, $info, $btnUrl, 'm', $profile['btn'] ?? 'Kapcsolat');
        return BlockSchema::sanitize($b);
    }

    /** @param list<list<array<string,mixed>|null>> $cols */
    private static function row(string $band, string $layout, array $cols, string $gap = 'm'): array
    {
        $cols = array_map(static fn(array $c) => ['children' => array_values(array_filter($c))], $cols);
        return ['type' => 'columns', 'data' => ['layout' => $layout, 'valign' => 'center', 'gap' => $gap, 'band' => $band], 'children' => $cols];
    }

    /** Felső sáv: elérhetőségek balra, szlogen jobbra; null, ha nincs mit mutatni. */
    private static function topRow(array $info, array $keys, ?array $right): ?array
    {
        $items = self::contacts($info, $keys, true);
        if (!$items) return $right !== null ? self::row('top', 'auto', [[$right]]) : null;
        return self::row('top', 'auto', $right !== null ? [$items, [$right]] : [$items]);
    }

    /** Elérhetőségek ikonos, szöveges gombként (telefon, e-mail kattintható). @return list<array<string,mixed>> */
    private static function contacts(array $info, array $keys, bool $inline = true): array
    {
        $icons = ['phone' => 'phone', 'email' => 'mail', 'hours' => 'clock', 'address' => 'map-pin'];
        $out = [];
        foreach ($keys as $k) {
            $v = $info[$k] ?? '';
            if ($v === '') continue;
            $href = match ($k) {
                'phone' => 'tel:' . (preg_replace('/[^0-9+]/', '', $v) ?? ''),
                'email' => filter_var($v, FILTER_VALIDATE_EMAIL) ? 'mailto:' . $v : '#',
                default => '#',
            };
            $out[] = self::b('button', ['label' => $v, 'href' => $href, 'style' => 'text', 'size' => 's', 'icon' => $icons[$k], 'iconPos' => 'left']);
        }
        return $out;
    }

    private static function button(array $t, array $info, string $btnUrl, string $size, string $fallback = 'Kapcsolat'): array
    {
        $d = ['label' => $info['btn'] !== '' ? $info['btn'] : $fallback, 'href' => $info['btnUrl'] !== '' ? $info['btnUrl'] : $btnUrl, 'style' => 'primary', 'size' => $size];
        // ha a fejléc háttere közel azonos a kiemelő színnel, a gomb fordított színű (különben beleolvadna)
        $hd = (string)($t['hdBg'] ?? '');
        if ($size === 's' && ThemeChrome::near($hd, (string)($t['accent'] ?? ''))) {
            $fg = (string)($t['hdFg'] ?? '') !== '' ? (string)$t['hdFg'] : '#ffffff';
            $d += ['bg' => $fg, 'bd' => $fg, 'fg' => $hd];
        }
        return self::b('button', $d);
    }

    private static function logo(?array $logo, string $size): array
    {
        $d = $logo ?? ['image' => '', 'text' => '', 'showText' => true];
        $d['size'] = $size;
        return self::b('logo', $d);
    }

    private static function h(string $text, int $level = 3): array
    {
        return self::b('heading', ['text' => $text, 'level' => $level]);
    }

    private static function b(string $type, array $data): array
    {
        return ['type' => $type, 'data' => $data];
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }
}
