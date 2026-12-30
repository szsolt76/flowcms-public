<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Security\Escaper;

/**
 * Tartalomfolyamok: idővonal (bejegyzésekből vagy kézzel megadott eseményekből) és hírszalag.
 * A bejegyzések ugyanazzal a lekérdezéssel jönnek, mint a Bejegyzéslista blokkban (csak közzétett, aktuális nyelv).
 */
final class FeedBlocks
{
    public function __construct(private readonly BlockRenderer $r, private readonly ContentBlocks $content, private readonly bool $editor = false) {}

    public function register(): void
    {
        $this->r->register('timeline', fn(array $d): string => $this->timeline($d));
        $this->r->register('ticker', fn(array $d): string => $this->ticker($d));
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

    private static function link(string $href): string
    {
        return preg_match('#^(/[A-Za-z0-9/_.~%\#-]*|https://[^\s<>"]+|\#[A-Za-z0-9_-]*)$#', $href) ? $href : '';
    }

    /** @return list<array<string,mixed>> kártyák a Bejegyzéslista szabályai szerint */
    private function posts(array $d, int $max): array
    {
        $cat = max(0, (int)($d['category'] ?? 0));
        $source = self::pick($d, 'source', ['post', 'page', 'any']);
        $count = max(1, min($max, (int)($d['count'] ?? 6)));
        $order = in_array($d['order'] ?? '', ContentBlocks::ORDERS, true) ? (string)$d['order'] : 'newest';
        return array_map(ContentBlocks::card(...), $this->content->query($cat, $source, $count, 0, $order));
    }

    // ------------------------------------------------------------------ idővonal

    private function timeline(array $d): string
    {
        $mode = self::pick($d, 'mode', ['posts', 'manual']);
        $rows = [];
        if ($mode === 'posts') {
            foreach ($this->posts($d, 24) as $c) {
                $rows[] = ['date' => $c['date'], 'iso' => $c['iso'], 'title' => $c['title'], 'href' => $c['url'], 'image' => $c['image'], 'text' => Escaper::html((string)$c['excerpt']), 'icon' => ''];
            }
            if (!$rows) return $this->editor ? '<div class="cl-empty">Ebben a kategóriában még nincs közzétett tartalom.</div>' : '';
        } else {
            foreach (self::items($d) as $it) {
                $rows[] = ['date' => (string)($it['date'] ?? ''), 'iso' => '', 'title' => (string)($it['title'] ?? ''), 'href' => self::link((string)($it['href'] ?? '')),
                    'image' => BlockRenderer::safeImage((string)($it['image'] ?? '')), 'text' => BlockRenderer::inline((string)($it['text'] ?? '')), 'icon' => (string)($it['icon'] ?? '')];
            }
            if (!$rows) return '';
        }
        $layout = self::pick($d, 'layout', ['alternate', 'left']);
        $marker = self::pick($d, 'marker', ['dot', 'icon', 'date']);
        $showImg = !empty($d['showImage']);
        $showText = !empty($d['showText']);
        $cls = "b-timeline b-tl--{$layout} b-tl-m-{$marker}" . $this->r->scoped('s-tl', $this->r->colorVars(['--tl-ac' => (string)($d['accent'] ?? ''), '--tl-line' => (string)($d['line'] ?? ''), '--tl-bg' => (string)($d['bg'] ?? '')]));
        $out = '';
        foreach ($rows as $row) {
            $title = Escaper::html($row['title']);
            if ($row['href'] !== '') $title = '<a href="' . Escaper::attr($row['href']) . '">' . $title . '</a>';
            $date = $row['date'] !== ''
                ? ($row['iso'] !== '' ? '<time class="b-tl-date" datetime="' . Escaper::attr($row['iso']) . '">' . Escaper::html($row['date']) . '</time>' : '<span class="b-tl-date">' . Escaper::html($row['date']) . '</span>') : '';
            $dot = match ($marker) {
                'icon' => '<span class="b-tl-dot" aria-hidden="true">' . Icons::svg($row['icon'] !== '' ? $row['icon'] : 'star', 'b-tl-ic') . '</span>',
                default => '<span class="b-tl-dot" aria-hidden="true"></span>',
            };
            $out .= '<li class="b-tl-item">' . $dot
                . ($marker === 'date' ? '<div class="b-tl-side">' . $date . '</div>' : '')
                . '<div class="b-tl-card">'
                . ($showImg && $row['image'] !== '' ? '<img class="b-tl-img" src="' . Escaper::url($row['image']) . '" alt="" loading="lazy" decoding="async">' : '')
                . '<div class="b-tl-body">' . ($marker !== 'date' ? $date : '') . '<h3 class="b-tl-title">' . $title . '</h3>'
                . ($showText && $row['text'] !== '' ? '<p class="b-tl-text">' . $row['text'] . '</p>' : '') . '</div></div></li>';
        }
        return '<ol class="' . $cls . '">' . $out . '</ol>';
    }

    // ------------------------------------------------------------------ hírszalag

    private function ticker(array $d): string
    {
        $mode = self::pick($d, 'mode', ['posts', 'manual']);
        $entries = [];
        if ($mode === 'posts') {
            foreach ($this->posts($d, 20) as $c) $entries[] = ['text' => $c['title'], 'href' => $c['url'], 'date' => !empty($d['showDate']) ? $c['date'] : ''];
            if (!$entries) return $this->editor ? '<div class="cl-empty">Ebben a kategóriában még nincs közzétett tartalom.</div>' : '';
        } else {
            foreach (self::items($d) as $it) {
                $t = trim((string)($it['text'] ?? ''));
                if ($t !== '') $entries[] = ['text' => $t, 'href' => self::link((string)($it['href'] ?? '')), 'date' => ''];
            }
            if (!$entries) return '';
        }
        $anim = self::pick($d, 'animation', ['scroll', 'fade', 'slide']);
        $speed = self::pick($d, 'speed', ['normal', 'slow', 'fast']);
        $style = self::pick($d, 'style', ['bar', 'pill', 'minimal']);
        $label = trim((string)($d['label'] ?? ''));
        $cls = "b-ticker b-tk--{$style} b-tk-a-{$anim} b-tk-s-{$speed}"
            . $this->r->scoped('s-tk', $this->r->colorVars(['--tk-ac' => (string)($d['accent'] ?? ''), '--tk-bg' => (string)($d['bg'] ?? ''), '--tk-fg' => (string)($d['fg'] ?? '')]));
        $list = '';
        foreach ($entries as $e) {
            $txt = ($e['date'] !== '' ? '<span class="b-tk-date">' . Escaper::html($e['date']) . '</span>' : '') . Escaper::html($e['text']);
            $list .= '<li class="b-tk-item">' . ($e['href'] !== '' ? '<a href="' . Escaper::attr($e['href']) . '">' . $txt . '</a>' : '<span>' . $txt . '</span>') . '</li>';
        }
        $head = $label !== '' ? '<strong class="b-tk-label">' . Escaper::html($label) . '</strong>' : '';
        if ($anim === 'scroll') {
            // a lista kétszer szerepel a folyamatos görgetéshez; a másolat a felolvasóknak rejtett
            $body = '<div class="b-tk-viewport"><div class="b-tk-move"><ul class="b-tk-list">' . $list . '</ul><ul class="b-tk-list" aria-hidden="true">' . preg_replace('/<a /', '<a tabindex="-1" ', $list) . '</ul></div></div>';
        } else {
            $body = '<div class="b-tk-viewport"><ul class="b-tk-list">' . $list . '</ul></div>'
                . (count($entries) > 1 ? '<div class="b-tk-nav"><button type="button" class="b-tk-prev" aria-label="Előző hír">‹</button><button type="button" class="b-tk-next" aria-label="Következő hír">›</button></div>' : '');
        }
        return '<section class="' . $cls . '" data-ticker="' . $anim . '" aria-label="' . Escaper::attr($label !== '' ? $label : 'Hírek') . '">' . $head . $body . '</section>';
    }
}
