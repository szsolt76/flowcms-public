<?php
declare(strict_types=1);

namespace Flow\Users;

/** A vezérlőpulton elhelyezhető elemek katalógusa és az alapértelmezett elrendezés. */
final class DashboardWidgets
{
    /** típus => címke, leírás, jogosultság (any-of), alapméret (1–3), többször is felvehető-e */
    public const CATALOG = [
        'welcome'  => ['label' => 'Üdvözlés és gyors műveletek', 'desc' => 'Új oldal, új bejegyzés, médiatár egy kattintással.', 'perms' => [], 'size' => 2, 'multi' => false],
        'update'   => ['label' => 'Rendszer és frissítés', 'desc' => 'Verzió, PHP, adatbázis, elérhető frissítés.', 'perms' => ['update', 'settings'], 'size' => 1, 'multi' => false],
        'stats'    => ['label' => 'Látogatottság (14 nap)', 'desc' => 'Megtekintések és látogatók grafikonon.', 'perms' => ['stats'], 'size' => 3, 'multi' => false],
        'top'      => ['label' => 'Legnézettebb oldalak', 'desc' => 'Az elmúlt 7 nap legtöbbet megnézett oldalai.', 'perms' => ['stats'], 'size' => 1, 'multi' => false],
        'counts'   => ['label' => 'Tartalom összesítő', 'desc' => 'Oldalak, bejegyzések, piszkozatok, médiafájlok száma.', 'perms' => ['pages.edit', 'posts.edit', 'posts.own', 'media'], 'size' => 1, 'multi' => false],
        'recent'   => ['label' => 'Legutóbb szerkesztett', 'desc' => 'Az utoljára módosított oldalak és bejegyzések.', 'perms' => ['pages.edit', 'posts.edit', 'posts.own'], 'size' => 1, 'multi' => false],
        'drafts'   => ['label' => 'Piszkozatok', 'desc' => 'Még nem közzétett tartalmak.', 'perms' => ['pages.edit', 'posts.edit', 'posts.own'], 'size' => 1, 'multi' => false],
        'scheduled' => ['label' => 'Időzített közzétételek', 'desc' => 'A jövőben magától megjelenő tartalmak.', 'perms' => ['pages.edit', 'posts.edit', 'posts.own'], 'size' => 1, 'multi' => false],
        'shortcuts' => ['label' => 'Gyors elérés', 'desc' => 'Csempék az admin felület részeihez.', 'perms' => [], 'size' => 3, 'multi' => false],
        'consent'  => ['label' => 'Süti-hozzájárulások (30 nap)', 'desc' => 'Elfogadás, elutasítás, egyéni választás aránya.', 'perms' => ['settings'], 'size' => 1, 'multi' => false],
        'shop'     => ['label' => 'Webáruház', 'desc' => 'Új és fizetésre váró rendelések, forgalom, legutóbbi rendelések.', 'perms' => ['shop.orders'], 'size' => 2, 'multi' => false],
        'note'     => ['label' => 'Jegyzet', 'desc' => 'Saját szöveg, emlékeztető.', 'perms' => [], 'size' => 1, 'multi' => true],
        'links'    => ['label' => 'Hivatkozások', 'desc' => 'Saját linkgyűjtemény (belső útvonal vagy https:// cím).', 'perms' => [], 'size' => 1, 'multi' => true],
    ];

    public const DEFAULT = ['welcome', 'update', 'stats', 'counts', 'recent', 'drafts', 'scheduled', 'top', 'shortcuts'];

    public static function allowed(CurrentUser $u, string $type): bool
    {
        $def = self::CATALOG[$type] ?? null;
        if ($type === 'shop' && !\Flow\Licence\Gate::paidOrGrace()) return false;
        return $def !== null && $u->can(...$def['perms']);
    }

    /**
     * A felhasználó elrendezése a nem engedélyezett elemek nélkül (alapértelmezés, ha még nem szabta testre).
     * @return list<array<string,mixed>>
     */
    public static function layout(CurrentUser $u): array
    {
        $list = $u->prefs['dashboard'] ?? null;
        if (!is_array($list)) {
            $types = self::DEFAULT;
            if (self::allowed($u, 'shop')) array_splice($types, 1, 0, ['shop']); // webáruháznál a rendelések az üdvözlés után
            $list = array_map(static fn(string $t) => ['id' => $t, 'type' => $t, 'size' => self::CATALOG[$t]['size']], $types);
        }
        return array_values(array_filter($list, static fn(array $w) => self::allowed($u, (string)$w['type'])));
    }

    /** @return list<array{type:string,label:string,desc:string,multi:bool}> */
    public static function available(CurrentUser $u): array
    {
        $out = [];
        foreach (self::CATALOG as $type => $d) {
            if (!self::allowed($u, $type)) continue;
            $out[] = ['type' => $type, 'label' => $d['label'], 'desc' => $d['desc'], 'multi' => $d['multi'], 'size' => $d['size']];
        }
        return $out;
    }
}
