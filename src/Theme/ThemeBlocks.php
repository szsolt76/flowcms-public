<?php
declare(strict_types=1);

namespace Flow\Theme;

use Flow\Content\BlockRenderer;
use Flow\Core\Settings;
use Flow\Database\Connection;
use Flow\Menu\MenuManager;

/**
 * „Téma fejléc” és „Téma lábléc” elem: a téma saját fejléce / lábléce szerkeszthető elemként az Elrendezés részeiben.
 * Témaválasztáskor ezek kerülnek a fejlécbe és a láblécbe (ThemeParts). Üres mező = a téma, illetve a Témák oldal adatai.
 */
final class ThemeBlocks
{
    public function __construct(private readonly BlockRenderer $r, private readonly Connection $db) {}

    public function register(): void
    {
        $this->r->register('themeheader', fn(array $d): string => $this->render('header', $d));
        $this->r->register('themefooter', fn(array $d): string => $this->render('footer', $d));
    }

    /** @param array<string,mixed> $d */
    private function render(string $kind, array $d): string
    {
        $settings = new Settings($this->db);
        $tm = new ThemeManager($settings);
        $tokens = ThemeChrome::$tokens ?: $tm->tokensFor();
        if (!MenuManager::$theme) MenuManager::$theme = ThemeManager::menuStyle($tokens);
        $info = $tm->info();
        foreach (ThemeChrome::INFO as $k => $_) {
            if (is_string($d[$k] ?? null) && trim($d[$k]) !== '') $info[$k] = $d[$k];
        }
        $info = ThemeChrome::cleanInfo($info);
        $img = (string)($d['logo'] ?? '');
        $text = trim((string)($d['logoText'] ?? ''));
        $logo = $img !== '' || $text !== '' ? ['image' => $img, 'text' => $text, 'showText' => $img === '' || empty($d['noName'])] : null;
        $tc = new ThemeChrome($this->r, new MenuManager($this->db), (string)$settings->get('site_name', 'FlowCMS'));
        $o = ['layout' => (string)($d['layout'] ?? ''), 'menu' => (int)($d['menu'] ?? ($kind === 'header' ? -1 : -2)), 'logo' => $logo];
        if ($kind === 'header') {
            $o['search'] = ($d['search'] ?? 'show') !== 'hide';
            return $tc->headerBlock($tokens, $info, null, ThemeChrome::$path, $o);
        }
        $o['menu2'] = (int)($d['menu2'] ?? -1);
        $o['copy'] = (string)($d['copy'] ?? '');
        return $tc->footerBlock($tokens, $info, null, ThemeChrome::$path, $o);
    }
}
