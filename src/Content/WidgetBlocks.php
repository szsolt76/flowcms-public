<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Database\Connection;
use Flow\Security\Escaper;

/**
 * Tagoló és információs elemek: fülek, harmonika, folyamatjelző, jellemzőlista, morzsamenü.
 * Minden szöveg tisztított; a színek és százalékok blokkra szűkített CSS-változók (CSP: nincs inline style).
 * JavaScript nélkül is használhatók: a fülek első panele látszik, a harmonika natív <details>.
 */
final class WidgetBlocks
{
    private static int $seq = 0;

    public function __construct(private readonly BlockRenderer $r, private readonly Connection $db) {}

    public function register(): void
    {
        $this->r->register('tabs', fn(array $d, array $children = []): string => $this->tabs($d, $children));
        $this->r->register('accordion', fn(array $d, array $children = []): string => $this->accordion($d, $children));
        $this->r->register('progress', fn(array $d): string => $this->progress($d));
        $this->r->register('features', fn(array $d): string => $this->features($d));
        $this->r->register('breadcrumbs', fn(array $d): string => $this->breadcrumbs($d));
    }

    private static function pick(array $d, string $k, array $ok): string
    {
        return in_array($d[$k] ?? null, $ok, true) ? (string)$d[$k] : (string)$ok[0];
    }

    private function colors(array $d, array $map): string
    {
        $vars = [];
        foreach ($map as $key => $var) $vars[$var] = (string)($d[$key] ?? '');
        return $this->r->scoped('s-wg', $this->r->colorVars($vars));
    }

    /** @return list<array<string,mixed>> */
    private static function items(array $d): array
    {
        return array_values(array_filter(is_array($d['items'] ?? null) ? $d['items'] : [], 'is_array'));
    }

    /** Egy fül / harmonika-elem tartalma: a belehúzott elemek, vagy (régi oldalakon) a formázott szöveg. */
    private function body(array $it, array $children, int $i, string $cls): string
    {
        $kids = is_array($children[$i]['children'] ?? null) ? $children[$i]['children'] : [];
        if ($kids !== []) return '<div class="' . $cls . ' b-panel-blocks">' . $this->r->renderAll($kids) . '</div>';
        return '<div class="' . $cls . ' b-rich">' . BlockRenderer::inline((string)($it['body'] ?? '')) . '</div>';
    }

    // ------------------------------------------------------------------ fülek

    private function tabs(array $d, array $children = []): string
    {
        $items = self::items($d);
        if (!$items) return '';
        $uid = 'tb' . (++self::$seq);
        $style = self::pick($d, 'style', ['underline', 'pills', 'boxed', 'vertical']);
        $align = self::pick($d, 'align', ['left', 'center', 'stretch']);
        $active = max(0, min(count($items) - 1, (int)($d['active'] ?? 1) - 1));
        $cls = "b-tabs b-tabs--{$style} b-tabs-al-{$align}" . $this->colors($d, ['accent' => '--tb-ac', 'bg' => '--tb-bg']);
        $nav = '';
        $panels = '';
        foreach ($items as $i => $it) {
            $on = $i === $active;
            $icon = ($it['icon'] ?? '') !== '' ? Icons::svg((string)$it['icon'], 'b-tab-ic') : '';
            $nav .= '<button type="button" role="tab" class="b-tab' . ($on ? ' is-active' : '') . '" id="' . $uid . '-t' . $i . '" aria-controls="' . $uid . '-p' . $i . '" aria-selected="' . ($on ? 'true' : 'false') . '"' . ($on ? '' : ' tabindex="-1"') . '>'
                . $icon . '<span>' . Escaper::html((string)($it['title'] ?? '')) . '</span></button>';
            $panels .= '<div role="tabpanel" class="b-tab-panel" id="' . $uid . '-p' . $i . '" aria-labelledby="' . $uid . '-t' . $i . '"' . ($on ? '' : ' hidden') . '>'
                . $this->body($it, $children, $i, 'b-tab-body') . '</div>';
        }
        return '<div class="' . $cls . '" data-tabs><div class="b-tab-list" role="tablist">' . $nav . '</div><div class="b-tab-panels">' . $panels . '</div></div>';
    }

    // ------------------------------------------------------------------ harmonika

    private function accordion(array $d, array $children = []): string
    {
        $items = self::items($d);
        if (!$items) return '';
        $uid = 'acd' . (++self::$seq);
        $style = self::pick($d, 'style', ['bordered', 'separated', 'minimal', 'filled']);
        $icon = self::pick($d, 'icon', ['chevron', 'plus']);
        $multi = !empty($d['multi']);
        $cls = "b-acc-list b-accd--{$style} b-accd-ic-{$icon}" . $this->colors($d, ['accent' => '--ad-ac', 'bg' => '--ad-bg']);
        $out = '';
        $bodies = [];
        foreach ($items as $i => $it) {
            $bodies[$i] = $this->body($it, $children, $i, 'b-accd-body');
            $out .= '<details class="b-accd"' . ($multi ? '' : ' name="' . $uid . '"') . (!empty($it['open']) ? ' open' : '') . '>'
                . '<summary class="b-accd-head"><span>' . Escaper::html((string)($it['title'] ?? '')) . '</span><i class="b-accd-mark" aria-hidden="true"></i></summary>'
                . $bodies[$i] . '</details>';
        }
        $faq = '';
        if (!empty($d['faq'])) {
            $qa = array_map(static fn($it, $html) => ['@type' => 'Question', 'name' => (string)($it['title'] ?? ''),
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => trim(preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags(preg_replace('~<(?:script|style)\b.*?</(?:script|style)>~is', '', str_replace(['<br>', '</p>', '</h2>', '</h3>', '</li>'], "\n", $html)) ?? ''), ENT_QUOTES | ENT_HTML5)) ?? '')]], $items, $bodies);
            $faq = '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $qa],
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';
        }
        return '<div class="' . $cls . '">' . $out . '</div>' . $faq;
    }

    // ------------------------------------------------------------------ folyamatjelző

    private function progress(array $d): string
    {
        $items = self::items($d);
        if (!$items) return '';
        $style = self::pick($d, 'style', ['line', 'thin', 'striped', 'circle']);
        $show = !array_key_exists('showValue', $d) || !empty($d['showValue']);
        $cls = "b-progress b-progress--{$style}" . (!empty($d['animate']) ? ' is-animated' : '') . $this->colors($d, ['color' => '--pg-c', 'track' => '--pg-t']);
        $out = '';
        foreach ($items as $it) {
            $v = max(0, min(100, (int)($it['value'] ?? 0)));
            $label = Escaper::html((string)($it['label'] ?? ''));
            $one = $this->r->scoped('s-pv', '--pv:' . $v . ';--pw:' . $v . '%;' . $this->r->colorVars(['--pg-c' => (string)($it['color'] ?? '')]));
            $val = $show ? '<span class="b-pg-val">' . $v . '%</span>' : '';
            if ($style === 'circle') {
                $out .= '<div class="b-pg b-pg-circle' . $one . '" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $v . '" aria-label="' . $label . '">'
                    . '<div class="b-pg-ring">' . $val . '</div><div class="b-pg-label">' . $label . '</div></div>';
            } else {
                $out .= '<div class="b-pg' . $one . '"><div class="b-pg-top"><span class="b-pg-label">' . $label . '</span>' . $val . '</div>'
                    . '<div class="b-pg-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $v . '" aria-label="' . $label . '"><div class="b-pg-bar"></div></div></div>';
            }
        }
        return '<div class="' . $cls . '" data-progress>' . $out . '</div>';
    }

    // ------------------------------------------------------------------ jellemzőlista

    private function features(array $d): string
    {
        $items = self::items($d);
        if (!$items) return '';
        $layout = self::pick($d, 'layout', ['list', 'grid2', 'grid3']);
        $ic = self::pick($d, 'iconStyle', ['circle', 'square', 'plain']);
        $cls = "b-features b-feat--{$layout} b-feat-ic-{$ic}" . (!empty($d['connector']) && $layout === 'list' ? ' has-line' : '') . $this->colors($d, ['accent' => '--ft-ac', 'iconBg' => '--ft-ib']);
        $out = '';
        foreach ($items as $it) {
            $icon = Icons::svg((string)(($it['icon'] ?? '') !== '' ? $it['icon'] : 'check'), 'b-feat-svg');
            $text = (string)($it['text'] ?? '');
            $out .= '<li class="b-feat"><span class="b-feat-ic" aria-hidden="true">' . $icon . '</span><div class="b-feat-txt"><strong class="b-feat-title">' . Escaper::html((string)($it['title'] ?? '')) . '</strong>'
                . ($text !== '' ? '<p>' . BlockRenderer::inline($text) . '</p>' : '') . '</div></li>';
        }
        return '<ul class="' . $cls . '">' . $out . '</ul>';
    }

    // ------------------------------------------------------------------ morzsamenü

    private function breadcrumbs(array $d): string
    {
        $sep = self::pick($d, 'sep', ['chevron', 'slash', 'arrow', 'dot']);
        $style = self::pick($d, 'style', ['plain', 'pills', 'bar']);
        $homeLabel = trim((string)($d['homeLabel'] ?? '')) ?: 'Kezdőlap';
        $trail = [];
        if (!array_key_exists('showHome', $d) || !empty($d['showHome'])) $trail[] = [$homeLabel, \Flow\I18n\Languages::homeUrl(\Flow\I18n\Languages::current())];
        $item = $this->r->contentId ? $this->db->one('SELECT id, type, slug, title, lang FROM content WHERE id = ?', [$this->r->contentId]) : null;
        if ($item) {
            if ($item['type'] === 'post') {
                $cat = $this->db->one('SELECT c.name, c.slug FROM categories c JOIN content_categories cc ON cc.category_id = c.id WHERE cc.content_id = ? ORDER BY c.name LIMIT 1', [$item['id']]);
                if ($cat) $trail[] = [(string)$cat['name'], '/kategoria/' . $cat['slug']];
            }
            if ($item['slug'] !== \Flow\I18n\Languages::HOME_SLUG) $trail[] = [(string)$item['title'], ''];
        } else {
            $trail[] = ['Aktuális oldal', ''];
        }
        $html = '';
        $ld = [];
        foreach ($trail as $i => [$label, $url]) {
            $last = $i === count($trail) - 1;
            $html .= '<li class="b-bc-item">' . ($last || $url === ''
                ? '<span aria-current="page">' . Escaper::html($label) . '</span>'
                : '<a href="' . Escaper::attr($url) . '">' . Escaper::html($label) . '</a>') . '</li>';
            $ld[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $label] + ($url !== '' ? ['item' => $url] : []);
        }
        $cls = "b-bc b-bc--{$style} b-bc-sep-{$sep} b-bc-al-" . self::pick($d, 'align', ['left', 'center', 'right']) . $this->colors($d, ['color' => '--bc-c', 'accent' => '--bc-ac']);
        return '<nav class="' . $cls . '" aria-label="Morzsamenü"><ol>' . $html . '</ol></nav>'
            . '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $ld],
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';
    }
}
