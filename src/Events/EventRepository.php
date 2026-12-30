<?php
declare(strict_types=1);

namespace Flow\Events;

use Flow\Content\BlockRenderer;
use Flow\Content\RichText;
use Flow\Database\Connection;

/**
 * Események tárolása és lekérdezése. Az ismétlődő eseményekből a lekérdezett időszakra
 * egyenként kiszámolt alkalmak lesznek (occurrences). Minden időpont a webhely időzónájában értendő.
 */
final class EventRepository
{
    public const FREQS = ['' => 'Nem ismétlődik', 'day' => 'Naponta', 'week' => 'Hetente', 'month' => 'Havonta', 'year' => 'Évente'];
    public const MAX_OCCURRENCES = 2000;

    public function __construct(private readonly Connection $db) {}

    // ---------------------------------------------------------------- tárolás

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->one('SELECT * FROM events WHERE id = ?', [$id]);
    }

    /**
     * Az admin lista: a még nem véget ért (vagy ismétlődő) események elöl, időrendben; utána a múltbeliek, fordítva.
     * @return list<array<string,mixed>>
     */
    public function adminList(string $filter = 'upcoming', string $feed = ''): array
    {
        $now = date('Y-m-d H:i');
        $where = $feed === '' ? "feed = ''" : 'feed = ?';
        $params = $feed === '' ? [] : [$feed];
        return $filter === 'past'
            ? $this->db->all("SELECT * FROM events WHERE {$where} AND ends_at < ? AND (repeat_freq = '' OR (repeat_until <> '' AND repeat_until < ?)) ORDER BY starts_at DESC LIMIT 500", [...$params, $now, substr($now, 0, 10)])
            : $this->db->all("SELECT * FROM events WHERE {$where} AND (ends_at >= ? OR (repeat_freq <> '' AND (repeat_until = '' OR repeat_until >= ?))) ORDER BY starts_at LIMIT 500", [...$params, $now, substr($now, 0, 10)]);
    }

    /** @return list<string> a használt kategóriák */
    public function categories(): array
    {
        return array_map(static fn($r) => (string)$r['category'], $this->db->all("SELECT DISTINCT category FROM events WHERE category <> '' ORDER BY category"));
    }

    /** @param array<string,mixed> $e már sanitize()-olt adat */
    public function save(?int $id, array $e): int
    {
        $cols = ['title', 'description', 'location', 'url', 'image', 'color', 'category', 'starts_at', 'ends_at', 'all_day', 'repeat_freq', 'repeat_interval', 'repeat_until', 'status', 'lang', 'feed', 'uid'];
        $vals = array_map(static fn($c) => $e[$c] ?? ($c === 'feed' || $c === 'uid' || $c === 'lang' ? '' : null), $cols);
        $now = time();
        if ($id) {
            $this->db->run('UPDATE events SET ' . implode(', ', array_map(static fn($c) => "{$c} = ?", $cols)) . ', updated_at = ? WHERE id = ?', [...$vals, $now, $id]);
            return $id;
        }
        $this->db->run('INSERT INTO events (' . implode(', ', $cols) . ', created_at, updated_at) VALUES (' . str_repeat('?, ', count($cols)) . '?, ?)', [...$vals, $now, $now]);
        return $this->db->lastInsertId();
    }

    public function delete(int $id): void
    {
        $this->db->run('DELETE FROM events WHERE id = ?', [$id]);
    }

    public function duplicate(int $id): ?int
    {
        $e = $this->find($id);
        if (!$e) return null;
        $e['title'] = mb_substr($e['title'] . ' (másolat)', 0, 200);
        $e['status'] = 'draft';
        $e['feed'] = $e['uid'] = '';
        return $this->save(null, $e);
    }

    /**
     * Űrlapból (vagy iCal-ból) érkező adat ellenőrzése. Hibás kezdési időpont esetén kivétel.
     * @param array<string,mixed> $in kulcsok: title, description, location, url, image, color, category,
     *   startDate, startTime, endDate, endTime, allDay, repeat, interval, until, status, lang
     * @return array<string,mixed>
     */
    public static function sanitize(array $in): array
    {
        $str = static fn(string $k, int $max): string => mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F]/u', ' ', mb_scrub((string)(is_scalar($in[$k] ?? null) ? $in[$k] : ''), 'UTF-8'))), 0, $max);
        $title = $str('title', 200);
        if ($title === '') throw new \InvalidArgumentException('Adj címet az eseménynek.');
        $allDay = !empty($in['allDay']);
        $sd = self::date((string)($in['startDate'] ?? ''));
        if ($sd === null) throw new \InvalidArgumentException('Add meg a kezdés napját.');
        $st = $allDay ? '00:00' : (self::time((string)($in['startTime'] ?? '')) ?? '00:00');
        $ed = self::date((string)($in['endDate'] ?? '')) ?? $sd;
        $et = $allDay ? '23:59' : (self::time((string)($in['endTime'] ?? '')) ?? null);
        $start = "{$sd} {$st}";
        if ($et === null) $et = (new \DateTimeImmutable($start))->modify('+1 hour')->format('H:i');
        if ($et === '00:00' && !$allDay && $ed === $sd && $st !== '00:00') $ed = (new \DateTimeImmutable($sd))->modify('+1 day')->format('Y-m-d');
        $end = "{$ed} {$et}";
        if ($end < $start) throw new \InvalidArgumentException('A befejezés nem lehet a kezdés előtt.');
        $freq = (string)($in['repeat'] ?? '');
        $freq = isset(self::FREQS[$freq]) ? $freq : '';
        $url = $str('url', 500);
        $color = strtolower((string)($in['color'] ?? ''));
        return [
            'title' => $title,
            'description' => RichText::sanitize(mb_substr((string)(is_string($in['description'] ?? null) ? $in['description'] : ''), 0, 20000)),
            'location' => $str('location', 200),
            'url' => preg_match('#^(https?://[^\s<>"\']+|/(?!/)[^\s<>"\']*)$#i', $url) ? $url : '',
            'image' => BlockRenderer::safeImage($str('image', 500)),
            'color' => preg_match('/^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/', $color) ? $color : '',
            'category' => $str('category', 80),
            'starts_at' => $start, 'ends_at' => $end, 'all_day' => $allDay ? 1 : 0,
            'repeat_freq' => $freq,
            'repeat_interval' => $freq === '' ? 1 : max(1, min(99, (int)($in['interval'] ?? 1))),
            'repeat_until' => $freq === '' ? '' : (self::date((string)($in['until'] ?? '')) ?? ''),
            'status' => ($in['status'] ?? '') === 'draft' ? 'draft' : 'published',
            'lang' => \Flow\I18n\Languages::norm((string)($in['lang'] ?? '')),
        ];
    }

    public static function date(string $v): ?string
    {
        $v = trim($v);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return null;
        return $v;
    }

    public static function time(string $v): ?string
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', trim($v)) ? trim($v) : null;
    }

    // ---------------------------------------------------------------- alkalmak

    /**
     * Közzétett események alkalmai a [from, to) napok között (ÉÉÉÉ-HH-NN), időrendben.
     * @return list<array<string,mixed>>
     */
    public function occurrences(string $from, string $to, string $category = '', ?string $lang = null): array
    {
        $sql = "SELECT * FROM events WHERE status = 'published' AND starts_at < ? AND (ends_at >= ? OR (repeat_freq <> '' AND (repeat_until = '' OR repeat_until >= ?)))";
        $params = ["{$to} 00:00", "{$from} 00:00", $from];
        if ($category !== '') { $sql .= ' AND category = ?'; $params[] = $category; }
        $lang ??= \Flow\I18n\Languages::enabled() ? \Flow\I18n\Languages::current() : null;
        if ($lang !== null) { $sql .= " AND lang IN (?, '')"; $params[] = $lang; }
        $out = [];
        foreach ($this->db->all($sql . ' ORDER BY starts_at LIMIT 5000', $params) as $e) {
            foreach (self::expand($e, $from, $to) as [$s, $en]) {
                $out[] = ['id' => (int)$e['id'], 'start' => $s, 'end' => $en] + $e;
                if (count($out) >= self::MAX_OCCURRENCES) break 2;
            }
        }
        usort($out, static fn($a, $b) => [$a['start'], $a['id']] <=> [$b['start'], $b['id']]);
        return $out;
    }

    /** A következő $limit alkalom (a mostani pillanattól; a még tartók is). @return list<array<string,mixed>> */
    public function upcoming(int $limit, string $category = '', ?string $now = null): array
    {
        $now ??= date('Y-m-d H:i');
        $from = substr($now, 0, 10);
        $to = (new \DateTimeImmutable($from))->modify('+2 years')->format('Y-m-d');
        $list = array_values(array_filter($this->occurrences($from, $to, $category), static fn($o) => $o['end'] >= $now));
        return array_slice($list, 0, max(1, $limit));
    }

    /** Az utóbbi $limit alkalom (a legutóbbi elöl). @return list<array<string,mixed>> */
    public function past(int $limit, string $category = '', ?string $now = null): array
    {
        $now ??= date('Y-m-d H:i');
        $to = substr($now, 0, 10);
        $from = (new \DateTimeImmutable($to))->modify('-2 years')->format('Y-m-d');
        $list = array_values(array_filter($this->occurrences($from, (new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d'), $category), static fn($o) => $o['end'] < $now));
        return array_slice(array_reverse($list), 0, max(1, $limit));
    }

    /**
     * Egy esemény alkalmai az időszakban: [[kezdés, befejezés], …].
     * Havi / évi ismétlésnél a nem létező napok (pl. február 30.) kimaradnak.
     * @param array<string,mixed> $e @return list<array{0:string,1:string}>
     */
    public static function expand(array $e, string $from, string $to): array
    {
        $start = new \DateTimeImmutable((string)$e['starts_at']);
        $end = new \DateTimeImmutable((string)$e['ends_at']);
        $dur = $start->diff($end);
        $fromS = "{$from} 00:00";
        $toS = "{$to} 00:00";
        $freq = (string)$e['repeat_freq'];
        if ($freq === '') {
            return ((string)$e['starts_at'] < $toS && (string)$e['ends_at'] >= $fromS) ? [[(string)$e['starts_at'], (string)$e['ends_at']]] : [];
        }
        $n = max(1, (int)$e['repeat_interval']);
        $until = (string)$e['repeat_until'] !== '' ? $e['repeat_until'] . ' 23:59' : null;
        $unit = ['day' => 'D', 'week' => 'D', 'month' => 'M', 'year' => 'Y'][$freq] ?? 'D';
        $step = $freq === 'week' ? 7 * $n : $n;
        // napi / heti ismétlésnél ugrás közvetlenül az időszak elé (nem kell az elejétől lépkedni)
        $k = 0;
        if ($unit === 'D' && $start < new \DateTimeImmutable($fromS)) {
            $days = (int)$start->diff(new \DateTimeImmutable($fromS))->days - (int)ceil(($dur->days ?: 0) + 1);
            $k = max(0, intdiv(max(0, $days), $step));
        }
        $out = [];
        for ($guard = 0; $guard < 5000; $guard++, $k++) {
            $s = $start->add(new \DateInterval('P' . ($k * $step) . $unit));
            if ($unit !== 'D' && $s->format('d') !== $start->format('d')) continue; // nem létező nap
            $sf = $s->format('Y-m-d H:i');
            if ($sf >= $toS || ($until !== null && $sf > $until)) break;
            $ef = $s->add($dur)->format('Y-m-d H:i');
            if ($ef >= $fromS) $out[] = [$sf, $ef];
            if (count($out) >= 1000) break;
        }
        return $out;
    }
}
