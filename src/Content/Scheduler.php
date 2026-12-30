<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Core\Settings;
use Flow\Database\Connection;

/**
 * Időzített közzététel: a jövőbeli published_at-ű tartalmak a megadott időpontig rejtve maradnak
 * (a lekérdezések szűrnek rá). Amikor egy időpont elérkezik, a statikus gyorsítótárat ki kell
 * üríteni, hogy a listák, a kezdőlap stb. frissüljenek: ezt bármely PHP-kérés (a látogatásszámláló
 * jelzése is) vagy a bin/cron.php elvégzi egyetlen beállítás-összehasonlítással.
 */
final class Scheduler
{
    public const KEY = 'schedule_next';

    public function __construct(private readonly Connection $db, private readonly Settings $settings) {}

    /** Ha lejárt a következő időzítés: gyorsítótár ürítése és a következő időpont kiszámítása. */
    public function tick(StaticCache $cache, ?int $now = null): bool
    {
        $now ??= time();
        $next = (int)$this->settings->get(self::KEY, '0');
        if ($next <= 0 || $next > $now) return false;
        $cache->flush();
        $this->recompute($now);
        return true;
    }

    /** A legközelebbi jövőbeli közzétételi időpont eltárolása (0 = nincs). */
    public function recompute(?int $now = null): int
    {
        $now ??= time();
        $next = (int)$this->db->value("SELECT MIN(published_at) FROM content WHERE status = 'published' AND published_at > ?", [$now]);
        if ((int)$this->settings->get(self::KEY, '0') !== $next) $this->settings->set(self::KEY, (string)$next);
        return $next;
    }

    /** @return list<array<string,mixed>> */
    public function upcoming(int $limit = 10, ?int $now = null): array
    {
        return $this->db->all("SELECT id, type, title, published_at FROM content WHERE status = 'published' AND published_at > ? ORDER BY published_at LIMIT " . max(1, min(100, $limit)), [$now ?? time()]);
    }

    /** A szerkesztő „ÉÉÉÉ-HH-NNTóó:pp” értéke (a webhely időzónájában) → időbélyeg; üres vagy hibás: null. */
    public static function parseLocal(string $value): ?int
    {
        $value = trim($value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value)) return null;
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
        return $dt === false ? null : $dt->getTimestamp();
    }

    /** Az érvényes időzóna a beállításból (alapértelmezés: Europe/Budapest). */
    public static function timezone(Settings $s): string
    {
        $tz = $s->get('timezone', 'Europe/Budapest');
        return in_array($tz, \DateTimeZone::listIdentifiers(), true) ? $tz : 'Europe/Budapest';
    }
}
