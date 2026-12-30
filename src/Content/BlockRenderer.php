<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Security\Escaper;

/**
 * A blokk-JSON-t szerver oldalon rendereli HTML-lé.
 * Minden szöveges érték escape-elve kerül ki; a rich text csak engedélyezett inline tageket tartalmazhat.
 * Pluginek saját blokktípust regisztrálhatnak a register() hívással.
 *
 * Blokk formátum: {"type":"heading","data":{...},"children":[...]}
 */
final class BlockRenderer
{
    /** @var array<string, callable(array<string,mixed>, self): string> */
    private array $types = [];
    /** @var list<string> az oldalhoz generált CSS-szabályok (pl. egyedi gombszínek) */
    private array $css = [];
    private int $seq = 0;
    /** Az oldal neve (a Logó blokkhoz). */
    public string $siteName = 'FlowCMS';
    /** Az éppen renderelt tartalom azonosítója (pl. a morzsamenühöz); null = ismeretlen. */
    public ?int $contentId = null;

    public function __construct()
    {
        $this->register('heading', function (array $d): string {
            $level = max(1, min(6, (int)($d['level'] ?? 2)));
            return "<h{$level}" . self::classes($d) . '>' . Escaper::html((string)($d['text'] ?? '')) . "</h{$level}>";
        });
        $this->register('paragraph', function (array $d): string {
            $tag = (string)($d['tag'] ?? 'p');
            if (!in_array($tag, BlockSchema::TEXT_TAGS, true)) $tag = 'p';
            return "<{$tag}" . self::classes($d) . '>' . self::inline((string)($d['text'] ?? '')) . "</{$tag}>";
        });
        $this->register('image', function (array $d): string {
            $src = Escaper::url((string)($d['src'] ?? ''));
            $alt = Escaper::attr((string)($d['alt'] ?? ''));
            $cap = isset($d['caption']) && $d['caption'] !== '' ? '<figcaption>' . Escaper::html((string)$d['caption']) . '</figcaption>' : '';
            [$cls, $vars] = self::imageStyle($d);
            if ($vars !== '') {
                $id = 'b-img-' . (++$this->seq);
                $this->css[] = ".{$id}{{$vars}}";
                $cls .= ' ' . $id;
            }
            $img = "<img src=\"{$src}\" alt=\"{$alt}\" loading=\"lazy\" decoding=\"async\">";
            $href = (string)($d['href'] ?? '');
            $frame = $href !== '' && Escaper::url($href) !== '#'
                ? '<a class="b-img-frame" href="' . Escaper::url($href) . '">' . $img . '</a>'
                : '<span class="b-img-frame">' . $img . '</span>';
            return "<figure class=\"{$cls}\">{$frame}{$cap}</figure>";
        });
        $this->register('button', function (array $d): string {
            $href  = Escaper::url((string)($d['href'] ?? '#'));
            $style = in_array($d['style'] ?? '', ['primary', 'secondary', 'text'], true) ? $d['style'] : 'primary';
            $size  = in_array($d['size'] ?? '', ['s', 'l'], true) ? $d['size'] : 'm';
            $shape = in_array($d['shape'] ?? '', ['square', 'pill'], true) ? $d['shape'] : 'rounded';
            $cls   = "b-button b-button--{$style} b-button--{$size} b-button--{$shape}" . (!empty($d['full']) ? ' b-button--full' : '');
            [$inCls, $inner] = CreativeBlocks::buttonInner($d, 'label', (string)($d['sub'] ?? ''), (string)($d['icon'] ?? ''),
                (string)($d['iconPos'] ?? 'left'), (string)($d['subMode'] ?? 'below'));
            if ($inCls !== '') $cls .= ' ' . $inCls;
            if (($fx = CreativeBlocks::effectClass($d)) !== '') $cls .= ' ' . $fx;
            if ($vars = self::buttonVars($d)) {
                $id = 'b-btn-' . (++$this->seq);
                $this->css[] = ".{$id}{{$vars}}";
                $cls .= ' ' . $id;
            }
            $align = in_array($d['align'] ?? '', ['center', 'right'], true) ? ' b-align-' . $d['align'] : '';
            return "<p class=\"b-button-wrap{$align}\"><a class=\"{$cls}\" href=\"{$href}\">{$inner}</a></p>";
        });
        $this->register('hero', function (array $d, array $children): string {
            $title = Escaper::html((string)($d['title'] ?? ''));
            $sub   = Escaper::html((string)($d['subtitle'] ?? ''));
            $cls = 'b-hero';
            $img = (string)($d['image'] ?? '');
            // háttérkép: csak saját feltöltés vagy https cím, CSS-be biztonságosan beírható karakterekkel
            if (preg_match('#^(/uploads/[A-Za-z0-9/._-]+|/assets/themes/minta/[a-z0-9-]+\.svg|https://[A-Za-z0-9.-]+(/[A-Za-z0-9/._~%+=&?-]*)?)$#', $img)) {
                $id = 'b-hero-' . (++$this->seq);
                $this->css[] = ".{$id}{--hero-img:url(\"{$img}\")}";
                $overlay = in_array($d['overlay'] ?? 'dark', ['light', 'none'], true) ? $d['overlay'] : 'dark';
                $cls .= " b-hero--image b-hero--{$overlay} {$id}";
            }
            return "<section class=\"{$cls}\"><h1>{$title}</h1><p>{$sub}</p>" . $this->renderAll($children) . '</section>';
        });
        $this->register('columns', function (array $d, array $children): string {
            $html = '';
            foreach ($children as $col) {
                $html .= '<div class="b-col">' . $this->renderAll(is_array($col['children'] ?? null) ? $col['children'] : []) . '</div>';
            }
            [$cls, $vars] = self::bandStyle($d);
            $extra = ($vars === '' ? '' : $this->scoped('bc', $vars)) . ($cls ? ' ' . implode(' ', $cls) : '');
            return '<div class="' . self::columnClasses($d) . $extra . '">' . $html . '</div>';
        });
        $this->register('table', fn(array $d): string => $this->table($d));
        $this->register('infobox', fn(array $d): string => $this->infobox($d));
        $this->register('flipbox', fn(array $d): string => $this->flipbox($d));
        $this->register('counter', fn(array $d): string => $this->counter($d));
        $this->register('number', fn(array $d): string => $this->number($d));
        (new CreativeBlocks($this))->register();
        $this->register('logo', function (array $d): string {
            $size = in_array($d['size'] ?? 'm', ['s', 'l'], true) ? $d['size'] : 'm';
            $img = (string)($d['image'] ?? '');
            $name = trim((string)($d['text'] ?? '')) !== '' ? (string)$d['text'] : $this->siteName;
            $inner = '';
            if ($img !== '' && preg_match('#^(/uploads/[A-Za-z0-9/._-]+|/assets/themes/minta/[a-z0-9-]+\.svg|https://\S+)$#', $img)) {
                $inner .= '<img src="' . Escaper::url($img) . '" alt="' . Escaper::attr($name) . '">';
            }
            // jelvény: a név kezdőbetűje színes négyzetben (a témák logója, ha nincs kép)
            $mark = !empty($d['mark']) && $inner === '';
            if ($mark) $inner .= '<span class="thc-mark" aria-hidden="true">' . Escaper::html(mb_strtoupper(mb_substr(trim($name), 0, 1))) . '</span>';
            if (!empty($d['showText']) || $inner === '' || $mark) $inner .= '<span class="b-logo-text">' . Escaper::html($name) . '</span>';
            return '<a class="b-logo b-logo--' . $size . ($mark ? ' b-logo--mark' : '') . '" href="/" rel="home">' . $inner . '</a>';
        });
        $this->register('quote', function (array $d): string {
            $cite = ($d['cite'] ?? '') !== '' ? '<cite>' . Escaper::html((string)$d['cite']) . '</cite>' : '';
            return '<blockquote class="b-quote"><p>' . self::inline((string)($d['text'] ?? '')) . '</p>' . $cite . '</blockquote>';
        });
        $this->register('list', function (array $d): string {
            $tag = !empty($d['ordered']) ? 'ol' : 'ul';
            $items = '';
            foreach ((array)($d['items'] ?? []) as $item) {
                $items .= '<li>' . self::inline((string)$item) . '</li>';
            }
            return "<{$tag} class=\"b-list\">{$items}</{$tag}>";
        });
        // A menü blokkot az oldal renderelésekor a PageController köti a menükezelőhöz.
        $this->register('menu', fn(array $d): string => '');
        $this->register('divider', fn(array $d): string => DividerBlock::render($this, $d));
        $this->register('spacer', function (array $d): string {
            $size = in_array($d['size'] ?? 'm', ['s', 'm', 'l', 'xl'], true) ? $d['size'] : 'm';
            return "<div class=\"b-spacer b-spacer--{$size}\" aria-hidden=\"true\"></div>";
        });
    }

    /** @param callable(array<string,mixed>, array<int,mixed>): string $renderer */
    public function register(string $type, callable $renderer): void
    {
        $this->types[$type] = $renderer;
    }

    /** @param array<int,mixed> $blocks */
    public function renderAll(array $blocks): string
    {
        $out = '';
        foreach ($blocks as $block) {
            if (!is_array($block) || !is_string($block['type'] ?? null)) continue;
            $fn = $this->types[$block['type']] ?? null;
            if ($fn === null) continue; // ismeretlen blokk: kihagyjuk, nem írunk ki nyers adatot
            $data     = is_array($block['data'] ?? null) ? $block['data'] : [];
            $children = is_array($block['children'] ?? null) ? $block['children'] : [];
            $out .= self::anchorWrap(self::visibility(self::pin($this->box(self::animate($fn($data, $children), $data), $data, $block['type']), $data), $data), $data);
        }
        return $out;
    }

    public function renderJson(string $json): string
    {
        $blocks = json_decode($json, true, 64);
        return is_array($blocks) ? $this->renderAll($blocks) : '';
    }

    /** A rendereléskor gyűjtött, oldal-specifikus CSS (csak ellenőrzött #rrggbb vagy #rrggbbaa (átlátszósággal) színekből). */
    /** Más komponensek (pl. menü blokk) által generált, ellenőrzött CSS hozzáadása. */
    public function addStyle(string $css): void
    {
        if ($css !== '') $this->css[] = $css;
    }

    public function styles(): string
    {
        return implode('', $this->css);
    }

    /**
     * Gomb színei CSS-változóként. A kulcs → változó leképezés ugyanaz, mint a szerkesztőben.
     * Ha egy állapothoz (hover/active) egyedi szín van megadva, az alapértelmezett
     * sötétítő szűrő kikapcsol.
     */
    public const BUTTON_VARS = [
        'bg' => '--b-bg', 'fg' => '--b-fg', 'bd' => '--b-bd',
        'bgHover' => '--b-bg-h', 'fgHover' => '--b-fg-h', 'bdHover' => '--b-bd-h',
        'bgActive' => '--b-bg-a', 'fgActive' => '--b-fg-a', 'bdActive' => '--b-bd-a',
    ];

    /** Saját feltöltés vagy https kép (CSS-be / src-be biztonságosan). */
    private static function safeImg(string $src): string
    {
        return preg_match('#^(/uploads/[A-Za-z0-9/._-]+|/assets/themes/minta/[a-z0-9-]+\.svg|https://[A-Za-z0-9.-]+(/[A-Za-z0-9/._~%+=&?-]*)?)$#', $src) ? $src : '';
    }

    /** Nyilvános változat más blokkcsomagoknak. */
    public static function safeImage(string $src): string
    {
        return self::safeImg($src);
    }

    /** A blokkra szűkített CSS-változók: egyedi osztályt ad vissza (szóközzel kezdve), vagy üres szöveget. */
    public function scoped(string $prefix, string $vars): string
    {
        if ($vars === '') return '';
        $id = $prefix . '-' . (++$this->seq);
        $this->css[] = ".{$id}{{$vars}}";
        return ' ' . $id;
    }

    /** @param array<string,string> $map változó => szín */
    public function colorVars(array $map): string
    {
        $out = '';
        foreach ($map as $var => $c) {
            if (preg_match('/^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/i', (string)$c)) $out .= "{$var}:{$c};";
        }
        return $out;
    }

    /** Doboz elem. @param array<string,mixed> $d */
    private function infobox(array $d): string
    {
        $layout = in_array($d['layout'] ?? '', ['left', 'right'], true) ? $d['layout'] : 'top';
        $align = in_array($d['align'] ?? '', ['left', 'right'], true) ? $d['align'] : 'center';
        $hover = in_array($d['hover'] ?? '', ['none', 'zoom', 'glow'], true) ? $d['hover'] : 'lift';
        $shadow = in_array($d['shadow'] ?? '', ['none', 'm', 'l'], true) ? $d['shadow'] : 's';
        $pad = in_array($d['pad'] ?? '', ['s', 'l'], true) ? $d['pad'] : 'm';
        $cls = "b-ibox b-ibox--{$layout} b-align-{$align} b-ibox-hover-{$hover} b-ibox-shadow-{$shadow} b-ibox-pad-{$pad}";
        $vars = $this->colorVars(['--ib-bg' => $d['bg'] ?? '', '--ib-fg' => $d['fg'] ?? '', '--ib-bd' => $d['border'] ?? '',
            '--ib-ic' => $d['iconColor'] ?? '', '--ib-icbg' => $d['iconBg'] ?? '']);
        if ((int)($d['radius'] ?? 12) !== 12) $vars .= '--ib-r:' . (int)$d['radius'] . 'px;';
        $ratio = in_array($d['imgRatio'] ?? '', ['16/9', '4/3', '1/1'], true) ? (string)$d['imgRatio'] : '';
        if ($ratio !== '') $vars .= "--ib-ratio:{$ratio};";
        if ($vars !== '') {
            $id = 'b-ibox-' . (++$this->seq);
            $this->css[] = ".{$id}{{$vars}}";
            $cls .= ' ' . $id;
        }
        $media = '';
        if (($d['media'] ?? 'icon') === 'image' && ($src = self::safeImg((string)($d['image'] ?? ''))) !== '') {
            $media = '<div class="b-ibox-media b-ibox-img' . ($ratio !== '' ? ' has-ratio' : '') . '"><img src="' . Escaper::url($src) . '" alt="" loading="lazy" decoding="async"></div>';
        } elseif (($d['media'] ?? 'icon') === 'icon' && ($svg = Icons::svg((string)($d['icon'] ?? ''))) !== '') {
            $size = in_array($d['iconSize'] ?? '', ['s', 'l', 'xl'], true) ? $d['iconSize'] : 'm';
            $shape = in_array($d['iconShape'] ?? '', ['rounded', 'square', 'none'], true) ? $d['iconShape'] : 'circle';
            $media = "<div class=\"b-ibox-media\"><span class=\"b-ibox-icon b-icon-{$size} b-icon-shape-{$shape}\">{$svg}</span></div>";
        }
        $tag = in_array($d['titleTag'] ?? '', ['h2', 'h4', 'p'], true) ? $d['titleTag'] : 'h3';
        $href = trim((string)($d['href'] ?? ''));
        $url = $href !== '' ? Escaper::url($href) : '#';
        $title = Escaper::html((string)($d['title'] ?? ''));
        $label = trim((string)($d['btnLabel'] ?? ''));
        // link gombfelirat nélkül: az egész doboz kattintható
        if ($url !== '#' && $label === '' && $title !== '') $title = "<a class=\"b-ibox-link\" href=\"{$url}\">{$title}</a>";
        $body = $title !== '' ? "<{$tag} class=\"b-ibox-title\">{$title}</{$tag}>" : '';
        if (($d['text'] ?? '') !== '') $body .= '<p class="b-ibox-text">' . self::inline((string)$d['text']) . '</p>';
        if ($label !== '' && $url !== '#') $body .= "<a class=\"b-ibox-btn\" href=\"{$url}\">" . Escaper::html($label) . ' <span aria-hidden="true">→</span></a>';
        return "<div class=\"{$cls}\">{$media}<div class=\"b-ibox-body\">{$body}</div></div>";
    }

    /** A számláló mutatói: kulcs => [adat-mező, alapcímke, ikon]. */
    public const COUNTER_METRICS = [
        'Views' => ['views', 'Összes megtekintés', 'eye'], 'Visitors' => ['visitors', 'Összes látogató', 'users'],
        'Today' => ['today', 'Mai megtekintés', 'calendar'], 'TodayVisitors' => ['todayVisitors', 'Mai látogató', 'user'],
        'Online' => ['online', 'Most az oldalon', 'globe'], 'Page' => ['page', 'Az oldal megtekintései', 'chart'],
    ];

    /** Látogatószámláló. @param array<string,mixed> $d */
    private function counter(array $d): string
    {
        $style = in_array($d['style'] ?? '', ['text', 'badge', 'digits', 'big'], true) ? $d['style'] : 'cards';
        $align = in_array($d['align'] ?? '', ['left', 'right'], true) ? $d['align'] : 'center';
        $cls = "b-counter b-counter--{$style} b-align-{$align}";
        $vars = $this->colorVars(['--ct-bg' => $d['bg'] ?? '', '--ct-fg' => $d['fg'] ?? '', '--ct-ac' => $d['accent'] ?? '']);
        if ((int)($d['radius'] ?? 12) !== 12) $vars .= '--ct-r:' . (int)$d['radius'] . 'px;';
        if ($vars !== '') {
            $id = 'b-counter-' . (++$this->seq);
            $this->css[] = ".{$id}{{$vars}}";
            $cls .= ' ' . $id;
        }
        $items = '';
        foreach (self::COUNTER_METRICS as $k => [$metric, $label, $icon]) {
            if (empty($d['m' . $k])) continue;
            $l = trim((string)($d['l' . $k] ?? '')) !== '' ? (string)$d['l' . $k] : $label;
            $ic = !empty($d['icons']) && $style !== 'text' ? '<span class="b-counter-ic">' . Icons::svg($icon) . '</span>' : '';
            $items .= "<span class=\"b-counter-item\" data-metric=\"{$metric}\">{$ic}<b class=\"b-counter-num\">–</b><span class=\"b-counter-label\">" . Escaper::html($l) . '</span></span>';
        }
        if ($items === '') return '';
        $title = ($d['title'] ?? '') !== '' ? '<p class="b-counter-title">' . Escaper::html((string)$d['title']) . '</p>' : '';
        $digits = max(1, min(9, (int)($d['digits'] ?? 6)));
        return "<div class=\"{$cls}\" data-counter data-anim=\"" . (!empty($d['animate']) ? '1' : '0') . "\" data-digits=\"{$digits}\">{$title}<div class=\"b-counter-items\">{$items}</div></div>";
    }

    /** Számláló (felpörgő szám / visszaszámláló); a számokat a theme.js írja ki és animálja. @param array<string,mixed> $d */
    private function number(array $d): string
    {
        $mode = ($d['mode'] ?? '') === 'countdown' ? 'countdown' : 'count';
        $style = in_array($d['style'] ?? '', ['big', 'plain', 'boxes'], true) ? $d['style'] : 'cards';
        $align = in_array($d['align'] ?? '', ['left', 'right'], true) ? $d['align'] : 'center';
        $size = in_array($d['size'] ?? '', ['s', 'l', 'xl'], true) ? $d['size'] : 'm';
        $cls = "b-num b-num--{$style} b-num-size-{$size} b-align-{$align}";
        $vars = $this->colorVars(['--nm-bg' => $d['bg'] ?? '', '--nm-fg' => $d['fg'] ?? '', '--nm-ac' => $d['accent'] ?? '']);
        if ((int)($d['radius'] ?? 12) !== 12) $vars .= '--nm-r:' . (int)$d['radius'] . 'px;';
        if ($vars !== '') {
            $id = 'b-num-' . (++$this->seq);
            $this->css[] = ".{$id}{{$vars}}";
            $cls .= ' ' . $id;
        }
        $title = ($d['title'] ?? '') !== '' ? '<p class="b-num-title">' . Escaper::html((string)$d['title']) . '</p>' : '';
        $item = static fn(string $num, string $label, string $icon = '', string $pre = '', string $suf = '', string $attrs = ''): string =>
            "<div class=\"b-num-item\"{$attrs}>" . ($icon !== '' ? '<span class="b-num-ic">' . $icon . '</span>' : '')
            . '<span class="b-num-val">' . ($pre !== '' ? '<span class="b-num-pre">' . Escaper::html($pre) . '</span>' : '')
            . "<b class=\"b-num-n\">{$num}</b>" . ($suf !== '' ? '<span class="b-num-suf">' . Escaper::html($suf) . '</span>' : '') . '</span>'
            . ($label !== '' ? '<span class="b-num-label">' . Escaper::html($label) . '</span>' : '') . '</div>';
        $items = '';
        if ($mode === 'count') {
            $dec = max(0, min(3, (int)($d['decimals'] ?? 0)));
            for ($i = 1, $n = max(1, min(4, (int)($d['count'] ?? 3))); $i <= $n; $i++) {
                $raw = str_replace([' ', ','], ['', '.'], (string)($d["v{$i}"] ?? '0'));
                $v = is_numeric($raw) ? (float)$raw : 0.0;
                $shown = number_format($v, $dec, ',', !empty($d['grouping']) ? ' ' : '');
                $icon = !empty($d['icons']) ? Icons::svg((string)($d["i{$i}"] ?? '')) : '';
                $items .= $item($shown, (string)($d["l{$i}"] ?? ''), $icon, (string)($d["p{$i}"] ?? ''), (string)($d["s{$i}"] ?? ''), ' data-to="' . $v . '"');
            }
            $data = ' data-number="count" data-dec="' . $dec . '" data-group="' . (!empty($d['grouping']) ? '1' : '0') . '" data-dur="' . max(300, min(6000, (int)($d['duration'] ?? 2000))) . '"';
        } else {
            $ts = Scheduler::parseLocal((string)($d['target'] ?? '')) ?? 0;
            $units = ['Days' => 'nap', 'Hours' => 'óra', 'Mins' => 'perc', 'Secs' => 'másodperc'];
            foreach ($units as $u => $label) {
                if (empty($d['u' . $u])) continue;
                $l = trim((string)($d['l' . $u] ?? '')) !== '' ? (string)$d['l' . $u] : $label;
                $items .= $item('00', $l, '', '', '', ' data-unit="' . strtolower($u) . '"');
            }
            $done = in_array($d['done'] ?? '', ['zero', 'hide'], true) ? $d['done'] : 'text';
            $items .= '<p class="b-num-done" hidden>' . Escaper::html((string)($d['doneText'] ?? '')) . '</p>';
            $data = ' data-number="countdown" data-target="' . $ts . '" data-done="' . $done . '"';
        }
        if ($items === '') return '';
        return "<div class=\"{$cls}\"{$data}>{$title}<div class=\"b-num-items\">{$items}</div></div>";
    }

    /** Forduló doboz. @param array<string,mixed> $d */
    private function flipbox(array $d): string
    {
        $dir = in_array($d['dir'] ?? '', ['left', 'down', 'up'], true) ? $d['dir'] : 'right';
        $trigger = ($d['trigger'] ?? '') === 'click' ? 'click' : 'hover';
        $shadow = in_array($d['shadow'] ?? '', ['none', 's', 'l'], true) ? $d['shadow'] : 'm';
        $align = in_array($d['align'] ?? '', ['left', 'right'], true) ? $d['align'] : 'center';
        $vars = '--fl-h:' . max(120, min(900, (int)($d['height'] ?? 300))) . 'px;';
        if ((int)($d['radius'] ?? 12) !== 12) $vars .= '--fl-r:' . (int)$d['radius'] . 'px;';
        $vars .= $this->colorVars(['--fl-fbg' => $d['fBg'] ?? '', '--fl-ffg' => $d['fFg'] ?? '', '--fl-bbg' => $d['bBg'] ?? '', '--fl-bfg' => $d['bFg'] ?? '']);
        $vars .= '--fl-fo:' . ((int)($d['fOverlay'] ?? 40) / 100) . ';--fl-bo:' . ((int)($d['bOverlay'] ?? 40) / 100) . ';';
        $id = 'b-flip-' . (++$this->seq);
        $this->css[] = ".{$id}{{$vars}}";
        $size = in_array($d['iconSize'] ?? '', ['s', 'm', 'xl'], true) ? $d['iconSize'] : 'l';
        $face = function (string $p) use ($d, $size, $align): string {
            $cls = "b-flip-face b-flip-{$p}";
            $bg = '';
            $inner = '';
            $m = (string)($d[$p[0] . 'Media'] ?? 'none');
            if ($m === 'image' && ($src = self::safeImg((string)($d[$p[0] . 'Image'] ?? ''))) !== '') {
                $cls .= ' has-img';
                $bg = '<img class="b-flip-bg" src="' . Escaper::url($src) . '" alt="" loading="lazy" decoding="async">';
            } elseif ($m === 'icon' && ($svg = Icons::svg((string)($d[$p[0] . 'Icon'] ?? ''))) !== '') {
                $inner .= "<span class=\"b-flip-icon b-icon-{$size}\">{$svg}</span>";
            }
            if (($t = (string)($d[$p[0] . 'Title'] ?? '')) !== '') $inner .= '<h3 class="b-flip-title">' . Escaper::html($t) . '</h3>';
            if (($t = (string)($d[$p[0] . 'Text'] ?? '')) !== '') $inner .= '<p class="b-flip-text">' . self::inline($t) . '</p>';
            if ($p === 'back' && trim((string)($d['btnLabel'] ?? '')) !== '' && ($url = Escaper::url((string)($d['href'] ?? ''))) !== '#') {
                $inner .= "<a class=\"b-flip-btn\" href=\"{$url}\">" . Escaper::html((string)$d['btnLabel']) . '</a>';
            }
            return "<div class=\"{$cls}\">{$bg}<div class=\"b-flip-content b-align-{$align}\">{$inner}</div></div>";
        };
        return "<div class=\"b-flip b-flip--{$dir} b-flip--{$trigger} b-flip-shadow-{$shadow} {$id}\" tabindex=\"0\">"
            . '<div class="b-flip-inner">' . $face('front') . $face('back') . '</div></div>';
    }

    /**
     * A Kép elem osztályai és CSS-változói (méret, kivágás, forgatás, maszk, átlátszóság).
     * A szerkesztő (editor.js imageStyle) ugyanezt számolja élő előnézethez.
     * @param array<string,mixed> $d
     * @return array{0:string,1:string}
     */
    public static function imageStyle(array $d): array
    {
        $cls = ['b-image'];
        $vars = '';
        $align = (string)($d['align'] ?? '');
        if (in_array($align, ['center', 'right'], true)) $cls[] = 'b-align-' . $align;
        $w = (int)($d['width'] ?? 0);
        $h = (int)($d['height'] ?? 0);
        $ratio = in_array($d['ratio'] ?? '', BlockSchema::IMG_RATIOS, true) ? (string)$d['ratio'] : 'auto';
        $mask = in_array($d['mask'] ?? '', BlockSchema::IMG_MASKS, true) ? (string)$d['mask'] : 'none';
        // kör / sokszög maszk alapból négyzetes kivágást kap
        if ($ratio === 'auto' && $h === 0 && in_array($mask, ['circle', 'hexagon', 'octagon', 'diamond', 'star', 'heart', 'triangle'], true)) $ratio = '1/1';
        if ($w > 0) { $cls[] = 'b-img-w'; $vars .= "--img-w:{$w}%;"; }
        if ($ratio !== 'auto') { $cls[] = 'b-img-fixed'; $vars .= "--img-ratio:{$ratio};"; }
        elseif ($h > 0) { $cls[] = 'b-img-fixed'; $vars .= "--img-h:{$h}px;"; }
        $fit = in_array($d['fit'] ?? '', ['contain', 'fill'], true) ? $d['fit'] : 'cover';
        if ($fit !== 'cover') $vars .= "--img-fit:{$fit};";
        $x = (int)($d['posX'] ?? 50);
        $y = (int)($d['posY'] ?? 50);
        if ($x !== 50 || $y !== 50) $vars .= "--img-x:{$x}%;--img-y:{$y}%;";
        $zoom = (int)($d['zoom'] ?? 100);
        if ($zoom > 100) $vars .= '--img-zoom:' . ($zoom / 100) . ';';
        $rot = (int)($d['rotate'] ?? 0);
        if ($rot !== 0) $vars .= "--img-rot:{$rot}deg;";
        $flip = (string)($d['flip'] ?? 'none');
        if (in_array($flip, ['h', 'both'], true)) $vars .= '--img-fx:-1;';
        if (in_array($flip, ['v', 'both'], true)) $vars .= '--img-fy:-1;';
        if ($mask !== 'none') $cls[] = 'b-mask-' . $mask;
        if (isset($d['radius']) && (int)$d['radius'] !== 8) $vars .= '--img-r:' . (int)$d['radius'] . 'px;';
        $op = (int)($d['opacity'] ?? 100);
        if ($op < 100) $vars .= '--img-op:' . ($op / 100) . ';';
        $shadow = (string)($d['shadow'] ?? 'none');
        if (in_array($shadow, ['s', 'm', 'l'], true)) $cls[] = 'b-img-shadow-' . $shadow;
        return [implode(' ', $cls), $vars];
    }

    private static function buttonVars(array $d): string
    {
        $out = '';
        $set = [];
        foreach (self::BUTTON_VARS as $key => $var) {
            $c = (string)($d[$key] ?? '');
            if (preg_match('/^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/i', $c)) { $out .= "{$var}:{$c};"; $set[$key] = true; }
        }
        if ($out === '') return '';
        if (isset($set['bgHover']) || isset($set['fgHover']) || isset($set['bdHover'])) $out .= '--b-hf:1;';
        if (isset($set['bgActive']) || isset($set['fgActive']) || isset($set['bdActive'])) $out .= '--b-af:1;';
        return $out;
    }

    public const TABLE_VARS = [
        'headBg' => '--t-hbg', 'headFg' => '--t-hfg', 'bg' => '--t-bg', 'fg' => '--t-fg',
        'border' => '--t-bd', 'stripe' => '--t-st', 'hoverBg' => '--t-hv',
    ];

    /** Táblázat: fejlécsor / első oszlop fejlécként, stílus osztályokkal, színek a blokkra szűkített CSS-változókkal. */
    private function table(array $d): string
    {
        $rows = array_values(array_filter(is_array($d['rows'] ?? null) ? $d['rows'] : [], 'is_array'));
        if (!$rows) return '';
        $pick = static fn(string $k, array $ok) => in_array($d[$k] ?? '', $ok, true) ? $d[$k] : $ok[0];
        $cls = ['b-table', 'b-table--' . $pick('variant', ['lines', 'grid', 'boxed', 'plain']), 'b-table--' . $pick('size', ['m', 's', 'l'])];
        if (!empty($d['striped'])) $cls[] = 'b-table--striped';
        if (!empty($d['hover'])) $cls[] = 'b-table--hover';
        if ($pick('valign', ['middle', 'top']) === 'top') $cls[] = 'b-table--top';
        if ($pick('width', ['full', 'auto']) === 'auto') $cls[] = 'b-table--auto';
        $align = $pick('align', ['left', 'center', 'right']);
        if ($align !== 'left') $cls[] = 'b-table--' . $align;
        $font = (string)($d['font'] ?? '');
        if ($font !== '' && preg_match('/^[a-z0-9-]{1,60}$/', $font)) $cls[] = 'ff-' . $font;
        $vars = '';
        foreach (self::TABLE_VARS as $k => $var) {
            $c = (string)($d[$k] ?? '');
            if (preg_match('/^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/i', $c)) $vars .= "{$var}:{$c};";
        }
        if ($vars !== '') {
            $id = 'b-tbl-' . (++$this->seq);
            $this->css[] = ".{$id}{{$vars}}";
            $cls[] = $id;
        }
        $stack = $pick('mobile', ['scroll', 'stack']) === 'stack';
        $head = !empty($d['head']) ? array_shift($rows) : null;
        $labels = $head ? array_map(static fn($c) => trim(strip_tags(str_replace('<br>', ' ', (string)$c))), $head) : [];
        $headCol = !empty($d['headCol']);

        $html = '<div class="b-table-wrap' . ($stack ? ' b-table-wrap--stack' : '') . '"><table class="' . implode(' ', $cls) . '">';
        $caption = trim((string)($d['caption'] ?? ''));
        if ($caption !== '') $html .= '<caption>' . Escaper::html($caption) . '</caption>';
        if ($head) {
            $html .= '<thead><tr>';
            foreach ($head as $c) $html .= '<th scope="col">' . self::inline((string)$c) . '</th>';
            $html .= '</tr></thead>';
        }
        $html .= '<tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach (array_values($row) as $i => $c) {
                $label = $stack && ($labels[$i] ?? '') !== '' ? ' data-label="' . Escaper::attr($labels[$i]) . '"' : '';
                $html .= $headCol && $i === 0
                    ? "<th scope=\"row\"{$label}>" . self::inline((string)$c) . '</th>'
                    : "<td{$label}>" . self::inline((string)$c) . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</tbody></table></div>';
    }

    /** Igazítás és betűtípus osztályként – a CSP tiltja az inline style attribútumot (ff-<slug>: a fonts.css / theme.css definiálja). */
    private static function classes(array $d): string
    {
        $cls = [];
        if (in_array($d['align'] ?? '', ['center', 'right'], true)) $cls[] = 'b-align-' . $d['align'];
        $font = (string)($d['font'] ?? '');
        if ($font !== '' && preg_match('/^[a-z0-9-]{1,60}$/', $font)) $cls[] = 'ff-' . $font;
        return $cls ? ' class="' . implode(' ', $cls) . '"' : '';
    }

    /**
     * Oszlopok / téma-sáv saját megjelenése (szerkesztő: Megjelenés fül). Ugyanez az editor.js bandStyle() függvényében.
     * @param array<string,mixed> $d @return array{0:list<string>,1:string}
     */
    public static function bandStyle(array $d): array
    {
        $cls = []; $vars = '';
        foreach (['bandBg' => ['--band-bg', 'b-cols-bg'], 'bandFg' => ['--band-fg', 'b-cols-fg'], 'bandAcc' => ['--band-acc', 'b-cols-acc'], 'bandLineC' => ['--band-lc', '']] as $k => [$var, $c]) {
            $v = (string)($d[$k] ?? '');
            if (!preg_match('/^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/i', $v)) continue;
            $vars .= "{$var}:" . strtolower($v) . ';';
            if ($c !== '') $cls[] = $c;
        }
        foreach (['bandPy' => ['--band-py', 'b-cols-py', 200], 'bandH' => ['--band-h', 'b-cols-h', 400]] as $k => [$var, $c, $max]) {
            $v = $d[$k] ?? '';
            if ($v === '' || $v === null || !is_numeric($v)) continue;
            $vars .= "{$var}:" . max(0, min($max, (int)$v)) . 'px;';
            $cls[] = $c;
        }
        if (in_array($d['bandFs'] ?? '', ['s', 'm', 'l'], true)) $cls[] = 'b-fs-' . $d['bandFs'];
        if (in_array($d['bandLine'] ?? '', ['none', 'top', 'bottom', 'both'], true)) $cls[] = 'b-line-' . $d['bandLine'];
        return [$cls, $vars];
    }

    /** Oszlopok elrendezése osztályokként. */
    public static function columnClasses(array $d): string
    {
        $layout = in_array($d['layout'] ?? '', ['auto', 'wide-left', 'wide-right'], true) ? $d['layout'] : 'equal';
        $valign = in_array($d['valign'] ?? '', ['center', 'bottom'], true) ? $d['valign'] : 'top';
        $gap = in_array($d['gap'] ?? '', ['m', 's', 'none'], true) ? $d['gap'] : 'l';
        $band = in_array($d['band'] ?? '', ['main', 'top', 'bar', 'bottom', 'cta'], true) ? " b-band b-band--{$d['band']}" : '';
        return "b-columns b-columns--{$layout} b-valign-{$valign} b-gap-{$gap}{$band}";
    }

    /** Görgetett állapothoz kötött láthatóság (ragadós fejléc): display:contents burok, így az elrendezést nem változtatja. */
    /** Horgony (0.63): az elem azonosítóval ellátott burokba kerül, így #nev linkkel és az egyoldalas navigációval elérhető. */
    private static function anchorWrap(string $html, array $d): string
    {
        $id = FancyBlocks::anchor((string)($d['anchor'] ?? ''));
        return $id !== '' && $html !== '' ? '<div class="b-anc" id="' . $id . '">' . $html . '</div>' : $html;
    }

    private static function visibility(string $html, array $d): string
    {
        $show = (string)($d['show'] ?? 'always');
        return in_array($show, ['top', 'scrolled'], true) ? "<div class=\"vis-{$show}\">{$html}</div>" : $html;
    }

    /** Rögzülés görgetéskor (position: sticky); mobilon csak külön kérésre. */
    private static function pin(string $html, array $d): string
    {
        $pin = (string)($d['pin'] ?? 'none');
        if (!in_array($pin, ['top', 'center'], true)) return $html;
        $off = in_array((int)($d['pinOffset'] ?? 24), BlockSchema::PIN_OFFSETS, true) ? (int)$d['pinOffset'] : 24;
        return "<div class=\"pin pin-{$pin} pin-o-{$off}" . (!empty($d['pinMobile']) ? ' pin-m' : '') . "\"" . ($pin === 'center' ? ' data-pin' : '') . ">{$html}</div>";
    }

    private bool $fullUsed = false;

    /**
     * Elrendezés és stílus (minden elemre): méret, igazítás, pozíció, z-index, térközök, keret, lekerekítés, árnyék, háttér.
     * Burkoló <div class="bx …">; az értékek CSS-változók egy hatókörös osztályban (a CSP nem enged inline stílust).
     * Ha semmi sincs beállítva, a kimenet változatlan. @return array{0:list<string>,1:array<string,string>}
     */
    public static function boxStyle(array $d, string $type = ''): array
    {
        $cls = [];
        $v = [];
        $n = static fn(string $k): ?int => is_int($d[$k] ?? null) ? $d[$k] : null;
        $pick = static fn(string $k, array $ok) => in_array($d[$k] ?? null, $ok, true) ? $d[$k] : $ok[0];
        $w = $pick('bxW', ['auto', 'box', 'full', 'fit']);
        if ($w === 'full') $cls[] = 'bx-w-full';
        elseif ($w === 'fit') array_push($cls, 'bx-fit', 'bx-al-' . $pick('bxAlign', ['left', 'center', 'right']));
        elseif ($w === 'box') {
            if ($n('bxWv') !== null) { $cls[] = 'bx-w-box'; $v['--bx-w'] = $n('bxWv') . $pick('bxWu', ['px', '%', 'vw']); }
            $cls[] = 'bx-al-' . $pick('bxAlign', ['left', 'center', 'right']);
        }
        $h = $pick('bxH', ['auto', 'min', 'fixed']);
        if ($h !== 'auto' && $n('bxHv') !== null) {
            $cls[] = 'bx-h-' . $h;
            $v['--bx-h'] = $n('bxHv') . $pick('bxHu', ['px', 'vh']);
            $va = $pick('bxVa', ['top', 'center', 'bottom', 'stretch']);
            if ($va !== 'top') $cls[] = 'bx-va-' . $va;
        }
        $pos = $pick('bxPos', ['static', 'rel', 'abs']);
        if ($pos !== 'static') {
            $cls[] = 'bx-pos-' . $pos;
            $cls[] = 'bx-ax-' . $pick('bxAx', ['left', 'right']);
            $cls[] = 'bx-ay-' . $pick('bxAy', ['top', 'bottom']);
            if (!empty($d['bxPosM'])) $cls[] = 'bx-pos-m';
            $v['--bx-x'] = ($n('bxX') ?? 0) . $pick('bxXu', ['px', '%']);
            $v['--bx-y'] = ($n('bxY') ?? 0) . $pick('bxYu', ['px', '%']);
        }
        if ($n('bxZ') !== null) { $cls[] = 'bx-z'; $v['--bx-z'] = (string)$n('bxZ'); }
        foreach (['p' => ['bxPt', 'bxPr', 'bxPb', 'bxPl'], 'm' => ['bxMt', 'bxMr', 'bxMb', 'bxMl']] as $kind => $keys) {
            $any = false;
            foreach ($keys as $k) if ($n($k) !== null) { $any = true; $v['--bx-' . $kind . strtolower($k[3])] = $n($k) . 'px'; }
            if ($any) $cls[] = $kind === 'p' ? 'bx-pad' : 'bx-mar';
        }
        if (($n('bxBw') ?? 0) > 0) {
            $cls[] = 'bx-bd';
            $v['--bx-bw'] = $n('bxBw') . 'px';
            $v['--bx-bs'] = $pick('bxBs', ['solid', 'dashed', 'dotted', 'double']);
        }
        if ($n('bxR') !== null) { $cls[] = 'bx-r'; $v['--bx-r'] = $n('bxR') . $pick('bxRu', ['px', '%']); }
        $sh = $pick('bxSh', ['none', 's', 'm', 'l', 'xl', 'inner', 'glow', 'custom']);
        if ($sh !== 'none') array_push($cls, 'bx-sh', 'bx-sh-' . $sh);
        if ($sh === 'custom') {
            foreach (['bxShX' => '--bx-shx', 'bxShY' => '--bx-shy', 'bxShB' => '--bx-shb', 'bxShS' => '--bx-shs'] as $k => $var) {
                if ($n($k) !== null) $v[$var] = $n($k) . 'px';
            }
            if ($n('bxShO') !== null) $v['--bx-sho'] = $n('bxShO') . '%';
        }
        foreach (['bxBc' => '--bx-bc', 'bxShc' => '--bx-shc', 'bxBg' => '--bx-bg'] as $k => $var) {
            $c = (string)($d[$k] ?? '');
            if (preg_match('/^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/i', $c)) { $v[$var] = strtolower($c); if ($k === 'bxBg') $cls[] = 'bx-bg'; }
        }
        if (!in_array('bx-bd', $cls, true)) unset($v['--bx-bc']);
        if ($sh === 'none') unset($v['--bx-shc']);
        // 0.55: átlátszó doboznál (nincs háttér, sem keret) az árnyék a látható tartalom alakját követi
        // (pl. a lekerekített táblázatot, képet, gombot), nem a belső margóval megnövelt, láthatatlan dobozt
        if (!in_array($sh, ['none', 'inner'], true) && !array_intersect($cls, ['bx-bg', 'bx-bd'])) $cls[] = 'bx-shp';
        // 0.51: ha az elemnek látható doboza van (belső margó, keret, háttér, árnyék, lekerekítés), a keskeny elemeknél
        // (gomb, kép, logó) a doboz – és vele az árnyék – az elemet öleli körbe a belső margóval, nem a teljes sort
        if ($w === 'auto' && array_intersect($cls, ['bx-pad', 'bx-bd', 'bx-bg', 'bx-sh', 'bx-r'])) {
            $al = static fn(): string => 'bx-al-' . (in_array($d['align'] ?? null, ['center', 'right'], true) ? $d['align'] : 'left');
            if ($type === 'button' && empty($d['full'])) array_push($cls, 'bx-fit', $al());
            elseif ($type === 'logo') $cls[] = 'bx-fit';
            elseif ($type === 'image') {
                $iw = is_numeric($d['width'] ?? null) ? (int)$d['width'] : 0;
                if ($iw > 0 && $iw < 100) { array_push($cls, 'bx-w-box', 'bx-fitimg', $al()); $v['--bx-w'] = $iw . '%'; }
                elseif ($iw === 0 && ($d['ratio'] ?? 'auto') === 'auto' && empty($d['height'])) array_push($cls, 'bx-fit', $al());
            }
        }
        return [$cls, $v];
    }

    private function box(string $html, array $d, string $type = ''): string
    {
        [$cls, $vars] = self::boxStyle($d, $type);
        if (!$cls && !$vars) return $html;
        if (in_array('bx-w-full', $cls, true) && !$this->fullUsed) {
            $this->fullUsed = true;
            $this->css[] = 'body{overflow-x:clip}'; // a teljes szélességű elem (100vw) ne okozzon vízszintes görgetést
        }
        $css = '';
        foreach ($vars as $k => $val) $css .= $k . ':' . $val . ';';
        return '<div class="bx ' . implode(' ', $cls) . $this->scoped('bxs', $css) . '">' . $html . '</div>';
    }

    /** Animáció: burkoló elem osztályokkal; a téma JS-e a láthatóvá váláskor indítja. */
    private static function animate(string $html, array $d): string
    {
        $anim = (string)($d['anim'] ?? 'none');
        if ($anim === 'none' || !in_array($anim, BlockSchema::ANIMATIONS, true)) return $html;
        $dur   = in_array((int)($d['animDur'] ?? 600), BlockSchema::DURATIONS, true) ? (int)$d['animDur'] : 600;
        $delay = in_array((int)($d['animDelay'] ?? 0), BlockSchema::DELAYS, true) ? (int)$d['animDelay'] : 0;
        return "<div class=\"fx fx-{$anim} fx-dur-{$dur} fx-delay-{$delay}\">{$html}</div>";
    }

    /** Formázott szöveg kiírása: lásd RichText (szigorú whitelist, újra-escape). */
    public static function inline(string $text): string
    {
        return RichText::sanitize($text);
    }
}
