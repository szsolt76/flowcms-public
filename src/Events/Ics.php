<?php
declare(strict_types=1);

namespace Flow\Events;

/**
 * iCalendar (RFC 5545): egy esemény exportja („Hozzáadás a naptárhoz”) és naptárhivatkozás (pl. Google Naptár
 * „Titkos cím iCal formátumban”) beolvasása. A beolvasás a gyakori esetekre szorítkozik: egész napos és időpontos
 * események, TZID / UTC időpontok, RRULE FREQ / INTERVAL / UNTIL / COUNT. A módosított egyedi alkalmak
 * (RECURRENCE-ID) és a kihagyott napok (EXDATE) nem kerülnek át; a lemondott (CANCELLED) események kimaradnak.
 */
final class Ics
{
    private const FREQ = ['DAILY' => 'day', 'WEEKLY' => 'week', 'MONTHLY' => 'month', 'YEARLY' => 'year'];

    // ---------------------------------------------------------------- export

    /** @param array<string,mixed> $e */
    public static function export(array $e, string $host, string $tz): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//FlowCMS//Esemenynaptar//HU', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'BEGIN:VEVENT',
            'UID:event-' . (int)$e['id'] . '@' . ($host !== '' ? $host : 'flowcms'), 'DTSTAMP:' . gmdate('Ymd\THis\Z')];
        $zone = new \DateTimeZone($tz);
        if ((int)$e['all_day'] === 1) {
            $lines[] = 'DTSTART;VALUE=DATE:' . str_replace('-', '', substr((string)$e['starts_at'], 0, 10));
            $lines[] = 'DTEND;VALUE=DATE:' . (new \DateTimeImmutable(substr((string)$e['ends_at'], 0, 10)))->modify('+1 day')->format('Ymd');
        } else {
            $utc = static fn(string $local): string => (new \DateTimeImmutable($local, $zone))->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');
            $lines[] = 'DTSTART:' . $utc((string)$e['starts_at']);
            $lines[] = 'DTEND:' . $utc((string)$e['ends_at']);
        }
        if ((string)$e['repeat_freq'] !== '') {
            $rule = 'FREQ=' . array_search($e['repeat_freq'], self::FREQ, true);
            if ((int)$e['repeat_interval'] > 1) $rule .= ';INTERVAL=' . (int)$e['repeat_interval'];
            if ((string)$e['repeat_until'] !== '') $rule .= ';UNTIL=' . str_replace('-', '', (string)$e['repeat_until']) . ((int)$e['all_day'] === 1 ? '' : 'T235959Z');
            $lines[] = 'RRULE:' . $rule;
        }
        $lines[] = 'SUMMARY:' . self::escape((string)$e['title']);
        $desc = self::plain((string)$e['description']);
        if ($desc !== '') $lines[] = 'DESCRIPTION:' . self::escape($desc);
        if ((string)$e['location'] !== '') $lines[] = 'LOCATION:' . self::escape((string)$e['location']);
        if ((string)$e['url'] !== '' && str_starts_with((string)$e['url'], 'http')) $lines[] = 'URL:' . $e['url'];
        array_push($lines, 'END:VEVENT', 'END:VCALENDAR');
        return implode("\r\n", array_map(self::fold(...), $lines)) . "\r\n";
    }

    /** Google Naptár „esemény hozzáadása” hivatkozás. @param array<string,mixed> $e */
    public static function googleUrl(array $e, string $tz): string
    {
        if ((int)$e['all_day'] === 1) {
            $dates = str_replace('-', '', substr((string)$e['start'], 0, 10)) . '/' . (new \DateTimeImmutable(substr((string)$e['end'], 0, 10)))->modify('+1 day')->format('Ymd');
        } else {
            $f = static fn(string $v): string => (new \DateTimeImmutable($v))->format('Ymd\THis');
            $dates = $f((string)$e['start']) . '/' . $f((string)$e['end']);
        }
        return 'https://calendar.google.com/calendar/render?' . http_build_query(['action' => 'TEMPLATE', 'text' => (string)$e['title'], 'dates' => $dates,
            'details' => mb_substr(self::plain((string)$e['description']), 0, 1000), 'location' => (string)$e['location'], 'ctz' => $tz], '', '&', PHP_QUERY_RFC3986);
    }

    public static function plain(string $html): string
    {
        $t = preg_replace(['#<br\s*/?>#i', '#</(p|li|h[1-6])>#i'], "\n", $html);
        return trim((string)preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags((string)$t), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private static function escape(string $s): string
    {
        return str_replace(["\\", ';', ',', "\r\n", "\n"], ["\\\\", '\;', '\,', '\n', '\n'], $s);
    }

    /** Sorok tördelése 75 bájtonként (UTF-8 karaktert nem vágva). */
    private static function fold(string $line): string
    {
        $out = '';
        while (strlen($line) > 75) {
            $cut = 75;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) $cut--;
            $out .= substr($line, 0, $cut) . "\r\n ";
            $line = substr($line, $cut);
        }
        return $out . $line;
    }

    // ---------------------------------------------------------------- import

    /**
     * @return list<array<string,mixed>> EventRepository::sanitize() bemenetei, plusz 'uid'
     */
    public static function parse(string $ics, string $tz, int $max = 2000): array
    {
        $ics = str_replace(["\r\n", "\r"], "\n", $ics);
        $ics = preg_replace("/\n[ \t]/", '', $ics); // sortördelés visszafűzése
        $zone = new \DateTimeZone($tz);
        $out = [];
        $cur = null;
        foreach (explode("\n", (string)$ics) as $line) {
            if ($line === 'BEGIN:VEVENT') { $cur = []; continue; }
            if ($line === 'END:VEVENT') {
                if ($cur !== null && ($ev = self::toEvent($cur, $zone)) !== null) $out[] = $ev;
                $cur = null;
                if (count($out) >= $max) break;
                continue;
            }
            if ($cur === null || !preg_match('/^([A-Z0-9-]+)((?:;[^:]*)?):(.*)$/s', $line, $m)) continue;
            $params = [];
            foreach (array_filter(explode(';', $m[2])) as $p) {
                [$k, $v] = array_pad(explode('=', $p, 2), 2, '');
                $params[strtoupper($k)] = trim($v, '"');
            }
            $cur[$m[1]] ??= ['value' => $m[3], 'params' => $params];
        }
        return $out;
    }

    /** @param array<string, array{value:string, params:array<string,string>}> $p */
    private static function toEvent(array $p, \DateTimeZone $zone): ?array
    {
        if (isset($p['RECURRENCE-ID']) || !isset($p['DTSTART'])) return null;
        if (strtoupper($p['STATUS']['value'] ?? '') === 'CANCELLED') return null;
        $start = self::when($p['DTSTART'], $zone);
        if ($start === null) return null;
        [$sDate, $sTime, $allDay] = $start;
        $end = isset($p['DTEND']) ? self::when($p['DTEND'], $zone) : null;
        if ($end !== null) {
            [$eDate, $eTime] = $end;
            if ($allDay) $eDate = max($sDate, (new \DateTimeImmutable($eDate))->modify('-1 day')->format('Y-m-d')); // a záró nap nem része
        } elseif (isset($p['DURATION']) && !$allDay && preg_match('/^PT?(?:(\d+)H)?(?:(\d+)M)?$/', $p['DURATION']['value'], $d)) {
            $e = (new \DateTimeImmutable("{$sDate} {$sTime}"))->modify('+' . ((int)($d[1] ?? 0) * 60 + (int)($d[2] ?? 0)) . ' minutes');
            [$eDate, $eTime] = [$e->format('Y-m-d'), $e->format('H:i')];
        } else {
            [$eDate, $eTime] = [$sDate, $allDay ? '' : (new \DateTimeImmutable("{$sDate} {$sTime}"))->modify('+1 hour')->format('H:i')];
        }
        $ev = [
            'uid' => mb_substr(self::text($p['UID']['value'] ?? ''), 0, 255),
            'title' => self::text($p['SUMMARY']['value'] ?? '') ?: '(cím nélkül)',
            'description' => nl2br(htmlspecialchars(self::text($p['DESCRIPTION']['value'] ?? ''), ENT_QUOTES, 'UTF-8'), false),
            'location' => self::text($p['LOCATION']['value'] ?? ''),
            'url' => self::text($p['URL']['value'] ?? ''),
            'startDate' => $sDate, 'startTime' => $sTime, 'endDate' => $eDate, 'endTime' => $eTime, 'allDay' => $allDay,
        ];
        if (isset($p['RRULE'])) {
            $r = [];
            foreach (explode(';', strtoupper($p['RRULE']['value'])) as $part) {
                [$k, $v] = array_pad(explode('=', $part, 2), 2, '');
                $r[$k] = $v;
            }
            if (isset(self::FREQ[$r['FREQ'] ?? ''])) {
                $ev['repeat'] = self::FREQ[$r['FREQ']];
                $ev['interval'] = max(1, (int)($r['INTERVAL'] ?? 1));
                if (isset($r['UNTIL']) && preg_match('/^(\d{4})(\d{2})(\d{2})/', $r['UNTIL'], $u)) $ev['until'] = "{$u[1]}-{$u[2]}-{$u[3]}";
                elseif (isset($r['COUNT']) && (int)$r['COUNT'] > 0) {
                    $unit = ['day' => 'D', 'week' => 'D', 'month' => 'M', 'year' => 'Y'][$ev['repeat']];
                    $step = ($ev['repeat'] === 'week' ? 7 : 1) * $ev['interval'] * ((int)$r['COUNT'] - 1);
                    $ev['until'] = (new \DateTimeImmutable($sDate))->add(new \DateInterval("P{$step}{$unit}"))->format('Y-m-d');
                }
            }
        }
        return $ev;
    }

    /** @param array{value:string, params:array<string,string>} $prop @return array{0:string,1:string,2:bool}|null [nap, idő, egész napos] */
    private static function when(array $prop, \DateTimeZone $zone): ?array
    {
        $v = trim($prop['value']);
        if (($prop['params']['VALUE'] ?? '') === 'DATE' || preg_match('/^\d{8}$/', $v)) {
            if (!preg_match('/^(\d{4})(\d{2})(\d{2})$/', $v, $m)) return null;
            return ["{$m[1]}-{$m[2]}-{$m[3]}", '', true];
        }
        if (!preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})(Z?)$/', $v, $m)) return null;
        try {
            $src = $m[7] === 'Z' ? new \DateTimeZone('UTC') : (isset($prop['params']['TZID']) ? new \DateTimeZone($prop['params']['TZID']) : $zone);
        } catch (\Exception) {
            $src = $zone; // ismeretlen (pl. Windows-os) időzóna-név: a webhely időzónája
        }
        $dt = (new \DateTimeImmutable("{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}:{$m[5]}:{$m[6]}", $src))->setTimezone($zone);
        return [$dt->format('Y-m-d'), $dt->format('H:i'), false];
    }

    private static function text(string $v): string
    {
        return trim(str_replace(['\\n', '\\N', '\\,', '\;', '\\\\'], ["\n", "\n", ',', ';', '\\'], $v));
    }
}
