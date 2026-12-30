<?php
declare(strict_types=1);

namespace Flow\Consent;

use Flow\Content\BlockSchema;

/**
 * Minta adatkezelési tájékoztató (GDPR-szerkezet, magyar nyelven) a süti-kezelés beállításaiból indítva.
 * Kiindulópont, nem jogi tanács: a kitöltetlen adatok [szögletes zárójelben] maradnak, az oldal piszkozatként jön létre.
 * A szakaszok a weboldal beállításaihoz igazodnak (űrlapok, regisztráció, időpontfoglalás, külső szkriptek, sütik).
 */
final class PrivacyTemplate
{
    /** Az adatkezelő adatai: kulcs => [felirat, helyőrző]. */
    public const FIELDS = [
        'name' => ['Adatkezelő neve (cég / egyéni vállalkozó)', '[Cégnév]'],
        'address' => ['Székhely', '[irányítószám, település, utca, házszám]'],
        'regNo' => ['Cégjegyzékszám / nyilvántartási szám', '[cégjegyzékszám]'],
        'taxNo' => ['Adószám', '[adószám]'],
        'email' => ['E-mail cím adatvédelmi ügyekhez', '[e-mail cím]'],
        'phone' => ['Telefonszám', '[telefonszám]'],
        'web' => ['Weboldal címe', '[weboldal címe]'],
        'host' => ['Tárhelyszolgáltató (név, cím, elérhetőség)', '[tárhelyszolgáltató neve, címe, elérhetősége]'],
        'dpo' => ['Adatvédelmi tisztviselő (ha van)', ''],
    ];

    public const TITLE = 'Adatkezelési tájékoztató';
    public const SLUG = 'adatkezelesi-tajekoztato';

    /** @return array<string,string> az űrlapból érkező adatok tisztítva */
    public static function clean(mixed $in): array
    {
        $in = is_array($in) ? $in : [];
        $out = [];
        foreach (self::FIELDS as $k => $_) $out[$k] = is_scalar($in[$k] ?? null) ? mb_substr(trim(strip_tags((string)$in[$k])), 0, 200) : '';
        return $out;
    }

    /**
     * A tájékoztató blokkjai.
     * @param array<string,string> $co az adatkezelő adatai (üres = helyőrző)
     * @param array<string,mixed> $consent a süti-beállítások (kategóriák, szkriptek)
     * @param array{forms?:bool,members?:bool,booking?:bool,stats?:bool} $features a weboldalon használt funkciók
     * @return list<array<string,mixed>>
     */
    public static function blocks(array $co, array $consent, array $features = [], ?int $date = null): array
    {
        $co = self::clean($co);
        $v = static fn(string $k): string => htmlspecialchars($co[$k] !== '' ? $co[$k] : self::FIELDS[$k][1], ENT_QUOTES);
        $name = $v('name');
        $h = static fn(string $t, int $l = 2) => ['type' => 'heading', 'data' => ['text' => $t, 'level' => $l]];
        $p = static fn(string $t) => ['type' => 'paragraph', 'data' => ['text' => $t]];
        // a felsorolás elemei a szerkesztőben egyszerű szövegek: a kiemelt címkés sorok ezért sortöréses bekezdések
        $ul = static fn(array $items, bool $ordered = false) => ['type' => 'list', 'data' => ['items' => array_map(
            static fn(string $i) => html_entity_decode(strip_tags($i), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $items), 'ordered' => $ordered]];
        $lines = static fn(array $items) => $p(implode('<br>', $items));
        $row = static fn(string $what, string $data, string $purpose, string $basis, string $keep) => $lines([
            '<b>Kezelt adatok:</b> ' . $data, '<b>Cél:</b> ' . $purpose, '<b>Jogalap:</b> ' . $basis, '<b>Megőrzési idő:</b> ' . $keep]);

        $b = [$h(self::TITLE, 1)];
        $b[] = ['type' => 'quote', 'data' => ['text' => '<b>Minta – közzététel előtt töltsd ki és ellenőrizd!</b> Ez a szöveg kiindulópont, nem jogi tanács. '
            . 'A [szögletes zárójeles] részeket cseréld a valós adatokra, a rád nem vonatkozó szakaszokat töröld, és ha bizonytalan vagy, kérd adatvédelmi szakember véleményét. Ezt a dobozt is töröld.']];
        $b[] = $p('Ez a tájékoztató bemutatja, hogyan kezeli a(z) <b>' . $name . '</b> (a továbbiakban: Adatkezelő) a(z) ' . $v('web')
            . ' weboldal látogatóinak személyes adatait. Az adatkezelés az Európai Parlament és a Tanács (EU) 2016/679 rendelete (GDPR), valamint az információs önrendelkezési jogról és az információszabadságról szóló 2011. évi CXII. törvény (Infotv.) alapján történik.');

        $b[] = $h('1. Az adatkezelő');
        $info = ['<b>Név:</b> ' . $name, '<b>Székhely:</b> ' . $v('address'), '<b>Cégjegyzékszám / nyilvántartási szám:</b> ' . $v('regNo'),
            '<b>Adószám:</b> ' . $v('taxNo'), '<b>E-mail:</b> ' . $v('email'), '<b>Telefon:</b> ' . $v('phone'), '<b>Weboldal:</b> ' . $v('web')];
        if ($co['dpo'] !== '') $info[] = '<b>Adatvédelmi tisztviselő:</b> ' . $v('dpo');
        $b[] = $lines($info);

        $b[] = $h('2. Fogalmak');
        $b[] = $ul([
            '<b>Személyes adat:</b> azonosított vagy azonosítható természetes személyre (érintettre) vonatkozó bármely információ.',
            '<b>Adatkezelés:</b> a személyes adatokon végzett bármely művelet (pl. gyűjtés, tárolás, felhasználás, törlés).',
            '<b>Adatfeldolgozó:</b> aki az Adatkezelő megbízásából, annak nevében kezel személyes adatot (pl. tárhelyszolgáltató).',
            '<b>Hozzájárulás:</b> az érintett önkéntes, konkrét, tájékoztatáson alapuló és egyértelmű beleegyezése.',
        ]);

        $b[] = $h('3. Milyen adatokat, milyen célból kezelünk?');
        $b[] = $h('3.1. A weboldal működése, szervernaplók', 3);
        $b[] = $row('', 'IP-cím, a látogatás időpontja, a megnyitott oldal címe, böngésző típusa.',
            'a weboldal biztonságos működtetése, visszaélések és hibák felderítése.',
            'az Adatkezelő jogos érdeke (GDPR 6. cikk (1) f) pont).', '[pl. 30 nap], ezt követően automatikusan törlődnek.');
        if (!empty($features['stats'])) {
            $b[] = $h('3.2. Látogatottsági statisztika', 3);
            $b[] = $p('A weboldal beépített látogatásmérése sütit nem használ, IP-címet nem tárol, és a látogatókat nem azonosítja: csak összesített, névtelen számokat (pl. oldalmegtekintések) rögzít.');
        }
        $n = empty($features['stats']) ? 2 : 3;
        if (!empty($features['forms'])) {
            $b[] = $h('3.' . $n++ . '. Kapcsolatfelvétel, űrlapok', 3);
            $b[] = $row('', 'név, e-mail cím, [telefonszám], az üzenet tartalma és a beküldés időpontja.',
                'a megkeresés megválaszolása, kapcsolattartás.', 'az érintett hozzájárulása (GDPR 6. cikk (1) a) pont), illetve szerződés előkészítése (b) pont).',
                'a megkeresés lezárásától számított [1 év], vagy a hozzájárulás visszavonásáig.');
        }
        if (!empty($features['members'])) {
            $b[] = $h('3.' . $n++ . '. Regisztráció, felhasználói fiók', 3);
            $b[] = $row('', 'név, e-mail cím, jelszó (csak titkosított, visszafejthetetlen formában), a regisztráció és a belépések időpontja.',
                'a felhasználói fiók létrehozása és a regisztrált felhasználóknak szóló szolgáltatások nyújtása.',
                'szerződés teljesítése (GDPR 6. cikk (1) b) pont).', 'a fiók törléséig; a fiók törlését bármikor kérheted.');
        }
        if (!empty($features['booking'])) {
            $b[] = $h('3.' . $n++ . '. Időpontfoglalás', 3);
            $b[] = $row('', 'név, e-mail cím, telefonszám, a választott szolgáltatás és időpont, megjegyzés.',
                'az időpont lefoglalása, visszaigazolása, emlékeztető küldése, a szolgáltatás nyújtása.',
                'szerződés megkötése és teljesítése (GDPR 6. cikk (1) b) pont).', 'az időpontot követő [1 év], számlázás esetén a számviteli törvény szerinti 8 év.');
        }

        $b[] = $h('4. Sütik (cookie-k) és hasonló technológiák');
        $b[] = $p('A weboldal első látogatáskor tájékoztat a sütik használatáról, és kategóriánként kéri a hozzájárulásodat. A szükséges sütik és tárolók nélkül az oldal nem működik megfelelően, ezért ezekhez nem kell hozzájárulás. A döntésedet a böngésződ tárolja, és <a href="#suti-beallitasok">itt bármikor módosíthatod</a>.');
        $cats = ['<b>' . htmlspecialchars((string)($consent['necessaryLabel'] ?? 'Szükséges'), ENT_QUOTES) . ':</b> ' . htmlspecialchars((string)($consent['necessaryDesc'] ?? ''), ENT_QUOTES)];
        foreach ((array)($consent['cats'] ?? []) as $c) {
            if (!is_array($c) || empty($c['on'])) continue;
            $cats[] = '<b>' . htmlspecialchars((string)$c['label'], ENT_QUOTES) . ':</b> ' . htmlspecialchars((string)$c['desc'], ENT_QUOTES);
        }
        $b[] = $ul($cats);
        $scripts = (array)($consent['scripts'] ?? []);
        if ($scripts) {
            $names = ['ga4' => 'Google Analytics (Google Ireland Ltd.)', 'gtm' => 'Google Tag Manager (Google Ireland Ltd.)', 'fbpixel' => 'Meta Pixel (Meta Platforms Ireland Ltd.)'];
            $list = [];
            foreach ($scripts as $s) {
                if (!is_array($s)) continue;
                $label = $names[$s['type'] ?? ''] ?? ('[szolgáltató neve] – ' . htmlspecialchars((string)parse_url((string)($s['id'] ?? ''), PHP_URL_HOST), ENT_QUOTES));
                $cat = (string)($consent['cats'][$s['cat'] ?? '']['label'] ?? ConsentSettings::CATS[$s['cat'] ?? ''] ?? '');
                $list[$label] = $label . ($cat !== '' ? ' – kategória: ' . htmlspecialchars($cat, ENT_QUOTES) : '');
            }
            $b[] = $p('Hozzájárulásod esetén az alábbi külső szolgáltatások töltődnek be, amelyek saját sütiket helyezhetnek el:');
            $b[] = $ul(array_values($list));
        }
        $b[] = $p('<b>Jogalap:</b> a nem szükséges sütik esetén a hozzájárulásod (GDPR 6. cikk (1) a) pont), amelyet bármikor visszavonhatsz. <b>Megőrzés:</b> a döntésed ' . (int)($consent['expiryDays'] ?? 180) . ' napig érvényes, utána újra megkérdezünk.');

        $b[] = $h('5. Adatfeldolgozók, adattovábbítás');
        $b[] = $p('Személyes adataidat nem adjuk el, és harmadik félnek csak jogszabályi kötelezettség alapján vagy az alábbi adatfeldolgozók részére adjuk át, akik kizárólag az Adatkezelő utasításai szerint kezelhetik őket:');
        $b[] = $lines(['<b>Tárhelyszolgáltató:</b> ' . $v('host'), '<b>E-mail küldés:</b> [levelező szolgáltató neve, címe]', '[további adatfeldolgozó, pl. könyvelő, számlázó program]']);
        $b[] = $p('Az Európai Gazdasági Térségen kívülre csak akkor továbbítunk adatot, ha ahhoz a GDPR szerinti megfelelő garancia (pl. megfelelőségi határozat vagy általános szerződési feltételek) rendelkezésre áll.');

        $b[] = $h('6. Az adatok biztonsága');
        $b[] = $p('Megfelelő technikai és szervezési intézkedésekkel védjük az adatokat a jogosulatlan hozzáférés, módosítás, továbbítás, nyilvánosságra hozatal, törlés vagy megsemmisülés ellen: a weboldal titkosított (HTTPS) kapcsolaton érhető el, az adatokhoz csak az arra jogosult munkatársak férnek hozzá, a jelszavakat visszafejthetetlen formában tároljuk, és rendszeres biztonsági mentést készítünk.');

        $b[] = $h('7. Az érintett jogai');
        $b[] = $ul([
            '<b>Tájékoztatás és hozzáférés:</b> kérheted, hogy tájékoztassunk, milyen adataidat kezeljük, és másolatot kaphatsz róluk.',
            '<b>Helyesbítés:</b> kérheted a pontatlan adatok javítását, a hiányosak kiegészítését.',
            '<b>Törlés („elfeledtetés”):</b> kérheted adataid törlését, ha azok kezelésére már nincs szükség vagy jogalap.',
            '<b>Korlátozás:</b> kérheted, hogy adataidat (pl. vita idejére) csak tároljuk, de ne használjuk.',
            '<b>Adathordozhatóság:</b> a hozzájárulás vagy szerződés alapján kezelt adataidat géppel olvasható formában megkaphatod.',
            '<b>Tiltakozás:</b> a jogos érdeken alapuló adatkezelés ellen tiltakozhatsz.',
            '<b>A hozzájárulás visszavonása:</b> bármikor visszavonhatod; ez nem érinti a visszavonás előtti adatkezelés jogszerűségét.',
        ]);
        $b[] = $p('Kérésedet a(z) ' . $v('email') . ' címre küldheted. Indokolatlan késedelem nélkül, legkésőbb egy hónapon belül válaszolunk.');

        $b[] = $h('8. Jogorvoslat');
        $b[] = $p('Ha úgy érzed, hogy adataid kezelése sérti a jogaidat, először fordulj hozzánk, hogy a panaszt közösen rendezhessük. Panaszt tehetsz a Nemzeti Adatvédelmi és Információszabadság Hatóságnál is, és bírósághoz is fordulhatsz (a per – választásod szerint – a lakóhelyed vagy tartózkodási helyed szerinti törvényszék előtt is megindítható).');
        $b[] = $lines(['<b>Nemzeti Adatvédelmi és Információszabadság Hatóság (NAIH)</b>', 'Székhely: 1055 Budapest, Falk Miksa utca 9–11.', 'Postacím: 1363 Budapest, Pf. 9.',
            'Telefon: +36 1 391 1400', 'E-mail: ugyfelszolgalat@naih.hu', 'Weboldal: <a href="https://naih.hu">naih.hu</a>']);

        $b[] = $h('9. A tájékoztató módosítása');
        $b[] = $p('Az Adatkezelő fenntartja a jogot, hogy ezt a tájékoztatót módosítsa; a változásokról a weboldalon tájékoztat. Hatályos: ' . date('Y. m. d.', $date ?? time()) . '-tól.');

        return BlockSchema::sanitize($b);
    }
}
