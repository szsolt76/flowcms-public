<?php
declare(strict_types=1);

namespace Flow\Theme;

use Flow\Content\BlockSchema;

/**
 * Beépített mintaoldalak a témák kipróbálásához (Admin → Megjelenés → Témák → Előnézet).
 * Nem kerülnek az adatbázisba: csak az előnézet rendereli őket, így bármely témát meg lehet nézni
 * sokféle elemmel akkor is, ha a weboldalon még nincs tartalom. A képek a public/assets/themes/minta mappában vannak.
 */
final class SamplePages
{
    private const IMG = '/assets/themes/minta/';

    /** @return array<string,array{0:string,1:string}> id => [cím, rövid leírás] */
    public static function list(): array
    {
        return [
            'nyito'   => ['Nyitóoldal', 'Nagy fejléckép, kiemelt szolgáltatások, számok, vélemények, felhívás'],
            'szolg'   => ['Szolgáltatások és árak', 'Fülek, árazótábla, csapat, folyamatjelző, gyakori kérdések'],
            'cikk'    => ['Blogcikk', 'Hosszabb szöveg címsorokkal, képpel, idézettel, listával, táblázattal'],
            'elemek'  => ['Elemek bemutatója', 'Címsorok, gombok, dobozok, galéria, lapozó, idővonal'],
        ];
    }

    public static function exists(string $id): bool
    {
        return isset(self::list()[$id]);
    }

    public static function title(string $id): string
    {
        return self::list()[$id][0] ?? '';
    }

    /** Az oldal blokkjai a téma profiljának szövegeivel és képeivel, a szerkesztő mentésével azonos ellenőrzésen átengedve. @param array<string,mixed> $tokens a téma értékei @return list<array<string,mixed>> */
    public static function blocks(string $id, array $tokens = []): array
    {
        $p = ThemeProfiles::get((string)($tokens['profile'] ?? 'altalanos'));
        $raw = match ($id) {
            'nyito'  => self::landing($p, (string)($tokens['hero'] ?? 'box')),
            'szolg'  => self::services($p),
            'cikk'   => self::article($p),
            'elemek' => self::elements($p),
            default  => [],
        };
        return BlockSchema::sanitize($raw);
    }

    /** @param array<string,mixed> $data @param list<list<array<string,mixed>>> $cols */
    private static function b(string $type, array $data = [], array $cols = []): array
    {
        $b = ['type' => $type, 'data' => $data];
        if ($cols) $b['children'] = array_map(static fn(array $c) => ['children' => $c], $cols);
        return $b;
    }

    /** A nyitó rész: felhívó doboz, vagy (a téma hero értéke szerint) teljes szélességű diavetítő három diával. */
    private static function hero(array $p, string $hero): array
    {
        $im = static fn(int $n): string => ThemeProfiles::img($p, $n);
        if (!in_array($hero, ['slide', 'fade', 'zoom'], true)) {
            return self::b('cta', ['layout' => $p['hero'], 'overlay' => 55, 'kicker' => $p['kicker'], 'title' => $p['title'], 'text' => '<p>' . $p['text'] . '</p>', 'btn1' => $p['btn1'], 'href1' => '#', 'btn2' => $p['btn2'], 'href2' => '#', 'image' => $im(1), 'pad' => 'l', 'radius' => 20]);
        }
        return self::b('slider', [
            'label' => $p['brand'], 'effect' => $hero, 'height' => 'l', 'align' => 'left', 'textAnim' => 'up', 'autoplay' => true, 'interval' => 6, 'loop' => true, 'arrows' => true,
            'dots' => $hero === 'slide' ? 'numbers' : 'lines', 'overlay' => '#0b0f1a8c', 'bxW' => 'full',
            'items' => [
                ['image' => $im(1), 'title' => $p['title'], 'text' => '<p>' . $p['text'] . '</p>', 'button' => $p['btn1'], 'href' => '#', 'button2' => $p['btn2'], 'href2' => '#'],
                ['image' => $im(3), 'title' => $p['aboutTitle'], 'text' => '<p>' . $p['aboutText'] . '</p>', 'button' => 'Részletek', 'href' => '#', 'align' => 'center'],
                ['image' => $im(4), 'title' => $p['ctaTitle'], 'text' => '<p>' . $p['ctaText'] . '</p>', 'button' => $p['ctaBtn'], 'href' => '#', 'align' => 'right'],
            ],
        ]);
    }

    private static function landing(array $p, string $hero = 'box'): array
    {
        $i = self::IMG;
        $im = static fn(int $n): string => ThemeProfiles::img($p, $n);
        $feat = array_map(static fn($f) => [self::b('infobox', ['media' => 'icon', 'icon' => $f[0], 'title' => $f[1], 'text' => '<p>' . $f[2] . '</p>', 'btnLabel' => 'Részletek', 'href' => '#', 'iconShape' => 'circle', 'shadow' => 's', 'hover' => 'lift'])], $p['features']);
        $num = ['mode' => 'count', 'style' => 'cards', 'count' => 4, 'icons' => true, 'grouping' => true];
        foreach ($p['numbers'] as $k => [$v, $suf, $label, $icon]) {
            $n = $k + 1;
            $num += ['v' . $n => str_replace(',', '.', $v), 's' . $n => $suf, 'l' . $n => $label, 'i' . $n => $icon];
            if (str_contains($v, ',')) $num['decimals'] = 1;
        }
        return [
            self::hero($p, $hero),
            self::b('spacer', ['size' => 'm']),
            self::b('dualhead', ['kicker' => $p['secKicker'], 'before' => $p['secTitle'][0], 'mark' => $p['secTitle'][1], 'after' => $p['secTitle'][2], 'level' => 2, 'style' => 'gradient', 'sub' => $p['secText'], 'line' => true]),
            self::b('columns', ['layout' => 'equal', 'gap' => 'l'], $feat),
            self::b('spacer', ['size' => 'm']),
            self::b('columns', ['layout' => 'wide-left', 'valign' => 'center', 'gap' => 'l'], [
                [self::b('image', ['src' => $im(2), 'alt' => '', 'ratio' => '4/3', 'fit' => 'cover', 'radius' => 16, 'shadow' => 'm', 'width' => 100])],
                [
                    self::b('heading', ['text' => $p['aboutTitle'], 'level' => 2]),
                    self::b('paragraph', ['text' => $p['aboutText'] . ' <a href="#">Ismerj meg minket</a>.']),
                    self::b('list', ['items' => $p['list'], 'ordered' => false]),
                    self::b('button', ['label' => $p['btn1'], 'href' => '#', 'style' => 'primary', 'icon' => 'arrow-right', 'iconPos' => 'right']),
                ],
            ]),
            self::b('spacer', ['size' => 'm']),
            self::b('number', $num),
            self::b('spacer', ['size' => 'm']),
            self::b('heading', ['text' => $p['cardsTitle'], 'level' => 2, 'align' => 'center']),
            self::b('imagebox', ['layout' => 'top', 'effect' => 'zoom', 'columns' => '3', 'style' => 'card', 'items' => array_map(
                static fn($c, $k) => ['image' => $im($k + 2), 'subtitle' => $c[0], 'title' => $c[1], 'text' => '<p>' . $c[2] . '</p>', 'link' => 'Megnézem', 'href' => '#'],
                $p['cards'], array_keys($p['cards']),
            )]),
            self::b('spacer', ['size' => 'm']),
            self::b('testimonials', ['layout' => 'grid', 'style' => 'card', 'rating' => true, 'items' => [
                ['text' => '<p>Gyors, figyelmes és megbízható – pontosan azt kaptuk, amit kértünk.</p>', 'name' => 'Kovács Anna', 'role' => 'ügyfél', 'image' => $i . 'arc1.svg', 'rating' => 5],
                ['text' => '<p>Már az első héten éreztük a különbséget. Mindenkinek ajánlom.</p>', 'name' => 'Szabó Péter', 'role' => 'ügyfél', 'image' => $i . 'arc2.svg', 'rating' => 5],
                ['text' => '<p>Kedves csapat, átlátható árak, és mindig elérhetők.</p>', 'name' => 'Tóth Eszter', 'role' => 'ügyfél', 'image' => $i . 'arc3.svg', 'rating' => 4],
            ]]),
            self::b('spacer', ['size' => 'm']),
            self::b('cta', ['layout' => 'banner', 'kicker' => $p['ctaKicker'], 'title' => $p['ctaTitle'], 'text' => '<p>' . $p['ctaText'] . '</p>', 'btn1' => $p['ctaBtn'], 'href1' => '#', 'shadow' => 'm']),
        ];
    }

    private static function services(array $p): array
    {
        $i = self::IMG;
        $im = static fn(int $n): string => ThemeProfiles::img($p, $n);
        return [
            self::b('breadcrumbs', ['showHome' => true, 'homeLabel' => 'Kezdőlap', 'sep' => 'chevron', 'style' => 'plain']),
            self::b('heading', ['text' => 'Szolgáltatások és árak', 'level' => 1]),
            self::b('paragraph', ['text' => 'Átlátható csomagok, rejtett költségek nélkül. Minden csomag tartalmazza a tárhelyet, a biztonsági mentést és a frissítéseket.']),
            self::b('tabs', ['style' => 'pills', 'items' => [
                ['title' => 'Tervezés', 'icon' => 'lightbulb', 'body' => '<p>Közösen kitaláljuk az oldal szerkezetét, a menüt és a fő üzeneteket. <strong>Két egyeztetés</strong> és egy kattintható vázlat.</p>'],
                ['title' => 'Kivitelezés', 'icon' => 'wrench', 'body' => '<p>Felépítjük az oldalakat, beállítjuk a témát, a képeket optimalizáljuk.</p>'],
                ['title' => 'Üzemeltetés', 'icon' => 'cog', 'body' => '<p>Napi mentés, frissítések, havi látogatottsági összesítő.</p>'],
            ]], [[], [], []]),
            self::b('spacer', ['size' => 'm']),
            self::b('pricing', ['style' => 'cards', 'items' => [
                ['name' => 'Alap', 'price' => '9 900 Ft', 'period' => '/ hó', 'desc' => 'Bemutatkozó oldalhoz', 'features' => "5 oldal\nKapcsolati űrlap\nNapi mentés", 'button' => 'Ezt kérem', 'href' => '#'],
                ['name' => 'Üzleti', 'price' => '19 900 Ft', 'period' => '/ hó', 'desc' => 'Növekvő vállalkozásoknak', 'features' => "Korlátlan oldal\nBlog és kategóriák\nTöbbnyelvűség\nKiemelt támogatás", 'button' => 'Ezt kérem', 'href' => '#', 'featured' => true, 'badge' => 'Népszerű'],
                ['name' => 'Prémium', 'price' => '39 900 Ft', 'period' => '/ hó', 'desc' => 'Mindent bele', 'features' => "Minden az Üzletiből\nTagoknak szóló oldalak\nEgyedi téma", 'button' => 'Ajánlatot kérek', 'href' => '#'],
            ]]),
            self::b('spacer', ['size' => 'm']),
            self::b('columns', ['layout' => 'equal', 'gap' => 'l'], [
                [
                    self::b('heading', ['text' => 'Amiben a legjobbak vagyunk', 'level' => 3]),
                    self::b('progress', ['style' => 'line', 'showValue' => true, 'animate' => true, 'items' => [
                        ['label' => 'Sebesség', 'value' => 96], ['label' => 'Akadálymentesség', 'value' => 90], ['label' => 'Keresőoptimalizálás', 'value' => 85],
                    ]]),
                ],
                [
                    self::b('heading', ['text' => 'Így dolgozunk', 'level' => 3]),
                    self::b('features', ['layout' => 'list', 'iconStyle' => 'circle', 'connector' => true, 'items' => [
                        ['icon' => 'chat', 'title' => 'Egyeztetés', 'text' => '<p>Meghallgatjuk, mire van szükséged.</p>'],
                        ['icon' => 'code', 'title' => 'Építés', 'text' => '<p>Hetente megmutatjuk, hol tartunk.</p>'],
                        ['icon' => 'rocket', 'title' => 'Indulás', 'text' => '<p>Élesítés, betanítás, támogatás.</p>'],
                    ]]),
                ],
            ]),
            self::b('spacer', ['size' => 'm']),
            self::b('heading', ['text' => 'A csapat', 'level' => 2, 'align' => 'center']),
            self::b('team', ['style' => 'card', 'shape' => 'round', 'columns' => '4', 'items' => [
                ['image' => $i . 'arc1.svg', 'name' => 'Nagy Júlia', 'role' => 'tervező', 'bio' => 'Színek és betűk szerelmese.'],
                ['image' => $i . 'arc2.svg', 'name' => 'Varga Bence', 'role' => 'fejlesztő', 'bio' => 'Minden ezredmásodperc számít.'],
                ['image' => $i . 'arc3.svg', 'name' => 'Kiss Réka', 'role' => 'tartalomíró', 'bio' => 'Rövid mondatok híve.'],
                ['image' => $i . 'arc4.svg', 'name' => 'Horváth Máté', 'role' => 'ügyfélkapcsolat', 'bio' => 'Mindig felveszi a telefont.'],
            ]]),
            self::b('spacer', ['size' => 'm']),
            self::b('heading', ['text' => 'Gyakori kérdések', 'level' => 2]),
            self::b('accordion', ['style' => 'separated', 'icon' => 'plus', 'faq' => true, 'items' => [
                ['title' => 'Mennyi idő alatt készül el az oldal?', 'body' => '<p>Egy bemutatkozó oldal általában két hét, egy nagyobb webhely négy-hat hét.</p>', 'open' => true],
                ['title' => 'Én is tudom majd szerkeszteni?', 'body' => '<p>Igen: az élő szerkesztőben azt látod, amit a látogatók.</p>'],
                ['title' => 'Mi történik, ha témát váltok?', 'body' => '<p>A tartalom marad, csak a megjelenés változik – ezt most is látod.</p>'],
            ]], [[], [], []]),
            self::b('spacer', ['size' => 'm']),
            self::b('cta', ['layout' => 'center', 'icon' => 'mail', 'title' => 'Kérdésed van?', 'text' => '<p>Írj nekünk, egy munkanapon belül válaszolunk.</p>', 'btn1' => 'Kapcsolatfelvétel', 'href1' => '#']),
        ];
    }

    private static function article(array $p): array
    {
        $i = self::IMG;
        $im = static fn(int $n): string => ThemeProfiles::img($p, $n);
        return [
            self::b('breadcrumbs', ['showHome' => true, 'homeLabel' => 'Kezdőlap', 'sep' => 'slash', 'style' => 'plain']),
            self::b('paragraph', ['text' => '<strong>Blog</strong> · 2026. december 9. · 4 perc olvasás']),
            self::b('heading', ['text' => 'Hogyan válassz témát a weboldaladhoz?', 'level' => 1]),
            self::b('paragraph', ['text' => 'A téma nem csak színek összessége: a betűk, a térközök és a gombok együtt adják meg, mennyire <em>könnyű</em> olvasni az oldalt, és mit érez közben a látogató. Ez a mintacikk megmutatja, hogyan festenek a hosszabb szövegek, a <a href="#">hivatkozások</a> és a kiemelések.']),
            self::b('image', ['src' => $im(1), 'alt' => 'Erdős tájkép', 'caption' => 'Képaláírás: a nyugodt színek hosszabb olvasáshoz is kellemesek.', 'ratio' => '21/9', 'fit' => 'cover', 'radius' => 12, 'width' => 100]),
            self::b('heading', ['text' => '1. Kezdd a tartalommal', 'level' => 2]),
            self::b('paragraph', ['text' => 'Mielőtt színt választasz, nézd meg, milyen tartalmad van: sok szöveg, sok kép, vagy inkább termékek? Egy szerkesztőségi oldalnak más kell, mint egy étteremnek.']),
            self::b('quote', ['text' => '<p>A jó téma észrevétlen: a látogató a tartalomra emlékszik, nem a keretre.</p>', 'cite' => 'Egy elégedett szerkesztő']),
            self::b('heading', ['text' => '2. Figyelj az olvashatóságra', 'level' => 2]),
            self::b('list', ['ordered' => true, 'items' => ['Legalább 16 pontos alapbetű', 'Elég kontraszt a szöveg és a háttér között', 'Kényelmes sortávolság (1,5–1,7)']]),
            self::b('heading', ['text' => '3. Hasonlítsd össze a lehetőségeket', 'level' => 3]),
            self::b('table', ['head' => true, 'variant' => 'lines', 'striped' => true, 'hover' => true, 'rows' => [
                ['Szempont', 'Világos téma', 'Sötét téma'],
                ['Hosszú cikkek', 'kiváló', 'jó'],
                ['Fotók, portfólió', 'jó', 'kiváló'],
                ['Nyomtatás', 'kiváló', 'gyenge'],
            ]]),
            self::b('columns', ['layout' => 'equal', 'gap' => 'm', 'valign' => 'center'], [
                [self::b('paragraph', ['text' => '<strong>Tipp:</strong> a FlowCMS-ben egy-egy oldal saját témát is kaphat – így egy kampányoldal elüthet a weboldal többi részétől.'])],
                [self::b('infobox', ['media' => 'icon', 'icon' => 'info', 'title' => 'Jó tudni', 'text' => '<p>A témaváltás nem módosítja a tartalmat.</p>', 'layout' => 'left', 'align' => 'left', 'shadow' => 'none'])],
            ]),
            self::b('divider', []),
            self::b('columns', ['layout' => 'auto', 'valign' => 'center', 'gap' => 'm'], [
                [self::b('image', ['src' => $i . 'arc3.svg', 'alt' => 'A szerző', 'mask' => 'circle', 'width' => 20, 'ratio' => '1/1'])],
                [self::b('paragraph', ['text' => '<strong>Kiss Réka</strong><br>tartalomíró, a rövid mondatok híve']), self::b('button', ['label' => 'További cikkek', 'href' => '#', 'style' => 'secondary', 'size' => 's'])],
            ]),
        ];
    }

    private static function elements(array $p): array
    {
        $i = self::IMG;
        $im = static fn(int $n): string => ThemeProfiles::img($p, $n);
        return [
            self::b('hero', ['title' => 'Nagy fejléckép', 'subtitle' => 'Képes nyitóelem sötét takarással; a cím betűje a témáé.', 'image' => $im(1), 'overlay' => 'dark']),
            self::b('heading', ['text' => 'Címsor 1 – az oldal címe', 'level' => 1]),
            self::b('heading', ['text' => 'Címsor 2 – fejezetcím', 'level' => 2]),
            self::b('heading', ['text' => 'Címsor 3 – alfejezet', 'level' => 3]),
            self::b('heading', ['text' => 'Címsor 4 – kisebb cím', 'level' => 4]),
            self::b('paragraph', ['text' => 'Normál bekezdés <strong>félkövér</strong>, <em>dőlt</em> és <a href="#">hivatkozott</a> szöveggel. A szöveg színe, mérete és sortávolsága a témától függ.']),
            self::b('columns', ['layout' => 'auto', 'gap' => 's', 'valign' => 'center'], [
                [self::b('button', ['label' => 'Elsődleges gomb', 'href' => '#', 'style' => 'primary'])],
                [self::b('button', ['label' => 'Másodlagos', 'href' => '#', 'style' => 'secondary'])],
                [self::b('button', ['label' => 'Szöveges gomb', 'href' => '#', 'style' => 'text', 'icon' => 'arrow-right', 'iconPos' => 'right'])],
                [self::b('button', ['label' => 'Nagy gomb', 'href' => '#', 'style' => 'primary', 'size' => 'l', 'icon' => 'download'])],
            ]),
            self::b('divider', []),
            self::b('slider', ['height' => 'm', 'effect' => 'fade', 'arrows' => true, 'dots' => 'dots', 'loop' => true, 'radius' => 16, 'items' => [
                ['image' => $im(2), 'title' => 'Diavetítő', 'text' => '<p>Nagy képek szöveggel és gombokkal.</p>', 'button' => 'Tovább', 'href' => '#'],
                ['image' => $im(4), 'title' => 'Második dia', 'text' => '<p>Halványítással vált.</p>', 'button' => 'Tovább', 'href' => '#'],
            ]]),
            self::b('spacer', ['size' => 'm']),
            self::b('columns', ['layout' => 'equal', 'gap' => 'l'], [
                [self::b('flipbox', ['fMedia' => 'icon', 'fIcon' => 'rocket', 'fTitle' => 'Forduló doboz', 'fText' => '<p>Vidd fölé az egeret!</p>', 'bTitle' => 'Hátoldal', 'bText' => '<p>Itt a részletek.</p>', 'btnLabel' => 'Gomb', 'href' => '#', 'height' => 240])],
                [self::b('infobox', ['media' => 'image', 'image' => $im(3), 'imgRatio' => '16/9', 'title' => 'Képes doboz', 'text' => '<p>Kép, cím, szöveg és gomb.</p>', 'btnLabel' => 'Olvass tovább', 'href' => '#', 'align' => 'left', 'shadow' => 'm'])],
                [self::b('infobox', ['media' => 'icon', 'icon' => 'heart', 'title' => 'Ikonos doboz', 'text' => '<p>Bal oldali ikonnal.</p>', 'layout' => 'left', 'align' => 'left', 'iconShape' => 'rounded', 'shadow' => 'none', 'hover' => 'glow'])],
            ]),
            self::b('spacer', ['size' => 'm']),
            self::b('heading', ['text' => 'Galéria', 'level' => 2]),
            self::b('gallery', ['layout' => 'grid', 'ratio' => 'landscape', 'columns' => '3', 'hover' => 'zoom', 'caption' => 'overlay', 'lightbox' => true, 'items' => [
                ['image' => $im(1), 'title' => 'Alkony', 'alt' => 'Alkony'], ['image' => $im(2), 'title' => 'Tenger', 'alt' => 'Tenger'],
                ['image' => $im(1), 'title' => 'Erdő', 'alt' => 'Erdő'], ['image' => $im(3), 'title' => 'Város', 'alt' => 'Város'],
                ['image' => $im(4), 'title' => 'Formák', 'alt' => 'Formák'], ['image' => $im(4), 'title' => 'Iroda', 'alt' => 'Iroda'],
            ]]),
            self::b('spacer', ['size' => 'm']),
            self::b('columns', ['layout' => 'equal', 'gap' => 'l'], [
                [
                    self::b('heading', ['text' => 'Idővonal', 'level' => 3]),
                    self::b('timeline', ['mode' => 'manual', 'layout' => 'left', 'marker' => 'dot', 'showText' => true, 'items' => [
                        ['date' => '2024', 'title' => 'Az ötlet', 'text' => '<p>Egy gyors, biztonságos rendszer.</p>'],
                        ['date' => '2025', 'title' => 'Az első oldal', 'text' => '<p>Élő szerkesztővel.</p>'],
                        ['date' => '2026', 'title' => 'Témák', 'text' => '<p>Egy kattintással cserélhető megjelenés.</p>'],
                    ]]),
                ],
                [
                    self::b('heading', ['text' => 'Harmonika', 'level' => 3]),
                    self::b('accordion', ['style' => 'bordered', 'icon' => 'chevron', 'items' => [
                        ['title' => 'Első kérdés', 'body' => '<p>Kinyitott elem.</p>', 'open' => true],
                        ['title' => 'Második kérdés', 'body' => '<p>Rejtett tartalom.</p>'],
                    ]], [[], []]),
                    self::b('quote', ['text' => '<p>Rövid idézet a téma idézetstílusával.</p>', 'cite' => 'Valaki']),
                ],
            ]),
            self::b('carousel', ['mode' => 'manual', 'label' => 'Lapozó kártyák', 'style' => 'card', 'perView' => '3', 'arrows' => 'sides', 'dots' => true, 'showImage' => true, 'showText' => true, 'showLabel' => true, 'loop' => true, 'items' => [
                ['image' => $im(1), 'label' => 'Természet', 'title' => 'Erdei séta', 'text' => '<p>Kártya címkével.</p>', 'href' => '#'],
                ['image' => $im(3), 'label' => 'Város', 'title' => 'Esti fények', 'text' => '<p>Kártya címkével.</p>', 'href' => '#'],
                ['image' => $im(2), 'label' => 'Utazás', 'title' => 'Part', 'text' => '<p>Kártya címkével.</p>', 'href' => '#'],
                ['image' => $im(4), 'label' => 'Munka', 'title' => 'Íróasztal', 'text' => '<p>Kártya címkével.</p>', 'href' => '#'],
            ]]),
        ];
    }
}
