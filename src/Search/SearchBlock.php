<?php
declare(strict_types=1);

namespace Flow\Search;

use Flow\Content\BlockRenderer;
use Flow\Security\Escaper;

/**
 * Kereső elem: mező gombbal (több stílus), vagy csak egy nagyító ikon (pl. a fejlécben a menü mellett), ami
 * kattintásra lenyitja a mezőt. A keresési kör (bejegyzések / oldalak, egy kategória) a beállításokból jön.
 * Élő javaslatok gépelés közben (theme.js FlowSearch, GET /_search).
 */
final class SearchBlock
{
    public function __construct(private readonly BlockRenderer $r) {}

    public function register(): void
    {
        $this->r->register('search', fn(array $d): string => $this->render($d));
    }

    public static function action(): string
    {
        return \Flow\I18n\Languages::prefix(\Flow\I18n\Languages::current()) . '/kereses';
    }

    /** @param string|null $action a beküldés címe (alapból a kereső oldal; a tudásbázis a sajátját adja) */
    public function render(array $d, string $value = '', ?string $action = null): string
    {
        $style = in_array($d['style'] ?? '', ['bar', 'pill', 'minimal', 'icon'], true) ? (string)$d['style'] : 'bar';
        $width = in_array($d['width'] ?? '', ['full', 'l', 'm', 's'], true) ? (string)$d['width'] : 'full';
        $align = in_array($d['align'] ?? '', ['left', 'center', 'right'], true) ? (string)$d['align'] : 'left';
        $source = in_array($d['source'] ?? '', SearchService::SOURCES, true) ? (string)$d['source'] : 'any';
        $cat = max(0, (int)($d['category'] ?? 0));
        $ph = trim((string)($d['placeholder'] ?? '')) !== '' ? (string)$d['placeholder'] : 'Keresés…';
        $btn = trim((string)($d['button'] ?? ''));
        $live = !empty($d['live']);
        $cls = "b-search b-search--{$style} b-search-w-{$width} b-search-a-{$align}"
            . $this->r->scoped('s-srch', $this->r->colorVars(['--srch-ac' => (string)($d['accent'] ?? ''), '--srch-bg' => (string)($d['bg'] ?? ''), '--srch-fg' => (string)($d['fg'] ?? '')]));
        $icon = '<svg class="b-search-ic" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="10.5" cy="10.5" r="6.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M15.5 15.5 21 21" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
        $hidden = ($source !== 'any' ? '<input type="hidden" name="t" value="' . $source . '">' : '') . ($cat > 0 ? '<input type="hidden" name="c" value="' . $cat . '">' : '');
        $form = '<form class="b-search-form" role="search" method="get" action="' . Escaper::attr($action ?? self::action()) . '"' . ($live ? ' data-live="/_search"' . (\Flow\I18n\Languages::enabled() ? ' data-lang="' . Escaper::attr(\Flow\I18n\Languages::htmlLang()) . '"' : '') : '') . '>'
            . '<label class="b-search-field">' . ($style !== 'icon' ? $icon : '') . '<span class="b-search-sr">' . Escaper::html($ph) . '</span>'
            . '<input type="search" name="q" value="' . Escaper::attr($value) . '" placeholder="' . Escaper::attr($ph) . '" autocomplete="off" maxlength="200" required></label>'
            . $hidden
            . '<button type="submit" class="b-search-btn"' . ($btn === '' ? ' aria-label="Keresés"' : '') . '>' . ($btn === '' ? $icon : Escaper::html($btn)) . '</button>'
            . ($live ? '<div class="b-search-sug" role="listbox" hidden></div>' : '')
            . '</form>';
        if ($style === 'icon') {
            return '<div class="' . $cls . '" data-search-toggle><button type="button" class="b-search-open" aria-expanded="false" aria-label="Keresés">' . $icon . '</button>'
                . '<div class="b-search-pop" hidden>' . $form . '</div></div>';
        }
        return '<div class="' . $cls . '">' . $form . '</div>';
    }
}
