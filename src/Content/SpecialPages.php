<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Core\Settings;
use Flow\Database\Connection;

/**
 * Különleges oldalak (Admin → Megjelenés → Különleges oldalak): a szerkesztőben épített 404-es, karbantartási
 * és belépési oldal. Közönséges oldalak (lehetnek piszkozatok is); a beállítás csak a szerepüket tárolja.
 */
final class SpecialPages
{
    public const KEY = 'special';
    public const ROLES = [
        'notFound' => ['404-es oldal', 'Ezt látja a látogató, ha nem létező címre téved.'],
        'maintenance' => ['Karbantartási oldal', 'Bekapcsolt karbantartás alatt minden látogató ezt látja; te (belépve) a teljes oldalt.'],
        'login' => ['Belépési oldal', 'A fiókos levelek, a karbantartási oldal és a Belépés linkek ide mutatnak.'],
    ];

    public function __construct(private readonly Settings $settings, private readonly Connection $db) {}

    /** @return array{notFound:int,maintenance:int,login:int,maintenanceOn:bool,bare:bool,until:string} */
    public function get(): array
    {
        $c = json_decode($this->settings->get(self::KEY), true);
        return self::sanitize(is_array($c) ? $c : []);
    }

    /** @param array<string,mixed> $changes */
    public function save(array $changes): array
    {
        $c = self::sanitize(array_replace($this->get(), $changes));
        $this->settings->set(self::KEY, (string)json_encode($c));
        return $c;
    }

    /** @param array<string,mixed> $in */
    public static function sanitize(array $in): array
    {
        $until = (string)($in['until'] ?? '');
        return [
            'notFound' => max(0, (int)($in['notFound'] ?? 0)),
            'maintenance' => max(0, (int)($in['maintenance'] ?? 0)),
            'login' => max(0, (int)($in['login'] ?? 0)),
            'maintenanceOn' => !empty($in['maintenanceOn']),
            'bare' => !array_key_exists('bare', $in) || !empty($in['bare']),
            'until' => preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $until) ? $until : '',
        ];
    }

    /** Az oldal (bármilyen állapotban), ha még létezik. @return array<string,mixed>|null */
    public function page(string $role): ?array
    {
        $id = $this->get()[$role] ?? 0;
        if (!$id) return null;
        return $this->db->one("SELECT id, title, slug, status, blocks FROM content WHERE id = ? AND type = 'page'", [$id]);
    }

    /** A szerepkörök oldal-azonosító szerint (a tartalomlista jelöléséhez). @return array<int,string> */
    public function labels(): array
    {
        $c = $this->get();
        $out = [];
        foreach (self::ROLES as $role => [$label]) if ($c[$role]) $out[$c[$role]] = $label;
        return $out;
    }

    public function loginUrl(): string
    {
        $p = $this->page('login');
        return $p && $p['status'] === 'published' ? '/' . $p['slug'] : '';
    }

    /** Kész kiinduló tartalom a szerkesztőhöz. @return array{0:string,1:string,2:list<array<string,mixed>>} [cím, slug, blokkok] */
    public static function template(string $role, string $until = ''): array
    {
        $h = static fn(string $t, int $l = 1) => ['type' => 'heading', 'data' => ['text' => $t, 'level' => $l, 'align' => 'center']];
        $p = static fn(string $t) => ['type' => 'paragraph', 'data' => ['text' => $t, 'align' => 'center']];
        $btn = static fn(string $l, string $href, string $style = 'primary') => ['type' => 'button', 'data' => ['label' => $l, 'href' => $href, 'style' => $style, 'align' => 'center', 'shape' => 'pill', 'size' => 'l']];
        $sp = static fn(string $s = 'l') => ['type' => 'spacer', 'data' => ['size' => $s]];
        return match ($role) {
            'notFound' => ['Az oldal nem található', 'nem-talalhato', [
                $sp('xl'), ['type' => 'dualhead', 'data' => ['before' => 'Hoppá, ', 'mark' => '404', 'after' => '', 'level' => 1, 'align' => 'center', 'style' => 'gradient', 'kicker' => 'Az oldal nem található']],
                $p('Lehet, hogy elírás van a címben, vagy az oldal közben máshová költözött. A kezdőlapról mindent elérsz.'),
                $btn('Vissza a kezdőlapra', '/'), $sp('xl'),
            ]],
            'maintenance' => ['Karbantartás', 'karbantartas', array_values(array_filter([
                $sp('xl'), $h('Hamarosan visszajövünk!'),
                $p('Éppen fejlesztjük az oldalt, hogy még jobb legyen. Kérjük, nézz vissza egy kicsit később.'),
                $until !== '' ? ['type' => 'number', 'data' => ['mode' => 'countdown', 'style' => 'boxes', 'target' => $until, 'uDays' => true, 'uHours' => true, 'uMins' => true, 'uSecs' => true, 'done' => 'text', 'doneText' => 'Bármelyik pillanatban újra elérhetők leszünk!']] : null,
                $sp('xl'),
            ]))],
            'login' => ['Belépés', 'belepes', [
                $sp('m'), ['type' => 'login', 'data' => ['title' => 'Belépés', 'card' => true, 'btnAlign' => 'full', 'style' => 'default']], $sp('m'),
            ]],
            default => throw new \InvalidArgumentException('Ismeretlen különleges oldal.'),
        };
    }
}
