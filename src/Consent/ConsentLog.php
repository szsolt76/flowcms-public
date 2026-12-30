<?php
declare(strict_types=1);

namespace Flow\Consent;

use Flow\Database\Connection;
use Flow\Stats\Stats;

/** A hozzájárulások naplója: véletlen azonosító (a látogató böngészőjében), verzió, döntés, kategóriák. */
final class ConsentLog
{
    public const ACTIONS = ['all' => 'Mindent elfogadott', 'none' => 'Csak a szükségeseket', 'custom' => 'Egyéni választás'];

    public function __construct(private readonly Connection $db) {}

    /** @param list<string> $cats */
    public function add(string $consentId, int $version, string $action, array $cats, string $page, ?int $now = null): bool
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $consentId) || !isset(self::ACTIONS[$action])) return false;
        $cats = array_values(array_intersect(array_keys(ConsentSettings::CATS), $cats));
        $now ??= time();
        // ugyanattól a böngészőtől percenként legfeljebb 5 bejegyzés (visszaélés ellen)
        if ((int)$this->db->value('SELECT COUNT(*) FROM consent_log WHERE consent_id = ? AND ts > ?', [$consentId, $now - 60]) >= 5) return false;
        $this->db->run('INSERT INTO consent_log (ts, consent_id, version, action, categories, page) VALUES (?,?,?,?,?,?)',
            [$now, $consentId, max(1, min($version, 1000000)), $action, implode(',', $cats), Stats::normalizePath($page) ?: '/']);
        return true;
    }

    /** @return array{total:int,actions:array<string,int>,cats:array<string,int>,recent:list<array<string,mixed>>} */
    public function summary(int $days = 30): array
    {
        $since = time() - $days * 86400;
        $actions = array_fill_keys(array_keys(self::ACTIONS), 0);
        foreach ($this->db->all('SELECT action, COUNT(*) AS n FROM consent_log WHERE ts > ? GROUP BY action', [$since]) as $r) {
            $actions[(string)$r['action']] = (int)$r['n'];
        }
        $cats = array_fill_keys(array_keys(ConsentSettings::CATS), 0);
        foreach ($this->db->all('SELECT categories FROM consent_log WHERE ts > ?', [$since]) as $r) {
            foreach (array_filter(explode(',', (string)$r['categories'])) as $c) if (isset($cats[$c])) $cats[$c]++;
        }
        return [
            'total' => array_sum($actions), 'actions' => $actions, 'cats' => $cats,
            'recent' => $this->db->all('SELECT ts, consent_id, version, action, categories, page FROM consent_log ORDER BY id DESC LIMIT 30'),
        ];
    }

    /** CSV export (igazoláshoz). */
    public function csv(): string
    {
        $out = "időpont;azonosító;verzió;döntés;kategóriák;oldal\n";
        foreach ($this->db->all('SELECT ts, consent_id, version, action, categories, page FROM consent_log ORDER BY id DESC LIMIT 100000') as $r) {
            $out .= date('Y-m-d H:i:s', (int)$r['ts']) . ';' . $r['consent_id'] . ';' . $r['version'] . ';' . $r['action'] . ';' . $r['categories'] . ';' . $r['page'] . "\n";
        }
        return "\u{FEFF}" . $out;
    }
}
