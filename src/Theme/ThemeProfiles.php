<?php
declare(strict_types=1);

namespace Flow\Theme;

/**
 * Témaprofilok: minden témához egy kitalált minta-vállalkozás (név, menü, elérhetőségek, szövegek, képkészlet),
 * hogy a mintaoldalakon a téma a saját hangulatában, saját fejlécével, menüjével és láblécével jelenjen meg.
 * A képek: public/assets/themes/minta/<képkészlet>-1..4.svg (design/minta-kepek.py rajzolja).
 */
final class ThemeProfiles
{
    public const IDS = ['altalanos', 'uzlet', 'bolt', 'kreativ', 'blog', 'hir', 'szallas', 'utazas', 'szerelo', 'automoso', 'patika', 'startup'];

    private const BASE = [
        'brand' => 'Minta Kft.', 'tagline' => 'Weboldalak, amik dolgoznak helyetted',
        'menu' => ['Kezdőlap', 'Szolgáltatások', 'Referenciák', 'Blog', 'Kapcsolat'], 'sub' => ['Tervezés', 'Kivitelezés', 'Üzemeltetés'],
        'phone' => '+36 1 234 5678', 'email' => 'hello@minta.hu', 'address' => '1051 Budapest, Minta utca 1.', 'hours' => 'H–P 9:00–17:00',
        'about' => 'Kis csapat, nagy figyelem: gyors, biztonságos weboldalak kis- és középvállalkozásoknak.',
        'btn' => 'Ajánlatkérés', 'img' => 'uzlet', 'hero' => 'image-right',
        'kicker' => 'Mintaoldal', 'title' => 'Gyors weboldal, nyugodt üzemeltetés', 'text' => 'Így fest a kezdőlapod nyitó része, a gombok, a fejléc és a lábléc ezzel a témával – a téma bekapcsolása nélkül.',
        'btn1' => 'Kezdjük el', 'btn2' => 'Tudj meg többet',
        'secKicker' => 'Miért minket?', 'secTitle' => ['Minden, ami egy', 'jó weboldalhoz', 'kell'], 'secText' => 'Három ok, amiért ügyfeleink visszatérnek – és egy negyedik, amit csak személyesen mondunk el.',
        'features' => [['bolt', 'Villámgyors', 'Előre elkészített oldalak, kis képek, minimális JavaScript.'], ['shield', 'Biztonságos', 'Szigorú védelem minden űrlapon, naprakész rendszer.'], ['smile', 'Barátságos', 'Élő szerkesztő: azt látod, amit a látogatóid.']],
        'aboutTitle' => 'Egy helyen minden', 'aboutText' => 'Oldalak, blog, űrlapok, menük és témák – egyetlen, könnyű rendszerben.', 'list' => ['Élő szerkesztő', 'Saját témák', 'Többnyelvű tartalom'],
        'numbers' => [['1200', '+', 'elégedett ügyfél', 'users'], ['98', '%', 'ajánlási arány', 'thumbs-up'], ['15', '', 'év tapasztalat', 'award'], ['24', '/7', 'ügyfélszolgálat', 'phone']],
        'cardsTitle' => 'Friss munkáink',
        'cards' => [['Turizmus', 'Tengerparti szálláshely', 'Foglalási rendszer és galéria, három nyelven.'], ['Egyesület', 'Erdei iskola', 'Programnaptár, jelentkezés, hírlevél.'], ['Vállalkozás', 'Városi iroda', 'Bemutatkozó oldal csapattal.']],
        'ctaKicker' => 'Ingyenes konzultáció', 'ctaTitle' => 'Beszéljünk a következő weboldaladról!', 'ctaText' => 'Fél óra alatt megmutatjuk, mire képes a rendszer.', 'ctaBtn' => 'Időpontot kérek',
    ];

    /** @return array<string,mixed> */
    public static function get(string $id): array
    {
        $p = match ($id) {
            'uzlet' => [
                'brand' => 'Pillér Tanácsadó', 'tagline' => 'Üzleti tanácsadás 2009 óta', 'menu' => ['Kezdőlap', 'Szolgáltatások', 'Esettanulmányok', 'Rólunk', 'Kapcsolat'], 'sub' => ['Stratégia', 'Pénzügy', 'Szervezetfejlesztés'],
                'email' => 'iroda@piller.hu', 'about' => 'Vezetői tanácsadás közép- és nagyvállalatoknak: stratégia, pénzügy, szervezet.', 'btn' => 'Konzultáció', 'img' => 'uzlet', 'hero' => 'cover',
                'kicker' => 'Üzleti tanácsadás', 'title' => 'Stratégia, ami a gyakorlatban is működik', 'text' => 'Mérhető célok, világos lépések, és egy csapat, amely a megvalósításban is ott van melletted.',
                'btn1' => 'Ingyenes konzultáció', 'btn2' => 'Esettanulmányok',
                'secTitle' => ['Szakértelem, ami', 'eredményt', 'hoz'], 'secText' => 'Húsz év tapasztalat, száznál több sikeres projekt.', 'features' => [['target', 'Stratégia', 'Célok, piacok, versenytársak – egy közös térképen.'], ['chart', 'Pénzügy', 'Átlátható költségek, okosabb befektetések.'], ['users', 'Csapat', 'Szervezet, amely bírja a növekedést.']],
                'cardsTitle' => 'Esettanulmányok', 'cards' => [['Ipar', 'Gyártósor-optimalizálás', '18% költségcsökkentés egy év alatt.'], ['Kereskedelem', 'Új piacra lépés', 'Három ország, egy egységes modell.'], ['Szolgáltatás', 'Szervezeti átalakítás', 'Fele annyi egyeztetés, gyorsabb döntések.']],
                'ctaTitle' => 'Beszéljünk a céljairól!', 'ctaBtn' => 'Időpontot kérek',
            ],
            'bolt' => [
                'brand' => 'Bíborka Butik', 'tagline' => 'Ingyenes szállítás 20 000 Ft felett', 'menu' => ['Újdonságok', 'Kollekció', 'Kiegészítők', 'Akciók', 'Kapcsolat'], 'sub' => ['Táskák', 'Illatok', 'Ékszerek'],
                'email' => 'rendeles@biborka.hu', 'about' => 'Kézzel válogatott táskák, illatok és ékszerek kis magyar műhelyekből.', 'btn' => 'Kosár (2)', 'img' => 'bolt', 'hero' => 'image-left',
                'kicker' => 'Őszi kollekció', 'title' => 'Kézzel válogatva, neked', 'text' => 'Bőrtáskák, illatok és ékszerek kis műhelyekből – korlátozott darabszámban.',
                'btn1' => 'Vásárlás', 'btn2' => 'Lookbook',
                'secKicker' => 'Miért nálunk?', 'secTitle' => ['Minőség, ami', 'kitart', ''], 'secText' => 'Kis műhelyek, gondos csomagolás, gyors szállítás.', 'features' => [['truck', 'Gyors szállítás', '1–2 munkanap alatt nálad.'], ['gift', 'Ajándékcsomagolás', 'Minden rendeléshez kérhető.'], ['shield', '30 napos csere', 'Kérdés nélkül visszavesszük.']],
                'numbers' => [['4800', '+', 'boldog vásárló', 'users'], ['120', '', 'termék raktáron', 'tag'], ['12', '', 'magyar műhely', 'heart'], ['30', ' nap', 'cseregarancia', 'shield']],
                'cardsTitle' => 'Kedvenceink', 'cards' => [['Táska', 'Bordó bőrtáska', '34 900 Ft'], ['Illat', 'Ébredő kert parfüm', '18 900 Ft'], ['Ékszer', 'Ametiszt gyűrű', '24 500 Ft']],
                'ctaKicker' => 'Hírlevél', 'ctaTitle' => 'Elsőként értesülnél az újdonságokról?', 'ctaText' => 'Iratkozz fel, és az első rendelésed 10% kedvezménnyel jár.', 'ctaBtn' => 'Feliratkozom',
            ],
            'kreativ' => [
                'brand' => 'Fényszóró Stúdió', 'tagline' => 'Márkaépítés · Web · Mozgókép', 'menu' => ['Munkák', 'Szolgáltatások', 'Stúdió', 'Napló', 'Kapcsolat'], 'sub' => ['Arculat', 'Weboldal', 'Videó'],
                'email' => 'szia@fenyszoro.hu', 'about' => 'Kreatív stúdió: arculatok, weboldalak és mozgóképek, amikre emlékeznek.', 'btn' => 'Dolgozzunk együtt', 'img' => 'kreativ',
                'kicker' => 'Kreatív stúdió', 'title' => 'Márkák, amikre emlékeznek', 'text' => 'Arculat, weboldal és mozgókép egy kézből – bátor ötletekkel és pontos kivitelezéssel.',
                'btn1' => 'Munkáink', 'btn2' => 'Kapcsolat',
                'secTitle' => ['Ötlet,', 'forma', 'és mozgás'], 'secText' => 'Három műhely, egy közös szemlélet.', 'features' => [['lightbulb', 'Arculat', 'Logó, színek, betűk – egy következetes rendszerben.'], ['monitor', 'Web', 'Gyors, látványos oldalak, mobilra is.'], ['camera', 'Mozgókép', 'Rövid videók közösségi felületekre.']],
                'cardsTitle' => 'Válogatott munkák', 'cards' => [['Arculat', 'Kávézó-lánc', 'Új név, új logó, új hangulat.'], ['Web', 'Fesztiváloldal', 'Programok, jegyek, élő közvetítés.'], ['Videó', 'Termékbemutató', '30 másodperc, egymillió megtekintés.']],
                'ctaTitle' => 'Van egy ötleted? Mutasd meg!', 'ctaBtn' => 'Írj nekünk',
            ],
            'blog' => [
                'brand' => 'Kávé és Jegyzet', 'tagline' => 'Lassú reggelek, jó könyvek, kis örömök', 'menu' => ['Kezdőlap', 'Rovatok', 'Könyvek', 'Rólam', 'Kapcsolat'], 'sub' => ['Életmód', 'Utazás', 'Receptek'],
                'email' => 'irj@kaveesjegyzet.hu', 'about' => 'Személyes blog lassú reggelekről, jó könyvekről és a hétköznapok apró örömeiről.', 'btn' => 'Feliratkozás', 'img' => 'blog', 'hero' => 'image-left',
                'kicker' => 'Új bejegyzés', 'title' => 'Történetek lassú reggelekhez', 'text' => 'Hetente egy hosszabb írás – egy csésze kávé mellé, sietség nélkül.',
                'btn1' => 'Olvasom', 'btn2' => 'Rovatok',
                'secKicker' => 'Rovatok', 'secTitle' => ['Miről', 'írok', '?'], 'secText' => 'Három téma, amihez újra meg újra visszatérek.', 'features' => [['coffee', 'Reggelek', 'Rutinok, amelyek jól indítják a napot.'], ['book', 'Könyvek', 'Havonta egy kedvenc, jegyzetekkel.'], ['leaf', 'Otthon', 'Növények, rend, kis változások.']],
                'numbers' => [['240', '', 'bejegyzés', 'book'], ['8500', '', 'olvasó havonta', 'eye'], ['64', '', 'könyvajánló', 'star'], ['6', ' év', 'írás', 'heart']],
                'cardsTitle' => 'Legutóbbi bejegyzések', 'cards' => [['Életmód', 'A tökéletes reggeli kávé', 'Öt perc, három eszköz, egy szertartás.'], ['Könyvek', 'Mit olvastam novemberben?', 'Négy könyv, egy meglepetés.'], ['Otthon', 'Zöld sarok a lakásban', 'Növények kezdőknek, sok fény nélkül.']],
                'ctaKicker' => 'Hírlevél', 'ctaTitle' => 'Kérsz egy levelet vasárnap reggel?', 'ctaText' => 'A heti írás és három jó dolog, amit találtam.', 'ctaBtn' => 'Feliratkozom',
            ],
            'hir' => [
                'brand' => 'Napi Krónika', 'tagline' => 'Független hírek, reggeltől estig', 'menu' => ['Belföld', 'Világ', 'Gazdaság', 'Kultúra', 'Sport'], 'sub' => ['Politika', 'Közélet', 'Oktatás'],
                'email' => 'szerkesztoseg@napikronika.hu', 'about' => 'Független hírportál: belföld, világ, gazdaság, kultúra és sport, ellenőrzött forrásokból.', 'btn' => 'Előfizetés', 'img' => 'hir', 'hero' => 'cover',
                'kicker' => 'Belföld · 12 perce', 'title' => 'Megújul a belváros: zöldebb terek, kevesebb autó', 'text' => 'Három év alatt tizenkét utca kap fákat és padokat – megnéztük, mi változik a környéken lakóknak.',
                'btn1' => 'Tovább a cikkre', 'btn2' => 'Friss hírek',
                'secKicker' => 'Kiemelt', 'secTitle' => ['A nap', 'legfontosabb', 'hírei'], 'secText' => 'Amit ma tudni érdemes – röviden, ellenőrzött forrásokból.', 'features' => [['globe', 'Világ', 'Megállapodás született a klímacsúcson.'], ['trend', 'Gazdaság', 'Csökkent az infláció novemberben.'], ['music', 'Kultúra', 'Teltház az új operabemutatón.']],
                'numbers' => [['1,2', ' M', 'olvasó havonta', 'eye'], ['85', '', 'újságíró', 'users'], ['24', '/7', 'hírszolgálat', 'clock'], ['32', '', 'év', 'award']],
                'cardsTitle' => 'Friss hírek', 'cards' => [['Belföld', 'Új menetrend a villamosokon', 'Sűrűbben járnak hétvégén.'], ['Gazdaság', 'Rekordot döntött a turizmus', 'Soha ennyi vendégéjszaka.'], ['Kultúra', 'Kortárs kiállítás nyílt', 'Negyven alkotó, egy téma.']],
                'ctaKicker' => 'Előfizetés', 'ctaTitle' => 'Támogasd a független újságírást!', 'ctaText' => 'Havi egy kávé áráért reklámmentesen olvashatsz.', 'ctaBtn' => 'Előfizetek',
            ],
            'szallas' => [
                'brand' => 'Aranypart Villa', 'tagline' => 'Butikszálloda és wellness a Balaton partján', 'menu' => ['Kezdőlap', 'Szobák', 'Wellness', 'Gasztronómia', 'Foglalás'], 'sub' => ['Kertre néző szoba', 'Tóra néző lakosztály', 'Villa'],
                'email' => 'foglalas@aranypart.hu', 'address' => '8230 Balatonfüred, Part sétány 7.', 'hours' => 'Recepció: 0–24', 'about' => 'Tizenkét szoba, privát strand, wellness és helyi borok – csendben, a víz mellett.', 'btn' => 'Foglalás', 'img' => 'szallas', 'hero' => 'cover',
                'kicker' => 'Butikszálloda', 'title' => 'Csend, napfény és egy pohár bor a teraszon', 'text' => 'Tizenkét szoba a Balaton partján, privát stranddal, wellnessel és helyi ízekkel.',
                'btn1' => 'Szobát foglalok', 'btn2' => 'Szobáink',
                'secKicker' => 'Élmények', 'secTitle' => ['Pihenés', 'minden', 'érzékkel'], 'secText' => 'Strand, wellness és helyi ízek – egy helyen, csendben.', 'features' => [['sun', 'Privát strand', 'Napozóágyak, stég, naplemente.'], ['leaf', 'Wellness', 'Szauna, masszázs, kültéri medence.'], ['coffee', 'Gasztronómia', 'Reggeli a teraszon, esti borkóstoló.']],
                'numbers' => [['12', '', 'szoba', 'home'], ['4,9', '', 'vendégértékelés', 'star'], ['50', ' m', 'a parttól', 'map-pin'], ['200', '', 'napsütéses nap', 'sun']],
                'cardsTitle' => 'Szobák és lakosztályok', 'cards' => [['Szoba', 'Kertre néző szoba', '2 fő · 38 000 Ft-tól'], ['Lakosztály', 'Tóra néző lakosztály', '2–3 fő · 62 000 Ft-tól'], ['Villa', 'Panoráma villa', '4–6 fő · 120 000 Ft-tól']],
                'ctaKicker' => 'Őszi ajánlat', 'ctaTitle' => 'Három éjszaka, negyedik ajándék', 'ctaText' => 'Novemberig, félpanzióval és wellness-belépővel.', 'ctaBtn' => 'Foglalok',
            ],
            'utazas' => [
                'brand' => 'Ösvény Utazás', 'tagline' => 'Túrák kis csoportokban, helyi vezetőkkel', 'menu' => ['Kezdőlap', 'Úticélok', 'Túrák', 'Rólunk', 'Kapcsolat'], 'sub' => ['Kárpátok', 'Adria', 'Alpok'],
                'email' => 'info@osveny.hu', 'about' => 'Kis csoportos túrák helyi vezetőkkel, a Kárpátoktól az Adriáig.', 'btn' => 'Túrát keresek', 'img' => 'utazas', 'hero' => 'cover',
                'kicker' => 'Kalandtúrák', 'title' => 'Fedezd fel a Kárpátok rejtett ösvényeit', 'text' => 'Kis csoportok, helyi vezetők, éjszaka faházban – egy hét, amit sosem felejtesz el.',
                'btn1' => 'Túrák megtekintése', 'btn2' => 'Úticélok',
                'secKicker' => 'Miért velünk?', 'secTitle' => ['Utazás', 'másképp', ''], 'secText' => 'Kevesebb turista, több élmény.', 'features' => [['map-pin', 'Helyi vezetők', 'Ismerik a legszebb, legcsendesebb helyeket.'], ['users', 'Kis csoportok', 'Legfeljebb 12 fő egy túrán.'], ['leaf', 'Felelősen', 'Helyi szállások, helyi ízek.']],
                'numbers' => [['35', '', 'úticél', 'globe'], ['9000', '+', 'utazó', 'users'], ['12', ' fő', 'csoportlétszám', 'user'], ['4,8', '', 'értékelés', 'star']],
                'cardsTitle' => 'Népszerű túrák', 'cards' => [['Kárpátok', 'Gerinctúra 7 nap', '189 000 Ft-tól'], ['Adria', 'Szigetek kajakkal', '249 000 Ft-tól'], ['Alpok', 'Panorámaösvények', '219 000 Ft-tól']],
                'ctaKicker' => 'Last minute', 'ctaTitle' => 'Még két hely a decemberi túrára!', 'ctaText' => 'Hótalpas túra a Hargitán, szilveszterrel.', 'ctaBtn' => 'Jelentkezem',
            ],
            'szerelo' => [
                'brand' => 'Meleg Otthon Kft.', 'tagline' => 'Fűtés · Klíma · Vízszerelés', 'menu' => ['Kezdőlap', 'Szolgáltatások', 'Árak', 'Munkáink', 'Kapcsolat'], 'sub' => ['Kazáncsere', 'Klímaszerelés', 'Hibaelhárítás'],
                'email' => 'ugyelet@melegotthon.hu', 'hours' => 'Ügyelet: 0–24', 'about' => 'Fűtés- és klímaszerelés Budapesten és Pest megyében, 24 órás ügyelettel.', 'btn' => 'Ingyenes felmérés', 'img' => 'otthon',
                'kicker' => '24 órás ügyelet', 'title' => 'Fűtés és klíma, gyorsan és tisztán', 'text' => 'Kazáncsere, klímaszerelés, hibaelhárítás – fix árral, garanciával, akár még aznap.',
                'btn1' => 'Ingyenes felmérés', 'btn2' => 'Árak',
                'secKicker' => 'Szolgáltatások', 'secTitle' => ['Melegben', 'télen,', 'hűsben nyáron'], 'secText' => 'Fix árak, garancia, tiszta munka.', 'features' => [['wrench', 'Kazáncsere', 'Kondenzációs kazánok, pályázati segítséggel.'], ['sun', 'Klímaszerelés', 'Csendes, energiatakarékos készülékek.'], ['bolt', 'Hibaelhárítás', 'Kiszállás 2 órán belül.']],
                'numbers' => [['3500', '+', 'elvégzett munka', 'wrench'], ['2', ' óra', 'kiszállás', 'clock'], ['5', ' év', 'garancia', 'shield'], ['24', '/7', 'ügyelet', 'phone']],
                'cardsTitle' => 'Legutóbbi munkáink', 'cards' => [['Családi ház', 'Kazáncsere Budaörsön', 'Egy nap, 30% kisebb gázszámla.'], ['Iroda', 'Klíma 12 helyiségbe', 'Hétvégén, zavartalanul.'], ['Lakás', 'Radiátorcsere', 'Por és rendetlenség nélkül.']],
                'ctaKicker' => 'Hiba van?', 'ctaTitle' => 'Hívj most, két órán belül ott vagyunk!', 'ctaText' => 'Hétvégén és ünnepnapokon is.', 'ctaBtn' => 'Hívás',
            ],
            'automoso' => [
                'brand' => 'Ragyogó Autómosó', 'tagline' => 'Kézi mosás és belső takarítás', 'menu' => ['Kezdőlap', 'Csomagok', 'Bérletek', 'Galéria', 'Kapcsolat'], 'sub' => ['Külső mosás', 'Belső takarítás', 'Polírozás'],
                'email' => 'idopont@ragyogo.hu', 'hours' => 'Minden nap 7:00–20:00', 'about' => 'Kézi autómosás, belső takarítás és polírozás – kíméletesen, környezetbarát szerekkel.', 'btn' => 'Időpontfoglalás', 'img' => 'auto', 'hero' => 'image-left',
                'kicker' => 'Kézi autómosó', 'title' => 'Makulátlan autó 20 perc alatt', 'text' => 'Kíméletes kézi mosás, belső takarítás és polírozás – várakozás nélkül, időpontra.',
                'btn1' => 'Időpontot foglalok', 'btn2' => 'Csomagok',
                'secKicker' => 'Csomagok', 'secTitle' => ['Csillogás', 'kívül-belül', ''], 'secText' => 'Válaszd ki, mire van szüksége az autódnak.', 'features' => [['star', 'Külső mosás', 'Aktívhab, kézi mosás, szárítás.'], ['home', 'Belső takarítás', 'Porszívózás, kárpit, műszerfal.'], ['shield', 'Polírozás', 'Védőréteg, ami hónapokig tart.']],
                'numbers' => [['20', ' perc', 'átlagos idő', 'clock'], ['15000', '+', 'tiszta autó', 'thumbs-up'], ['100', '%', 'kézi mosás', 'heart'], ['7', ' nap', 'nyitva', 'calendar']],
                'cardsTitle' => 'Népszerű csomagok', 'cards' => [['Alap', 'Külső mosás', '4 990 Ft'], ['Prémium', 'Mosás + belső takarítás', '9 990 Ft'], ['Exkluzív', 'Polírozás és viasz', '24 990 Ft']],
                'ctaKicker' => 'Bérlet', 'ctaTitle' => 'Havi bérlettel minden mosás feleannyi', 'ctaText' => 'Korlátlan külső mosás havi 9 900 Ft-ért.', 'ctaBtn' => 'Bérletet kérek',
            ],
            'patika' => [
                'brand' => 'Zöldkereszt Patika', 'tagline' => 'Gyógyszertár és egészségbolt', 'menu' => ['Kezdőlap', 'Webpatika', 'Tanácsadás', 'Akciók', 'Kapcsolat'], 'sub' => ['Vitaminok', 'Babaápolás', 'Bőrápolás'],
                'email' => 'patika@zoldkereszt.hu', 'hours' => 'H–P 8:00–20:00, Szo 8:00–14:00', 'about' => 'Családi gyógyszertár szakértő tanácsadással, webpatikával és házhozszállítással.', 'btn' => 'Webpatika', 'img' => 'egeszseg',
                'kicker' => 'Gyógyszertár', 'title' => 'Egészség, szakértő tanácsokkal', 'text' => 'Vény nélküli termékek, vitaminok és bőrápolás – rendeld meg online, vedd át még ma.',
                'btn1' => 'Webpatika', 'btn2' => 'Tanácsadás',
                'secKicker' => 'Szolgáltatások', 'secTitle' => ['Gondoskodás', 'minden', 'nap'], 'secText' => 'Személyes figyelem a pultnál, online és otthon is.', 'features' => [['chat', 'Tanácsadás', 'Gyógyszerészeink személyesen és telefonon is segítenek.'], ['truck', 'Házhozszállítás', 'Rendelés délig, kiszállítás még aznap.'], ['heart', 'Mérések', 'Vérnyomás- és vércukormérés ingyen.']],
                'numbers' => [['25', ' év', 'a környéken', 'home'], ['6000', '+', 'termék', 'tag'], ['3', '', 'gyógyszerész', 'users'], ['1', ' nap', 'kiszállítás', 'truck']],
                'cardsTitle' => 'A hónap ajánlatai', 'cards' => [['Vitamin', 'C-vitamin 1000 mg', '-20%'], ['Babaápolás', 'Érzékeny bőrre', '-15%'], ['Bőrápolás', 'Téli kézkrém', '-25%']],
                'ctaKicker' => 'Webpatika', 'ctaTitle' => 'Rendeld meg online, vedd át még ma!', 'ctaText' => 'Délig leadott rendelés aznap átvehető.', 'ctaBtn' => 'Vásárlás',
            ],
            'startup' => [
                'brand' => 'Lendkerék Labs', 'tagline' => 'Termékfejlesztés induló vállalkozásoknak', 'menu' => ['Termék', 'Megoldások', 'Árak', 'Blog', 'Kapcsolat'], 'sub' => ['Webalkalmazás', 'Mobilapp', 'Integrációk'],
                'email' => 'hello@lendkerek.io', 'about' => 'Ötlettől az első ügyfélig: termékfejlesztés, design és növekedés egy csapattól.', 'btn' => 'Kipróbálom', 'img' => 'tech', 'hero' => 'image-right',
                'kicker' => 'Termékfejlesztés', 'title' => 'Ötlettől az első ügyfélig – 90 nap alatt', 'text' => 'Kipróbált módszer, tapasztalt csapat, átlátható árak. Te a vállalkozásra figyelsz, mi a termékre.',
                'btn1' => 'Ingyenes próba', 'btn2' => 'Hogyan működik?',
                'secKicker' => 'Funkciók', 'secTitle' => ['Minden, ami az', 'induláshoz', 'kell'], 'secText' => 'Egy csapat a terméktől a növekedésig.', 'features' => [['rocket', 'Gyors indulás', 'Működő termék 90 nap alatt.'], ['code', 'Tiszta kód', 'Bővíthető, tesztelt, dokumentált.'], ['trend', 'Növekedés', 'Mérések és kísérletek az első naptól.']],
                'numbers' => [['42', '', 'elindított termék', 'rocket'], ['90', ' nap', 'az indulásig', 'clock'], ['18', ' M', 'befektetés ügyfeleinknél', 'euro'], ['99,9', '%', 'rendelkezésre állás', 'shield']],
                'cardsTitle' => 'Ügyfeleink termékei', 'cards' => [['SaaS', 'Számlázó app', 'Ezer előfizető fél év alatt.'], ['Mobil', 'Edzésnapló', 'Top 10 az áruházban.'], ['Platform', 'Piactér', 'Két oldal, egy rendszer.']],
                'ctaKicker' => '14 nap ingyen', 'ctaTitle' => 'Indítsd el az ötleted még ebben a hónapban!', 'ctaText' => 'Bankkártya nélkül, kötöttségek nélkül.', 'ctaBtn' => 'Kezdjük el',
            ],
            default => [],
        };
        return $p + self::BASE;
    }

    /** A profil képkészletének n-edik képe (1–4). */
    public static function img(array $p, int $n): string
    {
        return '/assets/themes/minta/' . $p['img'] . '-' . max(1, min(4, $n)) . '.svg';
    }

    /** A minta-fejléc menüje (MenuManager::sanitize formátum): öt menüpont, a második lenyíló. @return list<array<string,mixed>> */
    public static function menuItems(array $p): array
    {
        $out = [];
        foreach ($p['menu'] as $i => $label) {
            $it = ['label' => $label, 'type' => 'custom', 'url' => $i === 0 ? '/' : '#' . ($i + 1)];
            if ($i === 1) $it['children'] = array_map(static fn($s, $k) => ['label' => $s, 'type' => 'custom', 'url' => '#2-' . $k], $p['sub'], array_keys($p['sub']));
            $out[] = $it;
        }
        return \Flow\Menu\MenuManager::sanitize($out);
    }
}
