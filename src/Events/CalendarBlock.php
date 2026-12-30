<?php
declare(strict_types=1);

namespace Flow\Events;

use Flow\Content\BlockRenderer;
use Flow\Database\Connection;
use Flow\Security\Escaper;

/**
 * Eseménynaptár elem: havi naptár (lapozható; a hónapokat a /_events végpont adja), lista vagy kártyák.
 * Az események színe data-c attribútumban megy ki, a theme.js teszi CSS-változóba (CSP: nincs inline stílus).
 */
final class CalendarBlock
{
    private const HU_MONTHS = ['január', 'február', 'március', 'április', 'május', 'június', 'július', 'augusztus', 'szeptember', 'október', 'november', 'december'];
    private const HU_SHORT = ['jan.', 'febr.', 'márc.', 'ápr.', 'máj.', 'jún.', 'júl.', 'aug.', 'szept.', 'okt.', 'nov.', 'dec.'];
    private const HU_DAYS = ['hétfő', 'kedd', 'szerda', 'csütörtök', 'péntek', 'szombat', 'vasárnap'];
    private const HU_DAYS_SHORT = ['H', 'K', 'Sze', 'Cs', 'P', 'Szo', 'V'];
    private const EN_DAYS_SHORT = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

    private EventRepository $events;

    public function __construct(private readonly BlockRenderer $r, Connection $db, private readonly bool $editor = false)
    {
        $this->events = new EventRepository($db);
    }

    public function register(): void
    {
        $this->r->register('calendar', fn(array $d): string => $this->render($d));
    }

    private static function hu(): bool
    {
        return str_starts_with(\Flow\I18n\Languages::htmlLang(), 'hu');
    }

    public function render(array $d): string
    {
        $view = in_array($d['view'] ?? '', ['month', 'list', 'cards', 'agenda'], true) ? (string)$d['view'] : 'month';
        $cat = mb_substr(trim((string)($d['category'] ?? '')), 0, 80);
        $cls = 'b-cal b-cal--' . $view . $this->r->scoped('s-cal', $this->r->colorVars(['--cal-ac' => (string)($d['accent'] ?? ''), '--cal-bg' => (string)($d['bg'] ?? ''), '--cal-fg' => (string)($d['fg'] ?? '')]));
        try {
            if ($view === 'month') {
                $ws = ($d['weekStart'] ?? 'mon') === 'sun' ? 'sun' : 'mon';
                $month = date('Y-m');
                return '<section class="' . $cls . '" data-cal="' . Escaper::attr(json_encode(['cat' => $cat, 'ws' => $ws, 'lang' => \Flow\I18n\Languages::current(), 'loc' => !empty($d['showLocation']), 'add' => !empty($d['addToCal'])], JSON_UNESCAPED_UNICODE)) . '"'
                    . ' aria-label="' . (self::hu() ? 'Eseménynaptár' : 'Event calendar') . '">' . $this->month($month, $cat, $ws, !empty($d['addToCal'])) . '</section>';
            }
            $count = max(1, min(50, (int)($d['count'] ?? 6)));
            $list = ($d['when'] ?? '') === 'past' ? $this->events->past($count, $cat) : $this->events->upcoming($count, $cat);
        } catch (\PDOException) {
            return $this->editor ? '<div class="cl-empty">Az eseménynaptárhoz nyisd meg egyszer az admin felületet (adatbázis-frissítés).</div>' : '';
        }
        if (!$list) {
            $msg = trim((string)($d['empty'] ?? ''));
            return $msg !== '' || $this->editor ? '<div class="' . $cls . '"><p class="b-cal-empty">' . Escaper::html($msg !== '' ? $msg : 'Nincs megjeleníthető esemény (Admin → Tartalom → Események).') . '</p></div>' : '';
        }
        $out = '';
        $lastMonth = '';
        $cats = [];
        foreach ($list as $o) {
            if (($k = self::catKey((string)$o['category'])) !== '') $cats[$k] = (string)$o['category'];
            if ($view === 'list' && substr($o['start'], 0, 7) !== $lastMonth) {
                if ($lastMonth !== '') $out .= '</ol>';
                $lastMonth = substr($o['start'], 0, 7);
                $out .= '<h3 class="b-cal-mhead">' . Escaper::html($this->monthLabel($lastMonth)) . '</h3><ol class="b-cal-list">';
            }
            $out .= $view === 'agenda' ? $this->agendaItem($o, $d) : $this->item($o, $view, $d);
        }
        $filter = '';
        if (!empty($d['filter']) && count($cats) > 1) {
            $btn = static fn(string $k, string $label, bool $on): string => '<button type="button" class="b-cal-f' . ($on ? ' is-active' : '') . '" data-filter="' . Escaper::attr($k) . '" aria-pressed="' . ($on ? 'true' : 'false') . '">' . Escaper::html($label) . '</button>';
            $filter = '<div class="b-cal-filters" role="group" aria-label="' . (self::hu() ? 'Szűrés kategóriára' : 'Filter by category') . '" hidden>'
                . $btn('*', trim((string)($d['allLabel'] ?? '')) ?: (self::hu() ? 'Mind' : 'All'), true);
            foreach ($cats as $k => $label) $filter .= $btn($k, $label, false);
            $filter .= '</div>';
        }
        $body = match ($view) {
            'list' => $out . '</ol>',
            'agenda' => '<ol class="b-cal-agenda">' . $out . '</ol>',
            default => '<ol class="b-cal-cards">' . $out . '</ol>',
        };
        return '<section class="' . $cls . '"' . ($filter !== '' ? ' data-cal-filter' : '') . '>' . $filter . $body . '</section>';
    }

    public static function catKey(string $cat): string
    {
        return \Flow\Content\MediaBlocks::tagKey($cat);
    }

    /** „Részletek” hivatkozás az esemény saját oldalára. @param array<string,mixed> $o */
    private function moreLink(array $o, array $d): string
    {
        $label = trim((string)($d['more'] ?? ''));
        if ($label === '' || (string)$o['url'] === '') return '';
        return '<a class="b-cal-more" href="' . Escaper::attr((string)$o['url']) . '">' . Escaper::html($label) . ' →</a>';
    }

    /** Napirend-sor: dátum, időpont, cím, helyszín, kategória. @param array<string,mixed> $o */
    private function agendaItem(array $o, array $d): string
    {
        $s = new \DateTimeImmutable((string)$o['start']);
        $e = new \DateTimeImmutable((string)$o['end']);
        $m = (int)$s->format('n') - 1;
        $wd = self::hu() ? self::HU_DAYS[(int)$s->format('N') - 1] : $s->format('l');
        $time = (int)$o['all_day'] === 1 ? (self::hu() ? 'egész nap' : 'all day') : $s->format('H:i') . ($e->format('Y-m-d') === $s->format('Y-m-d') ? '–' . $e->format('H:i') : '');
        $title = Escaper::html((string)$o['title']);
        if ((string)$o['url'] !== '') $title = '<a href="' . Escaper::attr((string)$o['url']) . '">' . $title . '</a>';
        $meta = '';
        if (!empty($d['showLocation']) && (string)$o['location'] !== '') $meta .= '<span class="b-cal-loc">' . \Flow\Content\Icons::svg('map-pin', 'b-cal-ic') . Escaper::html((string)$o['location']) . '</span>';
        if ((string)$o['category'] !== '') $meta .= '<span class="b-cal-cat">' . Escaper::html((string)$o['category']) . '</span>';
        $desc = !empty($d['showDesc']) && (string)$o['description'] !== '' ? '<div class="b-cal-desc">' . $o['description'] . '</div>' : '';
        $color = (string)$o['color'] !== '' ? ' data-c="' . Escaper::attr((string)$o['color']) . '"' : '';
        return '<li class="b-cal-item b-cal-ag"' . $color . ' data-cat="' . Escaper::attr(self::catKey((string)$o['category'])) . '">'
            . '<time class="b-cal-ag-date" datetime="' . $s->format('Y-m-d') . '"><b>' . $s->format('j') . '</b><span>' . Escaper::html(self::hu() ? self::HU_SHORT[$m] : $s->format('M')) . '</span><small>' . Escaper::html($wd) . '</small></time>'
            . '<span class="b-cal-ag-time">' . Escaper::html($time) . '</span>'
            . '<div class="b-cal-body"><h4 class="b-cal-title">' . $title . '</h4>' . ($meta !== '' ? '<p class="b-cal-meta">' . $meta . '</p>' : '') . $desc
            . (!empty($d['addToCal']) ? $this->addLinks($o) : '') . $this->moreLink($o, $d) . '</div></li>';
    }

    /** Egy alkalom a listában / kártyán. @param array<string,mixed> $o */
    private function item(array $o, string $view, array $d): string
    {
        $m = (int)substr($o['start'], 5, 2) - 1;
        $day = (int)substr($o['start'], 8, 2);
        $title = Escaper::html((string)$o['title']);
        if ((string)$o['url'] !== '') $title = '<a href="' . Escaper::attr((string)$o['url']) . '">' . $title . '</a>';
        $badge = '<time class="b-cal-badge" datetime="' . Escaper::attr(str_replace(' ', 'T', $o['start'])) . '"><b>' . $day . '</b><span>' . Escaper::html(self::hu() ? self::HU_SHORT[$m] : date('M', mktime(0, 0, 0, $m + 1, 1))) . '</span></time>';
        $meta = '<p class="b-cal-when">' . Escaper::html($this->when($o)) . '</p>';
        if (!empty($d['showLocation']) && (string)$o['location'] !== '') $meta .= '<p class="b-cal-loc">' . \Flow\Content\Icons::svg('map-pin', 'b-cal-ic') . Escaper::html((string)$o['location']) . '</p>';
        $desc = !empty($d['showDesc']) && (string)$o['description'] !== '' ? '<div class="b-cal-desc">' . $o['description'] . '</div>' : '';
        $img = $view === 'cards' && (string)$o['image'] !== '' ? '<img class="b-cal-img" src="' . Escaper::url((string)$o['image']) . '" alt="" loading="lazy" decoding="async">' : '';
        $add = !empty($d['addToCal']) ? $this->addLinks($o) : '';
        $color = (string)$o['color'] !== '' ? ' data-c="' . Escaper::attr((string)$o['color']) . '"' : '';
        return '<li class="b-cal-item"' . $color . ' data-cat="' . Escaper::attr(self::catKey((string)$o['category'])) . '">' . $img . '<div class="b-cal-row">' . $badge . '<div class="b-cal-body"><h4 class="b-cal-title">' . $title . '</h4>' . $meta . $desc . $add . $this->moreLink($o, $d) . '</div></div></li>';
    }

    /** @param array<string,mixed> $o */
    private function addLinks(array $o): string
    {
        $tz = date_default_timezone_get();
        $label = self::hu() ? ['Naptárba (.ics)', 'Google Naptár'] : ['Add to calendar (.ics)', 'Google Calendar'];
        return '<p class="b-cal-add"><a href="/_events/' . (int)$o['id'] . '.ics" download>' . \Flow\Content\Icons::svg('calendar', 'b-cal-ic') . $label[0] . '</a>'
            . '<a href="' . Escaper::attr(Ics::googleUrl($o, $tz)) . '" target="_blank" rel="noopener">' . $label[1] . ' ↗</a></p>';
    }

    // ------------------------------------------------------------------ havi nézet

    /** Egy hónap rácsa a részletekkel (JSON) együtt; a /_events végpont is ezt adja. */
    public function month(string $ym, string $cat, string $ws, bool $add): string
    {
        $first = new \DateTimeImmutable($ym . '-01');
        $offset = ((int)$first->format('N') - ($ws === 'sun' ? 0 : 1)) % 7; // hány nap az előző hónapból
        $gridStart = $first->modify("-{$offset} days");
        $weeks = (int)ceil(($offset + (int)$first->format('t')) / 7);
        $gridEnd = $gridStart->modify('+' . ($weeks * 7) . ' days');
        $occ = $this->events->occurrences($gridStart->format('Y-m-d'), $gridEnd->format('Y-m-d'), $cat);
        $byDay = [];
        $data = [];
        foreach ($occ as $i => $o) {
            $data[] = $this->detail($o, $add);
            $d = new \DateTimeImmutable(substr($o['start'], 0, 10));
            $last = substr($o['end'], 0, 10);
            if (substr($o['end'], 11) === '00:00' && $last > substr($o['start'], 0, 10)) $last = (new \DateTimeImmutable($last))->modify('-1 day')->format('Y-m-d');
            for ($g = 0; $g < 42 && $d->format('Y-m-d') <= $last; $g++, $d = $d->modify('+1 day')) {
                $byDay[$d->format('Y-m-d')][] = [$i, $g > 0];
            }
        }
        $names = self::hu() ? self::HU_DAYS_SHORT : self::EN_DAYS_SHORT;
        if ($ws === 'sun') array_unshift($names, array_pop($names));
        $head = '<div class="b-cal-head"><button type="button" class="b-cal-prev" aria-label="' . (self::hu() ? 'Előző hónap' : 'Previous month') . '">‹</button>'
            . '<h3 class="b-cal-label" aria-live="polite">' . Escaper::html($this->monthLabel($ym)) . '</h3>'
            . '<button type="button" class="b-cal-next" aria-label="' . (self::hu() ? 'Következő hónap' : 'Next month') . '">›</button>'
            . '<button type="button" class="b-cal-today">' . (self::hu() ? 'Ma' : 'Today') . '</button></div>';
        $grid = '<div class="b-cal-grid" role="grid" data-month="' . Escaper::attr($ym) . '"><div class="b-cal-dow" role="row">';
        foreach ($names as $n) $grid .= '<span role="columnheader">' . Escaper::html($n) . '</span>';
        $grid .= '</div>';
        $today = date('Y-m-d');
        $d = $gridStart;
        for ($w = 0; $w < $weeks; $w++) {
            $grid .= '<div class="b-cal-week" role="row">';
            for ($i = 0; $i < 7; $i++, $d = $d->modify('+1 day')) {
                $key = $d->format('Y-m-d');
                $cls = 'b-cal-day' . ($d->format('Y-m') !== $ym ? ' is-out' : '') . ($key === $today ? ' is-today' : '') . (isset($byDay[$key]) ? ' has-ev' : '');
                $evs = '';
                foreach ($byDay[$key] ?? [] as [$idx, $cont]) {
                    $o = $occ[$idx];
                    $time = (int)$o['all_day'] === 1 || $cont ? '' : '<span class="b-cal-time">' . substr($o['start'], 11, 5) . '</span> ';
                    $evs .= '<li><button type="button" class="b-cal-ev' . ($cont ? ' is-cont' : '') . ((int)$o['all_day'] === 1 ? ' is-allday' : '') . '" data-ev="' . $idx . '"'
                        . ((string)$o['color'] !== '' ? ' data-c="' . Escaper::attr((string)$o['color']) . '"' : '') . '>' . $time . Escaper::html((string)$o['title']) . '</button></li>';
                }
                $grid .= '<div class="' . $cls . '" role="gridcell" data-date="' . $key . '"><span class="b-cal-num">' . (int)$d->format('j') . '</span>'
                    . ($evs !== '' ? '<ul class="b-cal-evs">' . $evs . '</ul>' : '') . '</div>';
            }
            $grid .= '</div>';
        }
        $grid .= '</div>';
        $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $head . $grid . '<div class="b-cal-dayview" hidden></div><script type="application/json" class="b-cal-data">' . $json . '</script>';
    }

    /** Egy alkalom részletei a felugró ablakhoz. @param array<string,mixed> $o @return array<string,mixed> */
    private function detail(array $o, bool $add): array
    {
        return [
            'title' => (string)$o['title'], 'when' => $this->when($o), 'date' => substr($o['start'], 0, 10),
            'location' => (string)$o['location'], 'url' => (string)$o['url'], 'image' => (string)$o['image'],
            'desc' => (string)$o['description'], 'color' => (string)$o['color'], 'category' => (string)$o['category'],
            'ics' => $add ? '/_events/' . (int)$o['id'] . '.ics' : '', 'google' => $add ? Ics::googleUrl($o, date_default_timezone_get()) : '',
        ];
    }

    public function monthLabel(string $ym): string
    {
        $m = (int)substr($ym, 5, 2);
        return self::hu() ? substr($ym, 0, 4) . '. ' . self::HU_MONTHS[$m - 1] : date('F Y', mktime(0, 0, 0, $m, 1, (int)substr($ym, 0, 4)));
    }

    /** Ember által olvasható időpont: „2026. december 5. (péntek), 10:00–12:00”. @param array<string,mixed> $o */
    public function when(array $o): string
    {
        $s = new \DateTimeImmutable((string)$o['start']);
        $e = new \DateTimeImmutable((string)$o['end']);
        $allDay = (int)$o['all_day'] === 1;
        $sameDay = $s->format('Y-m-d') === $e->format('Y-m-d');
        if (self::hu()) {
            $date = fn(\DateTimeImmutable $d, bool $year = true): string => ($year ? $d->format('Y') . '. ' : '') . self::HU_MONTHS[(int)$d->format('n') - 1] . ' ' . $d->format('j') . '.';
            $wd = fn(\DateTimeImmutable $d): string => ' (' . self::HU_DAYS[(int)$d->format('N') - 1] . ')';
            if ($sameDay) return $date($s) . $wd($s) . ($allDay ? '' : ', ' . $s->format('H:i') . '–' . $e->format('H:i'));
            $sameYear = $s->format('Y') === $e->format('Y');
            return $allDay ? $date($s) . ' – ' . $date($e, !$sameYear) : $date($s) . ' ' . $s->format('H:i') . ' – ' . $date($e, !$sameYear) . ' ' . $e->format('H:i');
        }
        if ($sameDay) return $s->format('l, F j, Y') . ($allDay ? '' : ', ' . $s->format('H:i') . '–' . $e->format('H:i'));
        return $allDay ? $s->format('F j') . ' – ' . $e->format('F j, Y') : $s->format('F j, H:i') . ' – ' . $e->format('F j, Y H:i');
    }
}
