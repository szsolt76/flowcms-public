<?php
declare(strict_types=1);

namespace Flow\Maintenance;

use Flow\Core\Settings;
use Flow\Database\Connection;

/**
 * Adatbázis tisztítása: oldal-előzmények, űrlap-bejegyzések, látogatási napló, süti-hozzájárulási napló,
 * lejárt tokenek, régi belépési kísérletek, végül tömörítés (SQLite VACUUM / MySQL OPTIMIZE TABLE).
 * Beállítások a 'cleanup' kulcsban: előzmények automatikus korlátja és napi automatikus takarítás.
 */
final class Cleanup
{
    public const DAYS = [0 => 'mindet', 30 => '30 napnál régebbieket', 90 => '90 napnál régebbieket', 180 => 'fél évnél régebbieket', 365 => 'egy évnél régebbieket'];
    public const KEEP = [0 => 'Korlátlan', 3 => '3', 5 => '5', 10 => '10', 20 => '20', 50 => '50'];
    /** automatikus takarításnál: 0 = soha */
    public const AUTO_DAYS = [0 => 'Soha', 30 => '30 nap után', 90 => '90 nap után', 180 => 'fél év után', 365 => 'egy év után', 730 => 'két év után'];
    public const DEFAULTS = ['keepRevisions' => 0, 'formsDays' => 0, 'statsDays' => 0, 'consentDays' => 0, 'last' => 0];

    public function __construct(private readonly Connection $db, private readonly ?Settings $settings = null) {}

    /** @return array{keepRevisions:int,formsDays:int,statsDays:int,consentDays:int,last:int} */
    public function options(): array
    {
        $raw = $this->settings ? json_decode((string)$this->settings->get('cleanup', '{}'), true) : [];
        $o = self::DEFAULTS;
        foreach (is_array($raw) ? $raw : [] as $k => $v) if (array_key_exists($k, $o)) $o[$k] = (int)$v;
        if (!isset(self::KEEP[$o['keepRevisions']])) $o['keepRevisions'] = 0;
        foreach (['formsDays', 'statsDays', 'consentDays'] as $k) if (!isset(self::AUTO_DAYS[$o[$k]])) $o[$k] = 0;
        return $o;
    }

    /** @param array<string,mixed> $in */
    public function saveOptions(array $in): array
    {
        $o = $this->options();
        foreach (['keepRevisions', 'formsDays', 'statsDays', 'consentDays', 'last'] as $k) if (isset($in[$k])) $o[$k] = (int)$in[$k];
        $this->settings?->set('cleanup', json_encode($o));
        return $this->options();
    }

    /** Áttekintés a takarítási oldalhoz. */
    public function overview(): array
    {
        $n = fn(string $sql, array $p = []) => (int)$this->db->value($sql, $p);
        $forms = $this->db->all('SELECT f.id, f.name, COUNT(e.id) AS total, SUM(CASE WHEN e.is_read = 1 THEN 1 ELSE 0 END) AS seen, MIN(e.created_at) AS oldest
            FROM forms f LEFT JOIN form_entries e ON e.form_id = f.id GROUP BY f.id, f.name ORDER BY f.name');
        foreach ($forms as &$f) { $f['total'] = (int)$f['total']; $f['seen'] = (int)$f['seen']; $f['oldest'] = $f['oldest'] === null ? null : (int)$f['oldest']; }
        unset($f);
        return [
            'revisions' => [
                'total'    => $n('SELECT COUNT(*) FROM content_revisions'),
                'contents' => $n('SELECT COUNT(DISTINCT content_id) FROM content_revisions'),
                'orphans'  => $n('SELECT COUNT(*) FROM content_revisions WHERE content_id NOT IN (SELECT id FROM content)'),
                'oldest'   => $this->oldest('content_revisions', 'created_at'),
            ],
            'forms'   => $forms,
            'entries' => $n('SELECT COUNT(*) FROM form_entries'),
            'visits'  => ['total' => $n('SELECT COUNT(*) FROM visits'), 'oldest' => $this->oldest('visits', 'ts')],
            'consent' => ['total' => $n('SELECT COUNT(*) FROM consent_log'), 'oldest' => $this->oldest('consent_log', 'ts')],
            'junk'    => $this->junkCount(),
            'size'    => $this->size(),
        ];
    }

    private function oldest(string $table, string $col): ?int
    {
        $v = $this->db->value("SELECT MIN({$col}) FROM {$table}");
        return $v === null ? null : (int)$v;
    }

    private static function cutoff(int $days, ?int $now): int
    {
        return ($now ?? time()) - $days * 86400;
    }

    /**
     * Előzmények törlése. mode: 'all' = mind, 'keep' = tartalmanként a legújabb $n marad, 'older' = $n napnál régebbiek.
     * A már törölt tartalmak árva előzményei minden módban törlődnek. A tartalmak jelenlegi állapota érintetlen marad.
     */
    public function pruneRevisions(string $mode, int $n = 0, ?int $now = null): int
    {
        $deleted = $this->db->run('DELETE FROM content_revisions WHERE content_id NOT IN (SELECT id FROM content)')->rowCount();
        if ($mode === 'all') {
            return $deleted + $this->db->run('DELETE FROM content_revisions')->rowCount();
        }
        if ($mode === 'older') {
            return $deleted + $this->db->run('DELETE FROM content_revisions WHERE created_at < ?', [self::cutoff(max(1, $n), $now)])->rowCount();
        }
        if ($mode !== 'keep' || $n < 1) return $deleted;
        $ids = $this->db->all('SELECT content_id FROM content_revisions GROUP BY content_id HAVING COUNT(*) > ' . (int)$n);
        foreach ($ids as $row) $deleted += $this->keepLatest((int)$row['content_id'], $n);
        return $deleted;
    }

    /** Egy tartalom előzményeiből csak a legújabb $n marad. */
    public function keepLatest(int $contentId, int $n): int
    {
        if ($n < 1) return 0;
        $old = array_map('intval', array_column($this->db->all(
            'SELECT id FROM content_revisions WHERE content_id = ? ORDER BY created_at DESC, id DESC LIMIT 100000 OFFSET ' . $n, [$contentId]), 'id'));
        return $this->deleteIds('content_revisions', $old);
    }

    /** Mentés után: a beállított korlát érvényesítése (0 = korlátlan). */
    public function afterSave(int $contentId): void
    {
        $keep = $this->options()['keepRevisions'];
        if ($keep > 0) $this->keepLatest($contentId, $keep);
    }

    /** Űrlap-bejegyzések törlése: $formId 0 = minden űrlap; $days 0 = mind; $onlyRead = csak a már elolvasottak. */
    public function deleteEntries(int $formId = 0, int $days = 0, bool $onlyRead = false, ?int $now = null): int
    {
        $where = ['1 = 1']; $p = [];
        if ($formId > 0) { $where[] = 'form_id = ?'; $p[] = $formId; }
        if ($days > 0) { $where[] = 'created_at < ?'; $p[] = self::cutoff($days, $now); }
        if ($onlyRead) $where[] = 'is_read = 1';
        return $this->db->run('DELETE FROM form_entries WHERE ' . implode(' AND ', $where), $p)->rowCount();
    }

    /** Látogatási napló (a statisztika részletei). Az összesített számlálók (Számláló elem) megmaradnak. */
    public function deleteVisits(int $days = 0, ?int $now = null): int
    {
        return $days > 0
            ? $this->db->run('DELETE FROM visits WHERE ts < ?', [self::cutoff($days, $now)])->rowCount()
            : $this->db->run('DELETE FROM visits')->rowCount();
    }

    public function deleteConsent(int $days = 0, ?int $now = null): int
    {
        return $days > 0
            ? $this->db->run('DELETE FROM consent_log WHERE ts < ?', [self::cutoff($days, $now)])->rowCount()
            : $this->db->run('DELETE FROM consent_log')->rowCount();
    }

    /** @return array{tokens:int,attempts:int} */
    public function junkCount(?int $now = null): array
    {
        $now ??= time();
        return [
            'tokens'   => (int)$this->db->value('SELECT COUNT(*) FROM user_tokens WHERE expires_at < ?', [$now]),
            'attempts' => (int)$this->db->value('SELECT COUNT(*) FROM login_attempts WHERE created_at < ?', [$now - 86400]),
        ];
    }

    /** Lejárt e-mail-megerősítő / jelszó-visszaállító tokenek és egy napnál régebbi belépési kísérletek. */
    public function deleteJunk(?int $now = null): int
    {
        $now ??= time();
        return $this->db->run('DELETE FROM user_tokens WHERE expires_at < ?', [$now])->rowCount()
            + $this->db->run('DELETE FROM login_attempts WHERE created_at < ?', [$now - 86400])->rowCount();
    }

    /** Az adatbázis mérete bájtban (SQLite: fájlméret; MySQL: táblák adat+index mérete), ismeretlen = null. */
    public function size(): ?int
    {
        try {
            if ($this->db->driver() === 'sqlite') {
                $pages = (int)$this->db->value('PRAGMA page_count');
                $size = (int)$this->db->value('PRAGMA page_size');
                return $pages * $size;
            }
            $v = $this->db->value('SELECT SUM(data_length + index_length) FROM information_schema.tables WHERE table_schema = DATABASE()');
            return $v === null ? null : (int)$v;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Felszabadított hely visszaadása. Visszaadja a [előtte, utána] méretet. */
    public function optimize(): array
    {
        $before = $this->size();
        if ($this->db->driver() === 'sqlite') {
            $this->db->exec('VACUUM');
        } else {
            $tables = array_map(static fn($r) => (string)array_values($r)[0], $this->db->all('SHOW TABLES'));
            foreach ($tables as $t) {
                if (preg_match('/^[A-Za-z0-9_]+$/', $t)) $this->db->all('OPTIMIZE TABLE `' . $t . '`');
            }
        }
        return [$before, $this->size()];
    }

    /**
     * Napi automatikus takarítás (cron, web-cron, látogatásszámláló): a beállított napoknál régebbi
     * űrlap-bejegyzések, látogatási és hozzájárulási napló, valamint a lejárt tokenek.
     * @return array<string,int>|null null = nem esedékes
     */
    public function autoIfDue(?int $now = null): ?array
    {
        $now ??= time();
        $o = $this->options();
        if ($now - $o['last'] < 86400) return null;
        $done = [
            'entries' => $o['formsDays'] > 0 ? $this->deleteEntries(0, $o['formsDays'], false, $now) : 0,
            'visits'  => $o['statsDays'] > 0 ? $this->deleteVisits($o['statsDays'], $now) : 0,
            'consent' => $o['consentDays'] > 0 ? $this->deleteConsent($o['consentDays'], $now) : 0,
            'junk'    => $this->deleteJunk($now),
        ];
        $this->saveOptions(['last' => $now]);
        return $done;
    }

    /** @param list<int> $ids */
    private function deleteIds(string $table, array $ids): int
    {
        $n = 0;
        foreach (array_chunk($ids, 500) as $chunk) {
            $n += $this->db->run("DELETE FROM {$table} WHERE id IN (" . implode(',', array_fill(0, count($chunk), '?')) . ')', $chunk)->rowCount();
        }
        return $n;
    }
}
