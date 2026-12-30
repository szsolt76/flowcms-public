/*
 * FlowCMS élő oldalszerkesztő – függőség nélkül.
 *
 * A vászon egy iframe, amelyben a téma valódi oldalsablonja fut; a blokkok ugyanazzal
 * a jelöléssel renderelődnek, mint a kész oldalon (lásd BlockRenderer.php), így a
 * szerkesztés közben pontosan a végleges megjelenés látszik.
 *
 *  - Egér az elem fölött: kiemelés + eszközsáv (mozgatás, másolás, törlés).
 *  - Kattintás: kijelölés, a bal oldali panel az elem beállításait mutatja.
 *  - Szövegek: közvetlenül az oldalon szerkeszthetők; bekezdésnél/idézetnél formázó sáv.
 *  - Drag & drop: elemek a panelről az oldalra, és az oldalon belül (oszlopokba is).
 *
 * Modell: blokkok tömbje, minden blokk { type, data, children? }; az "oszlopok" blokk
 * children tömbje oszlopokat tartalmaz: [{ children: [...] }, ...]. Mentéskor JSON-ként
 * kerül a szerverre, amely mindent újra ellenőriz (BlockSchema, RichText).
 */
(() => {
  'use strict';

  // ---------------------------------------------------------------- definíciók
  const ITEM_CONTS = ['tabs', 'accordion', 'hscroll', 'switcher', 'unfold']; // tárolók, amelyekben minden elemhez egy blokklista tartozik
  const ALIGN = { k: 'align', t: 'select', label: 'Igazítás', opts: [['left', 'Balra'], ['center', 'Középre'], ['right', 'Jobbra']] };
  // Betűtípusok: a téma betűtípusa, a beépített rendszer-betűkészletek és a letöltött Google-betűtípusok (Betűtípusok oldal).
  const fontCfgEl = document.getElementById('font-config');
  const FONTS = fontCfgEl ? JSON.parse(fontCfgEl.textContent) : [['', 'A téma betűtípusa']];
  const FONT = { k: 'font', t: 'select', label: 'Betűtípus', opts: FONTS };
  const TEXT_TAGS = [['p', 'Bekezdés'], ['h1', 'Címsor 1 – legnagyobb'], ['h2', 'Címsor 2'], ['h3', 'Címsor 3'], ['h4', 'Címsor 4'], ['h5', 'Címsor 5'], ['h6', 'Címsor 6']];
  // Menük (Admin → Menük): a Menü blokk bármelyiket beillesztheti
  const menuCfgEl = document.getElementById('menu-blocks');
  const MENU_CFG = menuCfgEl ? JSON.parse(menuCfgEl.textContent) : { menus: [], api: '' };
  const langCfgEl = document.getElementById('lang-config');
  const LANG_CFG = langCfgEl ? JSON.parse(langCfgEl.textContent) : { enabled: false, list: {}, current: 'hu' };
  const contentCfgEl = document.getElementById('content-blocks');
  const CONTENT_CFG = contentCfgEl ? JSON.parse(contentCfgEl.textContent) : { categories: [], items: [], api: '' };
  const LIST_STYLES = [['cards', 'Kártyák (kép, cím, kivonat)'], ['grid', 'Rács (kép a háttérben, cím rajta)'], ['list', 'Lista (kép balra, szöveg jobbra)'],
    ['compact', 'Tömör (csak cím és dátum)'], ['featured', 'Kiemelt (az első nagyban, a többi alatta)'], ['slider', 'Csúszka (lapozható sor)']];
  const SHOW_FIELDS = [{ k: 'showImage', t: 'checkbox', label: 'Kép' }, { k: 'showExcerpt', t: 'checkbox', label: 'Kivonat' }, { k: 'showDate', t: 'checkbox', label: 'Dátum' }];
  const menuCache = new Map(); // menü id -> Promise<{html, vars}>
  const fontCls = (f) => (f && /^[a-z0-9-]{1,60}$/.test(f) ? `ff-${f}` : '');
  const BTN_EFFECT = { k: 'effect', t: 'select', label: 'Effekt (egér fölötte)', opts: [['none', 'Nincs'], ['shine', 'Fényvillanás'], ['fill-right', 'Kitöltés balról'], ['fill-up', 'Kitöltés alulról'],
    ['fill-center', 'Kitöltés középről'], ['fill-diagonal', 'Ferde kitöltés'], ['lift', 'Felemelkedik'], ['grow', 'Nagyobbodik'], ['glow', 'Ragyogás'], ['pulse', 'Lüktetés (folyamatos)'],
    ['wobble', 'Billegés'], ['icon-slide', 'Ikon elmozdul'], ['gradient', 'Színátmenet-csúszás'], ['underline', 'Aláhúzás'], ['border-draw', 'Keret rajzolódik']] };
  const DEFS = {
    heading:   { label: 'Címsor', icon: 'H', data: () => ({ text: 'Új címsor', level: 2, align: 'left' }),
                 fields: [{ k: 'text', t: 'text', label: 'Szöveg' },
                          { k: 'level', t: 'select', label: 'Méret', num: true, opts: [[1, 'H1 – legnagyobb'], [2, 'H2'], [3, 'H3'], [4, 'H4'], [5, 'H5'], [6, 'H6']] }, ALIGN, FONT] },
    paragraph: { label: 'Szöveg', icon: '¶', data: () => ({ text: '', tag: 'p', align: 'left', font: '' }), rich: true,
                 fields: [{ k: 'tag', t: 'select', label: 'Típus', opts: TEXT_TAGS }, FONT, ALIGN] },
    image:     { label: 'Kép', icon: '🖼', data: () => ({ src: '', alt: '', caption: '', align: 'left', width: 0, height: 0, ratio: 'auto', fit: 'cover',
                                                         posX: 50, posY: 50, zoom: 100, rotate: 0, flip: 'none', mask: 'none', radius: 8, opacity: 100, shadow: 'none', href: '' }),
                 fields: [{ k: 'src', t: 'media', label: 'Kép' },
                          { k: 'alt', t: 'text', label: 'Helyettesítő szöveg', ph: 'Mit ábrázol a kép? (akadálymentesség)' },
                          { k: 'caption', t: 'text', label: 'Képaláírás' },
                          { k: 'href', t: 'text', label: 'Hivatkozás (nem kötelező)', ph: '/oldal vagy https://…' },
                          { t: 'group', label: 'Méret' },
                          { k: 'width', t: 'range', label: 'Szélesség', min: 0, max: 100, step: 1, unit: '%', zero: 'eredeti' },
                          { k: 'ratio', t: 'select', label: 'Képarány (kivágás)', opts: [['auto', 'Eredeti'], ['1/1', '1:1 négyzet'], ['4/3', '4:3'], ['3/2', '3:2'], ['16/9', '16:9'], ['21/9', '21:9 széles'], ['3/4', '3:4 álló'], ['2/3', '2:3 álló'], ['9/16', '9:16 álló']] },
                          { k: 'height', t: 'range', label: 'Magasság (ha a képarány eredeti)', min: 0, max: 1200, step: 10, unit: 'px', zero: 'automatikus' },
                          { k: 'fit', t: 'select', label: 'Kitöltés', opts: [['cover', 'Kitölti (kivágással)'], ['contain', 'Teljes kép látszik'], ['fill', 'Nyújtás']] },
                          ALIGN,
                          { t: 'group', label: 'Képrészlet' },
                          { t: 'focal', label: 'Kattints a képre: ez a rész maradjon látható' },
                          { k: 'zoom', t: 'range', label: 'Nagyítás', min: 100, max: 400, step: 5, unit: '%' },
                          { t: 'group', label: 'Forma és hatások' },
                          { k: 'mask', t: 'select', label: 'Maszk', opts: [['none', 'Nincs (téglalap)'], ['circle', 'Kör'], ['ellipse', 'Ellipszis'], ['blob', 'Folt'], ['arch', 'Boltív'], ['hexagon', 'Hatszög'], ['octagon', 'Nyolcszög'], ['diamond', 'Rombusz'], ['triangle', 'Háromszög'], ['star', 'Csillag'], ['heart', 'Szív'], ['fade', 'Lefelé elhalványul'], ['vignette', 'Elmosódó szélek']] },
                          { k: 'radius', t: 'range', label: 'Sarok lekerekítése', min: 0, max: 200, step: 1, unit: 'px' },
                          { k: 'rotate', t: 'range', label: 'Forgatás', min: -180, max: 180, step: 1, unit: '°' },
                          { k: 'flip', t: 'select', label: 'Tükrözés', opts: [['none', 'Nincs'], ['h', 'Vízszintesen'], ['v', 'Függőlegesen'], ['both', 'Mindkét irányban']] },
                          { k: 'opacity', t: 'range', label: 'Átlátszatlanság', min: 0, max: 100, step: 1, unit: '%' },
                          { k: 'shadow', t: 'select', label: 'Árnyék', opts: [['none', 'Nincs'], ['s', 'Enyhe'], ['m', 'Közepes'], ['l', 'Erős']] }] },
    button:    { label: 'Gomb', icon: '⏺',
                 data: () => ({ label: 'Tovább', href: '/', style: 'primary', align: 'left', size: 'm', shape: 'rounded', full: false,
                                icon: '', iconPos: 'left', sub: '', subMode: 'below', effect: 'none',
                                bg: '', fg: '', bd: '', bgHover: '', fgHover: '', bdHover: '', bgActive: '', fgActive: '', bdActive: '' }),
                 fields: [{ k: 'label', t: 'text', label: 'Felirat' }, { k: 'href', t: 'text', label: 'Hivatkozás', ph: '/oldal vagy https://…' },
                          { k: 'style', t: 'select', label: 'Stílus', opts: [['primary', 'Kitöltött'], ['secondary', 'Körvonalas'], ['text', 'Szöveges']] },
                          { k: 'size', t: 'select', label: 'Méret', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']] },
                          { k: 'shape', t: 'select', label: 'Forma', opts: [['rounded', 'Lekerekített'], ['square', 'Szögletes'], ['pill', 'Kapszula']] },
                          ALIGN, { k: 'full', t: 'checkbox', label: 'Teljes szélesség' },
                          { t: 'group', label: 'Hatás és tartalom' },
                          BTN_EFFECT,
                          { k: 'icon', t: 'icon', label: 'Ikon (nem kötelező)', none: true, re: true },
                          { k: 'iconPos', t: 'select', label: 'Ikon helye', opts: [['left', 'A felirat előtt'], ['right', 'A felirat után']], when: (d) => !!d.icon },
                          { k: 'sub', t: 'text', label: 'Másodlagos szöveg', ph: 'pl. ingyenes, 2 perc' },
                          { k: 'subMode', t: 'select', label: 'Másodlagos szöveg helye', opts: [['below', 'A felirat alatt, kisebben'], ['swap', 'Rámutatáskor kicseréli a feliratot']] },
                          { t: 'buttonColors' }] },
    dualhead:  { label: 'Kétszínű címsor', icon: 'Aa',
                 data: () => ({ before: 'Építsünk', mark: 'valami különlegeset', after: 'együtt', level: 2, align: 'center', font: '', style: 'color', layout: 'inline',
                                kicker: '', sub: '', icon: '', line: false, c1: '', c2: '', c3: '', cSub: '' }),
                 fields: [{ k: 'before', t: 'text', label: 'Első rész' }, { k: 'mark', t: 'text', label: 'Kiemelt rész' }, { k: 'after', t: 'text', label: 'Harmadik rész (nem kötelező)' },
                          { k: 'style', t: 'select', label: 'Kiemelés módja', re: true, opts: [['color', 'Más szín'], ['gradient', 'Színátmenet'], ['marker', 'Szövegkiemelő'], ['underline', 'Aláhúzás'], ['outline', 'Körvonalas betűk'], ['pill', 'Színes címke']] },
                          { k: 'layout', t: 'select', label: 'Elrendezés', opts: [['inline', 'Egy sorban'], ['stacked', 'Részenként új sorban']] },
                          { k: 'level', t: 'select', label: 'Méret', num: true, opts: [[1, 'H1 – legnagyobb'], [2, 'H2'], [3, 'H3'], [4, 'H4'], [5, 'H5'], [6, 'H6']] },
                          { k: 'align', t: 'select', label: 'Igazítás', opts: [['center', 'Középre'], ['left', 'Balra'], ['right', 'Jobbra']] }, FONT,
                          { t: 'group', label: 'Kiegészítők' },
                          { k: 'kicker', t: 'text', label: 'Felső felirat', ph: 'pl. RÓLUNK' },
                          { k: 'icon', t: 'icon', label: 'Ikon a cím fölött', none: true },
                          { k: 'line', t: 'checkbox', label: 'Díszvonal a cím alatt', re: true },
                          { k: 'sub', t: 'textarea', label: 'Alcím / leírás' },
                          { t: 'group', label: 'Színek' },
                          { k: 'c1', t: 'color', label: 'Cím színe', fallback: '#1d2330' },
                          { k: 'c2', t: 'color', label: 'Kiemelés színe', fallback: '#2f6fed' },
                          { k: 'c3', t: 'color', label: 'Színátmenet vége / címke szövege', fallback: '#c026d3', when: (d) => ['gradient', 'pill'].includes(d.style) || d.line },
                          { k: 'cSub', t: 'color', label: 'Alcím színe', fallback: '#5b6475' }] },
    fancytext: { label: 'Animált szöveg', icon: '✎',
                 data: () => ({ prefix: 'Készítünk', words: 'weboldalt\nwebáruházat\nmobilalkalmazást', suffix: 'neked.', effect: 'typing', tag: 'h2', align: 'center', font: '',
                                pause: 2200, speed: 70, cursor: true, loop: true, fg: '', accent: '', accentBg: '' }),
                 fields: [{ k: 'prefix', t: 'text', label: 'Előtte' },
                          { k: 'words', t: 'textarea', label: 'Váltakozó szavak (soronként egy)' },
                          { k: 'suffix', t: 'text', label: 'Utána' },
                          { k: 'effect', t: 'select', label: 'Animáció', re: true, opts: [['typing', 'Gépelés'], ['fade-up', 'Felúszás'], ['fade-down', 'Leúszás'], ['fade', 'Áttűnés'], ['zoom', 'Nagyítás'], ['flip', 'Átfordulás'], ['blur', 'Elmosódás'], ['slide', 'Becsúszás oldalról']] },
                          { k: 'speed', t: 'range', label: 'Gépelés sebessége (betűnként)', min: 20, max: 300, step: 10, unit: ' ms', when: (d) => d.effect === 'typing' },
                          { k: 'cursor', t: 'checkbox', label: 'Villogó kurzor', when: (d) => d.effect === 'typing' },
                          { k: 'pause', t: 'range', label: 'Szavak közti szünet', min: 500, max: 10000, step: 100, unit: ' ms' },
                          { k: 'loop', t: 'checkbox', label: 'Ismétlés (különben az utolsó szónál megáll)' },
                          { t: 'group', label: 'Megjelenés' },
                          { k: 'tag', t: 'select', label: 'Méret', opts: [['h1', 'H1 – legnagyobb'], ['h2', 'H2'], ['h3', 'H3'], ['h4', 'H4'], ['p', 'Bekezdés']] },
                          { k: 'align', t: 'select', label: 'Igazítás', opts: [['center', 'Középre'], ['left', 'Balra'], ['right', 'Jobbra']] }, FONT,
                          { k: 'fg', t: 'color', label: 'Szöveg színe', fallback: '#1d2330' },
                          { k: 'accent', t: 'color', label: 'Váltakozó szó színe', fallback: '#2f6fed' },
                          { k: 'accentBg', t: 'color', label: 'Váltakozó szó háttere', fallback: '#e6eefc' }] },
    hero:      { label: 'Hero', icon: '★', data: () => ({ title: 'Nagy, figyelemfelkeltő cím', subtitle: 'Rövid alcím, ami elmondja a lényeget.', image: '', overlay: 'dark' }),
                 fields: [{ k: 'title', t: 'text', label: 'Cím' }, { k: 'subtitle', t: 'textarea', label: 'Alcím' },
                          { k: 'image', t: 'media', label: 'Háttérkép' },
                          { k: 'overlay', t: 'select', label: 'Háttér elsötétítése', opts: [['dark', 'Sötét (világos szöveg)'], ['light', 'Világos'], ['none', 'Nincs']] }] },
    langswitch: { label: 'Nyelvváltó', icon: '🌐',
                 data: () => ({ style: 'inline', label: 'name', flag: 'none', flagShape: 'rect', hideCurrent: false, align: 'right' }),
                 fields: [{ k: 'style', t: 'select', label: 'Megjelenés', opts: [['inline', 'Felsorolás'], ['pills', 'Gombok'], ['dropdown', 'Lenyíló lista']] },
                          { k: 'flag', t: 'select', label: 'Zászló', re: true, opts: [['none', 'Nincs'], ['before', 'Zászló a felirat előtt'], ['only', 'Csak zászló']] },
                          { k: 'flagShape', t: 'select', label: 'Zászló formája', opts: [['rect', 'Téglalap'], ['round', 'Kerek']], when: (d) => d.flag !== 'none' },
                          { k: 'label', t: 'select', label: 'Felirat', opts: [['name', 'A nyelv neve'], ['code', 'Kód (HU, EN…)'], ['both', 'Név és kód']], when: (d) => d.flag !== 'only' },
                          { k: 'hideCurrent', t: 'checkbox', label: 'Az aktuális nyelv ne látsszon (lenyíló listánál nem számít)' },
                          { k: 'align', t: 'select', label: 'Igazítás', opts: [['right', 'Jobbra'], ['left', 'Balra'], ['center', 'Középre']] }] },
    cta:       { label: 'Felhívás (CTA)', icon: '📣', rich: true,
                 data: () => ({ layout: 'banner', kicker: '', title: 'Készen állsz a következő lépésre?', text: 'Kérj ingyenes ajánlatot, 24 órán belül válaszolunk.', icon: '',
                                btn1: 'Ajánlatot kérek', href1: '/kapcsolat', btn2: '', href2: '', image: '', overlay: 50,
                                bg: '', bg2: '', fg: '', accent: '', accentFg: '', radius: 16, pad: 'm', shadow: 'none', effect: 'shine' }),
                 fields: [{ k: 'layout', t: 'select', label: 'Elrendezés', re: true, opts: [['banner', 'Sáv (szöveg balra, gombok jobbra)'], ['center', 'Középre zárt'], ['image-left', 'Kép balra'], ['image-right', 'Kép jobbra'], ['cover', 'Háttérképes']] },
                          { k: 'image', t: 'media', label: 'Kép', when: (d) => ['image-left', 'image-right', 'cover'].includes(d.layout) },
                          { k: 'overlay', t: 'range', label: 'Kép sötétítése', min: 0, max: 90, unit: '%', when: (d) => d.layout === 'cover' },
                          { k: 'kicker', t: 'text', label: 'Felső felirat', ph: 'pl. AKCIÓ' },
                          { k: 'icon', t: 'icon', label: 'Ikon', none: true },
                          { t: 'group', label: 'Gombok' },
                          { k: 'btn1', t: 'text', label: 'Fő gomb felirata' }, { k: 'href1', t: 'text', label: 'Fő gomb hivatkozása', ph: '/oldal vagy https://…' },
                          { k: 'btn2', t: 'text', label: 'Második gomb felirata', ph: 'nem kötelező' }, { k: 'href2', t: 'text', label: 'Második gomb hivatkozása', ph: '/oldal vagy https://…' },
                          BTN_EFFECT,
                          { t: 'group', label: 'Stílus' },
                          { k: 'bg', t: 'color', label: 'Háttér', fallback: '#eef3fe' },
                          { k: 'bg2', t: 'color', label: 'Színátmenet második színe', fallback: '#7c3aed' },
                          { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330' },
                          { k: 'accent', t: 'color', label: 'Fő gomb színe', fallback: '#2f6fed' },
                          { k: 'accentFg', t: 'color', label: 'Fő gomb szövege', fallback: '#ffffff' },
                          { k: 'radius', t: 'range', label: 'Lekerekítés', min: 0, max: 60, unit: 'px' },
                          { k: 'pad', t: 'select', label: 'Belső térköz', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']] },
                          { k: 'shadow', t: 'select', label: 'Árnyék', opts: [['none', 'Nincs'], ['s', 'Enyhe'], ['m', 'Közepes'], ['l', 'Erős']] }] },
    quote:     { label: 'Idézet', icon: '❝', data: () => ({ text: '', cite: '' }), rich: true,
                 fields: [{ k: 'cite', t: 'text', label: 'Forrás' }] },
    list:      { label: 'Felsorolás', icon: '☰', data: () => ({ items: ['Első elem', 'Második elem'], ordered: false }),
                 fields: [{ k: 'ordered', t: 'checkbox', label: 'Számozott lista' }] },
    columns:   { label: 'Oszlopok', icon: '▥', data: () => ({ layout: 'equal', valign: 'top', gap: 'l', band: '' }),
                 fields: [{ k: 'layout', t: 'select', label: 'Elrendezés', opts: [['equal', 'Egyforma szélességű oszlopok'], ['auto', 'Tartalomhoz igazodó, a két szélre (pl. logó + menü)'],
                            ['wide-left', 'Bal oszlop szélesebb (2:1)'], ['wide-right', 'Jobb oszlop szélesebb (1:2)']] },
                          { k: 'valign', t: 'select', label: 'Függőleges igazítás', opts: [['top', 'Fent'], ['center', 'Középen'], ['bottom', 'Lent']] },
                          { k: 'gap', t: 'select', label: 'Térköz', opts: [['l', 'Nagy'], ['m', 'Közepes'], ['s', 'Kicsi'], ['none', 'Nincs']] },
                          { k: 'band', t: 'select', label: 'Téma-sáv (fejlécben, láblécben)', opts: [['', 'Nincs'], ['main', 'Fő sor (az oldal szélességéig)'], ['top', 'Felső elérhetőségi sáv'],
                            ['bar', 'Menüsáv (sötét)'], ['bottom', 'Alsó sáv vonallal (szerzői jog)'], ['cta', 'Felhívó sáv (kiemelő színnel)']] }] },
    logo:      { label: 'Logó', icon: '◆', data: () => ({ image: '', text: '', size: 'm', showText: true }),
                 fields: [{ k: 'image', t: 'media', label: 'Logó képe (nem kötelező)' },
                          { k: 'text', t: 'text', label: 'Szöveg', ph: 'Üresen: az oldal neve' },
                          { k: 'showText', t: 'checkbox', label: 'Szöveg megjelenítése a kép mellett' },
                          { k: 'mark', t: 'checkbox', label: 'Kezdőbetűs jelvény a név előtt (kép nélkül)', when: (d) => !d.image },
                          { k: 'size', t: 'select', label: 'Méret', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']] }] },
    infobox:   { label: 'Doboz', icon: '▢', rich: true,
                 data: () => ({ media: 'icon', icon: 'star', image: '', imgRatio: 'auto', title: 'Doboz címe', titleTag: 'h3', text: 'Rövid leírás a dobozba.',
                                btnLabel: '', href: '', layout: 'top', align: 'center', iconSize: 'm', iconShape: 'circle',
                                iconColor: '', iconBg: '', bg: '', fg: '', border: '', radius: 12, shadow: 's', pad: 'm', hover: 'lift' }),
                 fields: [{ k: 'media', t: 'select', label: 'Kép vagy ikon', re: true, opts: [['icon', 'Ikon'], ['image', 'Kép'], ['none', 'Egyik sem']] },
                          { k: 'icon', t: 'icon', label: 'Ikon', when: (d) => d.media === 'icon' },
                          { k: 'image', t: 'media', label: 'Kép', when: (d) => d.media === 'image' },
                          { k: 'imgRatio', t: 'select', label: 'Kép aránya', when: (d) => d.media === 'image', opts: [['auto', 'Eredeti'], ['16/9', '16:9'], ['4/3', '4:3'], ['1/1', '1:1']] },
                          { k: 'iconSize', t: 'select', label: 'Ikon mérete', when: (d) => d.media === 'icon', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy'], ['xl', 'Óriás']] },
                          { k: 'iconShape', t: 'select', label: 'Ikon háttere', when: (d) => d.media === 'icon', opts: [['circle', 'Kör'], ['rounded', 'Lekerekített'], ['square', 'Négyzet'], ['none', 'Nincs']] },
                          { k: 'titleTag', t: 'select', label: 'Cím szintje', opts: [['h2', 'H2'], ['h3', 'H3'], ['h4', 'H4'], ['p', 'Sima szöveg']] },
                          { k: 'href', t: 'text', label: 'Hivatkozás (nem kötelező)', ph: '/oldal vagy https://…' },
                          { k: 'btnLabel', t: 'text', label: 'Gomb felirata', ph: 'Üresen: az egész doboz kattintható' },
                          { t: 'group', label: 'Elrendezés' },
                          { k: 'layout', t: 'select', label: 'Kép / ikon helye', opts: [['top', 'Felül'], ['left', 'Balra'], ['right', 'Jobbra']] },
                          { k: 'align', t: 'select', label: 'Igazítás', opts: [['center', 'Középre'], ['left', 'Balra'], ['right', 'Jobbra']] },
                          { k: 'pad', t: 'select', label: 'Belső térköz', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']] },
                          { t: 'group', label: 'Stílus' },
                          { k: 'iconColor', t: 'color', label: 'Ikon / kiemelés színe', fallback: '#2f6fed' },
                          { k: 'iconBg', t: 'color', label: 'Ikon háttere', fallback: '#e6eefc' },
                          { k: 'bg', t: 'color', label: 'Háttér', fallback: '#ffffff' },
                          { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330' },
                          { k: 'border', t: 'color', label: 'Keret', fallback: '#e4e7ec' },
                          { k: 'radius', t: 'range', label: 'Lekerekítés', min: 0, max: 60, unit: 'px' },
                          { k: 'shadow', t: 'select', label: 'Árnyék', opts: [['none', 'Nincs'], ['s', 'Enyhe'], ['m', 'Közepes'], ['l', 'Erős']] },
                          { k: 'hover', t: 'select', label: 'Egér fölötte', opts: [['lift', 'Kiemelkedik'], ['zoom', 'Nagyobbodik'], ['glow', 'Keretet kap'], ['none', 'Nincs hatás']] }] },
    number:    { label: 'Számláló', icon: '123',
                 data: () => ({ mode: 'count', style: 'cards', title: '', count: 3, v1: '1250', l1: 'elégedett ügyfél', p1: '', s1: '+', i1: 'smile',
                                v2: '98', l2: 'ajánlási arány', p2: '', s2: '%', i2: 'thumbs-up', v3: '15', l3: 'év tapasztalat', p3: '', s3: '', i3: 'award',
                                v4: '0', l4: '', p4: '', s4: '', i4: 'star', decimals: 0, grouping: true, duration: 2000, icons: false,
                                target: '', uDays: true, uHours: true, uMins: true, uSecs: true, lDays: '', lHours: '', lMins: '', lSecs: '', done: 'text', doneText: 'Elkezdődött!',
                                align: 'center', size: 'm', bg: '', fg: '', accent: '', radius: 12 }),
                 fields: [{ k: 'mode', t: 'select', label: 'Típus', re: true, opts: [['count', 'Felpörgő számok'], ['countdown', 'Visszaszámláló']] },
                          { k: 'style', t: 'select', label: 'Megjelenés', opts: [['cards', 'Kártyák'], ['big', 'Nagy számok'], ['boxes', 'Dobozok'], ['plain', 'Egyszerű']] },
                          { k: 'size', t: 'select', label: 'Számok mérete', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy'], ['xl', 'Óriás']] },
                          { k: 'align', t: 'select', label: 'Igazítás', opts: [['center', 'Középre'], ['left', 'Balra'], ['right', 'Jobbra']] },
                          { k: 'title', t: 'text', label: 'Cím (nem kötelező)' },
                          { k: 'count', t: 'select', label: 'Számok darabszáma', re: true, num: true, opts: [[1, '1'], [2, '2'], [3, '3'], [4, '4']], when: (d) => d.mode !== 'countdown' },
                          { k: 'duration', t: 'range', label: 'Felpörgés ideje', min: 300, max: 6000, step: 100, unit: ' ms', when: (d) => d.mode !== 'countdown' },
                          { k: 'decimals', t: 'select', label: 'Tizedesjegyek', num: true, opts: [[0, '0'], [1, '1'], [2, '2'], [3, '3']], when: (d) => d.mode !== 'countdown' },
                          { k: 'grouping', t: 'checkbox', label: 'Ezres tagolás (12 500)', when: (d) => d.mode !== 'countdown' },
                          { k: 'icons', t: 'checkbox', label: 'Ikonok', re: true, when: (d) => d.mode !== 'countdown' },
                          { t: 'group', label: '1. szám', when: (d) => d.mode !== 'countdown' && +d.count >= 1 },
                          { k: 'v1', t: 'text', label: 'Érték', ph: 'pl. 1250', when: (d) => d.mode !== 'countdown' && +d.count >= 1 },
                          { k: 'l1', t: 'text', label: 'Felirat', ph: 'pl. elégedett ügyfél', when: (d) => d.mode !== 'countdown' && +d.count >= 1 },
                          { k: 'p1', t: 'text', label: 'Előtag', ph: 'pl. +', when: (d) => d.mode !== 'countdown' && +d.count >= 1 },
                          { k: 's1', t: 'text', label: 'Utótag', ph: 'pl. %, Ft, db', when: (d) => d.mode !== 'countdown' && +d.count >= 1 },
                          { k: 'i1', t: 'icon', label: 'Ikon', when: (d) => d.icons && d.mode !== 'countdown' && +d.count >= 1 },
                          { t: 'group', label: '2. szám', when: (d) => d.mode !== 'countdown' && +d.count >= 2 },
                          { k: 'v2', t: 'text', label: 'Érték', ph: 'pl. 1250', when: (d) => d.mode !== 'countdown' && +d.count >= 2 },
                          { k: 'l2', t: 'text', label: 'Felirat', ph: 'pl. elégedett ügyfél', when: (d) => d.mode !== 'countdown' && +d.count >= 2 },
                          { k: 'p2', t: 'text', label: 'Előtag', ph: 'pl. +', when: (d) => d.mode !== 'countdown' && +d.count >= 2 },
                          { k: 's2', t: 'text', label: 'Utótag', ph: 'pl. %, Ft, db', when: (d) => d.mode !== 'countdown' && +d.count >= 2 },
                          { k: 'i2', t: 'icon', label: 'Ikon', when: (d) => d.icons && d.mode !== 'countdown' && +d.count >= 2 },
                          { t: 'group', label: '3. szám', when: (d) => d.mode !== 'countdown' && +d.count >= 3 },
                          { k: 'v3', t: 'text', label: 'Érték', ph: 'pl. 1250', when: (d) => d.mode !== 'countdown' && +d.count >= 3 },
                          { k: 'l3', t: 'text', label: 'Felirat', ph: 'pl. elégedett ügyfél', when: (d) => d.mode !== 'countdown' && +d.count >= 3 },
                          { k: 'p3', t: 'text', label: 'Előtag', ph: 'pl. +', when: (d) => d.mode !== 'countdown' && +d.count >= 3 },
                          { k: 's3', t: 'text', label: 'Utótag', ph: 'pl. %, Ft, db', when: (d) => d.mode !== 'countdown' && +d.count >= 3 },
                          { k: 'i3', t: 'icon', label: 'Ikon', when: (d) => d.icons && d.mode !== 'countdown' && +d.count >= 3 },
                          { t: 'group', label: '4. szám', when: (d) => d.mode !== 'countdown' && +d.count >= 4 },
                          { k: 'v4', t: 'text', label: 'Érték', ph: 'pl. 1250', when: (d) => d.mode !== 'countdown' && +d.count >= 4 },
                          { k: 'l4', t: 'text', label: 'Felirat', ph: 'pl. elégedett ügyfél', when: (d) => d.mode !== 'countdown' && +d.count >= 4 },
                          { k: 'p4', t: 'text', label: 'Előtag', ph: 'pl. +', when: (d) => d.mode !== 'countdown' && +d.count >= 4 },
                          { k: 's4', t: 'text', label: 'Utótag', ph: 'pl. %, Ft, db', when: (d) => d.mode !== 'countdown' && +d.count >= 4 },
                          { k: 'i4', t: 'icon', label: 'Ikon', when: (d) => d.icons && d.mode !== 'countdown' && +d.count >= 4 },
                          { t: 'group', label: 'Visszaszámlálás', when: (d) => d.mode === 'countdown' },
                          { k: 'target', t: 'datetime', label: 'Céldátum és időpont', when: (d) => d.mode === 'countdown' },
                          { k: 'uDays', t: 'checkbox', label: 'Napok', when: (d) => d.mode === 'countdown' },
                          { k: 'uHours', t: 'checkbox', label: 'Órák', when: (d) => d.mode === 'countdown' },
                          { k: 'uMins', t: 'checkbox', label: 'Percek', when: (d) => d.mode === 'countdown' },
                          { k: 'uSecs', t: 'checkbox', label: 'Másodpercek', when: (d) => d.mode === 'countdown' },
                          { k: 'lDays', t: 'text', label: 'Napok felirata', ph: 'nap', when: (d) => d.mode === 'countdown' },
                          { k: 'lHours', t: 'text', label: 'Órák felirata', ph: 'óra', when: (d) => d.mode === 'countdown' },
                          { k: 'lMins', t: 'text', label: 'Percek felirata', ph: 'perc', when: (d) => d.mode === 'countdown' },
                          { k: 'lSecs', t: 'text', label: 'Másodpercek felirata', ph: 'másodperc', when: (d) => d.mode === 'countdown' },
                          { k: 'done', t: 'select', label: 'Lejárat után', re: true, opts: [['text', 'Szöveget mutat'], ['zero', 'Nullákat mutat'], ['hide', 'Eltűnik']], when: (d) => d.mode === 'countdown' },
                          { k: 'doneText', t: 'text', label: 'Lejárat utáni szöveg', when: (d) => d.mode === 'countdown' && d.done === 'text' },
                          { t: 'group', label: 'Színek' },
                          { k: 'accent', t: 'color', label: 'Számok színe', fallback: '#2f6fed' },
                          { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330' },
                          { k: 'bg', t: 'color', label: 'Kártya / doboz háttere', fallback: '#ffffff' },
                          { k: 'radius', t: 'range', label: 'Lekerekítés', min: 0, max: 40, unit: 'px' }] },
    counter:   { label: 'Látogatószámláló', icon: '#',
                 data: () => ({ style: 'cards', title: '', mViews: true, mVisitors: true, mToday: true, mTodayVisitors: false, mOnline: true, mPage: false,
                                lViews: '', lVisitors: '', lToday: '', lTodayVisitors: '', lOnline: '', lPage: '', icons: true, animate: true, align: 'center', digits: 6,
                                bg: '', fg: '', accent: '', radius: 12 }),
                 fields: [{ k: 'style', t: 'select', label: 'Megjelenés', re: true, opts: [['cards', 'Kártyák'], ['big', 'Nagy számok'], ['digits', 'Számlapok (régi számláló)'], ['badge', 'Címkék'], ['text', 'Csak szöveg']] },
                          { k: 'title', t: 'text', label: 'Cím (nem kötelező)', ph: 'pl. Látogatóink' },
                          { t: 'group', label: 'Mit mutasson' },
                          { k: 'mViews', t: 'checkbox', label: 'Összes megtekintés', re: true },
                          { k: 'lViews', t: 'text', label: '„Összes megtekintés” felirata', ph: 'Összes megtekintés', when: (d) => d.mViews },
                          { k: 'mVisitors', t: 'checkbox', label: 'Összes látogató', re: true },
                          { k: 'lVisitors', t: 'text', label: '„Összes látogató” felirata', ph: 'Összes látogató', when: (d) => d.mVisitors },
                          { k: 'mToday', t: 'checkbox', label: 'Mai megtekintés', re: true },
                          { k: 'lToday', t: 'text', label: '„Mai megtekintés” felirata', ph: 'Mai megtekintés', when: (d) => d.mToday },
                          { k: 'mTodayVisitors', t: 'checkbox', label: 'Mai látogató', re: true },
                          { k: 'lTodayVisitors', t: 'text', label: '„Mai látogató” felirata', ph: 'Mai látogató', when: (d) => d.mTodayVisitors },
                          { k: 'mOnline', t: 'checkbox', label: 'Most az oldalon', re: true },
                          { k: 'lOnline', t: 'text', label: '„Most az oldalon” felirata', ph: 'Most az oldalon', when: (d) => d.mOnline },
                          { k: 'mPage', t: 'checkbox', label: 'Az oldal megtekintései', re: true },
                          { k: 'lPage', t: 'text', label: '„Az oldal megtekintései” felirata', ph: 'Az oldal megtekintései', when: (d) => d.mPage },
                          { t: 'group', label: 'Stílus' },
                          { k: 'icons', t: 'checkbox', label: 'Ikonok' },
                          { k: 'animate', t: 'checkbox', label: 'Felpörgő számok' },
                          { k: 'digits', t: 'range', label: 'Számjegyek száma', min: 1, max: 9, when: (d) => d.style === 'digits' },
                          { k: 'align', t: 'select', label: 'Igazítás', opts: [['center', 'Középre'], ['left', 'Balra'], ['right', 'Jobbra']] },
                          { k: 'accent', t: 'color', label: 'Számok színe', fallback: '#2f6fed' },
                          { k: 'bg', t: 'color', label: 'Háttér', fallback: '#ffffff' },
                          { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330' },
                          { k: 'radius', t: 'range', label: 'Lekerekítés', min: 0, max: 40, unit: 'px' }] },
    flipbox:   { label: 'Forduló doboz', icon: '⟳', rich: true,
                 data: () => ({ dir: 'right', trigger: 'hover', height: 300, radius: 12, shadow: 'm', align: 'center', iconSize: 'l',
                                fMedia: 'icon', fIcon: 'rocket', fImage: '', fTitle: 'Előlap címe', fText: 'Mutass rá, és megfordul.', fBg: '', fFg: '', fOverlay: 40,
                                bMedia: 'none', bIcon: 'check-circle', bImage: '', bTitle: 'Hátoldal', bText: 'Itt jöhet a részletes leírás.', bBg: '', bFg: '', bOverlay: 40,
                                btnLabel: 'Részletek', href: '' }),
                 fields: [{ t: 'flipSide' },
                          { k: 'dir', t: 'select', label: 'Fordulás iránya', opts: [['right', 'Balról jobbra'], ['left', 'Jobbról balra'], ['down', 'Fentről le'], ['up', 'Lentről fel']] },
                          { k: 'trigger', t: 'select', label: 'Mikor fordul', opts: [['hover', 'Rámutatáskor (mobilon koppintásra)'], ['click', 'Kattintásra / koppintásra']] },
                          { k: 'height', t: 'range', label: 'Magasság', min: 120, max: 900, step: 10, unit: 'px' },
                          { k: 'align', t: 'select', label: 'Igazítás', opts: [['center', 'Középre'], ['left', 'Balra'], ['right', 'Jobbra']] },
                          { k: 'iconSize', t: 'select', label: 'Ikonok mérete', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy'], ['xl', 'Óriás']] },
                          { k: 'radius', t: 'range', label: 'Lekerekítés', min: 0, max: 60, unit: 'px' },
                          { k: 'shadow', t: 'select', label: 'Árnyék', opts: [['none', 'Nincs'], ['s', 'Enyhe'], ['m', 'Közepes'], ['l', 'Erős']] },
                          { t: 'group', label: 'Előlap' },
                          { k: 'fMedia', t: 'select', label: 'Kép vagy ikon', re: true, opts: [['icon', 'Ikon'], ['image', 'Háttérkép'], ['none', 'Egyik sem']] },
                          { k: 'fIcon', t: 'icon', label: 'Ikon', when: (d) => d.fMedia === 'icon' },
                          { k: 'fImage', t: 'media', label: 'Háttérkép', when: (d) => d.fMedia === 'image' },
                          { k: 'fOverlay', t: 'range', label: 'Kép sötétítése', min: 0, max: 90, unit: '%', when: (d) => d.fMedia === 'image' },
                          { k: 'fBg', t: 'color', label: 'Háttér', fallback: '#2f6fed' },
                          { k: 'fFg', t: 'color', label: 'Szöveg', fallback: '#ffffff' },
                          { t: 'group', label: 'Hátoldal' },
                          { k: 'bMedia', t: 'select', label: 'Kép vagy ikon', re: true, opts: [['none', 'Egyik sem'], ['icon', 'Ikon'], ['image', 'Háttérkép']] },
                          { k: 'bIcon', t: 'icon', label: 'Ikon', when: (d) => d.bMedia === 'icon' },
                          { k: 'bImage', t: 'media', label: 'Háttérkép', when: (d) => d.bMedia === 'image' },
                          { k: 'bOverlay', t: 'range', label: 'Kép sötétítése', min: 0, max: 90, unit: '%', when: (d) => d.bMedia === 'image' },
                          { k: 'bBg', t: 'color', label: 'Háttér', fallback: '#1d2330' },
                          { k: 'bFg', t: 'color', label: 'Szöveg', fallback: '#ffffff' },
                          { k: 'btnLabel', t: 'text', label: 'Gomb felirata' },
                          { k: 'href', t: 'text', label: 'Gomb hivatkozása', ph: '/oldal vagy https://…' }] },
    table:     { label: 'Táblázat', icon: '▦',
                 data: () => ({ rows: [['Megnevezés', 'Leírás', 'Ár'], ['', '', ''], ['', '', '']], head: true, headCol: false, caption: '',
                                variant: 'lines', striped: true, hover: true, size: 'm', align: 'left', valign: 'middle', font: '', width: 'full', mobile: 'scroll',
                                headBg: '', headFg: '', bg: '', fg: '', border: '', stripe: '', hoverBg: '' }),
                 fields: [{ t: 'tableTools' }, { t: 'csv' },
                          { k: 'head', t: 'checkbox', label: 'Az első sor fejléc' }, { k: 'headCol', t: 'checkbox', label: 'Az első oszlop fejléc' },
                          { k: 'caption', t: 'text', label: 'Cím a táblázat fölött', ph: 'Nem kötelező' },
                          { k: 'variant', t: 'select', label: 'Stílus', opts: [['lines', 'Vízszintes vonalak'], ['grid', 'Rács (minden cella keretezve)'], ['boxed', 'Lekerekített doboz'], ['plain', 'Vonalak nélkül']] },
                          { k: 'striped', t: 'checkbox', label: 'Csíkozott sorok' }, { k: 'hover', t: 'checkbox', label: 'Sor kiemelése, ha fölötte az egér' },
                          { k: 'size', t: 'select', label: 'Cellák térköze', opts: [['s', 'Sűrű'], ['m', 'Normál'], ['l', 'Tágas']] },
                          ALIGN, { k: 'valign', t: 'select', label: 'Függőleges igazítás', opts: [['middle', 'Középen'], ['top', 'Fent']] }, FONT,
                          { k: 'width', t: 'select', label: 'Szélesség', opts: [['full', 'Teljes szélesség'], ['auto', 'A tartalomhoz igazodik']] },
                          { k: 'mobile', t: 'select', label: 'Mobilon', opts: [['scroll', 'Vízszintesen görgethető'], ['stack', 'Soronként kártyákként']] },
                          { t: 'tableColors' }] },
    posts:     { label: 'Bejegyzéslista', icon: '▤',
                 data: () => ({ category: 0, source: 'post', count: 6, order: 'newest', style: 'cards', columns: 3, showImage: true, showExcerpt: true, showDate: true, more: true }),
                 fields: [{ k: 'category', t: 'select', label: 'Kategória', num: true, opts: [[0, 'Minden kategória'], ...CONTENT_CFG.categories] },
                          { k: 'source', t: 'select', label: 'Mit mutasson?', opts: [['post', 'Bejegyzéseket'], ['page', 'Oldalakat'], ['any', 'Oldalakat és bejegyzéseket']] },
                          { k: 'count', t: 'select', label: 'Darabszám', num: true, opts: [1, 2, 3, 4, 5, 6, 8, 9, 10, 12, 16, 20, 24].map((n) => [n, `${n} db`]) },
                          { k: 'order', t: 'select', label: 'Sorrend', opts: [['newest', 'Legújabb elöl'], ['oldest', 'Legrégebbi elöl'], ['title', 'Cím szerint (A–Z)'], ['updated', 'Legutóbb módosított elöl']] },
                          { k: 'style', t: 'select', label: 'Megjelenés', opts: LIST_STYLES },
                          { k: 'columns', t: 'select', label: 'Oszlopok', num: true, opts: [[2, '2 oszlop'], [3, '3 oszlop'], [4, '4 oszlop']] },
                          ...SHOW_FIELDS, { k: 'more', t: 'checkbox', label: '„Összes” hivatkozás a kategória oldalára' }] },
    content:   { label: 'Tartalom', icon: '⧉',
                 data: () => ({ ref: 0, style: 'card', showImage: true, showExcerpt: true, showDate: true, showTitle: true }),
                 fields: [{ k: 'ref', t: 'select', label: 'Melyik oldal vagy bejegyzés?', num: true, opts: [[0, '– Válassz –'], ...CONTENT_CFG.items] },
                          { k: 'style', t: 'select', label: 'Megjelenés', opts: [['card', 'Kártya'], ['featured', 'Kiemelt (nagy kép)'], ['compact', 'Tömör (cím és dátum)'], ['full', 'A teljes tartalma']] },
                          ...SHOW_FIELDS, { k: 'showTitle', t: 'checkbox', label: 'Cím (teljes tartalomnál)' }] },
    tabs:      { label: 'Fülek', icon: '▭',
                 data: () => ({ items: [{ title: 'Első fül', icon: '', body: 'Az első fül tartalma. Kattints a beállításokra a szerkesztéshez.' }, { title: 'Második fül', icon: '', body: 'A második fül tartalma.' }, { title: 'Harmadik fül', icon: '', body: 'A harmadik fül tartalma.' }],
                   style: 'underline', align: 'left', active: 1, accent: '', bg: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Fülek', max: 12, add: () => ({ title: 'Új fül', icon: '', body: '' }), title: 'title',
                            sub: [{ k: 'title', t: 'text', label: 'Fül címe' }, { k: 'icon', t: 'icon', label: 'Ikon (nem kötelező)' }] },
                          { t: 'note', text: 'A fülek tartalmát az oldalon szerkeszted: kattints a fülre, és húzz bele bármilyen elemet (szöveg, kép, gomb, videó, oszlopok…).' },
                          { k: 'style', t: 'select', label: 'Stílus', opts: [['underline', 'Aláhúzott'], ['pills', 'Kapszula'], ['boxed', 'Dobozos'], ['vertical', 'Függőleges (oldalt)']] },
                          { k: 'align', t: 'select', label: 'Fülek igazítása', opts: [['left', 'Balra'], ['center', 'Középre'], ['stretch', 'Teljes szélességben']] },
                          { k: 'active', t: 'text', label: 'Alapból nyitott fül sorszáma', num: true },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed' }] },
    accordion: { label: 'Harmonika', icon: '☰',
                 data: () => ({ items: [{ title: 'Mennyi idő alatt készül el?', body: 'Általában 2–4 hét, a terjedelemtől függően.', open: true }, { title: 'Mi kell hozzá tőlem?', body: 'A szövegek, a képek és a logó.', open: false }, { title: 'Később módosíthatom?', body: 'Igen, bármikor.', open: false }],
                   style: 'bordered', icon: 'chevron', multi: false, faq: false, accent: '', bg: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Elemek', max: 30, add: () => ({ title: 'Új kérdés', body: '', open: false }), title: 'title',
                            sub: [{ k: 'title', t: 'text', label: 'Cím / kérdés' }, { k: 'open', t: 'checkbox', label: 'Alapból nyitva' }] },
                          { t: 'note', text: 'A tartalmat az oldalon szerkeszted: nyisd le az elemet, és húzz bele bármilyen elemet (szöveg, kép, gomb, videó, oszlopok…).' },
                          { k: 'style', t: 'select', label: 'Stílus', opts: [['bordered', 'Keretes'], ['separated', 'Különálló kártyák'], ['minimal', 'Egyszerű vonalas'], ['filled', 'Kitöltött']] },
                          { k: 'icon', t: 'select', label: 'Jelölő', opts: [['chevron', 'Nyíl'], ['plus', 'Plusz / mínusz']] },
                          { k: 'multi', t: 'checkbox', label: 'Egyszerre több is lehet nyitva' },
                          { k: 'faq', t: 'checkbox', label: 'GYIK a keresőknek (FAQ strukturált adat)' },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed' }, { k: 'bg', t: 'color', label: 'Háttér', fallback: '#ffffff' }] },
    progress:  { label: 'Folyamatjelző', icon: '▰',
                 data: () => ({ items: [{ label: 'Webfejlesztés', value: 90, color: '' }, { label: 'Arculattervezés', value: 75, color: '' }, { label: 'Marketing', value: 60, color: '' }],
                   style: 'line', showValue: true, animate: true, color: '', track: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Sávok', max: 12, add: () => ({ label: 'Új sáv', value: 50, color: '' }), title: 'label',
                            sub: [{ k: 'label', t: 'text', label: 'Felirat' }, { k: 'value', t: 'number', label: 'Érték (0–100 %)', min: 0, max: 100 }, { k: 'color', t: 'color', label: 'Saját szín', fallback: '#2f6fed' }] },
                          { k: 'style', t: 'select', label: 'Stílus', opts: [['line', 'Sáv'], ['thin', 'Vékony sáv'], ['striped', 'Csíkos, mozgó'], ['circle', 'Kör']] },
                          { k: 'showValue', t: 'checkbox', label: 'Százalék kiírása' }, { k: 'animate', t: 'checkbox', label: 'Feltöltődés, amikor láthatóvá válik' },
                          { t: 'group', label: 'Színek' }, { k: 'color', t: 'color', label: 'Sáv színe', fallback: '#2f6fed' }, { k: 'track', t: 'color', label: 'Sáv háttere', fallback: '#e8eaf0' }] },
    features:  { label: 'Jellemzőlista', icon: '✓',
                 data: () => ({ items: [{ icon: 'check', title: 'Gyors betöltés', text: 'Statikus gyorsítótár, minimális JavaScript.' }, { icon: 'shield', title: 'Biztonságos', text: 'Szigorú tartalombiztonsági szabályok.' }, { icon: 'heart', title: 'Könnyen kezelhető', text: 'Mindent a vizuális szerkesztőben állítasz.' }],
                   layout: 'list', iconStyle: 'circle', connector: false, accent: '', iconBg: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Jellemzők', max: 24, add: () => ({ icon: 'check', title: 'Új jellemző', text: '' }), title: 'title',
                            sub: [{ k: 'icon', t: 'icon', label: 'Ikon' }, { k: 'title', t: 'text', label: 'Cím' }, { k: 'text', t: 'textarea', label: 'Leírás (nem kötelező)', rows: 2 }] },
                          { k: 'layout', t: 'select', label: 'Elrendezés', opts: [['list', 'Lista'], ['grid2', 'Két oszlop'], ['grid3', 'Három oszlop']] },
                          { k: 'iconStyle', t: 'select', label: 'Ikon', opts: [['circle', 'Körben'], ['square', 'Négyzetben'], ['plain', 'Csak az ikon']] },
                          { k: 'connector', t: 'checkbox', label: 'Összekötő vonal (listánál, lépésekhez)' },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Ikon színe', fallback: '#2f6fed' }, { k: 'iconBg', t: 'color', label: 'Ikon háttere', fallback: '#e6eefd' }] },
    team:      { label: 'Csapattagok', icon: '☺',
                 data: () => ({ items: [{ image: '', name: 'Kovács Anna', role: 'Ügyvezető', bio: 'Tizenöt éve segít cégeknek a digitális jelenlétükben.', email: '', url: '' }, { image: '', name: 'Szabó Péter', role: 'Fejlesztő', bio: 'Gyors, biztonságos weboldalak szerelmese.', email: '', url: '' }, { image: '', name: 'Nagy Eszter', role: 'Tervező', bio: 'Arculat, felület, illusztráció.', email: '', url: '' }],
                   style: 'card', shape: 'round', columns: '3', accent: '', bg: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Tagok', max: 24, add: () => ({ image: '', name: 'Új tag', role: '', bio: '', email: '', url: '' }), title: 'name',
                            sub: [{ k: 'image', t: 'media', label: 'Fénykép (üresen: monogram)' }, { k: 'name', t: 'text', label: 'Név' }, { k: 'role', t: 'text', label: 'Beosztás' },
                                  { k: 'bio', t: 'textarea', label: 'Rövid bemutatkozás', rows: 3 }, { k: 'email', t: 'text', label: 'E-mail (nem kötelező)' }, { k: 'url', t: 'text', label: 'Weboldal, https://… (nem kötelező)' }] },
                          { k: 'style', t: 'select', label: 'Stílus', opts: [['card', 'Kártya'], ['overlay', 'Kép, rámutatáskor szöveggel'], ['minimal', 'Egyszerű']] },
                          { k: 'shape', t: 'select', label: 'Kép formája', opts: [['square', 'Négyzet'], ['round', 'Kör'], ['portrait', 'Álló portré']] },
                          { k: 'columns', t: 'select', label: 'Oszlopok', opts: [['2', '2'], ['3', '3'], ['4', '4']] },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed' }, { k: 'bg', t: 'color', label: 'Kártya háttere', fallback: '#ffffff' }] },
    testimonials: { label: 'Vélemények', icon: '❝',
                 data: () => ({ items: [{ text: 'Két hét alatt elkészült az új oldalunk, és azóta kétszer annyi ajánlatkérés érkezik.', name: 'Tóth Gábor', role: 'Tóth Kft.', image: '', rating: 5 }, { text: 'Végre magunk is tudjuk szerkeszteni, programozó nélkül.', name: 'Varga Judit', role: 'Virágbolt', image: '', rating: 5 }, { text: 'Gyors, átlátható, és a támogatás is kiváló.', name: 'Kiss Márton', role: 'Fotós', image: '', rating: 4 }],
                   layout: 'grid', style: 'card', rating: true, accent: '', bg: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Vélemények', max: 20, add: () => ({ text: '', name: 'Új ügyfél', role: '', image: '', rating: 5 }), title: 'name',
                            sub: [{ k: 'text', t: 'textarea', label: 'Vélemény (formázható)', rows: 4 }, { k: 'name', t: 'text', label: 'Név' }, { k: 'role', t: 'text', label: 'Cég / beosztás' },
                                  { k: 'image', t: 'media', label: 'Fénykép (üresen: monogram)' }, { k: 'rating', t: 'number', label: 'Értékelés (0–5 csillag)', min: 0, max: 5 }] },
                          { k: 'layout', t: 'select', label: 'Elrendezés', opts: [['grid', 'Rács'], ['slider', 'Csúszka'], ['single', 'Egymás alatt, középre']] },
                          { k: 'style', t: 'select', label: 'Stílus', opts: [['card', 'Kártya'], ['bubble', 'Szövegbuborék'], ['plain', 'Egyszerű']] },
                          { k: 'rating', t: 'checkbox', label: 'Csillagok mutatása' },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#f5a524' }, { k: 'bg', t: 'color', label: 'Kártya háttere', fallback: '#ffffff' }] },
    pricing:   { label: 'Árazótábla', icon: '₣',
                 data: () => ({ items: [{ name: 'Alap', price: '9 900 Ft', period: '/hó', desc: 'Kis bemutatkozó oldalakhoz.', features: 'Legfeljebb 5 oldal\nSSL tanúsítvány\nHeti mentés\n-Saját domain\n-Kiemelt támogatás', button: 'Ezt kérem', href: '#', featured: false, badge: '' },
                   { name: 'Üzleti', price: '19 900 Ft', period: '/hó', desc: 'Növekvő vállalkozásoknak.', features: 'Korlátlan oldal\nSSL tanúsítvány\nNapi mentés\nSaját domain\n-Kiemelt támogatás', button: 'Ezt kérem', href: '#', featured: true, badge: 'Népszerű' },
                   { name: 'Prémium', price: '39 900 Ft', period: '/hó', desc: 'Mindennel, ami kell.', features: 'Korlátlan oldal\nSSL tanúsítvány\nÓránkénti mentés\nSaját domain\nKiemelt támogatás', button: 'Ezt kérem', href: '#', featured: false, badge: '' }],
                   style: 'cards', accent: '', bg: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Csomagok', max: 6, add: () => ({ name: 'Új csomag', price: '', period: '/hó', desc: '', features: '', button: 'Ezt kérem', href: '#', featured: false, badge: '' }), title: 'name',
                            sub: [{ k: 'name', t: 'text', label: 'Csomag neve' }, { k: 'price', t: 'text', label: 'Ár' }, { k: 'period', t: 'text', label: 'Időszak (pl. /hó)' }, { k: 'desc', t: 'text', label: 'Rövid leírás' },
                                  { k: 'features', t: 'textarea', label: 'Tartalom, soronként egy (kötőjellel kezdve: nem része)', rows: 6 },
                                  { k: 'button', t: 'text', label: 'Gomb felirata (üresen: nincs gomb)' }, { k: 'href', t: 'text', label: 'Gomb hivatkozása' },
                                  { k: 'featured', t: 'checkbox', label: 'Kiemelt csomag' }, { k: 'badge', t: 'text', label: 'Címke (pl. Népszerű)' }] },
                          { k: 'style', t: 'select', label: 'Stílus', opts: [['cards', 'Kártyák árnyékkal'], ['outline', 'Keretes'], ['flat', 'Lapos, színes fejléc']] },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed' }, { k: 'bg', t: 'color', label: 'Kártya háttere', fallback: '#ffffff' }] },
    circle:    { label: 'Interaktív kör', icon: '◎',
                 data: () => ({ items: [{ icon: 'search', title: 'Felmérés', text: 'Megismerjük a céljaidat és a közönségedet.' }, { icon: 'lightbulb', title: 'Tervezés', text: 'Arculat, oldaltérkép, szövegek.' }, { icon: 'code', title: 'Fejlesztés', text: 'Gyors, biztonságos megvalósítás.' }, { icon: 'rocket', title: 'Indulás', text: 'Élesítés, mérés, finomhangolás.' }],
                   style: 'icons', trigger: 'hover', autoplay: false, accent: '', bg: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Elemek (legfeljebb 8)', max: 8, add: () => ({ icon: 'star', title: 'Új elem', text: '' }), title: 'title',
                            sub: [{ k: 'icon', t: 'icon', label: 'Ikon' }, { k: 'title', t: 'text', label: 'Cím' }, { k: 'text', t: 'textarea', label: 'Szöveg (formázható)', rows: 3 }] },
                          { k: 'style', t: 'select', label: 'A körön', opts: [['icons', 'Ikonok'], ['numbers', 'Sorszámok']] },
                          { k: 'trigger', t: 'select', label: 'Váltás', opts: [['hover', 'Rámutatáskor'], ['click', 'Kattintásra']] },
                          { k: 'autoplay', t: 'checkbox', label: 'Magától lépked (amíg nem nyúlnak hozzá)' },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed' }, { k: 'bg', t: 'color', label: 'Középső kör háttere', fallback: '#f3f6fd' }] },
    search:    { label: 'Kereső', icon: '⌕',
                 data: () => ({ style: 'bar', placeholder: 'Keresés…', button: 'Keresés', width: 'full', align: 'left', source: 'any', category: 0, live: true, accent: '', bg: '', fg: '' }),
                 fields: [{ k: 'style', t: 'select', label: 'Megjelenés', re: true, opts: [['bar', 'Mező gombbal'], ['pill', 'Lekerekített (kapszula)'], ['minimal', 'Egyszerű, aláhúzott'], ['icon', 'Csak nagyító ikon (pl. a menü mellé a fejlécbe)']] },
                          { k: 'placeholder', t: 'text', label: 'Szöveg a mezőben' },
                          { k: 'button', t: 'text', label: 'Gomb felirata (üresen: nagyító ikon)' },
                          { k: 'width', t: 'select', label: 'Szélesség', opts: [['full', 'Teljes'], ['l', 'Nagy (640 px)'], ['m', 'Közepes (420 px)'], ['s', 'Kicsi (280 px)']], when: (d) => d.style !== 'icon' },
                          { k: 'align', t: 'select', label: 'Igazítás', opts: [['left', 'Balra'], ['center', 'Középre'], ['right', 'Jobbra']] },
                          { t: 'group', label: 'Hol keressen?' },
                          { k: 'source', t: 'select', label: 'Tartalom', opts: [['any', 'Mindenben (oldalak, bejegyzések, súgócikkek)'], ['post', 'Csak bejegyzések (cikkek)'], ['page', 'Csak oldalak'], ['doc', 'Csak súgócikkek (tudásbázis)']] },
                          { k: 'category', t: 'select', label: 'Kategória', num: true, opts: [[0, 'Minden kategória'], ...CONTENT_CFG.categories] },
                          { k: 'live', t: 'checkbox', label: 'Élő találatok gépelés közben' },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Gomb / kiemelés', fallback: '#2f6fed' }, { k: 'bg', t: 'color', label: 'Mező háttere', fallback: '#ffffff' }, { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330' }] },
    kbsearch:  { label: 'Tudásbázis-kereső', icon: '⌕',
                 data: () => ({ title: 'Miben segíthetünk?', sub: 'Keress a súgócikkek között, vagy válassz egy témát.', placeholder: '', style: 'hero', align: 'center', bg: '', fg: '', accent: '' }),
                 fields: [{ k: 'title', t: 'text', label: 'Cím' }, { k: 'sub', t: 'text', label: 'Alcím' },
                          { k: 'placeholder', t: 'text', label: 'Szöveg a mezőben (üresen: a tudásbázis beállítása)' },
                          { k: 'style', t: 'select', label: 'Megjelenés', opts: [['hero', 'Kiemelt sáv (színátmenet)'], ['card', 'Kártya'], ['plain', 'Egyszerű']], re: true },
                          { k: 'align', t: 'select', label: 'Igazítás', opts: [['center', 'Középre'], ['left', 'Balra']], re: true },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed', re: true }, { k: 'bg', t: 'color', label: 'Háttér', fallback: '#eef2ff', re: true }, { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330', re: true },
                          { t: 'note', text: 'Gépelés közben azonnal mutatja a talált súgócikkeket; Enterre a tudásbázis találati oldalára visz. A kereséseket az Admin → Tudásbázis → Elemzés oldalon látod.' }] },
    kbcats:    { label: 'Témakörök', icon: '▦',
                 data: () => ({ style: 'cards', columns: 3, parent: 0, docs: 5, showCount: true, accent: '' }),
                 fields: [{ k: 'style', t: 'select', label: 'Megjelenés', opts: [['cards', 'Kártyák cikklistával'], ['boxes', 'Ikonos dobozok'], ['list', 'Egyszerű oszlopok']], re: true },
                          { k: 'columns', t: 'select', label: 'Oszlopok', num: true, opts: [[2, '2'], [3, '3'], [4, '4'], [1, '1']], re: true },
                          { k: 'parent', t: 'select', label: 'Mely témák?', num: true, opts: [[0, 'A fő témák'], ...(CONTENT_CFG.kbCategories || []).map(([id, n]) => [id, 'Altémái: ' + n])], re: true },
                          { k: 'docs', t: 'select', label: 'Cikkek témánként', num: true, opts: [0, 3, 4, 5, 6, 8, 10].map((n) => [n, n ? `${n} cikk` : 'nincs lista']), re: true, when: (d) => d.style !== 'boxes' },
                          { k: 'showCount', t: 'checkbox', label: 'Cikkek száma', re: true },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed', re: true },
                          { t: 'note', text: 'A témákat (ikon, szín, sorrend) az Admin → Tudásbázis → Építő oldalon állítod be.' }] },
    kbdocs:    { label: 'Súgócikkek', icon: '☰',
                 data: () => ({ mode: 'recent', category: 0, count: 6, title: '', excerpt: true, accent: '' }),
                 fields: [{ k: 'mode', t: 'select', label: 'Mely cikkek?', opts: [['recent', 'Legutóbb frissítettek'], ['category', 'Egy téma cikkei'], ['all', 'Az összes, a tudásbázis sorrendjében']], re: true },
                          { k: 'category', t: 'select', label: 'Téma', num: true, opts: [[0, 'Téma nélküli cikkek'], ...(CONTENT_CFG.kbCategories || [])], when: (d) => d.mode === 'category', re: true },
                          { k: 'count', t: 'select', label: 'Legfeljebb', num: true, opts: [3, 4, 5, 6, 8, 10, 12, 15, 20, 30, 50].map((n) => [n, `${n} cikk`]), re: true },
                          { k: 'title', t: 'text', label: 'Cím a lista fölött (nem kötelező)', re: true },
                          { k: 'excerpt', t: 'checkbox', label: 'Rövid leírás a cím alatt', re: true },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed', re: true }] },
    shoplist:  { label: 'Terméklista', icon: '▦',
                 data: () => ({ source: 'all', cat: 0, ids: '', sort: 'default', count: 8, columns: 4, style: 'cards', showDesc: false, instock: false, title: '', more: '', accent: '' }),
                 fields: [{ k: 'source', t: 'select', label: 'Mely termékek?', re: true, opts: [['all', 'Az összes termék'], ['cat', 'Egy kategória termékei'], ['featured', 'Kiemelt termékek'], ['sale', 'Akciós termékek'], ['new', 'Legújabb termékek'], ['ids', 'Kiválasztott termékek (azonosítók)']] },
                          { k: 'cat', t: 'select', label: 'Kategória', num: true, opts: [[0, '– Válassz –'], ...(CONTENT_CFG.shopCategories || [])], when: (d) => d.source === 'cat', re: true },
                          { k: 'ids', t: 'text', label: 'Termékazonosítók vesszővel (az admin termékszerkesztő címében látszik: …/edit/12)', when: (d) => d.source === 'ids', re: true },
                          { k: 'sort', t: 'select', label: 'Sorrend', opts: [['default', 'Alapértelmezett (kiemeltek elöl)'], ['new', 'Legújabb elöl'], ['price-asc', 'Ár szerint növekvő'], ['price-desc', 'Ár szerint csökkenő'], ['name', 'Név szerint']], when: (d) => d.source !== 'new', re: true },
                          { k: 'count', t: 'select', label: 'Legfeljebb', num: true, opts: [2, 3, 4, 6, 8, 9, 12, 16, 20, 24, 36, 48].map((n) => [n, `${n} termék`]), re: true },
                          { k: 'instock', t: 'checkbox', label: 'Csak a készleten lévők', re: true },
                          { t: 'group', label: 'Megjelenés' },
                          { k: 'style', t: 'select', label: 'Stílus', opts: [['cards', 'Kártyák'], ['minimal', 'Letisztult (keret nélkül)'], ['list', 'Lista (kép balra)']], re: true },
                          { k: 'columns', t: 'select', label: 'Oszlopok', num: true, opts: [[4, '4'], [3, '3'], [2, '2'], [5, '5'], [1, '1']], re: true },
                          { k: 'showDesc', t: 'checkbox', label: 'Rövid leírás a név alatt', re: true },
                          { k: 'title', t: 'text', label: 'Cím a lista fölött (nem kötelező)', re: true },
                          { k: 'more', t: 'text', label: '„Összes” link szövege (pl. Összes termék →; üresen nincs)', re: true },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín (akció, gombok)', fallback: '#5b5bd6', re: true },
                          { t: 'note', text: 'Csak az Aktív, árral rendelkező termékek látszanak. Az árak és a készlet a gyorsítótárazott oldalon is mindig frissek. Termékek: Admin → Webáruház.' }] },
    shopcart:  { label: 'Kosár ikon', icon: '🛒',
                 data: () => ({ icon: 'cart', label: '', size: 'm', align: 'right', color: '', badge: '' }),
                 fields: [{ k: 'icon', t: 'select', label: 'Ikon', opts: [['cart', 'Bevásárlókocsi'], ['bag', 'Táska'], ['basket', 'Kosár']], re: true },
                          { k: 'label', t: 'text', label: 'Felirat az ikon mellett (pl. Kosár; üresen csak ikon)', re: true },
                          { k: 'size', t: 'select', label: 'Méret', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']], re: true },
                          { k: 'align', t: 'select', label: 'Igazítás', opts: [['left', 'Balra'], ['center', 'Középre'], ['right', 'Jobbra']], re: true },
                          { t: 'group', label: 'Színek' }, { k: 'color', t: 'color', label: 'Ikon színe', fallback: '#1d2330', re: true }, { k: 'badge', t: 'color', label: 'Darabszám jelvény', fallback: '#5b5bd6', re: true },
                          { t: 'note', text: 'A fejlécbe vagy a menü mellé tedd. A kosárban lévő termékek számát a látogató böngészője tölti be, így a gyorsítótárazott oldalakon is pontos.' }] },
    shopcats:  { label: 'Termékkategóriák', icon: '▤',
                 data: () => ({ parent: 0, style: 'tiles', columns: 4, showCount: true, hideEmpty: true, accent: '' }),
                 fields: [{ k: 'parent', t: 'select', label: 'Mely kategóriák?', num: true, opts: [[0, 'A főkategóriák'], ...(CONTENT_CFG.shopCategories || []).map(([id, n]) => [id, 'Alkategóriái: ' + n.replace(/^(— )+/, '')])], re: true },
                          { k: 'style', t: 'select', label: 'Megjelenés', opts: [['tiles', 'Csempék képpel'], ['list', 'Lista'], ['chips', 'Címkék (gombsor)']], re: true },
                          { k: 'columns', t: 'select', label: 'Oszlopok', num: true, opts: [[4, '4'], [3, '3'], [2, '2'], [5, '5'], [6, '6']], when: (d) => d.style !== 'chips', re: true },
                          { k: 'showCount', t: 'checkbox', label: 'Termékek száma', re: true },
                          { k: 'hideEmpty', t: 'checkbox', label: 'Az üres kategóriák elrejtése', re: true },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#5b5bd6', re: true },
                          { t: 'note', text: 'A kategóriák képét és sorrendjét az Admin → Webáruház → Kategóriák oldalon állítod be.' }] },
    embed:     { label: 'Beágyazás', icon: '▶',
                 data: () => ({ source: 'link', url: '', address: '', zoom: 14, ratio: 'auto', width: 'full', align: 'center', start: 0, autoplay: false, loop: false, hideControls: false, lite: false, poster: '', title: '', caption: '', radius: 12, shadow: 'none' }),
                 fields: [{ k: 'source', t: 'select', label: 'Mit ágyazol be?', re: true, opts: [['link', 'Videó, zene vagy térkép linkje / kódja'], ['map', 'Térkép cím alapján']] },
                          { k: 'url', t: 'textarea', rows: 3, label: 'Link vagy beágyazó kód (YouTube, Vimeo, Spotify, Google Térkép „Térkép beágyazása” kódja)', when: (d) => d.source !== 'map' },
                          { k: 'address', t: 'text', label: 'Cím (pl. Budapest, Andrássy út 1.)', when: (d) => d.source === 'map' },
                          { k: 'zoom', t: 'select', label: 'Nagyítás', num: true, opts: [[10, 'Város'], [13, 'Városrész'], [14, 'Utca (ajánlott)'], [16, 'Közeli'], [18, 'Nagyon közeli']], when: (d) => d.source === 'map' },
                          { k: 'ratio', t: 'select', label: 'Képarány', opts: [['auto', 'Automatikus (videó 16:9, Shorts 9:16)'], ['16:9', '16:9 (szélesvásznú)'], ['4:3', '4:3'], ['1:1', '1:1 (négyzet)'], ['9:16', '9:16 (álló, Shorts/Reels)'], ['21:9', '21:9 (mozi)']] },
                          { k: 'width', t: 'select', label: 'Szélesség', opts: [['full', 'Teljes'], ['l', 'Nagy (960 px)'], ['m', 'Közepes (720 px)'], ['s', 'Kicsi (480 px)']] },
                          { k: 'align', t: 'select', label: 'Igazítás', opts: [['center', 'Középre'], ['left', 'Balra'], ['right', 'Jobbra']], when: (d) => d.width !== 'full' },
                          { t: 'group', label: 'Lejátszás', when: (d) => d.source !== 'map' },
                          { k: 'start', t: 'text', label: 'Kezdés (másodperc, YouTube/Vimeo)', num: true, when: (d) => d.source !== 'map' },
                          { k: 'autoplay', t: 'checkbox', label: 'Automatikus lejátszás (némítva)', when: (d) => d.source !== 'map' },
                          { k: 'loop', t: 'checkbox', label: 'Ismétlés', when: (d) => d.source !== 'map' },
                          { k: 'hideControls', t: 'checkbox', label: 'Vezérlők elrejtése (YouTube)', when: (d) => d.source !== 'map' },
                          { k: 'lite', t: 'checkbox', label: 'Csak kattintásra töltődjön be (gyorsabb oldal)' },
                          { k: 'poster', t: 'media', label: 'Saját előnézeti kép (amíg nincs betöltve)' },
                          { t: 'group', label: 'Megjelenés' },
                          { k: 'title', t: 'text', label: 'Cím (képernyőolvasóknak, a gombon)' }, { k: 'caption', t: 'text', label: 'Képaláírás' },
                          { k: 'radius', t: 'range', label: 'Sarok lekerekítése', min: 0, max: 40, unit: 'px' },
                          { k: 'shadow', t: 'select', label: 'Árnyék', opts: [['none', 'Nincs'], ['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']] }] },
    gallery:   { label: 'Szűrhető galéria', icon: '▦',
                 data: () => ({ items: [], layout: 'grid', ratio: 'square', columns: '3', hover: 'zoom', gap: 'm', caption: 'overlay', rowH: 'm', filterStyle: 'pill', filterAlign: 'center', filter: true, allLabel: 'Mind', lightbox: true, accent: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Képek', max: 60, add: () => ({ image: '', title: '', caption: '', alt: '', tags: '', href: '' }), title: 'title',
                            sub: [{ k: 'image', t: 'media', label: 'Kép' }, { k: 'title', t: 'text', label: 'Cím (nem kötelező)' }, { k: 'caption', t: 'text', label: 'Képaláírás (nem kötelező)' },
                                  { k: 'alt', t: 'text', label: 'Helyettesítő szöveg (üresen: a cím)' }, { k: 'tags', t: 'text', label: 'Csoportok, vesszővel (pl. Esküvő, Portré)' },
                                  { k: 'href', t: 'text', label: 'Hivatkozás (üresen: nagyítás)' }] },
                          { k: 'filter', t: 'checkbox', label: 'Szűrőgombok a csoportok szerint', re: true },
                          { k: 'allLabel', t: 'text', label: 'Az „összes” gomb felirata', when: (d) => d.filter },
                          { k: 'filterStyle', t: 'select', label: 'Szűrőgombok stílusa', opts: [['pill', 'Kapszulák'], ['underline', 'Aláhúzott fülek'], ['buttons', 'Összefüggő gombsor']], when: (d) => d.filter },
                          { k: 'filterAlign', t: 'select', label: 'Szűrőgombok helye', opts: [['center', 'Középen'], ['left', 'Balra'], ['right', 'Jobbra']], when: (d) => d.filter },
                          { k: 'lightbox', t: 'checkbox', label: 'Kattintásra nagyítás (lapozható)' },
                          { k: 'layout', t: 'select', label: 'Elrendezés', opts: [['grid', 'Rács (egyforma képek)'], ['masonry', 'Kőfal (eredeti arányok, oszlopokban)'], ['justified', 'Sorkizárt (eredeti arányok, sorokban)'], ['metro', 'Metró (vegyes méretű csempék)']], re: true },
                          { k: 'ratio', t: 'select', label: 'Képarány', opts: [['square', 'Négyzet'], ['landscape', 'Fekvő (4:3)'], ['portrait', 'Álló (3:4)']], when: (d) => d.layout === 'grid' },
                          { k: 'rowH', t: 'select', label: 'Sormagasság', opts: [['s', 'Alacsony'], ['m', 'Közepes'], ['l', 'Magas']], when: (d) => d.layout === 'justified' },
                          { k: 'columns', t: 'select', label: 'Oszlopok', opts: [['2', '2'], ['3', '3'], ['4', '4'], ['5', '5'], ['6', '6']], when: (d) => d.layout !== 'justified' },
                          { k: 'caption', t: 'select', label: 'Cím és képaláírás', opts: [['overlay', 'A képen'], ['below', 'A kép alatt'], ['none', 'Csak a nagyításban']] },
                          { k: 'gap', t: 'select', label: 'Térköz', opts: [['none', 'Nincs'], ['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']] },
                          { k: 'hover', t: 'select', label: 'Rámutatáskor', opts: [['zoom', 'Nagyítás'], ['overlay', 'Felirat sötét fátyollal'], ['lift', 'Kiemelkedés'], ['gray', 'Fekete-fehérből színes'], ['none', 'Semmi']] },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Szűrőgombok színe', fallback: '#2f6fed' }] },
    imgaccordion: { label: 'Képharmonika', icon: '▥',
                 data: () => ({ items: [{ image: '', title: 'Hegyek', text: 'Túrák a Bükkben és a Mátrában.', button: 'Részletek', href: '#' }, { image: '', title: 'Tavak', text: 'Balaton, Tisza-tó, Velencei-tó.', button: 'Részletek', href: '#' }, { image: '', title: 'Városok', text: 'Budapest, Pécs, Eger.', button: 'Részletek', href: '#' }, { image: '', title: 'Borvidékek', text: 'Tokaj, Villány, Badacsony.', button: 'Részletek', href: '#' }],
                   style: 'image', direction: 'horizontal', trigger: 'hover', height: 'm', active: 1, number: false, gap: 'm', radius: 16, overlay: '', accent: '', bg: '', fg: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Panelek (legfeljebb 8)', max: 8, add: () => ({ image: '', label: '', title: 'Új panel', text: '', tags: '', button: '', href: '', bg: '', fg: '' }), title: 'title',
                            sub: [{ k: 'image', t: 'media', label: 'Kép' }, { k: 'label', t: 'text', label: 'Nagy kiemelés (pl. 150+)' }, { k: 'title', t: 'text', label: 'Cím' },
                                  { k: 'text', t: 'textarea', label: 'Szöveg (formázható)', rows: 2 }, { k: 'tags', t: 'text', label: 'Címkék, vesszővel (pl. Logó, Arculat)' },
                                  { k: 'button', t: 'text', label: 'Gomb felirata (nem kötelező)' }, { k: 'href', t: 'text', label: 'Gomb hivatkozása' },
                                  { k: 'bg', t: 'color', label: 'Saját háttér', fallback: '#1d2330' }, { k: 'fg', t: 'color', label: 'Saját szövegszín', fallback: '#ffffff' }] },
                          { k: 'style', t: 'select', label: 'Stílus', opts: [['image', 'Háttérképes panelek'], ['solid', 'Színes panelek kép nélkül'], ['split', 'Kinyitva: szöveg és kép egymás mellett']] },
                          { k: 'number', t: 'checkbox', label: 'Sorszám a paneleken (01, 02…)' },
                          { k: 'gap', t: 'select', label: 'Térköz', opts: [['none', 'Nincs'], ['s', 'Kicsi'], ['m', 'Közepes']] },
                          { k: 'radius', t: 'range', label: 'Sarok lekerekítése', min: 0, max: 40, unit: 'px', def: 16 },
                          { k: 'direction', t: 'select', label: 'Irány', opts: [['horizontal', 'Vízszintes (egymás mellett)'], ['vertical', 'Függőleges (egymás alatt)']] },
                          { k: 'trigger', t: 'select', label: 'Nyitás', opts: [['hover', 'Rámutatáskor'], ['click', 'Kattintásra']] },
                          { k: 'height', t: 'select', label: 'Magasság', opts: [['s', 'Alacsony'], ['m', 'Közepes'], ['l', 'Magas']] },
                          { k: 'active', t: 'text', label: 'Alapból nyitott panel sorszáma', num: true },
                          { t: 'group', label: 'Színek' }, { k: 'overlay', t: 'color', label: 'Fátyol a képen', fallback: '#0d1018' }, { k: 'accent', t: 'color', label: 'Kiemelő szín (gomb, nyitott panel)', fallback: '#2f6fed' },
                          { k: 'bg', t: 'color', label: 'Panelek háttere', fallback: '#f3f5fb' }, { k: 'fg', t: 'color', label: 'Panelek szövege', fallback: '#1d2330' }] },
    tilt:      { label: 'Billenő kártya', icon: '◇',
                 data: () => ({ image: '', alt: '', title: 'Mozdulj meg!', text: 'Vidd fölé az egeret: a kártya követi a mozdulatot.', button: 'Részletek', href: '#',
                   layout: 'overlay', height: 'm', align: 'left', max: 12, axis: 'both', scale: 103, reverse: false, listen: 'self', glare: true, glareOpacity: 35, float: true, shadow: true, radius: 16,
                   overlay: '', fg: '', accent: '', bg: '' }),
                 fields: [{ k: 'image', t: 'media', label: 'Kép' }, { k: 'alt', t: 'text', label: 'Helyettesítő szöveg' },
                          { k: 'layout', t: 'select', label: 'Elrendezés', opts: [['overlay', 'Szöveg a képen'], ['card', 'Kártya: kép fölül, szöveg alatta'], ['plain', 'Csak kép (az egész kattintható)']] },
                          { k: 'title', t: 'text', label: 'Cím' }, { k: 'text', t: 'textarea', label: 'Szöveg (formázható)', when: (d) => d.layout !== 'plain' },
                          { k: 'button', t: 'text', label: 'Link felirata', when: (d) => d.layout !== 'plain' }, { k: 'href', t: 'text', label: 'Hivatkozás' },
                          { k: 'height', t: 'select', label: 'Magasság', opts: [['s', 'Alacsony'], ['m', 'Közepes'], ['l', 'Magas'], ['auto', 'A kép arányai szerint']] },
                          { k: 'align', t: 'select', label: 'Szöveg igazítása', opts: [['left', 'Balra'], ['center', 'Középre']], when: (d) => d.layout !== 'plain' },
                          { t: 'group', label: 'Billenés' },
                          { k: 'max', t: 'range', label: 'Legnagyobb dőlés', min: 2, max: 30, step: 1, unit: '°', def: 12 },
                          { k: 'axis', t: 'select', label: 'Tengely', opts: [['both', 'Mindkét irányban'], ['x', 'Csak jobbra-balra'], ['y', 'Csak föl-le']] },
                          { k: 'scale', t: 'range', label: 'Nagyítás rámutatáskor', min: 100, max: 115, step: 1, unit: '%', def: 103 },
                          { k: 'listen', t: 'select', label: 'Mire figyeljen?', opts: [['self', 'Az egérre a kártya fölött'], ['page', 'Az egérre az egész oldalon']] },
                          { k: 'reverse', t: 'checkbox', label: 'Fordított irány' }, { k: 'float', t: 'checkbox', label: 'Lebegő tartalom (térhatás)' },
                          { k: 'glare', t: 'checkbox', label: 'Csillanás', re: true }, { k: 'glareOpacity', t: 'range', label: 'Csillanás erőssége', min: 5, max: 80, step: 5, unit: '%', def: 35, when: (d) => d.glare },
                          { k: 'shadow', t: 'checkbox', label: 'Árnyék' }, { k: 'radius', t: 'range', label: 'Sarok lekerekítése', min: 0, max: 40, unit: 'px', def: 16 },
                          { t: 'group', label: 'Színek' }, { k: 'overlay', t: 'color', label: 'Fátyol a képen', fallback: '#0d1018' }, { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#ffffff' },
                          { k: 'bg', t: 'color', label: 'Kártya háttere (kártya elrendezés)', fallback: '#ffffff' }, { k: 'accent', t: 'color', label: 'Link színe', fallback: '#2f6fed' },
                          { t: 'note', text: 'Érintőképernyőn és „kevesebb mozgás” beállításnál a kártya nem billen.' }] },
    compare:   { label: 'Kép-összehasonlító', icon: '◧',
                 data: () => ({ before: '', after: '', beforeLabel: 'Előtte', afterLabel: 'Utána', caption: '', orientation: 'horizontal', move: 'drag', handle: 'circle', labels: 'always', ratio: 'auto', start: 50, radius: 12, line: '', labelBg: '' }),
                 fields: [{ k: 'before', t: 'media', label: 'Előtte kép' }, { k: 'after', t: 'media', label: 'Utána kép (ugyanakkora legyen)' },
                          { k: 'beforeLabel', t: 'text', label: 'Előtte felirat' }, { k: 'afterLabel', t: 'text', label: 'Utána felirat' }, { k: 'caption', t: 'text', label: 'Képaláírás (nem kötelező)' },
                          { k: 'orientation', t: 'select', label: 'Irány', opts: [['horizontal', 'Vízszintes (jobbra-balra húzható)'], ['vertical', 'Függőleges (föl-le húzható)']] },
                          { k: 'move', t: 'select', label: 'Mozgatás', opts: [['drag', 'Húzással vagy kattintással'], ['hover', 'Az egér követésével']] },
                          { k: 'start', t: 'range', label: 'Kezdő helyzet', min: 0, max: 100, step: 1, unit: '%', def: 50 },
                          { k: 'handle', t: 'select', label: 'Fogantyú', opts: [['circle', 'Kör nyilakkal'], ['arrows', 'Csak nyilak'], ['line', 'Csak vonal']] },
                          { k: 'labels', t: 'select', label: 'Feliratok', opts: [['always', 'Mindig látszanak'], ['hover', 'Rámutatáskor'], ['none', 'Nincsenek']] },
                          { k: 'ratio', t: 'select', label: 'Képarány', opts: [['auto', 'A kép saját aránya'], ['landscape', 'Fekvő (4:3)'], ['wide', 'Széles (16:9)'], ['square', 'Négyzet']] },
                          { k: 'radius', t: 'range', label: 'Sarok lekerekítése', min: 0, max: 40, unit: 'px', def: 12 },
                          { t: 'group', label: 'Színek' }, { k: 'line', t: 'color', label: 'Vonal és fogantyú', fallback: '#ffffff' }, { k: 'labelBg', t: 'color', label: 'Feliratok háttere', fallback: '#0d1018a6' }] },
    imagebox:  { label: 'Képes dobozok', icon: '▣',
                 data: () => ({ items: [{ image: '', alt: '', subtitle: 'Tervezés', title: 'Egyedi weboldal', text: 'Arculatodra szabva, minden eszközön.', link: 'Részletek', href: '#' },
                   { image: '', alt: '', subtitle: 'Fejlesztés', title: 'Gyors és biztonságos', text: 'Saját motor, felesleg nélkül.', link: 'Részletek', href: '#' },
                   { image: '', alt: '', subtitle: 'Támogatás', title: 'Mindig elérhetők', text: 'Gyors segítség, ha kell.', link: 'Részletek', href: '#' }],
                   layout: 'top', effect: 'zoom', columns: '3', ratio: 'landscape', style: 'card', align: 'left', radius: 14, accent: '', bg: '', fg: '', overlay: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Dobozok (legfeljebb 12)', max: 12, add: () => ({ image: '', alt: '', subtitle: '', title: 'Új doboz', text: '', link: '', href: '' }), title: 'title',
                            sub: [{ k: 'image', t: 'media', label: 'Kép' }, { k: 'alt', t: 'text', label: 'Helyettesítő szöveg' }, { k: 'subtitle', t: 'text', label: 'Felső kis felirat (nem kötelező)' },
                                  { k: 'title', t: 'text', label: 'Cím' }, { k: 'text', t: 'textarea', label: 'Szöveg (formázható)', rows: 3 },
                                  { k: 'link', t: 'text', label: 'Link felirata (üresen: az egész doboz kattintható)' }, { k: 'href', t: 'text', label: 'Hivatkozás' }] },
                          { k: 'layout', t: 'select', label: 'Elrendezés', opts: [['top', 'Kép fölül'], ['side', 'Kép balra, szöveg jobbra'], ['zigzag', 'Váltakozva bal / jobb'], ['overlay', 'Szöveg a képen'], ['caption', 'Felcsúszó szöveg rámutatáskor']] },
                          { k: 'effect', t: 'select', label: 'Rámutatáskor', opts: [['zoom', 'Kép nagyítása'], ['border', 'Kirajzolódó keret'], ['lift', 'Kiemelkedés'], ['reveal', 'Szöveg előtűnik'], ['gray', 'Fekete-fehérből színes'], ['none', 'Semmi']] },
                          { k: 'columns', t: 'select', label: 'Oszlopok', opts: [['1', '1'], ['2', '2'], ['3', '3'], ['4', '4']] },
                          { k: 'ratio', t: 'select', label: 'Képarány', opts: [['landscape', 'Fekvő (4:3)'], ['wide', 'Széles (16:9)'], ['square', 'Négyzet'], ['portrait', 'Álló (3:4)']] },
                          { k: 'style', t: 'select', label: 'Doboz stílusa', opts: [['card', 'Kártya árnyékkal'], ['outline', 'Körvonalas'], ['flat', 'Sima (háttér nélkül)']] },
                          { k: 'align', t: 'select', label: 'Szöveg igazítása', opts: [['left', 'Balra'], ['center', 'Középre']] },
                          { k: 'radius', t: 'range', label: 'Sarok lekerekítése', min: 0, max: 40, unit: 'px', def: 14 },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed' }, { k: 'bg', t: 'color', label: 'Doboz háttere', fallback: '#ffffff' },
                          { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330' }, { k: 'overlay', t: 'color', label: 'Fátyol (képre írt szövegnél)', fallback: '#0d1018' }] },
    slider:    { label: 'Diavetítő', icon: '▭',
                 data: () => ({ items: [{ image: '', title: 'Weboldal, ami dolgozik helyetted', text: 'Gyors, biztonságos, és te szerkeszted.', button: 'Kezdjük el', href: '#', button2: 'Referenciák', href2: '#', align: 'inherit', overlay: '' },
                   { image: '', title: 'Minden eszközön tökéletes', text: 'Telefonon, tableten, nagy kijelzőn is.', button: 'Részletek', href: '#', button2: '', href2: '', align: 'inherit', overlay: '' }],
                   label: '', effect: 'slide', height: 'm', align: 'center', textAnim: 'up', autoplay: true, interval: 6, loop: true, arrows: true, dots: 'dots', radius: 0, overlay: '', fg: '', accent: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Diák (legfeljebb 12)', max: 12, add: () => ({ image: '', title: 'Új dia', text: '', button: '', href: '', button2: '', href2: '', align: 'inherit', overlay: '' }), title: 'title',
                            sub: [{ k: 'image', t: 'media', label: 'Háttérkép' }, { k: 'title', t: 'text', label: 'Cím' }, { k: 'text', t: 'textarea', label: 'Szöveg (formázható)', rows: 2 },
                                  { k: 'button', t: 'text', label: 'Gomb felirata' }, { k: 'href', t: 'text', label: 'Gomb hivatkozása' },
                                  { k: 'button2', t: 'text', label: 'Második gomb felirata' }, { k: 'href2', t: 'text', label: 'Második gomb hivatkozása' },
                                  { k: 'align', t: 'select', label: 'Szöveg helye ezen a dián', opts: [['inherit', 'Mint a többi'], ['left', 'Balra'], ['center', 'Középen'], ['right', 'Jobbra']] },
                                  { k: 'overlay', t: 'color', label: 'Saját fátyol ezen a dián', fallback: '#0d1018' }] },
                          { k: 'effect', t: 'select', label: 'Váltás', opts: [['slide', 'Csúszás'], ['fade', 'Áttűnés'], ['zoom', 'Áttűnés lassú nagyítással']] },
                          { k: 'height', t: 'select', label: 'Magasság', opts: [['s', 'Alacsony'], ['m', 'Közepes'], ['l', 'Magas'], ['full', 'Teljes képernyő']] },
                          { k: 'align', t: 'select', label: 'Szöveg helye', opts: [['left', 'Balra'], ['center', 'Középen'], ['right', 'Jobbra']] },
                          { k: 'textAnim', t: 'select', label: 'Szöveg megjelenése', opts: [['up', 'Felúszik'], ['fade', 'Előtűnik'], ['none', 'Nincs animáció']] },
                          { k: 'autoplay', t: 'checkbox', label: 'Automatikus lapozás', re: true },
                          { k: 'interval', t: 'range', label: 'Egy dia ideje', min: 2, max: 20, step: 1, unit: ' mp', def: 6, when: (d) => d.autoplay },
                          { k: 'loop', t: 'checkbox', label: 'Körbe (az utolsó után az első)' }, { k: 'arrows', t: 'checkbox', label: 'Nyilak' },
                          { k: 'dots', t: 'select', label: 'Lapjelző', opts: [['dots', 'Pöttyök'], ['lines', 'Vonalak'], ['numbers', 'Számok'], ['none', 'Nincs']] },
                          { k: 'radius', t: 'range', label: 'Sarok lekerekítése', min: 0, max: 40, unit: 'px', def: 0 },
                          { k: 'label', t: 'text', label: 'Megnevezés képernyőolvasóknak' },
                          { t: 'group', label: 'Színek' }, { k: 'overlay', t: 'color', label: 'Fátyol a képeken', fallback: '#0d1018' }, { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#ffffff' },
                          { k: 'accent', t: 'color', label: 'Gomb és lapjelző', fallback: '#2f6fed' },
                          { t: 'note', text: 'A szerkesztőben a lapozás áll; a kész oldalon indul el.' }] },
    carousel:  { label: 'Tartalomkörhinta', icon: '⇋',
                 data: () => ({ mode: 'manual', category: 0, source: 'post', count: 8, order: 'newest',
                   items: [{ image: '', label: 'Üzlet', title: 'Első kártya', text: 'Rövid leírás a kártyán.', href: '#' }, { image: '', label: 'Pénzügy', title: 'Második kártya', text: 'Rövid leírás a kártyán.', href: '#' },
                     { image: '', label: 'Történet', title: 'Harmadik kártya', text: 'Rövid leírás a kártyán.', href: '#' }, { image: '', label: 'Csapat', title: 'Negyedik kártya', text: 'Rövid leírás a kártyán.', href: '#' }],
                   label: '', style: 'card', perView: '3', gap: 'm', ratio: 'landscape', arrows: 'sides', dots: true, autoplay: false, interval: 5, loop: true,
                   showImage: true, showText: true, showLabel: true, more: 'Tovább', radius: 14, accent: '', bg: '', fg: '' }),
                 fields: [{ k: 'mode', t: 'select', label: 'Honnan?', opts: [['manual', 'Saját kártyák'], ['posts', 'Bejegyzésekből (magától frissül)']], re: true },
                          { k: 'category', t: 'select', label: 'Kategória', num: true, opts: [[0, 'Minden kategória'], ...CONTENT_CFG.categories], when: (d) => d.mode === 'posts' },
                          { k: 'source', t: 'select', label: 'Mit mutasson?', opts: [['post', 'Bejegyzéseket'], ['page', 'Oldalakat'], ['any', 'Oldalakat és bejegyzéseket']], when: (d) => d.mode === 'posts' },
                          { k: 'count', t: 'select', label: 'Darabszám', num: true, opts: [3, 4, 5, 6, 8, 10, 12, 16, 20, 24].map((n) => [n, `${n} db`]), when: (d) => d.mode === 'posts' },
                          { k: 'order', t: 'select', label: 'Sorrend', opts: [['newest', 'Legújabb elöl'], ['oldest', 'Legrégebbi elöl'], ['title', 'Cím szerint (A–Z)'], ['updated', 'Legutóbb módosított elöl']], when: (d) => d.mode === 'posts' },
                          { k: 'items', t: 'items', label: 'Kártyák', max: 24, add: () => ({ image: '', label: '', title: 'Új kártya', text: '', href: '' }), title: 'title', when: (d) => d.mode !== 'posts',
                            sub: [{ k: 'image', t: 'media', label: 'Kép' }, { k: 'label', t: 'text', label: 'Címke (pl. kategória)' }, { k: 'title', t: 'text', label: 'Cím' },
                                  { k: 'text', t: 'textarea', label: 'Szöveg (formázható)', rows: 2 }, { k: 'href', t: 'text', label: 'Hivatkozás' }] },
                          { k: 'style', t: 'select', label: 'Kártya stílusa', opts: [['card', 'Kártya: kép fölül'], ['overlay', 'Szöveg a képen'], ['minimal', 'Letisztult (keret nélkül)'], ['side', 'Kép balra, szöveg jobbra']] },
                          { k: 'perView', t: 'select', label: 'Egyszerre látható', opts: [['1', '1'], ['2', '2'], ['3', '3'], ['4', '4']] },
                          { k: 'gap', t: 'select', label: 'Térköz', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']] },
                          { k: 'ratio', t: 'select', label: 'Képarány', opts: [['landscape', 'Fekvő'], ['square', 'Négyzet'], ['portrait', 'Álló']] },
                          { k: 'showImage', t: 'checkbox', label: 'Képek' }, { k: 'showLabel', t: 'checkbox', label: 'Címke / dátum' }, { k: 'showText', t: 'checkbox', label: 'Szöveg / kivonat' },
                          { k: 'more', t: 'text', label: '„Tovább” link felirata (üresen: nincs)' },
                          { t: 'group', label: 'Lapozás' },
                          { k: 'arrows', t: 'select', label: 'Nyilak', opts: [['sides', 'Két oldalon'], ['bottom', 'Alul középen'], ['top', 'Fölül jobbra'], ['none', 'Nincsenek']] },
                          { k: 'dots', t: 'checkbox', label: 'Lapjelző pöttyök' }, { k: 'loop', t: 'checkbox', label: 'Körbe (a végén vissza az elejére)' },
                          { k: 'autoplay', t: 'checkbox', label: 'Automatikus lapozás', re: true },
                          { k: 'interval', t: 'range', label: 'Lapozás ideje', min: 2, max: 20, step: 1, unit: ' mp', def: 5, when: (d) => d.autoplay },
                          { k: 'radius', t: 'range', label: 'Sarok lekerekítése', min: 0, max: 40, unit: 'px', def: 14 },
                          { k: 'label', t: 'text', label: 'Megnevezés képernyőolvasóknak' },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed' }, { k: 'bg', t: 'color', label: 'Kártya háttere', fallback: '#ffffff' },
                          { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330' }] },
    blog:      { label: 'Blog-elrendezés', icon: '▤',
                 data: () => ({ category: 0, source: 'post', count: 6, order: 'newest', style: 'magazine', columns: '3', heading: '', intro: '',
                   showImage: true, showExcerpt: true, showDate: true, showCategory: true, showAuthor: false, showReading: true, more: 'Tovább', tabs: false, allLabel: 'Mind', radius: 14, accent: '', bg: '', fg: '' }),
                 fields: [{ k: 'style', t: 'select', label: 'Stílus', opts: [['magazine', 'Magazin: egy nagy, mellette lista'], ['overlay', 'Képre írt címek'], ['datebadge', 'Kártyák dátumcímkével'], ['side', 'Kép balra, szöveg jobbra'], ['numbered', 'Számozott lista (kép nélkül)']] },
                          { k: 'category', t: 'select', label: 'Kategória', num: true, opts: [[0, 'Minden kategória'], ...CONTENT_CFG.categories] },
                          { k: 'source', t: 'select', label: 'Mit mutasson?', opts: [['post', 'Bejegyzéseket'], ['page', 'Oldalakat'], ['any', 'Oldalakat és bejegyzéseket']] },
                          { k: 'count', t: 'select', label: 'Darabszám', num: true, opts: [2, 3, 4, 5, 6, 8, 9, 10, 12, 16, 20, 24].map((n) => [n, `${n} db`]) },
                          { k: 'order', t: 'select', label: 'Sorrend', opts: [['newest', 'Legújabb elöl'], ['oldest', 'Legrégebbi elöl'], ['title', 'Cím szerint (A–Z)'], ['updated', 'Legutóbb módosított elöl']] },
                          { k: 'columns', t: 'select', label: 'Oszlopok', opts: [['2', '2'], ['3', '3'], ['4', '4']], when: (d) => ['overlay', 'datebadge', 'numbered'].includes(d.style) },
                          { k: 'heading', t: 'text', label: 'Címsor fölötte (nem kötelező)' }, { k: 'intro', t: 'textarea', label: 'Bevezető szöveg (nem kötelező)' },
                          { t: 'group', label: 'Mi látszódjon?' },
                          { k: 'showImage', t: 'checkbox', label: 'Kép' }, { k: 'showCategory', t: 'checkbox', label: 'Kategória címke' }, { k: 'showDate', t: 'checkbox', label: 'Dátum' },
                          { k: 'showAuthor', t: 'checkbox', label: 'Szerző' }, { k: 'showReading', t: 'checkbox', label: 'Olvasási idő' }, { k: 'showExcerpt', t: 'checkbox', label: 'Kivonat' },
                          { k: 'more', t: 'text', label: '„Tovább” felirat (üresen: nincs)' },
                          { k: 'tabs', t: 'checkbox', label: 'Kategória-fülek a lista fölött (szűrés)', re: true }, { k: 'allLabel', t: 'text', label: 'Az „összes” fül felirata', when: (d) => d.tabs },
                          { k: 'radius', t: 'range', label: 'Sarok lekerekítése', min: 0, max: 40, unit: 'px', def: 14 },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed' }, { k: 'bg', t: 'color', label: 'Kártya háttere', fallback: '#ffffff' },
                          { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330' }] },
    imagecycle: { label: 'Képforgó', icon: '◎',
                 data: () => ({ items: [], title: 'Csapatunk', text: 'Emberek, akikre számíthatsz.', button: '', href: '', size: 'm', imgSize: 'm', shape: 'circle',
                   spin: 'slow', dir: 'cw', entrance: 'up', pause: true, ring: true, accent: '', line: '', fg: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Képek (legfeljebb 16)', max: 16, add: () => ({ image: '', alt: '' }), title: 'alt',
                            sub: [{ k: 'image', t: 'media', label: 'Kép' }, { k: 'alt', t: 'text', label: 'Helyettesítő szöveg' }] },
                          { k: 'title', t: 'text', label: 'Cím középen (nem kötelező)' }, { k: 'text', t: 'textarea', label: 'Szöveg középen' },
                          { k: 'button', t: 'text', label: 'Gomb felirata' }, { k: 'href', t: 'text', label: 'Gomb hivatkozása' },
                          { k: 'entrance', t: 'select', label: 'Megjelenés', opts: [['up', 'Alulról beúsznak'], ['down', 'Felülről beúsznak'], ['sides', 'Két oldalról'], ['spiral', 'Spirálban a közepéből'], ['none', 'Nincs']] },
                          { k: 'spin', t: 'select', label: 'Forgás', opts: [['none', 'Áll'], ['slow', 'Lassú'], ['normal', 'Közepes'], ['fast', 'Gyors']] },
                          { k: 'dir', t: 'select', label: 'Irány', opts: [['cw', 'Óramutató járásával'], ['ccw', 'Azzal ellentétesen']] },
                          { k: 'pause', t: 'checkbox', label: 'Megáll, ha fölé viszik az egeret' }, { k: 'ring', t: 'checkbox', label: 'Körvonal a képek mögött' },
                          { k: 'size', t: 'select', label: 'Kör mérete', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']] },
                          { k: 'imgSize', t: 'select', label: 'Képek mérete', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']] },
                          { k: 'shape', t: 'select', label: 'Képek formája', opts: [['circle', 'Kör'], ['rounded', 'Lekerekített'], ['square', 'Szögletes']] },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Gomb', fallback: '#2f6fed' }, { k: 'line', t: 'color', label: 'Körvonal', fallback: '#d8dce6' },
                          { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330' }] },
    stackcards: { label: 'Egymásra csúszó kártyák', icon: '❐',
                 data: () => ({ items: [{ image: '', subtitle: '01', title: 'Tervezés', text: 'Megismerjük a céljaidat, és megtervezzük az oldalt.', button: 'Részletek', href: '#', bg: '', fg: '' },
                   { image: '', subtitle: '02', title: 'Fejlesztés', text: 'Gyors, biztonságos motor, felesleg nélkül.', button: 'Részletek', href: '#', bg: '#eef1ff', fg: '' },
                   { image: '', subtitle: '03', title: 'Átadás', text: 'Megtanítunk szerkeszteni, és ott vagyunk, ha kell.', button: 'Részletek', href: '#', bg: '#fff4e8', fg: '' }],
                   layout: 'right', height: 'm', step: 'm', shrink: true, shadow: true, offset: 80, radius: 24, accent: '', bg: '', fg: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Kártyák (legfeljebb 10)', max: 10, add: () => ({ image: '', subtitle: '', title: 'Új kártya', text: '', button: '', href: '', bg: '', fg: '' }), title: 'title',
                            sub: [{ k: 'image', t: 'media', label: 'Kép' }, { k: 'subtitle', t: 'text', label: 'Felső kis felirat (pl. 01)' }, { k: 'title', t: 'text', label: 'Cím' },
                                  { k: 'text', t: 'textarea', label: 'Szöveg (formázható)', rows: 3 }, { k: 'button', t: 'text', label: 'Gomb felirata' }, { k: 'href', t: 'text', label: 'Gomb hivatkozása' },
                                  { k: 'bg', t: 'color', label: 'Saját háttér', fallback: '#ffffff' }, { k: 'fg', t: 'color', label: 'Saját szövegszín', fallback: '#1d2330' }] },
                          { k: 'layout', t: 'select', label: 'Kép helye', opts: [['right', 'Jobbra'], ['left', 'Balra'], ['top', 'Fölül'], ['bottom', 'Alul']] },
                          { k: 'height', t: 'select', label: 'Kártya magassága', opts: [['s', 'Alacsony'], ['m', 'Közepes'], ['l', 'Magas']] },
                          { k: 'step', t: 'select', label: 'Látszó lépcső a kártyák között', opts: [['none', 'Nincs (pontosan egymásra)'], ['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']] },
                          { k: 'offset', t: 'range', label: 'Távolság az ablak tetejétől', min: 0, max: 300, step: 10, unit: 'px', def: 80 },
                          { k: 'shrink', t: 'checkbox', label: 'Az alsó kártyák kissé összemennek' }, { k: 'shadow', t: 'checkbox', label: 'Árnyék' },
                          { k: 'radius', t: 'range', label: 'Sarok lekerekítése', min: 0, max: 48, unit: 'px', def: 24 },
                          { t: 'group', label: 'Színek' }, { k: 'bg', t: 'color', label: 'Kártyák háttere', fallback: '#ffffff' }, { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330' },
                          { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed' },
                          { t: 'note', text: 'A kártyák görgetéskor rácsúsznak egymásra. A szerkesztőben egymás alatt látszanak.' }] },
    textscroll: { label: 'Görgetésre kiszíneződő szöveg', icon: 'Ꞩ',
                 data: () => ({ text: 'Weboldalakat készítünk, amelyek gyorsak, biztonságosak, és amelyeket te magad szerkesztesz – kódolás nélkül.', tag: 'h2', size: 'l', align: 'left', weight: '700',
                   effect: 'fill', unit: 'word', base: '', color: '', mark: '' }),
                 fields: [{ k: 'text', t: 'textarea', label: 'Szöveg' },
                          { k: 'effect', t: 'select', label: 'Hatás', opts: [['fill', 'Szürkéből kiszíneződik'], ['highlight', 'Kiemelő filccel aláhúzódik'], ['rise', 'Szavanként felemelkedik'], ['blur', 'Elmosódottból élesedik']] },
                          { k: 'unit', t: 'select', label: 'Lépésenként', opts: [['word', 'Szavanként'], ['char', 'Betűnként']] },
                          { k: 'tag', t: 'select', label: 'Címszint', opts: [['h2', 'Cím (H2)'], ['h3', 'Alcím (H3)'], ['p', 'Bekezdés'], ['div', 'Sima szöveg']] },
                          { k: 'size', t: 'select', label: 'Méret', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy'], ['xl', 'Óriás']] },
                          { k: 'weight', t: 'select', label: 'Vastagság', opts: [['400', 'Normál'], ['500', 'Közepes'], ['600', 'Félkövér'], ['700', 'Kövér'], ['800', 'Extra kövér']] },
                          { k: 'align', t: 'select', label: 'Igazítás', opts: [['left', 'Balra'], ['center', 'Középre']] },
                          { t: 'group', label: 'Színek' }, { k: 'base', t: 'color', label: 'Kiinduló szín', fallback: '#c9cfdb' }, { k: 'color', t: 'color', label: 'Végső szín', fallback: '#1d2330' },
                          { k: 'mark', t: 'color', label: 'Kiemelő filc', fallback: '#ffe066' },
                          { t: 'note', text: 'A szöveg görgetés közben, ahogy az ablak közepe felé ér, fokozatosan jelenik meg.' }] },
    hscroll:   { label: 'Vízszintes görgetés', icon: '⇄', cont: true,
                 data: () => ({ items: [{ title: '1. panel', bg: '', fg: '' }, { title: '2. panel', bg: '', fg: '' }, { title: '3. panel', bg: '', fg: '' }],
                   dir: 'left', width: '80', gap: 'm', mobile: 'swipe', progress: true, speed: 'normal', bg: '', fg: '', accent: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Panelek (legfeljebb 12)', max: 12, add: () => ({ title: 'Új panel', bg: '', fg: '' }), title: 'title',
                            sub: [{ k: 'title', t: 'text', label: 'Panel neve (a szerkesztőben és képernyőolvasóknak)' }, { k: 'bg', t: 'color', label: 'Panel háttere', fallback: '#ffffff' }, { k: 'fg', t: 'color', label: 'Panel szövegszíne', fallback: '#1d2330' }] },
                          { t: 'note', text: 'A panelekbe bármilyen elemet húzhatsz. Görgetéskor a szakasz megáll, és a panelek oldalra úsznak.' },
                          { k: 'dir', t: 'select', label: 'Irány', opts: [['left', 'Balra úsznak (jobbról jönnek)'], ['right', 'Jobbra úsznak (balról jönnek)']] },
                          { k: 'width', t: 'select', label: 'Panel szélessége', opts: [['100', 'Teljes képernyő'], ['80', '80%'], ['60', '60%'], ['45', '45%'], ['33', 'Harmad']] },
                          { k: 'gap', t: 'select', label: 'Térköz', opts: [['none', 'Nincs'], ['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']] },
                          { k: 'speed', t: 'select', label: 'Görgetés hossza', opts: [['fast', 'Rövid (gyors)'], ['normal', 'Közepes'], ['slow', 'Hosszú (lassú)']] },
                          { k: 'mobile', t: 'select', label: 'Mobilon', opts: [['swipe', 'Ujjal lapozható sor'], ['stack', 'Egymás alatt']] },
                          { k: 'progress', t: 'checkbox', label: 'Haladásjelző sáv' },
                          { t: 'group', label: 'Színek' }, { k: 'bg', t: 'color', label: 'Szakasz háttere', fallback: '#ffffff' }, { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330' },
                          { k: 'accent', t: 'color', label: 'Haladásjelző', fallback: '#2f6fed' }] },
    marquee:   { label: 'Futószalag', icon: '⇉',
                 data: () => ({ items: [{ text: 'Tervezés', image: '', alt: '', href: '' }, { text: 'Fejlesztés', image: '', alt: '', href: '' }, { text: 'Arculat', image: '', alt: '', href: '' }, { text: 'Tartalom', image: '', alt: '', href: '' }],
                   rows: '1', dir: 'left', speed: 60, pause: true, sep: 'star', sepIcon: 'star', size: 'l', style: 'plain', tilt: 0, imgH: 'm', gap: 'm', fade: true, gray: false, fg: '', bg: '', accent: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Elemek (szöveg, kép vagy logó)', max: 30, add: () => ({ text: 'Új elem', image: '', alt: '', href: '' }), title: 'text',
                            sub: [{ k: 'text', t: 'text', label: 'Szöveg (üresen: csak kép)' }, { k: 'image', t: 'media', label: 'Kép / logó (nem kötelező)' }, { k: 'alt', t: 'text', label: 'Kép helyettesítő szövege' },
                                  { k: 'href', t: 'text', label: 'Hivatkozás (nem kötelező)' }] },
                          { k: 'dir', t: 'select', label: 'Irány', re: true, opts: [['left', 'Balra'], ['right', 'Jobbra'], ['up', 'Felfelé (függőleges)'], ['down', 'Lefelé (függőleges)']] },
                          { k: 'rows', t: 'select', label: 'Sorok', opts: [['1', 'Egy sor'], ['2', 'Két sor, ellentétes irányba']], when: (d) => !['up', 'down'].includes(d.dir) },
                          { k: 'speed', t: 'range', label: 'Sebesség', min: 10, max: 300, step: 5, unit: ' px/mp', def: 60 },
                          { k: 'pause', t: 'checkbox', label: 'Megáll, ha fölé viszik az egeret' },
                          { k: 'sep', t: 'select', label: 'Elválasztó', re: true, opts: [['none', 'Nincs'], ['dot', 'Pont'], ['star', 'Csillag'], ['slash', 'Perjel'], ['icon', 'Ikon']] },
                          { k: 'sepIcon', t: 'icon', label: 'Elválasztó ikon', when: (d) => d.sep === 'icon' },
                          { k: 'style', t: 'select', label: 'Stílus', opts: [['plain', 'Sima szöveg'], ['outline', 'Körvonalas betűk'], ['pill', 'Kapszulák'], ['band', 'Színes szalag']] },
                          { k: 'size', t: 'select', label: 'Betűméret', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy'], ['xl', 'Óriás']] },
                          { k: 'imgH', t: 'select', label: 'Képek magassága', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']] },
                          { k: 'gap', t: 'select', label: 'Térköz', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']] },
                          { k: 'tilt', t: 'range', label: 'Döntés (két sornál keresztben)', min: -10, max: 10, step: 1, unit: '°', def: 0 },
                          { k: 'fade', t: 'checkbox', label: 'Elhalványuló szélek' }, { k: 'gray', t: 'checkbox', label: 'Szürke logók (rámutatáskor színesek)' },
                          { t: 'group', label: 'Színek' }, { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330' }, { k: 'bg', t: 'color', label: 'Háttér / szalag', fallback: '#2f6fed' },
                          { k: 'accent', t: 'color', label: 'Elválasztó / kapszula', fallback: '#2f6fed' }] },
    vtabs:     { label: 'Vizuális fülek', icon: '◫',
                 data: () => ({ items: [{ title: 'Tervezés', text: 'Megismerjük a céljaidat, és felvázoljuk az oldalt.', image: '', alt: '', icon: '', link: '', href: '' },
                   { title: 'Fejlesztés', text: 'Gyors, biztonságos motor, felesleg nélkül.', image: '', alt: '', icon: '', link: '', href: '' },
                   { title: 'Arculat', text: 'Színek, betűk, logó: egységesen.', image: '', alt: '', icon: '', link: '', href: '' }],
                   trigger: 'hover', side: 'right', number: 'prefix', effect: 'fade', style: 'list', ratio: 'landscape', active: 1, radius: 16, accent: '', fg: '', bg: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Fülek (legfeljebb 10)', max: 10, add: () => ({ title: 'Új fül', text: '', image: '', alt: '', icon: '', link: '', href: '' }), title: 'title',
                            sub: [{ k: 'title', t: 'text', label: 'Cím' }, { k: 'text', t: 'textarea', label: 'Szöveg (formázható)', rows: 2 }, { k: 'image', t: 'media', label: 'Nagy kép' },
                                  { k: 'alt', t: 'text', label: 'Kép helyettesítő szövege' }, { k: 'icon', t: 'icon', label: 'Ikon (nem kötelező)' },
                                  { k: 'link', t: 'text', label: 'Link felirata' }, { k: 'href', t: 'text', label: 'Hivatkozás' }] },
                          { k: 'trigger', t: 'select', label: 'Mikor vált?', opts: [['hover', 'Rámutatáskor'], ['click', 'Kattintásra'], ['scroll', 'Görgetéskor (a kép rögzül)']] },
                          { k: 'style', t: 'select', label: 'Fülek stílusa', opts: [['list', 'Lista'], ['tiles', 'Csempék']] },
                          { k: 'number', t: 'select', label: 'Számozás', opts: [['none', 'Nincs'], ['prefix', 'Előtte (01)'], ['suffix', 'Utána (01)']] },
                          { k: 'side', t: 'select', label: 'Kép helye', opts: [['right', 'Jobbra'], ['left', 'Balra']] },
                          { k: 'effect', t: 'select', label: 'Képváltás', opts: [['fade', 'Áttűnés'], ['zoom', 'Nagyítva'], ['slide', 'Becsúszva']] },
                          { k: 'ratio', t: 'select', label: 'Képarány', opts: [['landscape', 'Fekvő (4:3)'], ['wide', 'Széles (16:9)'], ['square', 'Négyzet'], ['portrait', 'Álló (3:4)']] },
                          { k: 'active', t: 'text', label: 'Alapból kiválasztott fül sorszáma', num: true },
                          { k: 'radius', t: 'range', label: 'Sarok lekerekítése', min: 0, max: 40, unit: 'px', def: 16 },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed' }, { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330' },
                          { k: 'bg', t: 'color', label: 'Kiválasztott fül háttere', fallback: '#f3f5fb' }] },
    teamgrid:  { label: 'Csapatrács', icon: '☺',
                 data: () => ({ items: [], layout: 'grid', columns: '5', shape: 'round', effect: 'blur', zoom: true, info: 'hover', gap: 'm', accent: '', fg: '', bg: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Csapattagok (legfeljebb 30)', max: 30, add: () => ({ image: '', name: 'Új tag', role: '', href: '' }), title: 'name',
                            sub: [{ k: 'image', t: 'media', label: 'Fénykép' }, { k: 'name', t: 'text', label: 'Név' }, { k: 'role', t: 'text', label: 'Beosztás' }, { k: 'href', t: 'text', label: 'Hivatkozás (nem kötelező)' }] },
                          { k: 'effect', t: 'select', label: 'Rámutatáskor a többiek', opts: [['blur', 'Elmosódnak és összemennek'], ['dim', 'Elszürkülnek'], ['none', 'Nem változnak']] },
                          { k: 'zoom', t: 'checkbox', label: 'A kiválasztott fotó belenagyít' },
                          { k: 'info', t: 'select', label: 'Név és beosztás', opts: [['hover', 'Buborékban, rámutatáskor'], ['below', 'Mindig a kép alatt'], ['none', 'Nem látszik']] },
                          { k: 'layout', t: 'select', label: 'Elrendezés', opts: [['grid', 'Egyenletes rács'], ['offset', 'Eltolt sorok'], ['mosaic', 'Mozaik (néhány nagyobb kép)']] },
                          { k: 'columns', t: 'select', label: 'Oszlopok', opts: [['3', '3'], ['4', '4'], ['5', '5'], ['6', '6']] },
                          { k: 'shape', t: 'select', label: 'Képek formája', opts: [['round', 'Kör'], ['rounded', 'Lekerekített'], ['square', 'Szögletes']] },
                          { k: 'gap', t: 'select', label: 'Térköz', opts: [['none', 'Nincs'], ['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']] },
                          { t: 'group', label: 'Színek' }, { k: 'bg', t: 'color', label: 'Buborék háttere', fallback: '#1d2330' }, { k: 'fg', t: 'color', label: 'Buborék szövege', fallback: '#ffffff' },
                          { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed' }] },
    logogrid:  { label: 'Logórács', icon: '▤',
                 data: () => ({ items: [], style: 'tiles', columns: '4', hover: 'color', gray: true, tooltip: false, height: 'm', heading: '', intro: '', layout: 'top', radius: 12, bg: '', line: '', accent: '', fg: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Logók (legfeljebb 40)', max: 40, add: () => ({ image: '', name: '', href: '' }), title: 'name',
                            sub: [{ k: 'image', t: 'media', label: 'Logó' }, { k: 'name', t: 'text', label: 'Név (helyettesítő szöveg, buborék)' }, { k: 'href', t: 'text', label: 'Hivatkozás (nem kötelező)' }] },
                          { k: 'heading', t: 'text', label: 'Cím (nem kötelező)' }, { k: 'intro', t: 'textarea', label: 'Bevezető szöveg', rows: 2 },
                          { k: 'layout', t: 'select', label: 'Cím helye', opts: [['top', 'Fölül, középen'], ['side', 'Bal oldalon a logók mellett']], when: (d) => (d.heading || d.intro) },
                          { k: 'style', t: 'select', label: 'Stílus', opts: [['tiles', 'Csempék közös vonalakkal'], ['boxed', 'Árnyékos dobozok'], ['outline', 'Keretes dobozok'], ['plain', 'Csak a logók']] },
                          { k: 'columns', t: 'select', label: 'Oszlopok', opts: [['2', '2'], ['3', '3'], ['4', '4'], ['5', '5'], ['6', '6']] },
                          { k: 'height', t: 'select', label: 'Logók mérete', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']] },
                          { k: 'hover', t: 'select', label: 'Rámutatáskor', opts: [['color', 'Halvány kiemelés'], ['lift', 'Kiemelkedés'], ['zoom', 'Nagyítás'], ['none', 'Semmi']] },
                          { k: 'gray', t: 'checkbox', label: 'Szürke logók, rámutatáskor színesek' }, { k: 'tooltip', t: 'checkbox', label: 'Név buborékban rámutatáskor' },
                          { k: 'radius', t: 'range', label: 'Sarok lekerekítése', min: 0, max: 40, unit: 'px', def: 12, when: (d) => ['boxed', 'outline'].includes(d.style) },
                          { t: 'group', label: 'Színek' }, { k: 'bg', t: 'color', label: 'Dobozok háttere', fallback: '#ffffff' }, { k: 'line', t: 'color', label: 'Vonalak / keret', fallback: '#e3e6ee' },
                          { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed' }, { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330' }] },
    switcher:  { label: 'Tartalomváltó', icon: '⇋', cont: true,
                 data: () => ({ items: [{ label: 'Havonta', icon: '' }, { label: 'Évente', icon: '' }], style: 'toggle', align: 'center', effect: 'fade', size: 'm', active: 1, accent: '', bg: '', fg: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Változatok (legfeljebb 6)', max: 6, add: () => ({ label: 'Új változat', icon: '' }), title: 'label',
                            sub: [{ k: 'label', t: 'text', label: 'Felirat' }, { k: 'icon', t: 'icon', label: 'Ikon (nem kötelező)', none: true }] },
                          { t: 'note', text: 'Minden változatba bármilyen elemet húzhatsz (pl. ártáblázat, csapat, szöveg). A szerkesztőben a váltó gombjaira kattintva választod ki, melyiket szerkeszted.' },
                          { k: 'style', t: 'select', label: 'Váltó stílusa', opts: [['toggle', 'Kapcsoló (két változathoz)'], ['pill', 'Kapszula'], ['buttons', 'Gombok'], ['underline', 'Aláhúzott fülek']] },
                          { k: 'align', t: 'select', label: 'Váltó helye', opts: [['center', 'Középen'], ['left', 'Balra'], ['right', 'Jobbra']] },
                          { k: 'size', t: 'select', label: 'Méret', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']] },
                          { k: 'effect', t: 'select', label: 'Váltáskor', opts: [['fade', 'Áttűnés'], ['slide', 'Becsúszás oldalról'], ['zoom', 'Felnagyítás'], ['none', 'Azonnal']] },
                          { k: 'active', t: 'text', label: 'Alapból kiválasztott változat sorszáma', num: true },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed' }, { k: 'bg', t: 'color', label: 'Kapszula háttere', fallback: '#eef1f7' },
                          { k: 'fg', t: 'color', label: 'Feliratok', fallback: '#1d2330' }] },
    hours:     { label: 'Nyitvatartás', icon: '◷',
                 data: () => ({ title: 'Nyitvatartás', icon: 'clock', mon: '9:00-17:00', tue: '9:00-17:00', wed: '9:00-17:00', thu: '9:00-17:00', fri: '9:00-15:00', sat: '', sun: '',
                   closedText: '', openText: '', shutText: '', note: '', group: false, today: true, status: true, dots: false, style: 'card', accent: '', bg: '', fg: '' }),
                 fields: [{ k: 'title', t: 'text', label: 'Cím' }, { k: 'icon', t: 'icon', label: 'Ikon', none: true },
                          { t: 'group', label: 'Napok' },
                          { t: 'note', text: 'Írd be az időszakot, pl. 9-17 vagy 8:30-12:00, 13:00-17:00. Üresen hagyva a nap zárva. Más szöveg (pl. „Előzetes egyeztetéssel”) is írható.' },
                          ...[['mon', 'Hétfő'], ['tue', 'Kedd'], ['wed', 'Szerda'], ['thu', 'Csütörtök'], ['fri', 'Péntek'], ['sat', 'Szombat'], ['sun', 'Vasárnap']].map(([k, label]) => ({ k, t: 'text', label })),
                          { k: 'group', t: 'checkbox', label: 'Azonos napok összevonása (pl. Hétfő – Csütörtök)' },
                          { k: 'today', t: 'checkbox', label: 'A mai nap kiemelése' },
                          { k: 'status', t: 'checkbox', label: '„Most nyitva / zárva” jelzés' },
                          { k: 'dots', t: 'checkbox', label: 'Pontozott vezetővonal a nap és az idő között' },
                          { k: 'note', t: 'textarea', label: 'Megjegyzés alul (pl. ünnepnapok)' },
                          { t: 'group', label: 'Szövegek (üresen: alapértelmezett)' },
                          { k: 'closedText', t: 'text', label: 'Zárt nap felirata', ph: 'Zárva' }, { k: 'openText', t: 'text', label: 'Nyitva jelzés', ph: 'Most nyitva' }, { k: 'shutText', t: 'text', label: 'Zárva jelzés', ph: 'Most zárva' },
                          { t: 'group', label: 'Megjelenés' },
                          { k: 'style', t: 'select', label: 'Stílus', opts: [['card', 'Kártya'], ['list', 'Egyszerű lista'], ['dark', 'Sötét doboz'], ['compact', 'Tömör (oldalsávba, láblécbe)']] },
                          { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed' }, { k: 'bg', t: 'color', label: 'Háttér (kártya, sötét)', fallback: '#ffffff' }, { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330' },
                          { t: 'note', text: 'A mai nap és a nyitva/zárva jelzés a weboldal időzónája szerint, a látogató böngészőjében frissül.' }] },
    code:      { label: 'Forráskód', icon: '</>',
                 data: () => ({ code: '', lang: 'js', title: '', theme: 'dark', lines: true, copy: true, wrap: false, highlight: '', maxHeight: 'none' }),
                 fields: [{ k: 'code', t: 'textarea', label: 'Kód', rows: 12, mono: true, ph: 'Illeszd be ide a kódot…' },
                          { k: 'lang', t: 'select', label: 'Nyelv (színezés)', opts: [['js', 'JavaScript'], ['ts', 'TypeScript'], ['html', 'HTML / XML'], ['css', 'CSS'], ['scss', 'SCSS'], ['json', 'JSON'], ['php', 'PHP'], ['python', 'Python'], ['sql', 'SQL'], ['bash', 'Bash / parancssor'], ['plain', 'Egyszerű szöveg']] },
                          { k: 'title', t: 'text', label: 'Cím a kód fölött (pl. fájlnév; üresen: a nyelv)' },
                          { k: 'theme', t: 'select', label: 'Színséma', opts: [['dark', 'Sötét'], ['light', 'Világos'], ['ocean', 'Óceán'], ['dusk', 'Alkony']] },
                          { k: 'highlight', t: 'text', label: 'Kiemelt sorok (pl. 3, 5-7)' },
                          { k: 'maxHeight', t: 'select', label: 'Legnagyobb magasság', opts: [['none', 'Nincs (teljes kód)'], ['s', 'Alacsony, görgethető'], ['m', 'Közepes, görgethető'], ['l', 'Magas, görgethető']] },
                          { k: 'lines', t: 'checkbox', label: 'Sorszámok' }, { k: 'copy', t: 'checkbox', label: 'Másolás gomb' }, { k: 'wrap', t: 'checkbox', label: 'Hosszú sorok tördelése' }] },
    unfold:    { label: 'Lenyíló tartalom', icon: '⇣', cont: true,
                 data: () => ({ items: [{ label: '' }], height: 220, fade: true, fadeColor: '', more: '', less: '', trigger: 'click', btnStyle: 'link', align: 'center', speed: 'm', arrow: true, accent: '' }),
                 fields: [{ t: 'note', text: 'Húzz bele tetszőleges elemeket. A kész oldalon csak a megadott magasságig látszik, a többi gombnyomásra (vagy rámutatásra) nyílik le. A szerkesztőben a szaggatott vonal mutatja a vágás helyét.' },
                          { k: 'height', t: 'range', label: 'Látható magasság', min: 60, max: 1200, step: 10, unit: 'px' },
                          { k: 'trigger', t: 'select', label: 'Mire nyíljon le?', opts: [['click', 'Gombra kattintva'], ['hover', 'Rámutatásra (érintésnél koppintásra)']] },
                          { k: 'fade', t: 'checkbox', label: 'Elhalványuló alsó szél' }, { k: 'fadeColor', t: 'color', label: 'Halványítás színe (a háttér színe)', fallback: '#ffffff' },
                          { t: 'group', label: 'Gomb' },
                          { k: 'more', t: 'text', label: 'Felirat zárva', ph: 'Tovább olvasom' }, { k: 'less', t: 'text', label: 'Felirat nyitva', ph: 'Kevesebb' },
                          { k: 'btnStyle', t: 'select', label: 'Stílus', opts: [['link', 'Szöveges link'], ['button', 'Teli gomb'], ['pill', 'Kapszula'], ['outline', 'Körvonalas']] },
                          { k: 'align', t: 'select', label: 'Igazítás', opts: [['center', 'Középre'], ['left', 'Balra'], ['right', 'Jobbra']] },
                          { k: 'arrow', t: 'checkbox', label: 'Nyíl a feliratnál' },
                          { k: 'speed', t: 'select', label: 'Lenyílás sebessége', opts: [['s', 'Gyors'], ['m', 'Közepes'], ['l', 'Lassú']] },
                          { k: 'accent', t: 'color', label: 'Gomb színe', fallback: '#2f6fed' }] },
    map:       { label: 'Térkép', icon: '⌖',
                 data: () => ({ provider: 'osm', title: '', address: '', gtype: 'roadmap', lat: '', lng: '', zoom: 14, height: 'm',
                   markers: [{ title: 'Budapest', text: '', lat: '47.4979', lng: '19.0402', color: '', open: false }], style: 'standard', wheel: false, fit: true, rounded: true, accent: '' }),
                 fields: [{ k: 'provider', t: 'select', label: 'Térkép', re: true, opts: [['osm', 'OpenStreetMap (ingyenes, kulcs nélkül, több jelölő, stílusok)'], ['google', 'Google Térkép (beágyazás, kulcs nélkül, egy cím)']] },
                          { k: 'title', t: 'text', label: 'Megnevezés (felolvasóknak)' },
                          { k: 'address', t: 'text', label: 'Cím vagy helynév (pl. Budapest, Andrássy út 1.)', when: (d) => d.provider === 'google' },
                          { k: 'gtype', t: 'select', label: 'Nézet', opts: [['roadmap', 'Térkép'], ['satellite', 'Műhold']], when: (d) => d.provider === 'google' },
                          { t: 'locate', when: (d) => d.provider !== 'google' },
                          { k: 'markers', t: 'items', label: 'Jelölők (legfeljebb 30)', max: 30, title: 'title', when: (d) => d.provider !== 'google', add: () => ({ title: 'Új jelölő', text: '', lat: '', lng: '', color: '', open: false }),
                            sub: [{ k: 'title', t: 'text', label: 'Név' }, { k: 'text', t: 'textarea', label: 'Leírás a buborékban (cím, nyitvatartás…)' },
                                  { k: 'lat', t: 'text', label: 'Szélesség (lat), pl. 47.4979' }, { k: 'lng', t: 'text', label: 'Hosszúság (lng), pl. 19.0402' },
                                  { k: 'color', t: 'color', label: 'Jelölő színe', fallback: '#2f6fed' }, { k: 'open', t: 'checkbox', label: 'Buborék nyitva betöltéskor' }] },
                          { k: 'zoom', t: 'range', label: 'Nagyítás', min: 1, max: 19, step: 1, unit: '' },
                          { k: 'fit', t: 'checkbox', label: 'Több jelölőnél mind látszódjon (automatikus nagyítás)', when: (d) => d.provider !== 'google' },
                          { k: 'height', t: 'select', label: 'Magasság', opts: [['s', 'Alacsony'], ['m', 'Közepes'], ['l', 'Magas'], ['xl', 'Nagyon magas']] },
                          { k: 'style', t: 'select', label: 'Térképstílus', opts: [['standard', 'Normál'], ['gray', 'Szürke'], ['dark', 'Sötét'], ['warm', 'Meleg'], ['cool', 'Hideg']], when: (d) => d.provider !== 'google' },
                          { k: 'rounded', t: 'checkbox', label: 'Lekerekített sarkok' },
                          { k: 'wheel', t: 'checkbox', label: 'Nagyítás egérgörgővel', when: (d) => d.provider !== 'google' },
                          { k: 'accent', t: 'color', label: 'Jelölők alapszíne', fallback: '#2f6fed', when: (d) => d.provider !== 'google' },
                          { t: 'note', text: 'A térkép (OpenStreetMap vagy Google) csak a sütik elfogadása után vagy kattintásra töltődik be, ha a sütisáv be van kapcsolva.' }] },
    lightbox:  { label: 'Nagyító (felugró ablak)', icon: '⤢',
                 data: () => ({ trigger: 'button', label: 'Videó megtekintése', icon: '', image: '', alt: '', play: true, btnStyle: 'primary', align: 'left', size: 'm',
                   content: 'video', images: [], video: '', title: '', text: '', width: 'm', effect: 'zoom', overlay: '', accent: '', fg: '' }),
                 fields: [{ k: 'content', t: 'select', label: 'Mi nyíljon meg?', re: true, opts: [['video', 'Videó (YouTube, Vimeo vagy feltöltött mp4)'], ['image', 'Kép vagy képsorozat'], ['text', 'Szöveges ablak']] },
                          { k: 'video', t: 'text', label: 'Videó linkje (YouTube, Vimeo) vagy feltöltött fájl (/uploads/…mp4)', when: (d) => d.content === 'video' },
                          { k: 'images', t: 'items', label: 'Képek (legfeljebb 30)', max: 30, add: () => ({ image: '', caption: '' }), title: 'caption', when: (d) => d.content === 'image',
                            sub: [{ k: 'image', t: 'media', label: 'Kép' }, { k: 'caption', t: 'text', label: 'Képaláírás' }] },
                          { k: 'title', t: 'text', label: 'Az ablak címe', when: (d) => d.content === 'text' },
                          { k: 'text', t: 'textarea', label: 'Az ablak szövege (formázható)', rows: 5, when: (d) => d.content === 'text' },
                          { t: 'group', label: 'Megnyitó elem' },
                          { k: 'trigger', t: 'select', label: 'Mire kattintva?', re: true, opts: [['button', 'Gomb'], ['icon', 'Kerek ikon (lüktető)'], ['image', 'Kép (előnézet)'], ['text', 'Szöveges link']] },
                          { k: 'label', t: 'text', label: 'Felirat (ikonnál és képnél a felolvasóknak)' },
                          { k: 'icon', t: 'icon', label: 'Ikon (üresen: lejátszás / nagyító)', none: true, when: (d) => d.trigger !== 'text' },
                          { k: 'btnStyle', t: 'select', label: 'Gomb stílusa', opts: [['primary', 'Teli'], ['outline', 'Körvonalas'], ['light', 'Világos']], when: (d) => d.trigger === 'button' },
                          { k: 'image', t: 'media', label: 'Előnézeti kép (képsorozatnál üresen: az első kép)', when: (d) => d.trigger === 'image' },
                          { k: 'alt', t: 'text', label: 'Előnézeti kép helyettesítő szövege', when: (d) => d.trigger === 'image' },
                          { k: 'play', t: 'checkbox', label: 'Lejátszás jel a képen', when: (d) => d.trigger === 'image' },
                          { k: 'size', t: 'select', label: 'Méret', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']] },
                          { k: 'align', t: 'select', label: 'Igazítás', opts: [['left', 'Balra'], ['center', 'Középre'], ['right', 'Jobbra']] },
                          { t: 'group', label: 'Felugró ablak' },
                          { k: 'width', t: 'select', label: 'Szélesség', opts: [['s', 'Keskeny'], ['m', 'Közepes'], ['l', 'Széles'], ['full', 'Teljes képernyő']] },
                          { k: 'effect', t: 'select', label: 'Megjelenés', opts: [['zoom', 'Felnagyítva'], ['fade', 'Áttűnve'], ['up', 'Alulról beúszva']] },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Gomb / ikon', fallback: '#2f6fed' }, { k: 'overlay', t: 'color', label: 'Ablak mögötti háttér', fallback: '#0b0d12' },
                          { k: 'fg', t: 'color', label: 'Képaláírás színe', fallback: '#ffffff' },
                          { t: 'note', text: 'A YouTube- és Vimeo-videó csak a kattintás után töltődik be (addig nem kerül ki adat).' }] },
    pdf:       { label: 'PDF-megtekintő', icon: '📄',
                 data: () => ({ file: '', mode: 'simple', title: '', height: 'm', page: 1, download: true, fullscreen: true, cover: true, shadow: true, bg: '', accent: '', fg: '' }),
                 fields: [{ k: 'file', t: 'media', label: 'PDF-fájl a médiatárból', accept: 'pdf' },
                          { k: 'mode', t: 'select', label: 'Megjelenés', re: true, opts: [['simple', 'Egyszerű: oldalak egymás alatt, nagyítással'], ['flip', 'Lapozható könyv (két oldal, lapozó animáció)']] },
                          { k: 'cover', t: 'checkbox', label: 'Az első oldal borító (egyedül áll)', when: (d) => d.mode === 'flip' },
                          { k: 'title', t: 'text', label: 'Cím az eszköztáron (üresen: a fájl neve)' },
                          { k: 'height', t: 'select', label: 'Magasság', opts: [['s', 'Alacsony'], ['m', 'Közepes'], ['l', 'Magas'], ['xl', 'Majdnem teljes képernyő']] },
                          { k: 'page', t: 'text', label: 'Kezdő oldal', num: true },
                          { k: 'download', t: 'checkbox', label: 'Letöltés gomb' }, { k: 'fullscreen', t: 'checkbox', label: 'Teljes képernyő gomb' }, { k: 'shadow', t: 'checkbox', label: 'Árnyék' },
                          { t: 'group', label: 'Színek' }, { k: 'bg', t: 'color', label: 'Háttér', fallback: '#eceff5' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed' },
                          { k: 'fg', t: 'color', label: 'Eszköztár szövege', fallback: '#1d2330' },
                          { t: 'note', text: 'Csak a médiatárba feltöltött PDF jeleníthető meg. A megtekintő akkor töltődik be, amikor a PDF a képernyő közelébe ér.' }] },
    icards:    { label: 'Interaktív kártyák', icon: '▣',
                 data: () => ({ items: [], mode: 'expand', columns: '3', style: 'card', ratio: 'landscape', more: '', radius: 16, accent: '', bg: '', fg: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Kártyák (legfeljebb 12)', max: 12, add: () => ({ image: '', icon: '', title: 'Új kártya', text: '', detail: '', button: '', href: '' }), title: 'title',
                            sub: [{ k: 'image', t: 'media', label: 'Kép' }, { k: 'icon', t: 'icon', label: 'Ikon (nem kötelező)', none: true }, { k: 'title', t: 'text', label: 'Cím' },
                                  { k: 'text', t: 'textarea', label: 'Rövid szöveg a kártyán' }, { k: 'detail', t: 'textarea', label: 'Részletes leírás (kinyitva; formázható)' },
                                  { k: 'button', t: 'text', label: 'Gomb felirata (kinyitva)' }, { k: 'href', t: 'text', label: 'Gomb hivatkozása' }] },
                          { k: 'mode', t: 'select', label: 'Kattintásra', opts: [['expand', 'A kártya kinyílik a rácsban (teljes sor)'], ['cover', 'A részletek becsúsznak az egész elem fölé']] },
                          { k: 'more', t: 'text', label: 'Felirat a kártyán', ph: 'Részletek' },
                          { k: 'style', t: 'select', label: 'Kártya stílusa', opts: [['card', 'Árnyékos kártya'], ['flat', 'Lapos, halvány háttér'], ['overlay', 'Szöveg a képen']] },
                          { k: 'columns', t: 'select', label: 'Oszlopok', opts: [['2', '2'], ['3', '3'], ['4', '4']] },
                          { k: 'ratio', t: 'select', label: 'Képarány', opts: [['landscape', 'Fekvő'], ['square', 'Négyzet'], ['portrait', 'Álló']] },
                          { k: 'radius', t: 'range', label: 'Sarok lekerekítése', min: 0, max: 40, unit: 'px', def: 16 },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed' }, { k: 'bg', t: 'color', label: 'Kártya háttere', fallback: '#ffffff' },
                          { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330' }] },
    promo:     { label: 'Promóciós kép', icon: '◩',
                 data: () => ({ image: '', alt: '', subtitle: 'Újdonság', title: 'Téli kollekció', text: 'Fedezd fel a legújabb darabjainkat.', button: 'Megnézem', href: '', effect: 'rise', height: 'm', align: 'center', radius: 16, overlay: '', fg: '', accent: '' }),
                 fields: [{ k: 'image', t: 'media', label: 'Háttérkép' }, { k: 'alt', t: 'text', label: 'Kép helyettesítő szövege' },
                          { k: 'subtitle', t: 'text', label: 'Felső felirat' }, { k: 'title', t: 'text', label: 'Cím' }, { k: 'text', t: 'textarea', label: 'Szöveg (rámutatáskor jelenik meg)' },
                          { k: 'button', t: 'text', label: 'Gomb felirata' }, { k: 'href', t: 'text', label: 'Hivatkozás (az egész kép kattintható)' },
                          { k: 'effect', t: 'select', label: 'Rámutatási effekt', opts: [['rise', 'Felcsúszó szöveg'], ['frame', 'Kirajzolódó keret'], ['shine', 'Átfutó fény'], ['curtain', 'Függöny (színes réteg becsúszik)'],
                            ['corner', 'Sarokból kinyíló panel'], ['zoom', 'Kép nagyítás és elsötétedés'], ['split', 'Kettényíló sávok']] },
                          { k: 'height', t: 'select', label: 'Magasság', opts: [['s', 'Alacsony'], ['m', 'Közepes'], ['l', 'Magas']] },
                          { k: 'align', t: 'select', label: 'Szöveg igazítása', opts: [['center', 'Középre'], ['left', 'Balra lent']] },
                          { k: 'radius', t: 'range', label: 'Sarok lekerekítése', min: 0, max: 40, unit: 'px', def: 16 },
                          { t: 'group', label: 'Színek' }, { k: 'overlay', t: 'color', label: 'Réteg a képen', fallback: '#0b0d12' }, { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#ffffff' },
                          { k: 'accent', t: 'color', label: 'Kiemelő szín (keret, függöny, gomb)', fallback: '#2f6fed' }] },
    onepage:   { label: 'Egyoldalas navigáció', icon: '⋮',
                 data: () => ({ mode: 'auto', items: [], style: 'dots', pos: 'right', labels: 'hover', panel: false, mobile: false, offset: 80, label: '', accent: '', bg: '', fg: '' }),
                 fields: [{ t: 'note', text: 'Az oldal szélén lebegő pontsor: a horgonnyal ellátott elemekhez görget, és mutatja, melyik szakasznál jár a látogató. Horgonyt bármelyik elem kaphat: Beállítások → Horgony.' },
                          { k: 'mode', t: 'select', label: 'Pontok', re: true, opts: [['auto', 'Automatikusan: az oldal összes horgonya'], ['manual', 'Kézzel megadott lista']] },
                          { k: 'items', t: 'items', label: 'Szakaszok (legfeljebb 12)', max: 12, title: 'label', when: (d) => d.mode === 'manual', add: () => ({ label: 'Új szakasz', target: '', icon: '' }),
                            sub: [{ k: 'label', t: 'text', label: 'Felirat' }, { k: 'target', t: 'text', label: 'Horgony neve (pl. rolunk)' }, { k: 'icon', t: 'icon', label: 'Ikon (Ikonok stílusnál)', none: true }] },
                          { k: 'style', t: 'select', label: 'Stílus', opts: [['dots', 'Pöttyök'], ['lines', 'Vonalak'], ['numbers', 'Sorszámok'], ['icons', 'Ikonok (kézi listánál)']] },
                          { k: 'pos', t: 'select', label: 'Helye', opts: [['right', 'Jobb szélen'], ['left', 'Bal szélen'], ['bottom', 'Lent középen']] },
                          { k: 'labels', t: 'select', label: 'Feliratok', opts: [['hover', 'Rámutatáskor'], ['always', 'Mindig'], ['none', 'Nincsenek']] },
                          { k: 'panel', t: 'checkbox', label: 'Háttérpanel a pontok mögött' }, { k: 'mobile', t: 'checkbox', label: 'Mobilon is látszik' },
                          { k: 'offset', t: 'range', label: 'Térköz fent görgetéskor (ragadós fejléc)', min: 0, max: 300, step: 4, unit: 'px', def: 80 },
                          { k: 'label', t: 'text', label: 'Megnevezés a felolvasóknak', ph: 'Az oldal szakaszai' },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Aktív pont', fallback: '#2f6fed' }, { k: 'fg', t: 'color', label: 'Pontok, feliratok', fallback: '#1d2330' },
                          { k: 'bg', t: 'color', label: 'Panel / felirat háttere', fallback: '#ffffff' }] },
    hotspots:  { label: 'Kép jelölőpontokkal', icon: '⊕',
                 data: () => ({ image: '', alt: '', caption: '', items: [{ x: 30, y: 40, title: 'Első pont', text: 'Rövid leírás', icon: '', href: '', color: '' }],
                   marker: 'pulse', trigger: 'hover', place: 'auto', size: 'm', radius: 12, accent: '', bg: '', fg: '' }),
                 fields: [{ k: 'image', t: 'media', label: 'Kép' }, { k: 'alt', t: 'text', label: 'Kép helyettesítő szövege' }, { k: 'caption', t: 'text', label: 'Képaláírás' },
                          { t: 'note', text: 'A vásznon: kattints egy pontra (vagy nyisd le a listában), majd kattints a képre – oda kerül. Ha nincs kijelölt pont, vagy Shift+kattintással, új pont kerül a kattintás helyére. A hely százalékban is megadható.' },
                          { k: 'items', t: 'items', label: 'Pontok (legfeljebb 30)', max: 30, title: 'title', add: () => ({ x: 50, y: 50, title: 'Új pont', text: '', icon: '', href: '', color: '' }),
                            sub: [{ k: 'title', t: 'text', label: 'Cím' }, { k: 'text', t: 'textarea', label: 'Leírás' },
                                  { k: 'x', t: 'number', label: 'Vízszintes hely (0–100 %)' }, { k: 'y', t: 'number', label: 'Függőleges hely (0–100 %)' },
                                  { k: 'icon', t: 'icon', label: 'Ikon (Ikon jelölőnél)', none: true }, { k: 'href', t: 'text', label: 'Hivatkozás (nem kötelező)' }, { k: 'color', t: 'color', label: 'Pont színe', fallback: '#2f6fed' }] },
                          { k: 'marker', t: 'select', label: 'Jelölő', opts: [['pulse', 'Lüktető pont'], ['dot', 'Egyszerű pont'], ['number', 'Sorszám'], ['plus', 'Plusz jel'], ['icon', 'Ikon']] },
                          { k: 'trigger', t: 'select', label: 'Buborék megjelenése', opts: [['hover', 'Rámutatáskor'], ['click', 'Kattintásra'], ['always', 'Mindig látszik']] },
                          { k: 'place', t: 'select', label: 'Buborék helye', opts: [['auto', 'Automatikus (a pont helyéhez igazodik)'], ['top', 'Fölötte'], ['bottom', 'Alatta'], ['left', 'Balra'], ['right', 'Jobbra']] },
                          { k: 'size', t: 'select', label: 'Jelölő mérete', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']] },
                          { k: 'radius', t: 'range', label: 'Kép sarkának lekerekítése', min: 0, max: 40, unit: 'px', def: 12 },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Jelölők', fallback: '#2f6fed' }, { k: 'bg', t: 'color', label: 'Buborék háttere', fallback: '#ffffff' },
                          { k: 'fg', t: 'color', label: 'Buborék szövege', fallback: '#1d2330' }] },
    imgscroll: { label: 'Görgethető kép', icon: '⇕',
                 data: () => ({ image: '', alt: '', href: '', caption: '', hint: 'Vidd fölé az egeret', url: '', mode: 'hover', dir: 'v', frame: 'browser', height: 'm', align: 'center', speed: 6, radius: 12, shadow: true, bg: '', accent: '' }),
                 fields: [{ k: 'image', t: 'media', label: 'Kép (pl. egész oldalas képernyőkép)' }, { k: 'alt', t: 'text', label: 'Helyettesítő szöveg' },
                          { k: 'mode', t: 'select', label: 'Görgetés', re: true, opts: [['hover', 'Rámutatáskor végiggördül'], ['auto', 'Folyamatosan oda-vissza'], ['manual', 'A látogató görgeti']] },
                          { k: 'dir', t: 'select', label: 'Irány', opts: [['v', 'Függőleges (magas kép)'], ['h', 'Vízszintes (széles kép)']] },
                          { k: 'speed', t: 'range', label: 'Végiggördülés ideje', min: 1, max: 30, unit: ' mp', def: 6, when: (d) => d.mode !== 'manual' },
                          { k: 'hint', t: 'text', label: 'Tipp felirat', when: (d) => d.mode === 'hover' },
                          { k: 'frame', t: 'select', label: 'Keret', re: true, opts: [['browser', 'Böngészőablak'], ['laptop', 'Laptop'], ['phone', 'Telefon'], ['none', 'Nincs']] },
                          { k: 'url', t: 'text', label: 'Cím a böngésző sávjában', when: (d) => d.frame === 'browser' },
                          { k: 'height', t: 'select', label: 'Látható magasság', opts: [['s', 'Alacsony'], ['m', 'Közepes'], ['l', 'Magas'], ['xl', 'Nagyon magas']] },
                          { k: 'align', t: 'select', label: 'Igazítás', opts: [['center', 'Középre'], ['left', 'Balra'], ['right', 'Jobbra']] },
                          { k: 'href', t: 'text', label: 'Hivatkozás (nem kötelező)' }, { k: 'caption', t: 'text', label: 'Képaláírás' },
                          { k: 'radius', t: 'range', label: 'Sarok lekerekítése', min: 0, max: 40, unit: 'px', def: 12 }, { k: 'shadow', t: 'checkbox', label: 'Árnyék' },
                          { t: 'group', label: 'Színek' }, { k: 'bg', t: 'color', label: 'Keret színe', fallback: '#1d2330' }, { k: 'accent', t: 'color', label: 'Tipp felirat háttere', fallback: '#2f6fed' }] },
    chart:     { label: 'Grafikon', icon: '▥',
                 data: () => ({ type: 'bar', title: '', desc: '', labels: 'Jan, Feb, Már, Ápr, Máj, Jún', items: [{ name: 'Látogatók', values: '120, 180, 150, 220, 260, 240', color: '' }],
                   height: 'm', legend: true, legendPos: 'bottom', values: false, grid: true, animate: true, smooth: true, prefix: '', suffix: '', center: '', fg: '', line: '', bg: '' }),
                 fields: [{ k: 'type', t: 'select', label: 'Típus', re: true, opts: [['bar', 'Oszlop'], ['hbar', 'Vízszintes sáv'], ['line', 'Vonal'], ['area', 'Terület'], ['pie', 'Kör (torta)'], ['doughnut', 'Fánk']] },
                          { k: 'title', t: 'text', label: 'Cím' }, { k: 'desc', t: 'text', label: 'Alcím / forrás' },
                          { k: 'labels', t: 'textarea', label: 'Kategóriák (vesszővel elválasztva)', rows: 2 },
                          { t: 'note', text: 'Az értékeket vesszővel válaszd el (12, 18, 9). Tizedes törtnél pontosvesszővel (12,5; 18; 9,25). Kör és fánk diagramnál csak az első adatsor számít.' },
                          { k: 'items', t: 'items', label: 'Adatsorok (legfeljebb 8)', max: 8, title: 'name', add: () => ({ name: 'Új adatsor', values: '', color: '' }),
                            sub: [{ k: 'name', t: 'text', label: 'Név' }, { k: 'values', t: 'textarea', label: 'Értékek' }, { k: 'color', t: 'color', label: 'Szín (üresen: automatikus)', fallback: '#257de0' }] },
                          { k: 'prefix', t: 'text', label: 'Előtag (pl. €)' }, { k: 'suffix', t: 'text', label: 'Utótag (pl. % vagy  Ft)' },
                          { k: 'center', t: 'text', label: 'Szöveg a fánk közepén', when: (d) => d.type === 'doughnut' },
                          { k: 'height', t: 'select', label: 'Magasság', opts: [['s', 'Alacsony'], ['m', 'Közepes'], ['l', 'Magas']] },
                          { k: 'legend', t: 'checkbox', label: 'Jelmagyarázat (több adatsornál, körnél)' },
                          { k: 'legendPos', t: 'select', label: 'Jelmagyarázat helye', opts: [['bottom', 'Alul'], ['top', 'Fölül'], ['right', 'Jobbra']], when: (d) => d.legend },
                          { k: 'values', t: 'checkbox', label: 'Értékek kiírása' }, { k: 'grid', t: 'checkbox', label: 'Rácsvonalak', when: (d) => !['pie', 'doughnut'].includes(d.type) },
                          { k: 'smooth', t: 'checkbox', label: 'Lágy görbe', when: (d) => ['line', 'area'].includes(d.type) },
                          { k: 'animate', t: 'checkbox', label: 'Felépülő animáció, amikor láthatóvá válik' },
                          { t: 'group', label: 'Színek' }, { k: 'fg', t: 'color', label: 'Feliratok', fallback: '#4a5263' }, { k: 'line', t: 'color', label: 'Rácsvonalak', fallback: '#e3e6ee' },
                          { k: 'bg', t: 'color', label: 'Háttér', fallback: '#ffffff' }] },
    flipcarousel: { label: '3D körhinta', icon: '◫',
                 data: () => ({ items: [], style: 'coverflow', ratio: 'portrait', size: 'm', captions: 'active', arrows: true, dots: true, autoplay: false, interval: 4, loop: true, reflect: false, start: 1, label: '', radius: 14, accent: '', bg: '', fg: '' }),
                 fields: [{ k: 'items', t: 'items', label: 'Képek (legfeljebb 16)', max: 16, title: 'title', add: () => ({ image: '', title: '', text: '', href: '' }),
                            sub: [{ k: 'image', t: 'media', label: 'Kép' }, { k: 'title', t: 'text', label: 'Cím' }, { k: 'text', t: 'textarea', label: 'Szöveg' }, { k: 'href', t: 'text', label: 'Hivatkozás' }] },
                          { k: 'style', t: 'select', label: 'Stílus', opts: [['coverflow', 'Térbeli (oldalt elforduló képek)'], ['stack', 'Legyező (egymásra rakott kártyák)'], ['flat', 'Sík, a középső kiemelve']] },
                          { k: 'ratio', t: 'select', label: 'Képarány', opts: [['portrait', 'Álló'], ['square', 'Négyzet'], ['landscape', 'Fekvő']] },
                          { k: 'size', t: 'select', label: 'Méret', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy']] },
                          { k: 'captions', t: 'select', label: 'Feliratok', opts: [['active', 'Csak a középső képen'], ['all', 'Minden képen'], ['none', 'Nincsenek']] },
                          { k: 'arrows', t: 'checkbox', label: 'Nyilak' }, { k: 'dots', t: 'checkbox', label: 'Pöttyök' }, { k: 'loop', t: 'checkbox', label: 'Körbeforog (az utolsó után az első)' },
                          { k: 'reflect', t: 'checkbox', label: 'Tükröződés a képek alatt' },
                          { k: 'autoplay', t: 'checkbox', label: 'Automatikus lapozás' }, { k: 'interval', t: 'range', label: 'Lapozás ideje', min: 2, max: 20, unit: ' mp', def: 4, when: (d) => d.autoplay },
                          { k: 'start', t: 'text', label: 'Kezdő kép sorszáma', num: true },
                          { k: 'radius', t: 'range', label: 'Sarok lekerekítése', min: 0, max: 40, unit: 'px', def: 14 },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Nyilak, aktív pötty', fallback: '#2f6fed' }, { k: 'bg', t: 'color', label: 'Felirat háttere', fallback: '#0b0d12' },
                          { k: 'fg', t: 'color', label: 'Felirat szövege', fallback: '#ffffff' }] },
    svgdraw:   { label: 'Rajzolódó SVG', icon: '✎',
                 data: () => ({ source: 'icon', icon: 'rocket', code: '', viewBox: '', trigger: 'view', duration: 3, width: 3, size: 220, align: 'center', fillAfter: false, stagger: true, title: '', caption: '', stroke: '', stroke2: '', fill: '' }),
                 fields: [{ k: 'source', t: 'select', label: 'Rajz', re: true, opts: [['icon', 'Ikon a beépített készletből'], ['code', 'Saját SVG (kód vagy útvonal beillesztése)']] },
                          { k: 'icon', t: 'icon', label: 'Ikon', when: (d) => d.source === 'icon' },
                          { k: 'code', t: 'textarea', label: 'SVG-kód vagy útvonal (d)', rows: 6, mono: true, ph: '<svg viewBox="0 0 100 100">…</svg>', when: (d) => d.source === 'code' },
                          { k: 'viewBox', t: 'text', label: 'Nézőmező, ha csak útvonalat adsz meg (pl. 0 0 100 100)', when: (d) => d.source === 'code' },
                          { t: 'note', text: 'Biztonsági okból csak az alakzatok (útvonal, vonal, kör, téglalap, sokszög) maradnak meg; a színeket, stílusokat és szkripteket eldobjuk. Vonalas (körvonalas) rajzzal mutat a legjobban.', when: (d) => d.source === 'code' },
                          { k: 'trigger', t: 'select', label: 'Mikor rajzolódik ki?', opts: [['view', 'Amikor láthatóvá válik'], ['hover', 'Rámutatáskor'], ['scroll', 'Görgetéssel együtt'], ['loop', 'Folyamatosan ismétlődve']] },
                          { k: 'duration', t: 'range', label: 'Rajzolás ideje', min: 1, max: 20, unit: ' mp', def: 3 },
                          { k: 'stagger', t: 'checkbox', label: 'Részek egymás után' }, { k: 'fillAfter', t: 'checkbox', label: 'Kitöltés a rajzolás végén' },
                          { k: 'size', t: 'range', label: 'Méret', min: 40, max: 1200, step: 10, unit: 'px', def: 220 },
                          { k: 'width', t: 'range', label: 'Vonalvastagság', min: 1, max: 30, unit: 'px', def: 2 },
                          { k: 'align', t: 'select', label: 'Igazítás', opts: [['center', 'Középre'], ['left', 'Balra'], ['right', 'Jobbra']] },
                          { k: 'title', t: 'text', label: 'Megnevezés a felolvasóknak' }, { k: 'caption', t: 'text', label: 'Felirat alatta' },
                          { t: 'group', label: 'Színek' }, { k: 'stroke', t: 'color', label: 'Vonal', fallback: '#2f6fed' }, { k: 'stroke2', t: 'color', label: 'Vonal átmenet vége (nem kötelező)', fallback: '#7c3aed' },
                          { k: 'fill', t: 'color', label: 'Kitöltés', fallback: '#2f6fed33' }] },
    fbfeed:    { label: 'Facebook feed', icon: 'f',
                 data: () => ({ source: (CONTENT_CFG.fbPages || []).length ? 'api' : 'embed', url: '', tabs: 'timeline', width: 500, height: 600, align: 'center', smallHeader: false, hideCover: false, facepile: true,
                   page: '', layout: 'cards', columns: '3', count: 6, textLength: 220, showHeader: true, showImage: true, showText: true, showDate: true, showStats: true, showLink: true, onlyWithImage: false, accent: '', bg: '', fg: '' }),
                 fields: [{ k: 'source', t: 'select', label: 'Megjelenítés módja', re: true, opts: [['embed', 'Egyszerű: csak az oldal linkje (Facebook saját dobozával)'], ['api', 'Saját dizájn (kapcsolt oldal, Beállítások → Facebook)']] },
                          { k: 'url', t: 'text', label: 'Facebook-oldal linkje (pl. https://www.facebook.com/oldalneved)', when: (d) => d.source === 'embed' },
                          { k: 'tabs', t: 'select', label: 'Mit mutasson?', opts: [['timeline', 'Bejegyzések'], ['events', 'Események'], ['timeline,events', 'Bejegyzések és események (fülekkel)']], when: (d) => d.source === 'embed' },
                          { k: 'width', t: 'select', label: 'Legnagyobb szélesség', num: true, opts: [[500, '500 px (a Facebook maximuma)'], [400, '400 px'], [340, '340 px'], [280, '280 px (oldalsáv)']], when: (d) => d.source === 'embed' },
                          { k: 'height', t: 'select', label: 'Magasság', num: true, opts: [400, 500, 600, 700, 800, 1000, 1200].map((n) => [n, `${n} px`]), when: (d) => d.source === 'embed' },
                          { k: 'align', t: 'select', label: 'Igazítás', opts: [['center', 'Középre'], ['left', 'Balra'], ['right', 'Jobbra']], when: (d) => d.source === 'embed' },
                          { k: 'smallHeader', t: 'checkbox', label: 'Kis fejléc', when: (d) => d.source === 'embed' }, { k: 'hideCover', t: 'checkbox', label: 'Borítókép elrejtése', when: (d) => d.source === 'embed' },
                          { k: 'facepile', t: 'checkbox', label: 'Követő ismerősök arcképei', when: (d) => d.source === 'embed' },
                          { k: 'page', t: 'select', label: 'Oldal', when: (d) => d.source !== 'embed', opts: (CONTENT_CFG.fbPages || []).length ? [['', 'Az első kapcsolt oldal'], ...CONTENT_CFG.fbPages] : [['', 'Még nincs kapcsolt oldal (Beállítások → Facebook)']] },
                          { k: 'layout', t: 'select', label: 'Elrendezés', opts: [['cards', 'Kártyák rácsban'], ['masonry', 'Kőfal (változó magasság)'], ['list', 'Lista, kép balra'], ['compact', 'Tömör (oldalsávba)']], re: true, when: (d) => d.source !== 'embed' },
                          { k: 'columns', t: 'select', label: 'Oszlopok', opts: [['1', '1'], ['2', '2'], ['3', '3'], ['4', '4']], when: (d) => d.source !== 'embed' && ['cards', 'masonry'].includes(d.layout) },
                          { k: 'count', t: 'select', label: 'Bejegyzések száma', num: true, opts: [1, 2, 3, 4, 5, 6, 8, 9, 10, 12, 15, 20, 30].map((n) => [n, `${n} db`]), when: (d) => d.source !== 'embed' },
                          { k: 'textLength', t: 'select', label: 'Szöveg hossza', num: true, opts: [[100, 'Rövid (100 karakter)'], [220, 'Közepes (220)'], [500, 'Hosszú (500)'], [0, 'Teljes szöveg']], when: (d) => d.source !== 'embed' },
                          { k: 'showHeader', t: 'checkbox', label: 'Fejléc: oldal neve, képe, Követés gomb', when: (d) => d.source !== 'embed' }, { k: 'showImage', t: 'checkbox', label: 'Képek', when: (d) => d.source !== 'embed' },
                          { k: 'showText', t: 'checkbox', label: 'Szöveg', when: (d) => d.source !== 'embed' }, { k: 'showDate', t: 'checkbox', label: 'Dátum', when: (d) => d.source !== 'embed' },
                          { k: 'showStats', t: 'checkbox', label: 'Reakciók, hozzászólások száma', when: (d) => d.source !== 'embed' }, { k: 'showLink', t: 'checkbox', label: '„Megnézem a Facebookon” hivatkozás', when: (d) => d.source !== 'embed' },
                          { k: 'onlyWithImage', t: 'checkbox', label: 'Csak a képes bejegyzések', when: (d) => d.source !== 'embed' },
                          { t: 'group', label: 'Színek', when: (d) => d.source !== 'embed' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#1877f2', when: (d) => d.source !== 'embed' }, { k: 'bg', t: 'color', label: 'Kártya háttere', fallback: '#ffffff', when: (d) => d.source !== 'embed' }, { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330', when: (d) => d.source !== 'embed' }] },
    calendar:  { label: 'Eseménynaptár', icon: '▦',
                 data: () => ({ view: 'month', category: '', count: 6, when: 'upcoming', weekStart: 'mon', showLocation: true, showDesc: false, addToCal: true, empty: '', filter: false, allLabel: 'Mind', more: '', accent: '', bg: '', fg: '' }),
                 fields: [{ k: 'view', t: 'select', label: 'Nézet', opts: [['month', 'Havi naptár (lapozható)'], ['list', 'Lista hónapok szerint'], ['agenda', 'Napirend (dátum, időpont, helyszín)'], ['cards', 'Kártyák (képpel)']], re: true },
                          { k: 'filter', t: 'checkbox', label: 'Szűrőgombok a kategóriák szerint', re: true, when: (d) => d.view !== 'month' },
                          { k: 'allLabel', t: 'text', label: 'Az „összes” gomb felirata', when: (d) => d.view !== 'month' && d.filter },
                          { k: 'more', t: 'text', label: '„Részletek” link felirata (ha az eseménynek van saját oldala)', when: (d) => d.view !== 'month' },
                          { k: 'category', t: 'select', label: 'Kategória', opts: [['', 'Minden esemény'], ...(CONTENT_CFG.eventCategories || []).map((c) => [c, c])] },
                          { k: 'when', t: 'select', label: 'Melyek?', opts: [['upcoming', 'Közelgő események'], ['past', 'Elmúlt események (a legutóbbi elöl)']], when: (d) => d.view !== 'month' },
                          { k: 'count', t: 'select', label: 'Darabszám', num: true, opts: [3, 4, 5, 6, 8, 10, 12, 16, 20, 30, 50].map((n) => [n, `${n} db`]), when: (d) => d.view !== 'month' },
                          { k: 'weekStart', t: 'select', label: 'A hét első napja', opts: [['mon', 'Hétfő'], ['sun', 'Vasárnap']], when: (d) => d.view === 'month' },
                          { k: 'showLocation', t: 'checkbox', label: 'Helyszín' }, { k: 'showDesc', t: 'checkbox', label: 'Leírás (listában, kártyán)', when: (d) => d.view !== 'month' },
                          { k: 'addToCal', t: 'checkbox', label: '„Naptárba” hivatkozások (.ics, Google Naptár)' },
                          { k: 'empty', t: 'text', label: 'Szöveg, ha nincs esemény (üresen: semmi sem látszik)', when: (d) => d.view !== 'month' },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed' }, { k: 'bg', t: 'color', label: 'Háttér', fallback: '#ffffff' }, { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330' }] },
    timeline:  { label: 'Idővonal', icon: '┆',
                 data: () => ({ mode: 'posts', category: 0, source: 'post', count: 6, order: 'newest',
                   items: [{ date: '2019', title: 'Az alapítás', text: 'Két emberrel, egy garázsban.', icon: 'rocket', image: '', href: '' }, { date: '2022', title: 'Első nagy ügyfél', text: 'Országos webshop indult.', icon: 'trophy', image: '', href: '' }, { date: '2026', title: 'Saját tartalomkezelő', text: 'Elkészült a FlowCMS.', icon: 'heart', image: '', href: '' }],
                   layout: 'alternate', marker: 'dot', showImage: true, showText: true, accent: '', line: '', bg: '' }),
                 fields: [{ k: 'mode', t: 'select', label: 'Honnan?', opts: [['posts', 'Bejegyzésekből (magától frissül)'], ['manual', 'Saját események']], re: true },
                          { k: 'category', t: 'select', label: 'Kategória', num: true, opts: [[0, 'Minden kategória'], ...CONTENT_CFG.categories], when: (d) => d.mode !== 'manual' },
                          { k: 'source', t: 'select', label: 'Mit mutasson?', opts: [['post', 'Bejegyzéseket'], ['page', 'Oldalakat'], ['any', 'Oldalakat és bejegyzéseket']], when: (d) => d.mode !== 'manual' },
                          { k: 'count', t: 'select', label: 'Darabszám', num: true, opts: [3, 4, 5, 6, 8, 10, 12, 16, 20, 24].map((n) => [n, `${n} db`]), when: (d) => d.mode !== 'manual' },
                          { k: 'order', t: 'select', label: 'Sorrend', opts: [['newest', 'Legújabb elöl'], ['oldest', 'Legrégebbi elöl'], ['title', 'Cím szerint (A–Z)'], ['updated', 'Legutóbb módosított elöl']], when: (d) => d.mode !== 'manual' },
                          { k: 'items', t: 'items', label: 'Események', max: 40, add: () => ({ date: '', title: 'Új esemény', text: '', icon: 'star', image: '', href: '' }), title: 'title', when: (d) => d.mode === 'manual',
                            sub: [{ k: 'date', t: 'text', label: 'Dátum / időszak (szabad szöveg)' }, { k: 'title', t: 'text', label: 'Cím' }, { k: 'text', t: 'textarea', label: 'Leírás (formázható)', rows: 3 },
                                  { k: 'icon', t: 'icon', label: 'Ikon (ha a jelölő ikon)' }, { k: 'image', t: 'media', label: 'Kép (nem kötelező)' }, { k: 'href', t: 'text', label: 'Hivatkozás (nem kötelező)' }] },
                          { k: 'layout', t: 'select', label: 'Elrendezés', opts: [['alternate', 'Váltakozva két oldalon'], ['left', 'Egy oldalon']] },
                          { k: 'marker', t: 'select', label: 'Jelölő a vonalon', opts: [['dot', 'Pont'], ['icon', 'Ikon'], ['date', 'Pont, a dátum a másik oldalon']] },
                          { k: 'showImage', t: 'checkbox', label: 'Képek' }, { k: 'showText', t: 'checkbox', label: 'Leírás / kivonat' },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed' }, { k: 'line', t: 'color', label: 'Vonal', fallback: '#d8dce6' }, { k: 'bg', t: 'color', label: 'Kártya háttere', fallback: '#ffffff' }] },
    ticker:    { label: 'Hírszalag', icon: '⇆',
                 data: () => ({ mode: 'posts', category: 0, source: 'post', count: 8, order: 'newest', items: [{ text: 'Új szolgáltatás indult', href: '' }, { text: 'Nyitvatartás az ünnepek alatt', href: '' }],
                   label: 'Friss', animation: 'scroll', speed: 'normal', style: 'bar', showDate: false, accent: '', bg: '', fg: '' }),
                 fields: [{ k: 'mode', t: 'select', label: 'Honnan?', opts: [['posts', 'Legújabb bejegyzések címei'], ['manual', 'Saját szövegek']], re: true },
                          { k: 'category', t: 'select', label: 'Kategória', num: true, opts: [[0, 'Minden kategória'], ...CONTENT_CFG.categories], when: (d) => d.mode !== 'manual' },
                          { k: 'source', t: 'select', label: 'Mit mutasson?', opts: [['post', 'Bejegyzéseket'], ['page', 'Oldalakat'], ['any', 'Oldalakat és bejegyzéseket']], when: (d) => d.mode !== 'manual' },
                          { k: 'count', t: 'select', label: 'Darabszám', num: true, opts: [3, 4, 5, 6, 8, 10, 12, 16, 20].map((n) => [n, `${n} db`]), when: (d) => d.mode !== 'manual' },
                          { k: 'showDate', t: 'checkbox', label: 'Dátum a cím előtt', when: (d) => d.mode !== 'manual' },
                          { k: 'items', t: 'items', label: 'Hírek', max: 30, add: () => ({ text: 'Új hír', href: '' }), title: 'text', when: (d) => d.mode === 'manual',
                            sub: [{ k: 'text', t: 'text', label: 'Szöveg' }, { k: 'href', t: 'text', label: 'Hivatkozás (nem kötelező)' }] },
                          { k: 'label', t: 'text', label: 'Címke az elején (üresen: nincs)' },
                          { k: 'animation', t: 'select', label: 'Mozgás', opts: [['scroll', 'Folyamatos görgetés'], ['fade', 'Egyenként, áttűnéssel'], ['slide', 'Egyenként, felcsúszva']] },
                          { k: 'speed', t: 'select', label: 'Sebesség', opts: [['slow', 'Lassú'], ['normal', 'Közepes'], ['fast', 'Gyors']] },
                          { k: 'style', t: 'select', label: 'Stílus', opts: [['bar', 'Sáv'], ['pill', 'Kapszula'], ['minimal', 'Egyszerű']] },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Címke színe', fallback: '#e03131' }, { k: 'bg', t: 'color', label: 'Háttér', fallback: '#f3f4f8' }, { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330' }] },
    breadcrumbs: { label: 'Morzsamenü', icon: '›',
                 data: () => ({ showHome: true, homeLabel: 'Kezdőlap', sep: 'chevron', style: 'plain', align: 'left', color: '', accent: '' }),
                 fields: [{ k: 'showHome', t: 'checkbox', label: 'Kezdőlap az elején' }, { k: 'homeLabel', t: 'text', label: 'A kezdőlap felirata' },
                          { k: 'sep', t: 'select', label: 'Elválasztó', opts: [['chevron', '›'], ['slash', '/'], ['arrow', '→'], ['dot', '•']] },
                          { k: 'style', t: 'select', label: 'Stílus', opts: [['plain', 'Egyszerű'], ['pills', 'Kapszulák'], ['bar', 'Sávban']] },
                          { k: 'align', t: 'select', label: 'Igazítás', opts: [['left', 'Balra'], ['center', 'Középre'], ['right', 'Jobbra']] },
                          { t: 'group', label: 'Színek' }, { k: 'color', t: 'color', label: 'Szöveg', fallback: '#1d2330' }, { k: 'accent', t: 'color', label: 'Kiemelés', fallback: '#2f6fed' }] },
    login:     { label: 'Belépés', icon: '⎆',
                 data: () => ({ title: 'Belépés', button: 'Belépés', regUrl: '', redirect: '', style: 'default', labels: 'top', size: 'm', btnAlign: 'full', card: true, accent: '', bg: '', fg: '', fieldBg: '' }),
                 fields: [{ k: 'title', t: 'text', label: 'Cím (üresen: nincs)' }, { k: 'button', t: 'text', label: 'Gomb felirata' },
                          { k: 'regUrl', t: 'text', label: 'Regisztrációs oldal címe (pl. /regisztracio) – link a gomb alatt' },
                          { k: 'redirect', t: 'text', label: 'Belépés után ide (üresen: Beállítások → Regisztráció szerint)' },
                          { k: 'style', t: 'select', label: 'Mezők stílusa', opts: [['default', 'Keretes'], ['filled', 'Kitöltött'], ['underline', 'Aláhúzott'], ['rounded', 'Kerekített'], ['minimal', 'Egyszerű']] },
                          { k: 'labels', t: 'select', label: 'Feliratok', opts: [['top', 'A mező fölött'], ['left', 'A mező mellett'], ['inside', 'A mezőben (helykitöltő)']] },
                          { k: 'size', t: 'select', label: 'Méret', opts: [['m', 'Közepes'], ['s', 'Kicsi'], ['l', 'Nagy']] },
                          { k: 'btnAlign', t: 'select', label: 'Gomb', opts: [['left', 'Balra'], ['center', 'Középre'], ['right', 'Jobbra'], ['full', 'Teljes szélesség']] },
                          { k: 'card', t: 'checkbox', label: 'Kártyán (háttérrel, árnyékkal)' },
                          { t: 'group', label: 'Színek' },
                          { k: 'accent', t: 'color', label: 'Kiemelő szín (gomb, fókusz)', fallback: '#2f6fed' },
                          { k: 'bg', t: 'color', label: 'Kártya háttere', fallback: '#ffffff' },
                          { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1b1f2a' },
                          { k: 'fieldBg', t: 'color', label: 'Mezők háttere', fallback: '#ffffff' }] },
    register:  { label: 'Regisztráció', icon: '⊕',
                 data: () => ({ title: 'Regisztráció', button: 'Regisztráció', loginUrl: '', style: 'default', labels: 'top', size: 'm', btnAlign: 'full', card: true, accent: '', bg: '', fg: '', fieldBg: '' }),
                 fields: [{ k: 'title', t: 'text', label: 'Cím (üresen: nincs)' }, { k: 'button', t: 'text', label: 'Gomb felirata' },
                          { k: 'loginUrl', t: 'text', label: 'Belépés oldal címe (pl. /belepes) – link a gomb alatt' },
                          { k: 'style', t: 'select', label: 'Mezők stílusa', opts: [['default', 'Keretes'], ['filled', 'Kitöltött'], ['underline', 'Aláhúzott'], ['rounded', 'Kerekített'], ['minimal', 'Egyszerű']] },
                          { k: 'labels', t: 'select', label: 'Feliratok', opts: [['top', 'A mező fölött'], ['left', 'A mező mellett'], ['inside', 'A mezőben (helykitöltő)']] },
                          { k: 'size', t: 'select', label: 'Méret', opts: [['m', 'Közepes'], ['s', 'Kicsi'], ['l', 'Nagy']] },
                          { k: 'btnAlign', t: 'select', label: 'Gomb', opts: [['left', 'Balra'], ['center', 'Középre'], ['right', 'Jobbra'], ['full', 'Teljes szélesség']] },
                          { k: 'card', t: 'checkbox', label: 'Kártyán (háttérrel, árnyékkal)' },
                          { t: 'group', label: 'Színek' },
                          { k: 'accent', t: 'color', label: 'Kiemelő szín (gomb, fókusz)', fallback: '#2f6fed' },
                          { k: 'bg', t: 'color', label: 'Kártya háttere', fallback: '#ffffff' },
                          { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1b1f2a' },
                          { k: 'fieldBg', t: 'color', label: 'Mezők háttere', fallback: '#ffffff' }] },
    booking:   { label: 'Időpontfoglalás', icon: '◷',
                 data: () => ({ view: 'wizard', services: '', staff: '', style: 'card', title: '', weekStart: 'mon', empty: '', accent: '', bg: '', fg: '' }),
                 fields: [{ k: 'view', t: 'select', label: 'Nézet', opts: [['wizard', 'Varázsló (lépésenként)'], ['calendar', 'Naptár (napra kattintva az időpontok)']], re: true },
                          { k: 'services', t: 'select', label: 'Szolgáltatások', opts: [['', 'Az összes aktív szolgáltatás'], ...(CONTENT_CFG.bookingServices || []).map(([id, n]) => [String(id), 'Csak: ' + n])], re: true },
                          { k: 'staff', t: 'select', label: 'Munkatársak neve', opts: [['', 'A szolgáltatás beállítása szerint'], ['show', 'Látszik, választható'], ['hide', 'Rejtett (a rendszer választ)']], re: true },
                          { k: 'title', t: 'text', label: 'Cím a foglaló fölött (nem kötelező)' },
                          { k: 'style', t: 'select', label: 'Stílus', opts: [['card', 'Kártya'], ['flat', 'Egyszerű'], ['dark', 'Sötét']], re: true },
                          { k: 'weekStart', t: 'select', label: 'A hét első napja', opts: [['mon', 'Hétfő'], ['sun', 'Vasárnap']] },
                          { k: 'empty', t: 'text', label: 'Szöveg, ha nincs foglalható szolgáltatás' },
                          { t: 'group', label: 'Színek' }, { k: 'accent', t: 'color', label: 'Kiemelő szín', fallback: '#2f6fed', re: true }, { k: 'bg', t: 'color', label: 'Háttér', fallback: '#ffffff', re: true }, { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330', re: true },
                          { t: 'note', text: 'A szolgáltatásokat, munkatársakat és a munkarendet az Admin → Foglalások menüben állítod be. Egy szolgáltatásnál a szolgáltatásválasztó, egy munkatársnál vagy rejtett neveknél a munkatárs-választó lépés kimarad. A szerkesztőben a foglalás nem küldhető el.' }] },
    form:      { label: 'Űrlap', icon: '✉',
                 data: () => ({ form: (CONTENT_CFG.forms || [])[0]?.[0] || 0, style: 'default', labels: 'top', size: 'm', btnAlign: 'left', card: false, accent: '', bg: '', fg: '', fieldBg: '' }),
                 fields: [{ k: 'form', t: 'select', label: 'Melyik űrlap?', num: true, opts: (CONTENT_CFG.forms || []).length ? CONTENT_CFG.forms : [[0, '– Még nincs űrlap (Admin → Tartalom → Űrlapok) –']] },
                          { k: 'style', t: 'select', label: 'Mezők stílusa', opts: [['default', 'Keretes'], ['filled', 'Kitöltött'], ['underline', 'Aláhúzott'], ['rounded', 'Kerekített'], ['minimal', 'Egyszerű']] },
                          { k: 'labels', t: 'select', label: 'Feliratok', opts: [['top', 'A mező fölött'], ['left', 'A mező mellett'], ['inside', 'A mezőben (helykitöltő)']] },
                          { k: 'size', t: 'select', label: 'Méret', opts: [['m', 'Közepes'], ['s', 'Kicsi'], ['l', 'Nagy']] },
                          { k: 'btnAlign', t: 'select', label: 'Küldés gomb', opts: [['left', 'Balra'], ['center', 'Középre'], ['right', 'Jobbra'], ['full', 'Teljes szélesség']] },
                          { k: 'card', t: 'checkbox', label: 'Kártyán (háttérrel, árnyékkal)' },
                          { t: 'group', label: 'Színek' },
                          { k: 'accent', t: 'color', label: 'Kiemelő szín (gomb, fókusz)', fallback: '#2f6fed' },
                          { k: 'bg', t: 'color', label: 'Kártya háttere', fallback: '#ffffff' },
                          { k: 'fg', t: 'color', label: 'Szöveg', fallback: '#1d2330' },
                          { k: 'fieldBg', t: 'color', label: 'Mezők háttere', fallback: '#ffffff' }] },
    divider:   { label: 'Elválasztó', icon: '―',
                 data: () => ({ line: 'solid', weight: 1, width: 100, align: 'center', round: false, color: '', color2: '', shadow: 'none', shColor: '', space: 'm',
                   content: 'none', text: '', icon: '', pos: 'center', fg: '', size: 'm' }),
                 fields: [{ k: 'line', t: 'select', label: 'Vonal', re: true, opts: [['solid', 'Folytonos'], ['dashed', 'Szaggatott'], ['dotted', 'Pontozott'], ['double', 'Dupla'],
                            ['gradient', 'Színátmenetes'], ['fade', 'Két végén elhalványuló'], ['wave', 'Hullámos'], ['zigzag', 'Cikcakk'], ['stripes', 'Ferde csíkos']] },
                          { k: 'weight', t: 'range', label: 'Vastagság', min: 1, max: 24, unit: ' px', def: 1 },
                          { k: 'width', t: 'range', label: 'Szélesség', min: 5, max: 100, unit: '%', def: 100 },
                          { k: 'align', t: 'select', label: 'Igazítás', opts: [['center', 'Középre'], ['left', 'Balra'], ['right', 'Jobbra']], when: (d) => Number(d.width) < 100 },
                          { k: 'round', t: 'checkbox', label: 'Lekerekített végek', when: (d) => ['solid', 'gradient', 'fade'].includes(d.line) },
                          { k: 'space', t: 'select', label: 'Térköz fent és lent', opts: [['none', 'Nincs'], ['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy'], ['xl', 'Nagyon nagy']] },
                          { t: 'group', label: 'Színek és árnyék' },
                          { k: 'color', t: 'color', label: 'Vonal színe', fallback: '#e4e7ec' },
                          { k: 'color2', t: 'color', label: 'Második szín (színátmenet vége)', fallback: '#7c3aed', when: (d) => d.line === 'gradient' },
                          { k: 'shadow', t: 'select', label: 'Árnyék', re: true, opts: [['none', 'Nincs'], ['s', 'Finom'], ['m', 'Közepes'], ['l', 'Erős'], ['glow', 'Ragyogás']] },
                          { k: 'shColor', t: 'color', label: 'Árnyék színe', fallback: '#1d2330', when: (d) => d.shadow !== 'none' },
                          { t: 'group', label: 'Középen' },
                          { k: 'content', t: 'select', label: 'Tartalom a vonalon', re: true, opts: [['none', 'Semmi'], ['text', 'Szöveg'], ['icon', 'Ikon']] },
                          { k: 'text', t: 'text', label: 'Szöveg', when: (d) => d.content === 'text' },
                          { k: 'icon', t: 'icon', label: 'Ikon', when: (d) => d.content === 'icon' },
                          { k: 'pos', t: 'select', label: 'Helye', opts: [['center', 'Középen'], ['left', 'Balra'], ['right', 'Jobbra']], when: (d) => d.content !== 'none' },
                          { k: 'size', t: 'select', label: 'Méret', opts: [['m', 'Közepes'], ['s', 'Kicsi'], ['l', 'Nagy']], when: (d) => d.content !== 'none' },
                          { k: 'fg', t: 'color', label: 'Szöveg / ikon színe', fallback: '#5b6475', when: (d) => d.content !== 'none' }] },
    themeheader: { label: 'Téma fejléc', icon: '▔',
                 data: () => ({ layout: '', menu: -1, logo: '', logoText: '', noName: false, tagline: '', phone: '', email: '', hours: '', btn: '', btnUrl: '', search: 'show' }),
                 fields: [{ t: 'note', text: 'A kiválasztott téma fejléce. A színek, a betűk és a menü stílusa a témából jön (Megjelenés → Témák → Szerkesztés); az üres mezők helyén a Témák oldalon megadott alapadatok jelennek meg.' },
                          { k: 'layout', t: 'select', label: 'Elrendezés', re: true, opts: [['', 'A téma szerint'], ['classic', 'Klasszikus: logó balra, menü jobbra'], ['cta', 'Gombbal: menü és kiemelt gomb'], ['center', 'Középre zárt: logó középen, alatta menü'],
                            ['topbar', 'Felső sávval: elérhetőségek fent'], ['news', 'Hírportál: dátumsáv, nagy logó, menüsáv'], ['split', 'Középső menüvel, kereső ikonnal']] },
                          { k: 'menu', t: 'select', label: 'Menü', num: true, opts: [...(MENU_CFG.menus.length ? MENU_CFG.menus : [[-1, 'A fejléc helyre állított menü']]), [0, '– Nincs menü –']] },
                          { t: 'group', label: 'Logó' },
                          { k: 'logo', t: 'media', label: 'Logó képe (üres: a név betűkkel)' },
                          { k: 'logoText', t: 'text', label: 'Név', ph: MENU_CFG.siteName || '' },
                          { k: 'noName', t: 'checkbox', label: 'Csak a kép (név nélkül)', when: (d) => !!d.logo },
                          { t: 'group', label: 'Elérhetőségek és szlogen' },
                          { k: 'tagline', t: 'text', label: 'Szlogen', ph: CONTENT_CFG.themeInfo?.tagline || '' },
                          { k: 'phone', t: 'text', label: 'Telefon', ph: CONTENT_CFG.themeInfo?.phone || '' },
                          { k: 'email', t: 'text', label: 'E-mail', ph: CONTENT_CFG.themeInfo?.email || '' },
                          { k: 'hours', t: 'text', label: 'Nyitvatartás', ph: CONTENT_CFG.themeInfo?.hours || '' },
                          { t: 'group', label: 'Gomb' },
                          { k: 'btn', t: 'text', label: 'Gomb felirata (gombos, felső sávos, középső menüs elrendezésben)', ph: CONTENT_CFG.themeInfo?.btn || 'pl. Ajánlatkérés' },
                          { k: 'btnUrl', t: 'text', label: 'Gomb hivatkozása', ph: CONTENT_CFG.themeInfo?.btnUrl || '/kapcsolat' },
                          { k: 'search', t: 'select', label: 'Kereső ikon (középső menüs elrendezés)', opts: [['show', 'Látszik'], ['hide', 'Rejtve']] }] },
    themefooter: { label: 'Téma lábléc', icon: '▁',
                 data: () => ({ layout: '', menu: -2, menu2: -1, logo: '', logoText: '', noName: false, about: '', tagline: '', phone: '', email: '', address: '', hours: '', btn: '', btnUrl: '', ctaTitle: '', copy: '' }),
                 fields: [{ t: 'note', text: 'A kiválasztott téma lábléce. A színek és a stílus a témából jönnek; az üres mezők helyén a Témák oldalon megadott alapadatok jelennek meg.' },
                          { k: 'layout', t: 'select', label: 'Elrendezés', re: true, opts: [['', 'A téma szerint'], ['simple', 'Egysoros: szerzői jog és menü'], ['center', 'Középre zárt: logó, bemutatkozás, menü'],
                            ['columns', 'Oszlopos: bemutatkozás, oldalak, elérhetőség, nyitvatartás'], ['cta', 'Felhívással: sáv gombbal, alatta oszlopok']] },
                          { k: 'menu', t: 'select', label: 'Alsó menü', num: true, opts: [...(MENU_CFG.menus.length ? MENU_CFG.menus : [[-2, 'A lábléc helyre állított menü']]), [0, '– Nincs menü –']] },
                          { k: 'menu2', t: 'select', label: 'Az „Oldalak” oszlop menüje', num: true, when: (d) => ['columns', 'cta', ''].includes(d.layout), opts: [...(MENU_CFG.menus.length ? MENU_CFG.menus : [[-1, 'A fejléc helyre állított menü']]), [0, '– Nincs –']] },
                          { k: 'copy', t: 'text', label: 'Szerzői jog sora', ph: `© ${new Date().getFullYear()} ${MENU_CFG.siteName || ''}` },
                          { t: 'group', label: 'Logó és bemutatkozás' },
                          { k: 'logo', t: 'media', label: 'Logó képe (üres: a név betűkkel)' },
                          { k: 'logoText', t: 'text', label: 'Név', ph: MENU_CFG.siteName || '' },
                          { k: 'noName', t: 'checkbox', label: 'Csak a kép (név nélkül)', when: (d) => !!d.logo },
                          { k: 'about', t: 'textarea', label: 'Rövid bemutatkozás', ph: CONTENT_CFG.themeInfo?.about || '' },
                          { k: 'tagline', t: 'text', label: 'Szlogen', ph: CONTENT_CFG.themeInfo?.tagline || '' },
                          { t: 'group', label: 'Elérhetőségek' },
                          { k: 'address', t: 'text', label: 'Cím', ph: CONTENT_CFG.themeInfo?.address || '' },
                          { k: 'phone', t: 'text', label: 'Telefon', ph: CONTENT_CFG.themeInfo?.phone || '' },
                          { k: 'email', t: 'text', label: 'E-mail', ph: CONTENT_CFG.themeInfo?.email || '' },
                          { k: 'hours', t: 'text', label: 'Nyitvatartás', ph: CONTENT_CFG.themeInfo?.hours || '' },
                          { t: 'group', label: 'Felhívás (felhívásos elrendezés)' },
                          { k: 'ctaTitle', t: 'text', label: 'Felhívás címe', ph: CONTENT_CFG.themeInfo?.ctaTitle || 'Kérdése van? Keressen minket!' },
                          { k: 'btn', t: 'text', label: 'Gomb felirata', ph: CONTENT_CFG.themeInfo?.btn || 'pl. Kapcsolat' },
                          { k: 'btnUrl', t: 'text', label: 'Gomb hivatkozása', ph: CONTENT_CFG.themeInfo?.btnUrl || '/kapcsolat' }] },
    menu:      { label: 'Menü', icon: '☰', data: () => ({ menu: MENU_CFG.menus.length ? MENU_CFG.menus[0][0] : 0 }),
                 fields: [{ k: 'menu', t: 'select', label: 'Melyik menü', num: true,
                   opts: MENU_CFG.menus.length ? MENU_CFG.menus : [[0, '– Még nincs menü (Admin → Menük) –']] }] },
    spacer:    { label: 'Térköz', icon: '↕', data: () => ({ size: 'm' }),
                 fields: [{ k: 'size', t: 'select', label: 'Méret', opts: [['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy'], ['xl', 'Nagyon nagy']] }] },
  };
  const ANIM_FIELDS = [
    { k: 'anim', t: 'select', label: 'Animáció', opts: [['none', 'Nincs'], ['fade', 'Áttűnés'], ['slide-up', 'Beúszás alulról'], ['slide-down', 'Beúszás felülről'],
      ['slide-left', 'Beúszás jobbról'], ['slide-right', 'Beúszás balról'], ['zoom', 'Nagyítás'],
      ['reveal-left', 'Előtűnés jobbról balra'], ['reveal-right', 'Előtűnés balról jobbra'], ['reveal-up', 'Előtűnés alulról felfelé'], ['reveal-down', 'Előtűnés felülről lefelé'],
      ['reveal-corner', 'Előtűnés a jobb felső sarokból'], ['reveal-corner2', 'Előtűnés a bal alsó sarokból'], ['reveal-scale', 'Előtűnés nagyítva'],
      ['blinds-h', 'Redőny (vízszintes csíkok)'], ['blinds-v', 'Redőny (függőleges csíkok)']] },
    { k: 'animDur', t: 'select', label: 'Időtartam', num: true, opts: [[300, 'Gyors (0,3 mp)'], [600, 'Normál (0,6 mp)'], [1000, 'Lassú (1 mp)'], [1500, 'Nagyon lassú (1,5 mp)']] },
    { k: 'animDelay', t: 'select', label: 'Késleltetés', num: true, opts: [[0, 'Nincs'], [200, '0,2 mp'], [400, '0,4 mp'], [600, '0,6 mp'], [1000, '1 mp']] },
  ];
  const BOX_DEF = { bxW: 'auto', bxWv: '', bxWu: 'px', bxAlign: 'left', bxH: 'auto', bxHv: '', bxHu: 'px', bxVa: 'top', bxPos: 'static', bxAx: 'left', bxAy: 'top',
    bxX: '', bxXu: 'px', bxY: '', bxYu: 'px', bxPosM: false, bxZ: '', bxPt: '', bxPr: '', bxPb: '', bxPl: '', bxMt: '', bxMr: '', bxMb: '', bxMl: '',
    bxBw: '', bxBs: 'solid', bxBc: '', bxR: '', bxRu: 'px', bxSh: 'none', bxShc: '', bxBg: '', bxShX: '', bxShY: '', bxShB: '', bxShS: '', bxShO: '' };
  const COMMON = () => ({ anim: 'none', animDur: 600, animDelay: 0, show: 'always', pin: 'none', pinOffset: 24, pinMobile: false, anchor: '', ...BOX_DEF });
  // Elrendezés és stílus: ugyanaz, mint a szerveren a BlockRenderer::boxStyle()
  function boxStyle(d, type = '') {
    const cls = [], v = {};
    const n = (k) => (d[k] === '' || d[k] === null || d[k] === undefined || !Number.isFinite(Number(d[k])) ? null : Math.round(Number(d[k])));
    const pick = (k, ok) => (ok.includes(d[k]) ? d[k] : ok[0]);
    const w = pick('bxW', ['auto', 'box', 'full', 'fit']);
    if (w === 'full') cls.push('bx-w-full');
    else if (w === 'fit') cls.push('bx-fit', 'bx-al-' + pick('bxAlign', ['left', 'center', 'right']));
    else if (w === 'box') {
      if (n('bxWv') !== null) { cls.push('bx-w-box'); v['--bx-w'] = n('bxWv') + pick('bxWu', ['px', '%', 'vw']); }
      cls.push('bx-al-' + pick('bxAlign', ['left', 'center', 'right']));
    }
    const hm = pick('bxH', ['auto', 'min', 'fixed']);
    if (hm !== 'auto' && n('bxHv') !== null) {
      cls.push('bx-h-' + hm); v['--bx-h'] = n('bxHv') + pick('bxHu', ['px', 'vh']);
      const va = pick('bxVa', ['top', 'center', 'bottom', 'stretch']);
      if (va !== 'top') cls.push('bx-va-' + va);
    }
    const pos = pick('bxPos', ['static', 'rel', 'abs']);
    if (pos !== 'static') {
      cls.push('bx-pos-' + pos, 'bx-ax-' + pick('bxAx', ['left', 'right']), 'bx-ay-' + pick('bxAy', ['top', 'bottom']));
      if (d.bxPosM) cls.push('bx-pos-m');
      v['--bx-x'] = (n('bxX') ?? 0) + pick('bxXu', ['px', '%']);
      v['--bx-y'] = (n('bxY') ?? 0) + pick('bxYu', ['px', '%']);
    }
    if (n('bxZ') !== null) { cls.push('bx-z'); v['--bx-z'] = String(n('bxZ')); }
    for (const [kind, keys] of [['p', ['bxPt', 'bxPr', 'bxPb', 'bxPl']], ['m', ['bxMt', 'bxMr', 'bxMb', 'bxMl']]]) {
      let any = false;
      for (const k of keys) if (n(k) !== null) { any = true; v[`--bx-${kind}${k[3].toLowerCase()}`] = n(k) + 'px'; }
      if (any) cls.push(kind === 'p' ? 'bx-pad' : 'bx-mar');
    }
    if ((n('bxBw') ?? 0) > 0) { cls.push('bx-bd'); v['--bx-bw'] = n('bxBw') + 'px'; v['--bx-bs'] = pick('bxBs', ['solid', 'dashed', 'dotted', 'double']); }
    if (n('bxR') !== null) { cls.push('bx-r'); v['--bx-r'] = n('bxR') + pick('bxRu', ['px', '%']); }
    const sh = pick('bxSh', ['none', 's', 'm', 'l', 'xl', 'inner', 'glow', 'custom']);
    if (sh !== 'none') cls.push('bx-sh', 'bx-sh-' + sh);
    if (sh === 'custom') {
      for (const [k, x] of [['bxShX', '--bx-shx'], ['bxShY', '--bx-shy'], ['bxShB', '--bx-shb'], ['bxShS', '--bx-shs']]) if (n(k) !== null) v[x] = n(k) + 'px';
      if (n('bxShO') !== null) v['--bx-sho'] = n('bxShO') + '%';
    }
    const C = /^#[0-9a-f]{6}([0-9a-f]{2})?$/i;
    if (cls.includes('bx-bd') && C.test(d.bxBc || '')) v['--bx-bc'] = d.bxBc;
    if (sh !== 'none' && C.test(d.bxShc || '')) v['--bx-shc'] = d.bxShc;
    if (C.test(d.bxBg || '')) { v['--bx-bg'] = d.bxBg; cls.push('bx-bg'); }
    if (!['none', 'inner'].includes(sh) && !cls.includes('bx-bg') && !cls.includes('bx-bd')) cls.push('bx-shp');
    // a keskeny elemeknél (gomb, kép, logó) a doboz és az árnyék az elemet öleli a belső margóval (mint a szerveren)
    if (w === 'auto' && ['bx-pad', 'bx-bd', 'bx-bg', 'bx-sh', 'bx-r'].some((c) => cls.includes(c))) {
      const al = 'bx-al-' + (['center', 'right'].includes(d.align) ? d.align : 'left');
      if (type === 'button' && !d.full) cls.push('bx-fit', al);
      else if (type === 'logo') cls.push('bx-fit');
      else if (type === 'image') {
        const iw = Number(d.width) || 0;
        if (iw > 0 && iw < 100) { cls.push('bx-w-box', 'bx-fitimg', al); v['--bx-w'] = iw + '%'; }
        else if (iw === 0 && (d.ratio || 'auto') === 'auto' && !Number(d.height)) cls.push('bx-fit', al);
      }
    }
    return { cls, vars: v };
  }
  const PIN_FIELDS = [
    { k: 'pin', t: 'select', label: 'Rögzülés görgetéskor', re: true, opts: [['none', 'Nincs'], ['top', 'Fent rögzül'], ['center', 'Középen rögzül']] },
    { k: 'pinOffset', t: 'select', label: 'Távolság a tetejétől', num: true, opts: [[0, '0 px'], [24, '24 px'], [48, '48 px'], [80, '80 px (ragadós fejléc alatt)'], [120, '120 px']], when: (d) => d.pin === 'top' },
    { k: 'pinMobile', t: 'checkbox', label: 'Mobilon is rögzüljön', when: (d) => d.pin !== 'none' },
  ];
  // fejléc szerkesztésekor: mikor látszik az elem (ragadós fejléc görgetett állapota)
  const IS_HEADER = document.getElementById('editor-form')?.dataset.partKind === 'header';
  const SHOW_FIELD = { k: 'show', t: 'select', label: 'Mikor látszik', opts: [['always', 'Mindig'], ['top', 'Csak fent (görgetés előtt)'], ['scrolled', 'Csak görgetve (ragadós fejléc)']] };
  const SHOW_BADGE = { top: 'Csak fent', scrolled: 'Csak görgetve' };

  // ---------------------------------------------------------------- állapot
  const form = document.getElementById('editor-form');
  const input = document.getElementById('blocks-input');
  const frame = document.getElementById('canvas-frame');
  const palette = document.getElementById('palette');
  const settings = document.getElementById('settings');
  const dirtyNote = document.getElementById('dirty-note');

  let blocks = normalize(JSON.parse(document.getElementById('blocks-data').textContent || '[]'));
  let dirty = false;
  let selected = null;    // kijelölt blokk (modellobjektum)
  let hovered = null;     // egér alatti blokk
  let drag = null;        // { type } palettáról, vagy { block, from } áthelyezés
  let D = null;           // a vászon (iframe) dokumentuma
  let root = null;        // a vászon tartalomterülete (main#content)
  let tools = null, fmt = null, marker = null;
  const wrapOf = new Map();       // blokk -> .flow-block elem
  const blockOf = new WeakMap();  // .flow-block elem -> blokk
  const listOf = new WeakMap();   // .flow-list elem -> modelltömb
  const parentOf = new Map();     // blokk -> tartalmazó tömb

  // ---------------------------------------------------------------- segédek
  function h(doc, tag, props = {}, children = []) {
    const n = Object.assign(doc.createElement(tag), props);
    for (const c of [].concat(children)) if (c != null) n.append(c);
    return n;
  }
  const el = (tag, props, children) => h(document, tag, props, children);
  const clone = (b) => JSON.parse(JSON.stringify(b));

  // Tárolók: oszlopok, fülek, harmonika. Legfeljebb két szint mélyen ágyazhatók egymásba; oszlop közvetlenül oszlopba nem.
  function isCont(t) { return t === 'columns' || ITEM_CONTS.includes(t); }
  function contDepth(b) { return isCont(b.type) ? 1 + Math.max(0, ...(b.children || []).flatMap((c) => (c.children || []).map(contDepth))) : 0; }
  function fits(depth, parent, type, b) {
    const cd = b ? contDepth(b) : (isCont(type) ? 1 : 0);
    return depth + cd <= 2 && !(parent === 'columns' && type === 'columns');
  }
  // fülek/harmonika: minden elemhez egy blokklista; a régi szöveges tartalom egy Szöveg elembe költözik
  function itemKids(b) {
    if (!ITEM_CONTS.includes(b.type)) return;
    const items = Array.isArray(b.data.items) ? b.data.items : (b.data.items = []);
    const kids = Array.isArray(b.children) ? b.children.slice(0, items.length) : [];
    while (kids.length < items.length) kids.push({ children: [] });
    items.forEach((it, i) => {
      if (!Array.isArray(kids[i].children)) kids[i].children = [];
      if (!kids[i].children.length && String(it.body || '').trim() !== '') kids[i].children.push(newBlock('paragraph', { text: String(it.body) }));
      it.body = '';
    });
    b.children = kids;
  }

  function newBlock(type, data = null) {
    const b = { type, data: Object.assign(COMMON(), DEFS[type].data(), data || {}) };
    if (type === 'columns') b.children = [{ children: [] }, { children: [] }];
    itemKids(b);
    return b;
  }

  function normalize(list, depth = 0, parent = '') {
    return (Array.isArray(list) ? list : []).filter((b) => b && DEFS[b.type] && fits(depth, parent, b.type, null)).map((b) => {
      const data = Array.isArray(b.data) ? {} : (b.data || {});
      const n = { type: b.type, data: Object.assign(COMMON(), DEFS[b.type].data(), data) };
      if (b.type === 'columns') {
        n.children = (Array.isArray(b.children) ? b.children : []).slice(0, 4).map((c) => ({ children: normalize(c && c.children, depth + 1, 'columns') }));
        while (n.children.length < 2) n.children.push({ children: [] });
      } else if (ITEM_CONTS.includes(b.type)) {
        n.children = (Array.isArray(b.children) ? b.children : []).map((c) => ({ children: normalize(c && c.children, depth + 1, b.type) }));
        itemKids(n);
      }
      return n;
    });
  }

  function markDirty() { dirty = true; dirtyNote.hidden = false; }

  // ---------------------------------------------------------------- formázott szöveg
  // Mentéskor szigorú, kanonikus HTML-részhalmaz: b, i, u, s, code, br, a[href].
  const TAGS = { B: 'b', STRONG: 'b', I: 'i', EM: 'i', U: 'u', S: 's', STRIKE: 's', DEL: 's', CODE: 'code' };
  const esc = (t) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

  function serialize(node) {
    let out = '';
    node.childNodes.forEach((n, i) => {
      if (n.nodeType === 3) { out += esc(n.nodeValue.replace(/ /g, ' ')).replace(/\n/g, '<br>'); return; }
      if (n.nodeType !== 1) return;
      const inner = serialize(n);
      const name = n.nodeName;
      if (name === 'BR') out += '<br>';
      else if (name === 'IMG') out += imgHtml(n);
      else if (TAGS[name]) out += inner ? `<${TAGS[name]}>${inner}</${TAGS[name]}>` : '';
      else if (name === 'A') out += `<a href="${esc(n.getAttribute('href') || '')}">${inner}</a>`;
      else if (name === 'DIV' || name === 'P') out += (i > 0 && out && !out.endsWith('<br>') ? '<br>' : '') + inner;
      else {
        const st = n.style || {};
        let w = inner;
        if (st.fontWeight === 'bold' || Number(st.fontWeight) >= 600) w = `<b>${w}</b>`;
        if (st.fontStyle === 'italic') w = `<i>${w}</i>`;
        out += w;
      }
    });
    return out;
  }
  // Beszúrt kép a formázott szövegben: forrás, helyettesítő szöveg, méret- és igazításosztály (a szerver is ellenőrzi)
  const IMG_SIZES = [['xs', 'Ikon'], ['s', 'Kicsi'], ['m', 'Közepes'], ['l', 'Nagy'], ['full', 'Teljes'], ['auto', 'Eredeti']];
  const IMG_ALIGNS = [['inline', '⇥ Sorban'], ['left', '◧ Balra'], ['center', '▣ Középre'], ['right', '◨ Jobbra']];
  const imgOpt = (n, list, def) => { for (const [v] of list) if (n.classList.contains(`ri-${v}`)) return v; return def; };
  function imgHtml(n) {
    const src = n.getAttribute('src') || '';
    if (!SAFE_BG.test(src)) return '';
    return `<img src="${esc(src)}" alt="${esc(n.getAttribute('alt') || '')}" class="ri ri-${imgOpt(n, IMG_SIZES, 'auto')} ri-${imgOpt(n, IMG_ALIGNS, 'inline')}">`;
  }
  // Tárolt HTML -> kanonikus forma (a DOMParser nem futtat scriptet).
  const canonical = (html) => serialize(new DOMParser().parseFromString(`<div>${html || ''}</div>`, 'text/html').body.firstChild);
  const richValue = (node) => serialize(node).replace(/(<br>)+$/, '');

  // ---------------------------------------------------------------- paletta (elemválasztó)
  // Kategóriák, kereső, kedvencek (felhasználónként a szerveren), előnézet rámutatáskor.
  const PAL_GROUPS = [
    ['basic', 'Alapelemek', ['heading', 'paragraph', 'image', 'button', 'divider', 'spacer']],
    ['text', 'Szöveg és kiemelés', ['dualhead', 'fancytext', 'quote', 'list', 'table', 'code']],
    ['section', 'Szekciók és dobozok', ['hero', 'slider', 'cta', 'promo', 'infobox', 'imagebox', 'icards', 'flipbox', 'tilt', 'columns']],
    ['organize', 'Tagolás és információ', ['tabs', 'accordion', 'switcher', 'unfold', 'features', 'progress', 'hours']],
    ['showcase', 'Bemutatás és értékesítés', ['team', 'teamgrid', 'logogrid', 'testimonials', 'pricing', 'circle']],
    ['media', 'Képek, videók, beágyazás', ['gallery', 'imgaccordion', 'compare', 'hotspots', 'imgscroll', 'carousel', 'flipcarousel', 'lightbox', 'embed', 'pdf', 'map']],
    ['motion', 'Görgetés és mozgás', ['textscroll', 'marquee', 'stackcards', 'hscroll', 'vtabs', 'imagecycle', 'svgdraw']],
    ['content', 'Tartalom és számok', ['posts', 'blog', 'content', 'calendar', 'fbfeed', 'timeline', 'ticker', 'number', 'counter', 'chart']],
    ['kb', 'Tudásbázis', ['kbsearch', 'kbcats', 'kbdocs']],
    ['shop', 'Webáruház', ['shoplist', 'shopcats', 'shopcart']],
    ['forms', 'Űrlapok, foglalás, fiókok', ['form', 'booking', 'login', 'register']],
    ['nav', 'Navigáció és fejléc', ['logo', 'menu', 'search', 'breadcrumbs', 'langswitch', 'onepage']],
  ];
  const PAL_INFO = {
    heading: ['Cím (H1–H6) a tartalom tagolásához.', 'cím fejléc h1 h2'],
    paragraph: ['Formázható szöveg: félkövér, dőlt, linkek, képek.', 'szöveg bekezdés paragrafus'],
    image: ['Kép a médiatárból: méret, kivágás, maszk, árnyék.', 'kép fotó media'],
    button: ['Gomb hivatkozással, ikonnal és rámutatási effektekkel.', 'gomb link'],
    divider: ['Elválasztó vonal: többféle vonal, vastagság, szín, árnyék, középen szöveg vagy ikon.', 'vonal elválasztó hr hullám cikcakk'],
    spacer: ['Üres térköz két elem között.', 'térköz hely üres'],
    dualhead: ['Cím kétféle színnel kiemelt résszel.', 'kétszínű cím kiemelés'],
    fancytext: ['Váltakozó, animált szavak (gépelés, áttűnés…).', 'animált gépelés szöveg'],
    quote: ['Idézet a forrás megjelölésével.', 'idézet vélemény'],
    list: ['Pontokba szedett vagy számozott felsorolás.', 'felsorolás lista pontok'],
    table: ['Táblázat; CSV-ből és Excelből is beilleszthető.', 'táblázat csv excel'],
    hero: ['Nagy nyitó szekció címmel, szöveggel, gombbal, háttérrel.', 'hero banner nyitó'],
    cta: ['Felhívás cselekvésre: szöveg és 1–2 gomb.', 'cta felhívás ajánlat'],
    infobox: ['Doboz ikonnal vagy képpel, címmel, szöveggel, gombbal.', 'doboz ikon kártya'],
    flipbox: ['Kétoldalú kártya, rámutatáskor megfordul.', 'forduló kártya flip'],
    columns: ['2–4 oszlop egymás mellett; elemek húzhatók bele.', 'oszlop elrendezés rács'],
    posts: ['Bejegyzések listája: kártyák, rács, csúszka…', 'bejegyzés blog hírek lista'],
    content: ['Egy kiválasztott oldal vagy bejegyzés kártyaként.', 'tartalom kártya oldal'],
    number: ['Felpörgő szám vagy visszaszámláló.', 'szám számláló visszaszámlálás'],
    counter: ['A látogatottsági statisztika számai.', 'látogató statisztika'],
    logo: ['A webhely logója vagy neve, a kezdőlapra mutat.', 'logó név márka'],
    menu: ['Egy menü a Menük közül.', 'menü navigáció'],
    themeheader: ['A kiválasztott téma teljes fejléce: logó, menü, elérhetőségek, gomb – a téma stílusával.', 'téma fejléc header menü logó felső sáv'],
    themefooter: ['A kiválasztott téma teljes lábléce: oszlopok, elérhetőségek, felhívás, menü, szerzői jog.', 'téma lábléc footer oszlopok szerzői jog'],
    langswitch: ['Nyelvváltó a fordítások között: névvel, kóddal vagy zászlóval.', 'nyelv fordítás váltó zászló'],
    tabs: ['Tartalom fülekre bontva: egyszerre egy fül látszik. Négy stílus, ikonok a füleken.', 'fülek tabok tab lapok'],
    accordion: ['Lenyíló elemek, pl. GYIK. Opcionálisan strukturált adat a keresőknek.', 'harmonika gyik faq kérdések lenyíló accordion'],
    features: ['Ikonos felsorolás címmel és leírással; lépésekhez összekötő vonallal.', 'jellemzők előnyök lista ikon lépések features'],
    progress: ['Százalékos sávok vagy körök, amelyek feltöltődnek, amikor láthatóvá válnak.', 'folyamatjelző százalék sáv skill progress kör'],
    breadcrumbs: ['Morzsamenü: hol tart a látogató (Kezdőlap › Kategória › Oldal). Magától kitöltődik.', 'morzsamenü breadcrumb útvonal navigáció'],
    login: ['Belépés látogatóknak: e-mail, jelszó, elfelejtett jelszó. Belépve a nevet és a Kilépés gombot mutatja.', 'belépés bejelentkezés login fiók jelszó'],
    register: ['Regisztrációs űrlap. A fiók aktiválását a Beállítások → Regisztráció oldalon állítod be.', 'regisztráció feliratkozás fiók tag register'],
    team: ['Csapattagok fényképpel, beosztással, bemutatkozással, elérhetőséggel.', 'csapat munkatársak team tagok személy'],
    testimonials: ['Ügyfélvélemények csillagokkal: rács, csúszka vagy egymás alatt.', 'vélemény ajánlás referencia testimonial értékelés csillag'],
    pricing: ['Árazótábla csomagokkal, kiemelt ajánlattal és tartalomlistával.', 'ár árazás csomag pricing előfizetés díj'],
    circle: ['Kör alakban elrendezett elemek; rámutatásra vagy kattintásra középen a részletek.', 'interaktív kör folyamat lépések circle'],
    search: ['Kereső mező vagy nagyító ikon; beállítható, hogy csak bejegyzésekben vagy egy kategóriában keressen.', 'kereső keresés search mező nagyító'],
    embed: ['YouTube- vagy Vimeo-videó, Spotify-lejátszó, Google Térkép: csak a linket kell bemásolni.', 'beágyazás videó youtube vimeo spotify térkép google maps embed iframe zene'],
    gallery: ['Képgaléria csoportokra szűrő gombokkal és lapozható nagyítással.', 'galéria képek fotók szűrés portfólió gallery lightbox'],
    imgaccordion: ['Egymás melletti képpanelek; amelyikre rámutatnak, az kinyílik.', 'képharmonika panelek kép accordion'],
    fbfeed: ['A Facebook-oldalad legfrissebb bejegyzései képpel, szöveggel, reakciókkal. Elég az oldal linkje, vagy saját dizájnban a kapcsolt oldalról.', 'facebook feed közösségi social bejegyzés poszt meta'],
    calendar: ['Eseménynaptár: havi naptár, lista vagy kártyák. Az eseményeket az Admin → Tartalom → Események oldalon kezeled (Google Naptár is bekapcsolható).', 'esemény naptár calendar program rendezvény időpont google ical'],
    timeline: ['Idővonal a bejegyzésekből vagy saját eseményekből (cégtörténet, mérföldkövek).', 'idővonal történet mérföldkő timeline bejegyzés'],
    tilt: ['Kép vagy kártya, amely 3D-ben követi az egeret, csillanással.', 'billenő tilt 3d kártya doboz parallax csillanás'],
    compare: ['Előtte / utána képek egy húzható határvonallal.', 'összehasonlító előtte utána kép compare before after'],
    imagebox: ['Képes dobozok rácsban: cím, szöveg, link, rámutatási effektek.', 'képes doboz image box kártya szolgáltatás'],
    slider: ['Teljes szélességű diák háttérképpel, címmel és gombokkal.', 'diavetítő slider csúszka dia bemutató hero'],
    carousel: ['Lapozható kártyasor saját tartalommal vagy bejegyzésekből.', 'körhinta carousel kártyák lapozó csúszka'],
    blog: ['Bejegyzések magazin, dátumcímkés, számozott vagy képes elrendezésben, kategória-fülekkel.', 'blog bejegyzés cikkek magazin hírek lista'],
    imagecycle: ['Körben keringő képek, középen címmel; görgetésre beúsznak.', 'képforgó kör képek csapat image cycle orbit'],
    stackcards: ['Kártyák, amelyek görgetéskor egymásra csúsznak.', 'egymásra csúszó kártyák stacked card sticky lépések'],
    textscroll: ['Nagy szöveg, amely görgetés közben szavanként kiszíneződik.', 'görgetés szöveg kiszíneződik text scroll reveal'],
    switcher: ['Kapcsolóval vagy gombokkal váltható tartalom (pl. havi / éves árak); a változatokba bármilyen elem húzható.', 'tartalomváltó kapcsoló váltó toggle switcher havi éves'],
    icards: ['Kártyák rácsban: kattintásra kinyílnak, és megmutatják a részletes leírást képpel, gombbal.', 'interaktív kártya kinyíló részletek cards expand'],
    promo: ['Kép címmel és gombbal, látványos rámutatási effektekkel (függöny, keret, fény…).', 'promó banner akció hirdetés kép hover effekt promo'],
    onepage: ['Lebegő pontsor az oldal szélén: a horgonyokhoz görget, és mutatja az aktuális szakaszt.', 'egyoldalas navigáció horgony pöttyök scrollspy one page'],
    hotspots: ['Kép jelölőpontokkal: a pontokra mutatva vagy kattintva buborékban jelenik meg a leírás.', 'jelölőpont hotspot kép pont buborék termék bemutató'],
    imgscroll: ['Magas (vagy széles) kép keretben, amely rámutatásra végiggördül – pl. weboldal-képernyőkép.', 'görgethető kép képernyőkép böngésző telefon keret scroller portfólió'],
    chart: ['Grafikon: oszlop, sáv, vonal, terület, kör vagy fánk; felépülő animációval, buborékkal.', 'grafikon diagram chart oszlop vonal kör fánk statisztika'],
    flipcarousel: ['Térbeli körhinta: a középső kép elöl, a többi oldalra fordulva; húzással, nyilakkal lapozható.', '3d körhinta coverflow lapozó képek carousel flip'],
    svgdraw: ['Vonalas rajz, amely szemünk előtt rajzolódik ki: ikon vagy saját SVG.', 'svg rajz rajzolódó vonal animáció ikon draw'],
    teamgrid: ['Csapattagok képrácsa: akire rámutatnak, előrelép, a többiek elhalványulnak.', 'csapat rács munkatársak team grid hover arcok'],
    logogrid: ['Partnerek, ügyfelek logói rácsban, keretekkel, szürkéből színesedő logókkal.', 'logó rács partnerek ügyfelek márkák logo grid'],
    lightbox: ['Gomb, ikon vagy kép, amely felugró ablakban nyit meg képet, videót vagy szöveget.', 'nagyító lightbox felugró videó lejátszás popup modal'],
    hours: ['Nyitvatartás napokra bontva, a mai nap kiemelésével és „most nyitva / zárva” jelzéssel.', 'nyitvatartás nyitva zárva órák üzlet business hours idő'],
    code: ['Forráskód színezve, sorszámokkal, kiemelt sorokkal és másolás gombbal.', 'kód forráskód programkód source code syntax highlight másolás'],
    unfold: ['Hosszú tartalom, amelyből csak egy rész látszik; a többi „Tovább olvasom” gombra nyílik le.', 'lenyíló kibontás tovább olvasom read more unfold összecsukható'],
    map: ['Térkép jelölőkkel: ingyenes OpenStreetMap (kulcs nélkül) vagy Google Térkép.', 'térkép map google openstreetmap osm hely cím jelölő útvonal'],
    pdf: ['PDF-dokumentum megjelenítése az oldalon: görgethető vagy könyvszerűen lapozható.', 'pdf dokumentum megtekintő flipbook lapozható katalógus újság'],
    hscroll: ['Szakasz, amelynek paneljei görgetésre oldalra úsznak; bármilyen elem kerülhet bele.', 'vízszintes görgetés horizontal scroll panelek'],
    marquee: ['Végtelenített futó sor szövegekkel, képekkel vagy logókkal.', 'futószalag marquee logók futó szöveg partner'],
    vtabs: ['Fülek nagy képpel, amely rámutatásra, kattintásra vagy görgetésre vált.', 'vizuális fülek visual tabs kép lista'],
    ticker: ['Mozgó hírszalag a legújabb bejegyzésekkel vagy saját szövegekkel.', 'hírszalag ticker hírek friss futó szöveg'],
    booking: ['Időpontfoglalás: varázsló vagy naptár nézet, szabad időpontok, e-mailes megerősítés (Admin → Foglalások).', 'időpont foglalás booking naptár fodrász rendelés bejelentkezés'],
    kbsearch: ['Nagy kereső a súgócikkekhez, élő találatokkal (Admin → Tudásbázis).', 'tudásbázis súgó kereső help gyik faq dokumentáció'],
    kbcats: ['A tudásbázis témakörei kártyákon vagy ikonos dobozokban, cikklistával.', 'tudásbázis témák kategóriák súgó help dokumentáció'],
    kbdocs: ['Súgócikkek listája: egy téma cikkei vagy a legutóbb frissítettek.', 'tudásbázis cikkek súgó lista gyik dokumentáció'],
    shoplist: ['Termékek rácsban vagy listában: egy kategória, kiemelt, akciós vagy kiválasztott termékek, élő árral.', 'webáruház bolt termékek shop webshop lista ár akció'],
    shopcart: ['Kosár ikon a kosárban lévő termékek számával, a fejlécbe.', 'webáruház bolt kosár cart ikon fejléc webshop'],
    shopcats: ['A webáruház kategóriái csempéken képpel, listában vagy címkékként.', 'webáruház bolt kategóriák shop webshop'],
    form: ['Kapcsolat-, ajánlatkérő vagy jelentkezési űrlap (Admin → Űrlapok).', 'űrlap kapcsolat ajánlatkérés form urlap email'],
  };
  // saját vonalas ikonkészlet (24×24, stroke = currentColor)
  const PAL_ICON = {
    heading: 'M6 5v14M18 5v14M6 12h12',
    paragraph: 'M4 6h16M4 10h16M4 14h16M4 18h10',
    image: 'M4 5h16v14H4zM4 16l5-5 4 4 2-2 5 5M15.5 9.5h.01',
    button: 'M3 8.5a3 3 0 0 1 3-3h12a3 3 0 0 1 3 3v7a3 3 0 0 1-3 3H6a3 3 0 0 1-3-3zM8 12h8',
    divider: 'M3 12h18M7 7h10M7 17h10',
    spacer: 'M12 4v16M8 8l4-4 4 4M8 16l4 4 4-4',
    dualhead: 'M4 7h7M7.5 7v11M13 18l3.5-11 3.5 11M14.2 14.5h4.6',
    fancytext: 'M4 7h10M9 7v11M17 5v14M15 5h4M15 19h4',
    quote: 'M7 10h3v5H6v-3a4 4 0 0 1 3-4M15 10h3v5h-4v-3a4 4 0 0 1 3-4',
    list: 'M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01',
    table: 'M4 5h16v14H4zM4 10h16M4 15h16M10 5v14',
    hero: 'M3 4h18v11H3zM7 9h7M7 12h4M3 19h18',
    cta: 'M4 10v4h3l6 4V6L7 10zM17 9a4 4 0 0 1 0 6M19.5 6.5a8 8 0 0 1 0 11',
    infobox: 'M4 4h16v16H4zM12 7.5l1.2 2.4 2.6.4-1.9 1.8.5 2.6-2.4-1.3-2.4 1.3.5-2.6-1.9-1.8 2.6-.4zM8 17h8',
    flipbox: 'M7 4h10v16H7zM3 9a9 9 0 0 1 4-4M21 15a9 9 0 0 1-4 4M3 5v4h4M21 19v-4h-4',
    columns: 'M4 5h16v14H4zM9.3 5v14M14.7 5v14',
    posts: 'M4 4h7v7H4zM13 5h7M13 9h5M4 13h7v7H4zM13 14h7M13 18h5',
    content: 'M5 3h10l4 4v14H5zM14 3v5h5M8 12h8M8 16h6',
    number: 'M5 9l2-1v9M10 9.5a2 2 0 0 1 4 0c0 2-4 3.5-4 7.5h4M17 8h3l-2 3a2.5 2.5 0 1 1-2 4',
    counter: 'M3 12s3.5-6 9-6 9 6 9 6-3.5 6-9 6-9-6-9-6zM12 9.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5',
    logo: 'M12 3l8 4.5v9L12 21l-8-4.5v-9zM12 3v18M4 7.5l8 4.5 8-4.5',
    menu: 'M4 7h16M4 12h16M4 17h16',
    themeheader: 'M3 4h18v6H3zM6 7h3M13 7h5M3 14h18M3 18h12',
    themefooter: 'M3 14h18v6H3zM6 17h4M13 17h5M3 6h18M3 10h12',
    langswitch: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18M3 12h18M12 3c2.5 2.6 3.7 5.6 3.7 9s-1.2 6.4-3.7 9M12 3C9.5 5.6 8.3 8.6 8.3 12s1.2 6.4 3.7 9',
    form: 'M4 5h16v14H4zM7 9h10M7 12.5h10M7 16h5',
    booking: 'M4 5.5h16v15H4zM4 10h16M8.5 3v4M15.5 3v4M12 13v3.2l2 1.3',
    kbsearch: 'M3 6.5h18v11H3zM9.5 9.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5zM11.4 13.4 13.5 15.5M15.5 12h3',
    kbcats: 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z',
    kbdocs: 'M7 3.5h7.5L18 7v13.5H7zM14.5 3.5V7H18M9.5 11.5h6M9.5 14.5h6M9.5 17.5h4',
    shoplist: 'M3.5 4.5h2l2.2 10.5h10.6l2-7.5H7M10 19.5a1.2 1.2 0 1 0 0 .01M17 19.5a1.2 1.2 0 1 0 0 .01',
    shopcats: 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM15.5 14l3 3-3 3',
    shopcart: 'M2.5 3.5h2.6l2.3 11.2h11.1l2-8H6.2M9 20h.01M18 20h.01',
    login: 'M10 17l5-5-5-5M15 12H3M14 4h5a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-5',
    tabs: 'M3 8h18v12H3zM3 8V5h6v3M9 5h6v3',
    accordion: 'M4 4h16v4H4zM4 10h16v4H4zM4 16h16v4H4zM16 6l1 1 1-1',
    features: 'M4 6l1.5 1.5L8 5M4 12l1.5 1.5L8 11M4 18l1.5 1.5L8 17M11 6h9M11 12h9M11 18h9',
    progress: 'M3 7h18v3H3zM3 7h12v3H3zM3 14h18v3H3zM3 14h7v3H3z',
    breadcrumbs: 'M3 12h4M10 9l3 3-3 3M15 12h6',
    team: 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7M3 20a6 6 0 0 1 12 0M16 11a3 3 0 1 0 0-6M17.5 14.5A5 5 0 0 1 21 19',
    testimonials: 'M4 5h16v11H9l-5 4zM8 9.5h.01M12 9.5h.01M16 9.5h.01',
    pricing: 'M12 3v18M16.5 7H10a2.5 2.5 0 0 0 0 5h4a2.5 2.5 0 0 1 0 5H7',
    circle: 'M12 7a5 5 0 1 0 0 10 5 5 0 0 0 0-10M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M5.3 18.7l1.4-1.4M17.3 6.7l1.4-1.4',
    search: 'M10.5 4a6.5 6.5 0 1 0 0 13 6.5 6.5 0 0 0 0-13zM15.5 15.5 21 21',
    embed: 'M3 5h18v14H3zM10 9l5 3-5 3z',
    gallery: 'M4 4h7v7H4zM13 4h7v4h-7zM13 10h7v10h-7zM4 13h7v7H4z',
    imgaccordion: 'M3 5h4v14H3zM8.5 5h9v14h-9zM19 5h2v14h-2zM10.5 15l2.5-3 2 2.5',
    fbfeed: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18M13.5 21v-7h2.5l.4-3h-2.9V9.3c0-.9.3-1.5 1.5-1.5H16.5V5.2',
    calendar: 'M4 5.5h16v15H4zM4 10h16M8.5 3v4M15.5 3v4M8 14h2M14 14h2M8 17.5h2',
    timeline: 'M12 3v18M12 6.5h.01M12 12h.01M12 17.5h.01M14.5 6.5H20M4 12h5.5M14.5 17.5H19',
    tilt: 'M5 7l12-3 2 13-12 3zM9 10.5h6M9.5 14h4',
    compare: 'M4 5h16v14H4zM12 3v18M9.5 10l-2 2 2 2M14.5 10l2 2-2 2',
    imagebox: 'M3 4h8v7H3zM13 4h8v7h-8zM3 14h8M3 17h6M13 14h8M13 17h6',
    slider: 'M5 5h14v12H5zM2 9v4M22 9v4M9.5 20h.01M12 20h.01M14.5 20h.01',
    carousel: 'M7 6h10v12H7zM2 8h3v8H2zM19 8h3v8h-3z',
    blog: 'M4 4h9v9H4zM15 5h5M15 9h5M15 12h3M4 16h16M4 20h11',
    imagecycle: 'M12 4a8 8 0 1 1 0 16 8 8 0 0 1 0-16M12 2.5h.01M19.5 12h.01M12 21.5h.01M4.5 12h.01M10 12h4',
    stackcards: 'M6 9h12v11H6zM8 6h8M10 3h4',
    textscroll: 'M4 7h16M4 12h10M4 17h6M17 14v6M15 18l2 2 2-2',
    hscroll: 'M3 6h6v12H3zM11 6h6v12h-6zM19 6h2v12h-2zM6 21h12',
    switcher: 'M3 9a4 4 0 0 1 4-4h10a4 4 0 0 1 0 8H7a4 4 0 0 1-4-4zM17 9h.01M4 18h7M13 18h7',
    icards: 'M3 4h8v8H3zM13 4h8v8h-8zM3 14h18v6H3zM6 17h8',
    promo: 'M3 4h18v16H3zM3 15l5-5 4 4 3-3 6 6M7 18h6',
    onepage: 'M19 5a1 1 0 1 0 0-.01M19 12a1.6 1.6 0 1 0 0-.01M19 19a1 1 0 1 0 0-.01M3 5h11M3 12h11M3 19h11',
    hotspots: 'M3 4h18v16H3zM9 10a2 2 0 1 0 0-.01M16 15a2 2 0 1 0 0-.01M9 13v3h4',
    imgscroll: 'M6 3h12v18H6zM6 7h12M10 11h4M10 14h4M21 9l0 6M20 10l1-1 1 1M20 14l1 1 1-1',
    chart: 'M3.5 20.5h17M6.5 17v-5M11 17V7M15.5 17v-7.5M20 17V4.5',
    flipcarousel: 'M8 5h8v14H8zM3 7l4 1v8l-4 1zM21 7l-4 1v8l4 1z',
    svgdraw: 'M4 20c3-6 5-14 9-14s2 8 7 8M18 4l2 2-9 9-3 1 1-3z',
    teamgrid: 'M6 7.5a2 2 0 1 0 0-.01M12 7.5a2 2 0 1 0 0-.01M18 7.5a2 2 0 1 0 0-.01M3 13.5c.5-2 5.5-2 6 0M9 13.5c.5-2 5.5-2 6 0M15 13.5c.5-2 5.5-2 6 0M5 19h14',
    logogrid: 'M3 4h8v7H3zM13 4h8v7h-8zM3 13h8v7H3zM13 13h8v7h-8zM7 7.5h.01M17 16.5h.01',
    lightbox: 'M4 4h16v12H4zM10 8v4l3.5-2zM8 20h8M15 4l5 5',
    hours: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7v5l3.5 2',
    code: 'M8 7l-5 5 5 5M16 7l5 5-5 5M14 4l-4 16',
    unfold: 'M4 5h16M4 9h16M4 13h10M8 17l4 3 4-3',
    map: 'M12 21s7-6.2 7-11.5A7 7 0 0 0 5 9.5C5 14.8 12 21 12 21zM12 7.5a2 2 0 1 1 0 4 2 2 0 0 1 0-4z',
    pdf: 'M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 15.5h6M9 9h2',
    marquee: 'M3 8h18M3 16h18M5 12h3M11 12h3M17 12h3',
    vtabs: 'M3 5h7M3 9h5M3 13h7M3 17h5M13 5h8v14h-8z',
    ticker: 'M3 7h18v10H3zM6.5 12h3M12 12h6M8 9.5l-2 2.5 2 2.5',
    register: 'M15 19a6 6 0 0 0-12 0M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M19 8v6M16 11h6',
    star: 'M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8L3.5 9.7l5.9-.9z',
    chevron: 'M8 10l4 4 4-4',
  };
  const svgIcon = (name, cls = 'pal-ic') => {
    const NS = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(NS, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('class', cls); svg.setAttribute('aria-hidden', 'true');
    const p = document.createElementNS(NS, 'path'); p.setAttribute('d', PAL_ICON[name] || PAL_ICON.infobox);
    svg.append(p);
    return svg;
  };
  let favs = (() => { try { return JSON.parse(document.getElementById('palette-favs')?.textContent || '[]').filter((t) => DEFS[t]); } catch { return []; } })();
  const palSearch = document.getElementById('palette-search');
  const collapsed = new Set((() => { try { return JSON.parse(localStorage.getItem('flowPalClosed') || '[]'); } catch { return []; } })());
  const addFromPalette = (type) => {
    // a kijelölt elem után kerül; oszlop csak a legfelső szintre
    const b = newBlock(type);
    let arr = selected ? parentOf.get(selected) : blocks;
    let at = selected ? arr.indexOf(selected) + 1 : arr.length;
    if (pendingIns) { arr = pendingIns.arr; at = Math.min(pendingIns.at, arr.length); clearPendingIns(); }
    if (!fits(depthOf.get(arr) || 0, parentTypeOf.get(arr) || '', type, b)) { arr = blocks; at = blocks.length; }
    arr.splice(at, 0, b);
    markDirty(); select(b, true);
  };
  const saveFavs = () => {
    const fd = new FormData();
    fd.append('_csrf', form.querySelector('[name=_csrf]').value);
    fd.append('favorites', JSON.stringify(favs));
    fetch(palette.dataset.favUrl, { method: 'POST', body: fd, headers: { Accept: 'application/json' }, credentials: 'same-origin' }).catch(() => {});
  };
  function palItem(type) {
    const def = DEFS[type];
    const isFav = favs.includes(type);
    const star = el('span', { className: 'pal-fav' + (isFav ? ' is-on' : ''), role: 'button', tabIndex: 0,
      title: isFav ? 'Eltávolítás a Kedvencek közül' : 'Hozzáadás a Kedvencekhez', ariaLabel: isFav ? 'Eltávolítás a Kedvencek közül' : 'Hozzáadás a Kedvencekhez' }, [svgIcon('star', 'pal-star')]);
    const toggleFav = (ev) => {
      ev.preventDefault(); ev.stopPropagation();
      favs = isFav ? favs.filter((t) => t !== type) : [...favs, type];
      saveFavs(); buildPalette();
    };
    star.addEventListener('click', toggleFav);
    star.addEventListener('keydown', (ev) => { if (ev.key === 'Enter' || ev.key === ' ') toggleFav(ev); });
    const item = el('button', { type: 'button', className: 'palette-item', draggable: true, title: `${def.label} hozzáadása` },
      [svgIcon(type), el('span', { className: 'pal-label', textContent: def.label }), star]);
    item.dataset.type = type;
    item.addEventListener('click', () => addFromPalette(type));
    item.addEventListener('dragstart', (ev) => { hidePreview(); drag = { type }; ev.dataTransfer.effectAllowed = 'copy'; ev.dataTransfer.setData('text/plain', type); });
    item.addEventListener('dragend', endDrag);
    item.addEventListener('mouseenter', () => schedulePreview(type, item));
    item.addEventListener('mouseleave', hidePreview);
    item.addEventListener('focus', () => schedulePreview(type, item));
    item.addEventListener('blur', hidePreview);
    return item;
  }
  function palGroup(id, title, types, opts = {}) {
    const open = opts.forceOpen || !collapsed.has(id);
    const head = el('button', { type: 'button', className: 'pal-head', ariaExpanded: String(open) },
      [opts.icon ? svgIcon(opts.icon, 'pal-head-ic') : '', el('span', { textContent: title }), el('small', { textContent: String(types.length) }), svgIcon('chevron', 'pal-chev')].filter(Boolean));
    const grid = el('div', { className: 'pal-grid' }, types.map(palItem));
    grid.hidden = !open;
    const sec = el('section', { className: 'pal-group' + (open ? ' is-open' : '') }, [head, grid]);
    if (opts.empty && !types.length) { grid.hidden = !open; grid.append(el('p', { className: 'pal-empty', textContent: opts.empty })); }
    head.addEventListener('click', () => {
      const nowOpen = grid.hidden;
      grid.hidden = !nowOpen; sec.classList.toggle('is-open', nowOpen); head.setAttribute('aria-expanded', String(nowOpen));
      if (opts.forceOpen) return;
      if (nowOpen) collapsed.delete(id); else collapsed.add(id);
      try { localStorage.setItem('flowPalClosed', JSON.stringify([...collapsed])); } catch { /* privát mód */ }
    });
    return sec;
  }
  // fizetős licenc nélkül a tudásbázis és a foglalás elemei nem kerülnek a palettára
  const PAID_TYPES = new Set(['kbsearch', 'kbcats', 'kbdocs', 'booking', 'shoplist', 'shopcats', 'shopcart']);
  const palOk = (t) => DEFS[t] && (CONTENT_CFG.paid !== false || !PAID_TYPES.has(t));
  const norm = (t) => t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
  function buildPalette() {
    const q = norm(palSearch?.value.trim() || '');
    const known = new Set(PAL_GROUPS.flatMap((g) => g[2]));
    const groups = PAL_GROUPS.map((g) => [...g]);
    const rest = Object.keys(DEFS).filter((t) => !known.has(t));
    if (rest.length) groups.push(['other', 'Egyéb', rest]);
    if (q) {
      const hits = Object.keys(DEFS).filter(palOk).filter((t) => norm(`${DEFS[t].label} ${PAL_INFO[t]?.[1] || ''} ${t}`).includes(q));
      palette.replaceChildren(hits.length ? palGroup('search', 'Találatok', hits, { forceOpen: true })
        : el('p', { className: 'pal-empty', textContent: 'Nincs ilyen elem. Próbáld más szóval (pl. „kép”, „gomb”, „lista”).' }));
      return;
    }
    palette.replaceChildren(
      palGroup('fav', 'Kedvencek', favs.filter((t) => CONTENT_CFG.paid !== false || !PAID_TYPES.has(t)), { icon: 'star', empty: 'Vidd az egeret egy elemre, és kattints a ☆ csillagra: ide kerül.' }),
      ...groups.map(([id, title, types]) => [id, title, types.filter(palOk)]).filter((g) => g[2].length).map(([id, title, types]) => palGroup(id, title, types)));
  }
  palSearch?.addEventListener('input', buildPalette);
  palSearch?.addEventListener('keydown', (ev) => {
    if (ev.key === 'Escape') { palSearch.value = ''; buildPalette(); }
    if (ev.key === 'Enter') { ev.preventDefault(); const first = palette.querySelector('.palette-item'); if (first) addFromPalette(first.dataset.type); }
  });

  // előnézet: a szerver a valódi megjelenítővel rajzolja ki az elemet (alapbeállításokkal), kicsinyítve
  const PREVIEW_DATA = {
    paragraph: { text: 'Ez egy <b>bekezdés</b> mintaszövege. Formázhatod, linket és képet is tehetsz bele.' },
    quote: { text: 'A jó weboldal nem díszlet, hanem eszköz.', cite: 'Valaki okos' },
    list: { items: ['Első pont', 'Második pont', 'Harmadik pont'] },
    image: { src: '', caption: 'Képaláírás' },
  };
  const pv = el('div', { className: 'pal-preview', ariaHidden: 'true' });
  const pvTitle = el('div', { className: 'pal-pv-head' });
  const pvFrameBox = el('div', { className: 'pal-pv-frame' });
  const pvText = el('p', { className: 'pal-pv-text' });
  pv.append(pvTitle, pvFrameBox, pvText);
  pv.hidden = true;
  document.body.append(pv);
  const pvFrames = new Map();
  let pvTimer = null;
  function schedulePreview(type, item) {
    clearTimeout(pvTimer);
    pvTimer = setTimeout(() => showPreview(type, item), pv.hidden ? 280 : 60);
  }
  function showPreview(type, item) {
    if (drag) return;
    const def = DEFS[type];
    pvTitle.replaceChildren(svgIcon(type), el('b', { textContent: def.label }));
    pvText.textContent = PAL_INFO[type]?.[0] || '';
    let fr = pvFrames.get(type);
    if (!fr) {
      const data = { ...def.data(), ...(PREVIEW_DATA[type] || {}) };
      if (type === 'image' && !data.src) { fr = el('div', { className: 'pal-pv-ph' }, [svgIcon('image', 'pal-pv-big')]); }
      else {
        const block = { type, data };
        if (type === 'columns') block.children = [{ children: [{ type: 'heading', data: { text: 'Első oszlop', level: 3 } }] }, { children: [{ type: 'heading', data: { text: 'Második oszlop', level: 3 } }] }];
        const url = palette.dataset.previewUrl + '?b=' + encodeURIComponent(JSON.stringify(block));
        fr = el('iframe', { src: url, title: `${def.label} előnézete`, tabIndex: -1, loading: 'eager' });
        fr.setAttribute('sandbox', 'allow-same-origin allow-scripts');
        // a doboz magassága a kicsinyített tartalomhoz igazodik
        fr.addEventListener('load', () => {
          try {
            const hgt = fr.contentDocument.querySelector('main')?.scrollHeight || 500;
            fr.dataset.h = String(Math.round(Math.min(230, Math.max(70, hgt * 0.338))));
            if (pvFrameBox.contains(fr)) pvFrameBox.style.setProperty('--pv-h', fr.dataset.h + 'px');
          } catch { /* nem elérhető */ }
        });
      }
      pvFrames.set(type, fr);
    }
    pvFrameBox.replaceChildren(fr);
    if (fr.dataset.h) pvFrameBox.style.setProperty('--pv-h', fr.dataset.h + 'px'); else pvFrameBox.style.removeProperty('--pv-h');
    const r = item.getBoundingClientRect();
    pv.hidden = false;
    const h = pv.offsetHeight;
    const side = palette.closest('aside, .builder-side, .tab-pane')?.getBoundingClientRect();
    const x = Math.max(r.right, side ? side.right : r.right) + 12;
    pv.style.setProperty('--pv-x', Math.round(Math.min(x, innerWidth - pv.offsetWidth - 8)) + 'px');
    pv.style.setProperty('--pv-y', Math.round(Math.max(8, Math.min(r.top + r.height / 2 - h / 2, innerHeight - h - 8))) + 'px');
  }
  function hidePreview() { clearTimeout(pvTimer); pv.hidden = true; }
  palette.addEventListener('scroll', hidePreview, { passive: true });
  buildPalette();

  // ---------------------------------------------------------------- vászon renderelése
  function render() {
    if (!D) return;
    wrapOf.clear(); parentOf.clear();
    root.replaceChildren();
    root.classList.add('flow-list', 'flow-root');
    listOf.set(root, blocks);
    fillList(root, blocks, 0, '');
    pageBg?.apply();
    if (selected && !wrapOf.has(selected)) selected = null;
    if (hovered && !wrapOf.has(hovered)) hovered = null;
    applySelection();
    renderNav();
  }

  const depthOf = new WeakMap(); // blokklista → mélység (0 = az oldal)
  const emptyOf = new WeakMap(); // üres lista jelzője → blokklista
  const parentTypeOf = new WeakMap(); // blokklista → a tároló típusa
  function fillList(list, arr, depth, parent) {
    depthOf.set(arr, depth); parentTypeOf.set(arr, parent);
    list.dataset.depth = String(depth); list.dataset.parent = parent;
    if (!arr.length) {
      const em = h(D, 'div', { className: 'flow-empty', textContent: depth ? 'Húzz ide egy elemet, vagy kattints a ＋ jelre' : 'Az oldal még üres. Húzz ide egy elemet a bal oldali panelről, vagy kattints rá.' });
      emptyOf.set(em, arr);
      if (depth) em.append(h(D, 'button', { type: 'button', className: 'flow-empty-add', textContent: '＋', title: 'Elem beszúrása ide' }));
      list.append(em);
    }
    for (const b of arr) { parentOf.set(b, arr); list.append(renderBlock(b)); }
  }

  function renderBlock(b) {
    const d = b.data;
    const vis = SHOW_BADGE[d.show] ? ` flow-vis-${d.show}` : '';
    const wrap = h(D, 'div', { className: `flow-block flow-block--${b.type}${vis}` });
    if (vis) wrap.dataset.visLabel = SHOW_BADGE[d.show];
    wrapOf.set(b, wrap); blockOf.set(wrap, b);
    const alignCls = (d.align === 'center' || d.align === 'right') ? `b-align-${d.align}` : '';
    let node;
    switch (b.type) {
      case 'heading':
        node = plain(h(D, `h${Math.min(6, Math.max(1, d.level || 2))}`, { className: `${alignCls} ${fontCls(d.font)}`.trim() }), b, 'text', 'Címsor');
        break;
      case 'paragraph': {
        const tag = TEXT_TAGS.some(([t]) => t === d.tag) ? d.tag : 'p';
        node = rich(h(D, tag, { className: `${alignCls} ${fontCls(d.font)}`.trim() }), b, 'text', tag === 'p' ? 'Kezdj el írni…' : 'Címsor szövege…');
        break;
      }
      case 'image': {
        const st = imageStyle(d);
        node = h(D, 'figure', { className: st.cls.join(' ') });
        for (const [k, v] of Object.entries(st.vars)) node.style.setProperty(k, v);
        if (d.src) node.append(h(D, 'span', { className: 'b-img-frame' }, [h(D, 'img', { src: safeUrl(d.src), alt: d.alt || '' })]));
        else {
          const pick = h(D, 'button', { type: 'button', className: 'flow-ph-btn', textContent: 'Kép kiválasztása vagy feltöltése…' });
          pick.addEventListener('click', (ev) => { ev.stopPropagation(); select(b); openPicker((f) => setMedia(b, 'src', f)); });
          node.append(h(D, 'div', { className: 'flow-ph' }, ['🖼 Még nincs kép', h(D, 'br'), pick]));
        }
        if (d.caption) node.append(h(D, 'figcaption', { textContent: d.caption }));
        break;
      }
      case 'infobox':
        node = infoboxNode(b);
        break;
      case 'flipbox':
        node = flipboxNode(b);
        break;
      case 'counter':
        node = counterNode(b);
        break;
      case 'number':
        node = numberNode(b);
        break;
      case 'dualhead':
        node = dualheadNode(b);
        break;
      case 'fancytext':
        node = fancyNode(b);
        break;
      case 'cta':
        node = ctaNode(b);
        break;
      case 'langswitch':
        node = langSwitchNode(b);
        break;
      case 'button': {
        const style = ['secondary', 'text'].includes(d.style) ? d.style : 'primary';
        const a = h(D, 'a', { className: `b-button b-button--${style} b-button--${d.size || 'm'} b-button--${d.shape || 'rounded'}${d.full ? ' b-button--full' : ''}`, href: safeUrl(d.href) });
        applyButtonVars(a, d);
        if (buttonState && b === selected) a.classList.add(`flow-state-${buttonState}`);
        buttonInner(a, b, 'label', d.sub, d.icon, d.iconPos, d.subMode);
        if (d.effect && d.effect !== 'none') a.classList.add('fxb', `fxb-${d.effect}`);
        node = h(D, 'p', { className: `b-button-wrap ${alignCls}`.trim() }, [a]);
        break;
      }
      case 'hero':
        node = h(D, 'section', { className: 'b-hero' }, [plain(h(D, 'h1'), b, 'title', 'Cím'), plain(h(D, 'p'), b, 'subtitle', 'Alcím')]);
        if (SAFE_BG.test(d.image || '')) {
          node.classList.add('b-hero--image', `b-hero--${['light', 'none'].includes(d.overlay) ? d.overlay : 'dark'}`);
          node.style.setProperty('--hero-img', `url("${d.image}")`);
        }
        break;
      case 'quote':
        node = h(D, 'blockquote', { className: 'b-quote' }, [rich(h(D, 'p'), b, 'text', 'Idézet szövege…'), plain(h(D, 'cite'), b, 'cite', 'Forrás (nem kötelező)')]);
        break;
      case 'list':
        node = listEditor(b);
        break;
      case 'table':
        node = tableEditor(b);
        break;
      case 'divider': {
        // alapbeállítással sima vonal (mint a szerveren); egyébként a szerver rajzolja meg
        const def = DEFS.divider.data();
        const plain = ['line', 'weight', 'width', 'shadow', 'space', 'round', 'color'].every((k) => (d[k] ?? def[k]) === def[k])
          && (d.content === 'none' || !d.content || (d.content === 'text' && !String(d.text || '').trim()) || (d.content === 'icon' && !d.icon));
        node = plain ? h(D, 'hr', { className: 'b-divider' }) : contentBlock(b);
        break;
      }
      case 'spacer':
        node = h(D, 'div', { className: `b-spacer b-spacer--${d.size || 'm'}` });
        break;
      case 'menu':
        node = menuBlock(d.menu);
        break;
      case 'posts':
      case 'content':
      case 'form':
      case 'login':
      case 'register':
      case 'progress':
      case 'features':
      case 'breadcrumbs':
      case 'team':
      case 'testimonials':
      case 'pricing':
      case 'circle':
      case 'gallery':
      case 'imgaccordion':
      case 'timeline':
      case 'ticker':
      case 'calendar':
      case 'booking':
      case 'fbfeed':
      case 'embed':
      case 'search':
      case 'tilt':
      case 'compare':
      case 'imagebox':
      case 'slider':
      case 'carousel':
      case 'blog':
      case 'imagecycle':
      case 'stackcards':
      case 'textscroll':
      case 'marquee':
      case 'vtabs':
      case 'teamgrid':
      case 'icards':
      case 'promo':
      case 'onepage':
      case 'hotspots':
      case 'imgscroll':
      case 'chart':
      case 'flipcarousel':
      case 'svgdraw':
      case 'logogrid':
      case 'lightbox':
      case 'pdf':
      case 'hours':
      case 'code':
      case 'map':
      case 'themeheader':
      case 'themefooter':
      case 'kbsearch':
      case 'kbcats':
      case 'kbdocs':
      case 'shoplist':
      case 'shopcats':
      case 'shopcart':
        node = contentBlock(b);
        break;
      case 'logo': {
        node = h(D, 'a', { className: `b-logo b-logo--${['s', 'l'].includes(d.size) ? d.size : 'm'}`, href: '/' });
        const name = (d.text || '').trim() || MENU_CFG.siteName || 'FlowCMS';
        if (d.image && SAFE_BG.test(d.image)) node.append(h(D, 'img', { src: d.image, alt: name }));
        const mark = d.mark && !node.firstChild;
        if (mark) { node.classList.add('b-logo--mark'); node.append(h(D, 'span', { className: 'thc-mark', textContent: name.trim().charAt(0).toUpperCase() })); }
        if (d.showText || !node.firstChild || mark) node.append(h(D, 'span', { className: 'b-logo-text', textContent: name }));
        break;
      }
      case 'tabs':
      case 'accordion':
      case 'hscroll':
      case 'switcher':
      case 'unfold':
        node = itemsContainer(b);
        break;
      case 'columns': {
        const lay = ['auto', 'wide-left', 'wide-right'].includes(d.layout) ? d.layout : 'equal';
        const va = ['center', 'bottom'].includes(d.valign) ? d.valign : 'top';
        const gap = ['m', 's', 'none'].includes(d.gap) ? d.gap : 'l';
        const band = ['main', 'top', 'bar', 'bottom', 'cta'].includes(d.band) ? ` b-band b-band--${d.band}` : '';
        node = h(D, 'div', { className: `b-columns b-columns--${lay} b-valign-${va} b-gap-${gap}${band} flow-cols-${b.children.length}` });
        for (const col of b.children) {
          const c = h(D, 'div', { className: 'b-col flow-list flow-col' });
          listOf.set(c, col.children);
          fillList(c, col.children, (depthOf.get(parentOf.get(b)) || 0) + 1, 'columns');
          node.append(c);
        }
        const bs = bandStyle(d);
        node.classList.add(...bs.cls);
        for (const [k, v] of Object.entries(bs.vars)) node.style.setProperty(k, v);
        break;
      }
    }
    wrap.append(node);
    const bx = boxStyle(d, b.type);
    if (bx.cls.length) {
      wrap.classList.add('bx', ...bx.cls);
      for (const [k, v] of Object.entries(bx.vars)) wrap.style.setProperty(k, v);
    }
    return wrap;
  }

  // Fülek és harmonika a szerkesztőben: minden fül / elem tartalma egy blokklista, amibe bármilyen elem húzható.
  const openPanel = new WeakMap(); // blokk → a szerkesztőben nyitott fül / elem sorszáma
  function itemsContainer(b) {
    const d = b.data;
    itemKids(b);
    const depth = (depthOf.get(parentOf.get(b)) || 0) + 1;
    const items = d.items;
    const color = (n, k, v) => { if (/^#[0-9a-f]{6}([0-9a-f]{2})?$/i.test(d[k] || '')) n.style.setProperty(v, d[k]); };
    const panelList = (i) => {
      const c = h(D, 'div', { className: 'flow-list flow-col flow-panel' });
      listOf.set(c, b.children[i].children);
      fillList(c, b.children[i].children, depth, b.type);
      return c;
    };
    if (b.type === 'hscroll') {
      // a szerkesztőben a panelek egymás mellett, oldalra görgethetően (a rögzülés és úszás csak a kész oldalon)
      const node = h(D, 'div', { className: `b-hscroll b-hs-w-${pick(d.width, ['80', '100', '60', '45', '33'])} b-hs-g-${pick(d.gap, ['m', 'none', 's', 'l'])} is-editor` });
      color(node, 'bg', '--hs-bg'); color(node, 'fg', '--hs-fg');
      const track = h(D, 'div', { className: 'b-hs-track' });
      items.forEach((it, i) => {
        const p = h(D, 'section', { className: 'b-hs-panel' }, [h(D, 'div', { className: 'flow-hs-label', textContent: it.title || `${i + 1}. panel` }), panelList(i)]);
        for (const [k, v] of [['bg', '--hs-pbg'], ['fg', '--hs-pfg']]) if (/^#[0-9a-f]{6}([0-9a-f]{2})?$/i.test(it[k] || '')) p.style.setProperty(v, it[k]);
        track.append(p);
      });
      node.append(h(D, 'div', { className: 'b-hs-sticky' }, [track]));
      return node;
    }
    if (b.type === 'unfold') {
      // a szerkesztőben a teljes tartalom látszik; szaggatott vonal jelzi, meddig látszik a kész oldalon
      const node = h(D, 'div', { className: `b-unfold b-uf-b-${pick(d.btnStyle, ['link', 'button', 'pill', 'outline'])} b-uf-al-${pick(d.align, ['center', 'left', 'right'])} is-editor` });
      color(node, 'accent', '--uf-ac');
      const hgt = Math.max(60, Math.min(1200, Number(d.height) || 220));
      const body = h(D, 'div', { className: 'b-uf-body flow-uf-body' }, [panelList(0)]);
      const cut = h(D, 'div', { className: 'flow-uf-cut' }, [h(D, 'span', { textContent: `Eddig látszik (${hgt} px)` })]);
      cut.style.top = hgt + 'px';
      body.append(cut);
      const btn = h(D, 'span', { className: 'b-uf-btn' }, [h(D, 'span', { textContent: d.more || 'Tovább olvasom' })]);
      node.append(body, h(D, 'div', { className: 'b-uf-bar' }, [btn]));
      return node;
    }
    if (b.type === 'switcher') {
      // a szerkesztőben a váltó gombjaira kattintva választható ki a szerkesztett változat
      let style = pick(d.style, ['toggle', 'buttons', 'pill', 'underline']);
      if (style === 'toggle' && items.length !== 2) style = 'pill';
      const node = h(D, 'div', { className: `b-switch b-sw--${style} b-sw-al-${pick(d.align, ['center', 'left', 'right'])} b-sw-s-${pick(d.size, ['m', 's', 'l'])}` });
      color(node, 'accent', '--sw-ac'); color(node, 'bg', '--sw-bg'); color(node, 'fg', '--sw-fg');
      const on = Math.max(0, Math.min(items.length - 1, openPanel.has(b) ? openPanel.get(b) : (Number(d.active) || 1) - 1));
      const bar = h(D, 'div', { className: 'b-sw-bar' });
      const opt = (it, i) => {
        const t = h(D, 'button', { type: 'button', className: 'b-sw-opt' + (i === on ? ' is-active' : '') }, [h(D, 'span', { textContent: it.label || `${i + 1}. változat` })]);
        t.addEventListener('click', () => { openPanel.set(b, i); render(); });
        return t;
      };
      if (style === 'toggle') {
        const knob = h(D, 'button', { type: 'button', className: 'b-sw-knob' }, [h(D, 'span')]);
        knob.setAttribute('aria-checked', on === 1 ? 'true' : 'false');
        knob.addEventListener('click', () => { openPanel.set(b, on === 0 ? 1 : 0); render(); });
        bar.append(opt(items[0], 0), knob, opt(items[1], 1));
      } else items.forEach((it, i) => bar.append(opt(it, i)));
      const panels = h(D, 'div', { className: 'b-sw-panels' });
      items.forEach((it, i) => { const p = h(D, 'div', { className: 'b-sw-panel' }, [panelList(i)]); if (i !== on) p.hidden = true; panels.append(p); });
      node.append(bar, panels);
      return node;
    }
    if (b.type === 'tabs') {
      const style = pick(d.style, ['underline', 'pills', 'boxed', 'vertical']);
      const node = h(D, 'div', { className: `b-tabs b-tabs--${style} b-tabs-al-${pick(d.align, ['left', 'center', 'stretch'])}` });
      color(node, 'accent', '--tb-ac'); color(node, 'bg', '--tb-bg');
      const on = Math.max(0, Math.min(items.length - 1, openPanel.has(b) ? openPanel.get(b) : (Number(d.active) || 1) - 1));
      const nav = h(D, 'div', { className: 'b-tab-list', role: 'tablist' });
      const panels = h(D, 'div', { className: 'b-tab-panels' });
      items.forEach((it, i) => {
        const t = h(D, 'button', { type: 'button', className: 'b-tab' + (i === on ? ' is-active' : '') }, [h(D, 'span', { textContent: it.title || `${i + 1}. fül` })]);
        t.addEventListener('click', () => { openPanel.set(b, i); render(); });
        nav.append(t);
        const p = h(D, 'div', { className: 'b-tab-panel' }, [panelList(i)]);
        if (i !== on) p.hidden = true;
        panels.append(p);
      });
      node.append(nav, panels);
      return node;
    }
    const node = h(D, 'div', { className: `b-acc-list b-accd--${pick(d.style, ['bordered', 'separated', 'minimal', 'filled'])} b-accd-ic-${pick(d.icon, ['chevron', 'plus'])}` });
    color(node, 'accent', '--ad-ac'); color(node, 'bg', '--ad-bg');
    const on = openPanel.has(b) ? openPanel.get(b) : Math.max(0, items.findIndex((it) => it.open));
    items.forEach((it, i) => {
      const det = h(D, 'details', { className: 'b-accd' });
      if (i === on) det.open = true;
      const sum = h(D, 'summary', { className: 'b-accd-head' }, [h(D, 'span', { textContent: it.title || `${i + 1}. elem` }), h(D, 'i', { className: 'b-accd-mark' })]);
      sum.addEventListener('click', (ev) => { ev.preventDefault(); openPanel.set(b, i === on ? -1 : i); render(); });
      det.append(sum, h(D, 'div', { className: 'b-accd-body' }, [panelList(i)]));
      node.append(det);
    });
    return node;
  }

  // Menü blokk: a szerver rendereli (ugyanaz a jelölés, mint a kész oldalon), a színek CSS-változóként.
  function menuBlock(id) {
    const node = h(D, 'div', { className: 'b-menu' }, [h(D, 'div', { className: 'flow-ph', textContent: id ? '☰ Menü betöltése…' : '☰ Még nincs menü – hozz létre egyet az Admin → Menük oldalon.' })]);
    if (!id || !MENU_CFG.api) return node;
    if (!menuCache.has(id)) {
      menuCache.set(id, fetch(`${MENU_CFG.api}/${id}${document.getElementById('theme-select')?.value ? '?theme=' + encodeURIComponent(document.getElementById('theme-select').value) : ''}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then((r) => r.json()).catch(() => ({ html: '' })));
    }
    menuCache.get(id).then((m) => {
      if (!m.html) { node.firstChild.textContent = '☰ A menü üres, vagy nincs benne közzétett oldal.'; return; }
      const doc = new DOMParser().parseFromString(m.html, 'text/html'); // a DOMParser nem futtat scriptet
      const nav = D.importNode(doc.body.firstElementChild, true);
      for (const [k, v] of Object.entries(m.vars || {})) if (/^--fm-[a-z0-9]+$/.test(k) && /^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/.test(v)) nav.style.setProperty(k, v);
      node.replaceChildren(nav);
    });
    return node;
  }

  // Lista / Tartalom blokk: a szerver rendereli (ugyanúgy, mint a kész oldalon); a beállítás változásakor újrakéri
  const contentCache = new Map();
  function contentBlock(b) {
    const node = h(D, 'div', { className: 'flow-content-block' }, [h(D, 'div', { className: 'flow-ph', textContent: `${DEFS[b.type].icon} Betöltés…` })]);
    if (!CONTENT_CFG.api) return node;
    const { anim, animDur, animDelay, show, pin, ...rest } = b.data;
    // az elrendezés és stílus (bx*) a vásznon a blokk burkolóján van, a szerver ne tegye rá még egyszer
    for (const k of Object.keys(rest)) if (/^bx[A-Z]/.test(k)) delete rest[k];
    const key = JSON.stringify({ type: b.type, data: rest });
    if (!contentCache.has(key)) {
      if (contentCache.size > 50) contentCache.clear();
      contentCache.set(key, fetch(`${CONTENT_CFG.api}?b=${encodeURIComponent(key)}${CONTENT_CFG.ctx ? `&ctx=${CONTENT_CFG.ctx}` : ''}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then((r) => r.json()).catch(() => ({ html: '' })));
    }
    contentCache.get(key).then((res) => {
      if (!res.html) { node.firstChild.textContent = ['gallery', 'imagecycle', 'teamgrid', 'logogrid', 'icards', 'flipcarousel'].includes(b.type) ? 'Adj hozzá képeket a Beállítások panelen (+ Új elem).'
        : ['hotspots', 'imgscroll', 'promo'].includes(b.type) ? '🖼 Válassz egy képet a Beállítások panelen.'
        : b.type === 'chart' ? '▥ Adj meg legalább egy adatsort számokkal.'
        : b.type === 'svgdraw' ? '✎ Illessz be érvényes SVG-kódot vagy útvonalat.'
        : b.type === 'onepage' ? '⋮ Adj meg legalább egy szakaszt horgonnyal.'
        : b.type === 'pdf' ? '📄 Válassz egy PDF-fájlt a Beállítások panelen (Tallózás…).'
        : b.type === 'lightbox' ? '⤢ Add meg, mi nyíljon meg: képek, videó (YouTube, Vimeo vagy feltöltött mp4) vagy szöveg.' : (b.type === 'compare' ? '◧ Válaszd ki az „előtte” és az „utána” képet a Beállítások panelen.' : 'Nincs megjeleníthető tartalom.'); return; }
      const doc = new DOMParser().parseFromString(`<div>${res.html}</div>`, 'text/html'); // a DOMParser nem futtat scriptet
      node.replaceChildren(...[...doc.body.firstChild.childNodes].map((n) => D.importNode(n, true)));
      // a szerver hatókörös osztályainak CSS-változói (pl. .s-sc-1{--a:90deg}) közvetlenül az elemekre (CSP: nincs <style>)
      for (const [, cls, decl] of String(res.css || '').matchAll(/\.([A-Za-z][\w-]*)\{([^{}]*)\}/g)) {
        node.querySelectorAll('.' + CSS.escape(cls)).forEach((n) => {
          for (const part of decl.split(';')) {
            const m = /^\s*(--[\w-]+)\s*:\s*(.+?)\s*$/.exec(part);
            if (m) n.style.setProperty(m[1], m[2]);
          }
        });
      }
      if (['form', 'login', 'register'].includes(b.type)) { // a színek CSS-változóként (a szerver ezeket hatókörös osztállyal adná)
        node.querySelectorAll('.b-form').forEach((f) => {
          for (const [k, v] of [['--frm-ac', b.data.accent], ['--frm-bg', b.data.bg], ['--frm-fg', b.data.fg], ['--frm-field', b.data.fieldBg]]) {
            if (/^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/i.test(v || '')) f.style.setProperty(k, v);
          }
          f.addEventListener('submit', (ev) => ev.preventDefault());
        });
      }
      D.defaultView.FlowSliders?.(node);
      D.defaultView.FlowTabs?.(node);
      D.defaultView.FlowShowcase?.(node);
      D.defaultView.FlowGallery?.(node);
      D.defaultView.FlowCalendar?.(node);
      D.defaultView.FlowBooking?.(node);
      D.defaultView.FlowFbEmbed?.(node);
      D.defaultView.FlowEmbed?.(node);
      D.defaultView.FlowSearch?.(node);
      D.defaultView.FlowVisual?.(node);
      D.defaultView.FlowScrollFx?.(node);
      D.defaultView.FlowInteract?.(node);
      D.defaultView.FlowPdf?.(node);
      D.defaultView.FlowUtil?.(node);
      D.defaultView.FlowExtra?.(node);
      applySelection();
    });
    return node;
  }

  // Kép jelölőpontokkal: a vásznon a pontra kattintva kijelöli, a képre kattintva oda teszi a kijelölt pontot
  // (ha nincs kijelölt, vagy Shift lenyomva: új pontot tesz le)
  function placeHotspot(b, ev) {
    const stage = ev.target.closest('.b-hot-stage');
    if (!stage) return false;
    const arr = Array.isArray(b.data.items) ? b.data.items : (b.data.items = []);
    const spot = ev.target.closest('.b-hot-spot');
    if (spot) {
      openItems.set(b, [...stage.querySelectorAll('.b-hot-spot')].indexOf(spot));
      renderSettings();
      return true;
    }
    const r = stage.getBoundingClientRect();
    if (!r.width || !r.height) return false;
    const x = Math.round(Math.max(0, Math.min(100, (ev.clientX - r.left) / r.width * 100)));
    const y = Math.round(Math.max(0, Math.min(100, (ev.clientY - r.top) / r.height * 100)));
    let i = openItems.get(b) ?? -1;
    if (i < 0 || i >= arr.length || ev.shiftKey) {
      if (arr.length >= 30) return true;
      arr.push({ x, y, title: `${arr.length + 1}. pont`, text: '', icon: '', href: '', color: '' });
      i = arr.length - 1;
    }
    arr[i].x = x; arr[i].y = y;
    openItems.set(b, i);
    markDirty(); render(); renderSettings();
    return true;
  }

  // a szerverrel azonos horgony-név (FancyBlocks::anchor)
  function anchorId(v) {
    const m = { á: 'a', é: 'e', í: 'i', ó: 'o', ö: 'o', ő: 'o', ú: 'u', ü: 'u', ű: 'u' };
    const s = String(v || '').trim().toLowerCase().replace(/[áéíóöőúüű]/g, (c) => m[c]).replace(/#/g, '').replace(/[^a-z0-9_-]+/g, '-').replace(/^-+|-+$/g, '');
    return /^[a-z][a-z0-9_-]{0,59}$/.test(s) ? s : '';
  }

  // Csak biztonságos URL-ek a vásznon is (a szerver úgyis szűr).
  function safeUrl(u) {
    u = String(u || '').trim();
    return /^(https?:|mailto:|tel:|\/(?!\/)|#)/i.test(u) ? u : '#';
  }

  // Egyszerű szöveg közvetlen szerkesztése (formázás nélkül).
  function plain(node, b, key, ph) {
    node.textContent = b.data[key] || '';
    node.contentEditable = 'plaintext-only';
    if (node.contentEditable !== 'plaintext-only') node.contentEditable = 'true';
    node.dataset.ph = ph;
    node.classList.add('flow-edit');
    node.classList.toggle('flow-is-empty', !node.textContent);
    node.addEventListener('input', () => {
      b.data[key] = node.textContent.replace(/\s+/g, ' ').trim();
      node.classList.toggle('flow-is-empty', !node.textContent);
      markDirty(); syncPanel(b, key);
    });
    node.addEventListener('keydown', (ev) => { if (ev.key === 'Enter') { ev.preventDefault(); node.blur(); } });
    return node;
  }

  // Formázható szöveg közvetlen szerkesztése.
  function rich(node, b, key, ph) {
    node.innerHTML = canonical(b.data[key]);
    node.contentEditable = 'true';
    node.dataset.ph = ph;
    node.classList.add('flow-edit', 'flow-rich');
    node.classList.toggle('flow-is-empty', !node.textContent.trim());
    node.addEventListener('input', () => {
      b.data[key] = richValue(node);
      node.classList.toggle('flow-is-empty', !node.textContent.trim());
      markDirty();
    });
    node.addEventListener('keydown', (ev) => {
      if (ev.key === 'Enter' && !ev.isComposing) { ev.preventDefault(); D.execCommand('insertLineBreak'); }
      if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'k') { ev.preventDefault(); openLink(); }
    });
    node.addEventListener('focus', () => showFmt(node));
    // (újrarenderelés után – pl. címsorra váltáskor – az új elem kapja a fókuszt: ilyenkor a sáv marad)
    node.addEventListener('blur', () => setTimeout(() => { if (!fmt.contains(D.activeElement) && D.activeElement !== fmtTarget) hideFmt(); }, 0));
    return node;
  }

  function listEditor(b) {
    const node = h(D, b.data.ordered ? 'ol' : 'ul', { className: 'b-list flow-edit', contentEditable: 'true' });
    for (const t of (b.data.items.length ? b.data.items : [''])) node.append(h(D, 'li', { textContent: t }));
    node.addEventListener('input', () => {
      b.data.items = [...node.querySelectorAll('li')].map((li) => li.textContent.trim()).filter(Boolean);
      markDirty();
    });
    return node;
  }

  // ---------------------------------------------------------------- kijelölés, kiemelés, eszközsáv
  function select(b, scroll = false) {
    if (b !== selected) buttonState = null;
    selected = b;
    if (!wrapOf.has(b)) render(); else applySelection();
    renderSettings();
    const onPage = BAND_PANE && document.querySelector('.tabs [data-tab=page].on');
    if (!onPage) showTab('settings');
    else BAND_PANE.querySelector('details[open]')?.scrollIntoView({ block: 'nearest' });
    if (scroll && wrapOf.get(b)) wrapOf.get(b).scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  }

  function applySelection() {
    for (const [b, w] of wrapOf) {
      w.classList.toggle('is-selected', b === selected);
      w.classList.toggle('is-hover', b === hovered && b !== selected);
    }
    placeTools();
    if (navPanel && !navPanel.hidden) navSync();
  }

  // ---------------------------------------------------------------- beszúrás az elemek közé (＋ gombok és gyorsválasztó)
  // A kijelölt / egér alatti elem két oldalán (vízszintes sorban bal-jobb, egyébként fent-lent) egy-egy ＋ gomb:
  // rákattintva egy kis listából választható az új elem, amely pontosan oda kerül. „Összes elem…” = a bal oldali panel.
  const QUICK = ['paragraph', 'heading', 'button', 'image', 'logo', 'menu', 'search', 'langswitch', 'divider', 'spacer', 'columns'];
  let insBefore = null, insAfter = null, outBefore = null, outAfter = null, qins = null, pendingIns = null;
  const insOwn = (t) => !!(t && t.closest && (t.closest('.flow-ins') || t.closest('.flow-qins')));
  function buildIns() {
    const mk = (where, outer = false) => {
      const x = h(D, 'button', { type: 'button', className: 'flow-ins' + (outer ? ' flow-ins--outer' : ''), textContent: '+', hidden: true,
        title: outer ? (where === 'before' ? 'Új elem vagy sáv beszúrása e fölé a sor fölé' : 'Új elem vagy sáv beszúrása e alá a sor alá') : (where === 'before' ? 'Új elem beszúrása elé' : 'Új elem beszúrása mögé') });
      x.addEventListener('mousedown', (ev) => ev.preventDefault());
      x.addEventListener('click', (ev) => {
        ev.stopPropagation();
        const b = x._block; if (!b) return;
        const arr = parentOf.get(b), i = arr.indexOf(b);
        openQuickIns({ arr, at: where === 'before' ? i : i + 1 }, x.getBoundingClientRect(), null);
      });
      D.body.append(x);
      return x;
    };
    insBefore = mk('before'); insAfter = mk('after');
    outBefore = mk('before', true); outAfter = mk('after', true);
    qins = h(D, 'div', { className: 'flow-qins', hidden: true });
    D.body.append(qins);
  }
  function hideIns() { if (insBefore) for (const x of [insBefore, insAfter, outBefore, outAfter]) x.hidden = true; }
  function placeIns(w, b) {
    if (!insBefore) return;
    if (!w || (qins && !qins.hidden)) { hideIns(); return; }
    const list = w.parentElement, win = D.defaultView;
    const cs = list ? win.getComputedStyle(list) : null;
    const row = !!cs && /flex/.test(cs.display) && !/column/.test(cs.flexDirection) && w.offsetWidth < list.clientWidth - 4;
    const r = w.getBoundingClientRect(), sx = win.scrollX, sy = win.scrollY, R = 11;
    const put = (x, px, py) => { x._block = b; x.hidden = false; x.classList.toggle('is-row', row); x.style.left = `${px - R + sx}px`; x.style.top = `${py - R + sy}px`; };
    if (row) { put(insBefore, r.left, r.top + r.height / 2); put(insAfter, r.right, r.top + r.height / 2); }
    else { put(insBefore, r.left + r.width / 2, r.top); put(insAfter, r.left + r.width / 2, r.bottom); }
    // a tároló (pl. a fejléc egy sávja) elé / mögé is: így sorok, sávok közé is lehet új elemet tenni
    const ow = list && list.closest('.flow-block'), ob = ow && blockOf.get(ow);
    if (ob && parentOf.get(ob)) {
      const o = ow.getBoundingClientRect(), cx = o.left + Math.min(o.width - 60, Math.max(60, o.width * 0.5));
      const put2 = (x, py) => { x._block = ob; x.hidden = false; x.style.left = `${cx - R + sx}px`; x.style.top = `${py - R + sy}px`; };
      put2(outBefore, Math.max(o.top, R + 2)); put2(outAfter, o.bottom);
    } else { outBefore.hidden = true; outAfter.hidden = true; }
  }
  function clearPendingIns() {
    pendingIns = null;
    document.getElementById('palette')?.classList.remove('is-inserting');
    document.getElementById('pal-ins-hint')?.remove();
  }
  function closeQuickIns() { if (qins) { qins.hidden = true; qins.textContent = ''; } applySelection(); }
  function openQuickIns(target, rect, anchor) {
    const depth = depthOf.get(target.arr) || 0, parent = parentTypeOf.get(target.arr) || '';
    qins.textContent = '';
    qins.append(h(D, 'div', { className: 'flow-qins-title', textContent: 'Mit szúrjunk be ide?' }));
    const grid = h(D, 'div', { className: 'flow-qins-grid' });
    const add = (type) => {
      closeQuickIns();
      const b = newBlock(type);
      target.arr.splice(Math.min(target.at, target.arr.length), 0, b);
      markDirty(); select(b, true);
    };
    for (const t of QUICK) {
      if (!DEFS[t] || !fits(depth, parent, t)) continue;
      const it = h(D, 'button', { type: 'button', className: 'flow-qins-item' }, [h(D, 'span', { className: 'flow-qins-ic', textContent: DEFS[t].icon }), h(D, 'span', { textContent: DEFS[t].label })]);
      it.addEventListener('click', (ev) => { ev.stopPropagation(); add(t); });
      grid.append(it);
    }
    const all = h(D, 'button', { type: 'button', className: 'flow-qins-all', textContent: 'Összes elem a bal oldali panelen…' });
    all.addEventListener('click', (ev) => {
      ev.stopPropagation(); closeQuickIns();
      pendingIns = target;
      showTab('elements');
      const pal = document.getElementById('palette');
      if (pal) {
        pal.classList.add('is-inserting');
        if (!document.getElementById('pal-ins-hint')) {
          const hint = el('div', { id: 'pal-ins-hint', className: 'pal-ins-hint' }, [el('span', { textContent: 'Kattints egy elemre: oda kerül, ahol a ＋ jelre kattintottál.' })]);
          const x = el('button', { type: 'button', textContent: 'Mégse' });
          x.addEventListener('click', clearPendingIns);
          hint.append(x);
          pal.prepend(hint);
        }
      }
      document.getElementById('palette-search')?.focus();
    });
    const close = h(D, 'button', { type: 'button', className: 'flow-qins-x', textContent: '✕', title: 'Bezárás' });
    close.addEventListener('click', (ev) => { ev.stopPropagation(); closeQuickIns(); });
    qins.append(close, grid, all);
    qins.hidden = false;
    hideIns();
    const win = D.defaultView, sx = win.scrollX, sy = win.scrollY;
    const wq = qins.offsetWidth, hq = qins.offsetHeight;
    let x = rect.left + rect.width / 2 - wq / 2, y = rect.bottom + 6;
    if (y + hq > win.innerHeight - 4) y = Math.max(4, rect.top - hq - 6);
    x = Math.max(4, Math.min(x, win.innerWidth - wq - 4));
    qins.style.left = `${x + sx}px`; qins.style.top = `${y + sy}px`;
  }

  function placeTools() {
    if (!tools) return;
    const b = hovered || selected;
    const w = b && wrapOf.get(b);
    // Húzás közben a sávot nem rejtjük el (display:none megszakítaná a húzást Chrome-ban), csak áttetszővé tesszük.
    tools.classList.toggle('is-faded', !!drag);
    if (drag) { hideIns(); return; }
    placeIns(w, b);
    if (!w) { tools.hidden = true; return; }
    const arr = parentOf.get(b), i = arr.indexOf(b);
    tools.querySelector('.flow-tools-label').textContent = `${DEFS[b.type].icon} ${DEFS[b.type].label}${b.data.anim !== 'none' ? ' ✨' : ''}`;
    tools.querySelector('[data-act=up]').disabled = i === 0;
    tools.querySelector('[data-act=down]').disabled = i === arr.length - 1;
    tools._block = b;
    tools.hidden = false;
    const r = w.getBoundingClientRect();
    tools.style.top = `${Math.max(0, r.top + D.defaultView.scrollY - tools.offsetHeight)}px`;
    tools.style.left = `${r.left + D.defaultView.scrollX}px`;
  }

  function buildTools() {
    tools = h(D, 'div', { className: 'flow-tools', hidden: true });
    const btn = (act, text, title) => { const x = h(D, 'button', { type: 'button', textContent: text, title }); x.dataset.act = act; return x; };
    // A fogantyú <span>: a gombok (all:unset stílussal) nem minden böngészőben húzhatók.
    const handle = h(D, 'span', { className: 'flow-handle', textContent: '⠿', title: 'Húzd a mozgatáshoz', draggable: true });
    handle.dataset.act = 'drag';
    tools.append(handle, h(D, 'span', { className: 'flow-tools-label' }), btn('up', '↑', 'Feljebb (Alt+↑)'), btn('down', '↓', 'Lejjebb (Alt+↓)'),
      btn('copy', '⧉', 'Másolás'), btn('del', '✕', 'Törlés (Delete)'));
    tools.addEventListener('mousedown', (ev) => { if (ev.target !== handle) ev.preventDefault(); });
    tools.addEventListener('click', (ev) => {
      const b = tools._block;
      if (!b) return;
      const act = ev.target.dataset && ev.target.dataset.act;
      if (!act || act === 'drag') { select(b); return; }
      action(act, b);
    });
    handle.addEventListener('dragstart', (ev) => {
      const b = tools._block;
      drag = { block: b, from: parentOf.get(b) };
      ev.dataTransfer.effectAllowed = 'move';
      ev.dataTransfer.setData('text/plain', b.type);
      const w = wrapOf.get(b);
      ev.dataTransfer.setDragImage(w, 20, 20);
      requestAnimationFrame(() => { w.classList.add('is-dragging'); tools.classList.add('is-faded'); });
    });
    handle.addEventListener('dragend', endDrag);
    D.body.append(tools);
  }

  function action(act, b) {
    const arr = parentOf.get(b), i = arr.indexOf(b);
    if (act === 'up' && i > 0) { arr.splice(i, 1); arr.splice(i - 1, 0, b); }
    else if (act === 'down' && i < arr.length - 1) { arr.splice(i, 1); arr.splice(i + 1, 0, b); }
    else if (act === 'copy') { const c = clone(b); arr.splice(i + 1, 0, c); b = c; }
    else if (act === 'del') {
      arr.splice(i, 1); markDirty();
      if (selected === b) { selected = null; renderSettings(); }
      hovered = null; render(); return;
    } else return;
    markDirty(); selected = b; render(); renderSettings();
    wrapOf.get(b).scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  }


  // ---------------------------------------------------------------- elemtérkép (navigátor): az elemek fa szerkezetben
  // Úszó panel a vászon fölött. Sorra kattintva kijelöl, fölé víve kiemel a vásznon, húzással átrendez –
  // tárolók (oszlopok, fülek, harmonika…) közé és ki is, ugyanazokkal a szabályokkal, mint a vásznon.
  const navToggle = document.getElementById('nav-toggle');
  let navPanel = null, navTree = null, navDrag = null, navMark = null, navLastSel = null;
  const navRowOf = new Map();          // blokk → sor
  const navClosed = new WeakSet();     // összecsukott tárolók
  const navText = (b) => {
    const d = b.data || {};
    const raw = [d.text, d.title, d.label, d.heading, d.name, d.alt].find((v) => typeof v === 'string' && v.trim() !== '') || '';
    const t = raw.replace(/<[^>]*>/g, ' ').replace(/&nbsp;/g, ' ').replace(/&amp;/g, '&').replace(/\s+/g, ' ').trim();
    return t.length > 34 ? t.slice(0, 33) + '…' : t;
  };
  const slotName = (b, i) => {
    if (b.type === 'columns') return `${i + 1}. oszlop`;
    const it = (b.data && Array.isArray(b.data.items) && b.data.items[i]) || {};
    const t = String(it.title || it.label || it.name || it.heading || '').replace(/<[^>]*>/g, '').trim();
    return t ? `${i + 1}. ${t.length > 28 ? t.slice(0, 27) + '…' : t}` : `${i + 1}. panel`;
  };
  const inside = (b, arr) => (b.children || []).some((c) => c.children === arr || (c.children || []).some((x) => inside(x, arr)));

  function buildNav() {
    navPanel = el('aside', { className: 'nav-panel', id: 'nav-panel', hidden: true });
    navPanel.setAttribute('aria-label', 'Elemtérkép');
    const head = el('div', { className: 'nav-head' }, [el('b', { textContent: 'Elemtérkép' }),
      el('button', { type: 'button', className: 'nav-btn', title: 'Mind kinyit', textContent: '⊞' }),
      el('button', { type: 'button', className: 'nav-btn', title: 'Mind összecsuk', textContent: '⊟' }),
      el('button', { type: 'button', className: 'nav-btn', title: 'Bezárás', textContent: '✕' })]);
    const [openAll, closeAll, x] = head.querySelectorAll('button');
    openAll.addEventListener('click', () => { const walk = (l) => l.forEach((b) => { navClosed.delete(b); (b.children || []).forEach((c) => walk(c.children || [])); }); walk(blocks); renderNav(); });
    closeAll.addEventListener('click', () => { const walk = (l) => l.forEach((b) => { if (isCont(b.type)) navClosed.add(b); (b.children || []).forEach((c) => walk(c.children || [])); }); walk(blocks); renderNav(); });
    x.addEventListener('click', () => toggleNav(false));
    navTree = el('div', { className: 'nav-tree', role: 'tree' });
    navMark = el('div', { className: 'nav-mark' });
    navPanel.append(head, navTree, el('p', { className: 'nav-hint', textContent: 'Húzd a sorokat az átrendezéshez – oszlopba, fülre, panelbe is. Kattintás: kijelölés.' }));
    document.body.append(navPanel);
    // a fejlécnél fogva arrébb húzható; a helye megmarad
    let mv = null;
    head.addEventListener('pointerdown', (ev) => { if (ev.target.closest('button')) return; const r = navPanel.getBoundingClientRect(); mv = [ev.clientX - r.left, ev.clientY - r.top]; head.setPointerCapture(ev.pointerId); });
    head.addEventListener('pointermove', (ev) => {
      if (!mv) return;
      navPanel.style.left = Math.max(0, Math.min(innerWidth - 80, ev.clientX - mv[0])) + 'px';
      navPanel.style.top = Math.max(0, Math.min(innerHeight - 40, ev.clientY - mv[1])) + 'px';
      navPanel.style.right = 'auto';
    });
    head.addEventListener('pointerup', () => { if (!mv) return; mv = null; try { localStorage.setItem('flowNavPos', JSON.stringify([navPanel.style.left, navPanel.style.top])); } catch { /* privát mód */ } });
    try { const pos = JSON.parse(localStorage.getItem('flowNavPos') || 'null'); if (pos) { navPanel.style.left = pos[0]; navPanel.style.top = pos[1]; navPanel.style.right = 'auto'; } } catch { /* nincs mentve */ }
    navTree.addEventListener('dragover', navOver);
    navTree.addEventListener('drop', navDrop);
    navTree.addEventListener('dragleave', (ev) => { if (!navTree.contains(ev.relatedTarget)) navMark.remove(); });
    navTree.addEventListener('mouseleave', () => { if (hovered) { hovered = null; applySelection(); } });
  }
  function toggleNav(on = navPanel?.hidden ?? true) {
    if (!navPanel) buildNav();
    navPanel.hidden = !on;
    navToggle?.setAttribute('aria-pressed', String(on));
    navToggle?.classList.toggle('is-on', on);
    try { localStorage.setItem('flowNavOpen', on ? '1' : '0'); } catch { /* privát mód */ }
    if (on) renderNav();
  }
  navToggle?.addEventListener('click', () => toggleNav());
  document.addEventListener('keydown', (ev) => { if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'i') { ev.preventDefault(); toggleNav(); } });

  function renderNav() {
    if (!navPanel || navPanel.hidden) return;
    navRowOf.clear();
    const frag = document.createDocumentFragment();
    const list = (arr, depth) => {
      if (!arr.length && depth > 0) {
        const e = el('div', { className: 'nav-row nav-empty', textContent: 'üres – húzz ide elemet' });
        e.style.setProperty('--d', depth);
        e._arr = arr; e._at = 0;
        frag.append(e);
      }
      arr.forEach((b, i) => {
        const def = DEFS[b.type] || { label: b.type, icon: '▫' };
        const cont = isCont(b.type);
        const closed = navClosed.has(b);
        const row = el('div', { className: 'nav-row' + (cont ? ' is-cont' : ''), draggable: true }, [
          el('button', { type: 'button', className: 'nav-caret', textContent: cont ? (closed ? '▸' : '▾') : '', tabIndex: -1 }),
          el('span', { className: 'nav-ic', textContent: def.icon }),
          el('span', { className: 'nav-lbl', textContent: def.label }),
          el('span', { className: 'nav-sub', textContent: navText(b) }),
        ]);
        row.setAttribute('role', 'treeitem');
        if (cont) row.setAttribute('aria-expanded', String(!closed));
        row.style.setProperty('--d', depth);
        row._block = b; row._arr = arr; row._at = i;
        navRowOf.set(b, row);
        row.addEventListener('click', (ev) => {
          if (ev.target.closest('.nav-caret')) { if (cont) { closed ? navClosed.delete(b) : navClosed.add(b); renderNav(); } return; }
          select(b, true);
        });
        row.addEventListener('mouseenter', () => { if (!navDrag && hovered !== b) { hovered = b; applySelection(); } });
        row.addEventListener('dragstart', (ev) => {
          navDrag = b;
          ev.dataTransfer.effectAllowed = 'move';
          ev.dataTransfer.setData('text/plain', b.type);
          requestAnimationFrame(() => row.classList.add('is-dragging'));
        });
        row.addEventListener('dragend', () => { navDrag = null; navMark.remove(); row.classList.remove('is-dragging'); });
        frag.append(row);
        if (cont && !closed) {
          (b.children || []).forEach((slot, si) => {
            if (b.type !== 'columns' || b.children.length > 0) {
              const s = el('div', { className: 'nav-row nav-slot', textContent: slotName(b, si) });
              s.style.setProperty('--d', depth + 1);
              s._arr = slot.children; s._at = slot.children.length; s._slot = true;
              frag.append(s);
            }
            list(slot.children, depth + 2);
          });
        }
      });
    };
    list(blocks, 0);
    if (!blocks.length) frag.append(el('p', { className: 'nav-hint', textContent: 'Még nincs elem. Húzz ide egyet a bal oldali listából.' }));
    navTree.replaceChildren(frag);
    navLastSel = undefined;
    navSync();
  }
  function navSync() {
    for (const [b, row] of navRowOf) {
      row.classList.toggle('is-selected', b === selected);
      row.classList.toggle('is-hover', b === hovered && b !== selected);
    }
    if (selected !== navLastSel) { navLastSel = selected; navRowOf.get(selected)?.scrollIntoView({ block: 'nearest' }); }
  }
  // hova kerülne: [tömb, index] a sor és az egér helyzete alapján (felső fele elé, alsó fele mögé; tárolócím: bele)
  function navWhere(ev) {
    const row = ev.target.closest && ev.target.closest('.nav-row');
    if (!row || row._block === navDrag) return null;
    if (row._slot || row.classList.contains('nav-empty')) return { arr: row._arr, at: row._arr.length, row, into: true };
    const r = row.getBoundingClientRect();
    const after = ev.clientY > r.top + r.height / 2;
    return { arr: row._arr, at: row._at + (after ? 1 : 0), row, after };
  }
  const navOk = (w) => w && navDrag && !inside(navDrag, w.arr)
    && fits(depthOf.get(w.arr) || 0, parentTypeOf.get(w.arr) || '', navDrag.type, navDrag);
  function navOver(ev) {
    if (!navDrag) return;
    const w = navWhere(ev);
    if (!navOk(w)) { navMark.remove(); ev.dataTransfer.dropEffect = 'none'; return; }
    ev.preventDefault();
    ev.dataTransfer.dropEffect = 'move';
    navMark.className = 'nav-mark' + (w.into ? ' is-into' : '');
    navMark.style.setProperty('--d', Number(w.row.style.getPropertyValue('--d')) + (w.into ? 1 : 0));
    if (w.into) w.row.after(navMark);
    else if (w.after) {
      // a tároló sora után: a teljes (kinyitott) részfája után
      let last = w.row;
      const d = Number(w.row.style.getPropertyValue('--d'));
      while (last.nextElementSibling && last.nextElementSibling !== navMark && Number(last.nextElementSibling.style.getPropertyValue('--d')) > d) last = last.nextElementSibling;
      last.after(navMark);
    } else w.row.before(navMark);
  }
  function navDrop(ev) {
    if (!navDrag) return;
    ev.preventDefault();
    const w = navWhere(ev);
    navMark.remove();
    const b = navDrag, ok = navOk(w);
    navDrag = null;
    if (!ok) return;
    const from = parentOf.get(b), i = from.indexOf(b);
    let at = w.at;
    if (from === w.arr && i < at) at--;
    if (from === w.arr && i === at) { renderNav(); return; }
    from.splice(i, 1);
    w.arr.splice(Math.min(at, w.arr.length), 0, b);
    markDirty(); selected = b; render(); renderSettings();
    wrapOf.get(b)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  }
  try { if (localStorage.getItem('flowNavOpen') === '1') setTimeout(() => toggleNav(true), 0); } catch { /* privát mód */ }

  // ---------------------------------------------------------------- formázó sáv (a vásznon)
  let fmtTarget = null, savedRange = null;
  function buildFmt() {
    fmt = h(D, 'div', { className: 'flow-fmt', hidden: true });
    const b = (label, title, cmd) => {
      const x = h(D, 'button', { type: 'button', innerHTML: label, title });
      x.dataset.cmd = cmd;
      x.addEventListener('mousedown', (ev) => ev.preventDefault()); // a kijelölés megmarad
      return x;
    };
    const link = h(D, 'input', { type: 'text', className: 'flow-link', placeholder: 'https://… vagy /oldal – Enter', hidden: true });
    // Szöveg blokknál: bekezdés/címsor és betűtípus közvetlenül a sávból
    const sel = (cls, title, opts) => {
      const x = h(D, 'select', { className: cls, title }, opts.map(([v, l]) => h(D, 'option', { value: v, textContent: l, className: fontCls(cls === 'flow-fmt-font' ? v : '') })));
      x.addEventListener('change', () => setTextProp(cls === 'flow-fmt-tag' ? 'tag' : 'font', x.value));
      x.addEventListener('blur', () => setTimeout(() => { if (!fmt.contains(D.activeElement) && D.activeElement !== fmtTarget) hideFmt(); }, 0));
      return x;
    };
    const textOpts = h(D, 'span', { className: 'flow-fmt-text' }, [
      sel('flow-fmt-tag', 'Bekezdés vagy címsor', TEXT_TAGS.map(([v, l]) => [v, v === 'p' ? 'Bekezdés' : l.replace(/ –.*/, '')])),
      sel('flow-fmt-font', 'Betűtípus', FONTS),
      h(D, 'span', { className: 'flow-fmt-sep' }),
    ]);
    fmt.append(textOpts,
      b('<b>B</b>', 'Félkövér (Ctrl+B)', 'bold'), b('<i>I</i>', 'Dőlt (Ctrl+I)', 'italic'), b('<u>U</u>', 'Aláhúzott (Ctrl+U)', 'underline'),
      b('<s>S</s>', 'Áthúzott', 'strikeThrough'), b('🔗', 'Hivatkozás (Ctrl+K)', 'link'), b('⛓̸', 'Hivatkozás eltávolítása', 'unlink'),
      b('🖼', 'Kép beszúrása a médiatárból', 'image'),
      b('T<sub>×</sub>', 'Formázás törlése', 'clear'), link);
    fmt.addEventListener('click', (ev) => {
      const btn = ev.target.closest('button');
      const cmd = btn && btn.dataset.cmd;
      if (!cmd || !fmtTarget) return;
      if (cmd === 'link') { openLink(); return; }
      if (cmd === 'image') { insertImage(); return; }
      fmtTarget.focus();
      if (cmd === 'clear') { D.execCommand('removeFormat'); D.execCommand('unlink'); } else D.execCommand(cmd);
      fmtTarget.dispatchEvent(new Event('input'));
      refreshFmt();
    });
    link.addEventListener('keydown', (ev) => {
      if (ev.key === 'Escape') { link.hidden = true; fmtTarget.focus(); return; }
      if (ev.key !== 'Enter') return;
      ev.preventDefault();
      const url = link.value.trim();
      link.hidden = true;
      fmtTarget.focus();
      if (savedRange) { const s = D.getSelection(); s.removeAllRanges(); s.addRange(savedRange); }
      if (!url) D.execCommand('unlink');
      else D.execCommand('createLink', false, /^(https?:|mailto:|tel:|\/|#)/i.test(url) ? url : 'https://' + url);
      fmtTarget.dispatchEvent(new Event('input'));
    });
    link.addEventListener('blur', () => setTimeout(() => { if (fmtTarget && D.activeElement !== fmtTarget) { link.hidden = true; hideFmt(); } }, 0));
    D.addEventListener('selectionchange', refreshFmt);
    D.body.append(fmt);
  }
  function showFmt(node) {
    fmtTarget = node; fmt.hidden = false;
    const b = blockOf.get(node.closest('.flow-block'));
    const isText = !!b && b.type === 'paragraph';
    fmt.querySelector('.flow-fmt-text').hidden = !isText;
    if (isText) {
      fmt.querySelector('.flow-fmt-tag').value = b.data.tag || 'p';
      fmt.querySelector('.flow-fmt-font').value = FONTS.some(([v]) => v === b.data.font) ? b.data.font : '';
    }
    const r = node.getBoundingClientRect();
    fmt.style.top = `${r.bottom + D.defaultView.scrollY + 8}px`; // az elem alá, hogy ne takarja az eszközsávot
    fmt.style.left = `${r.left + D.defaultView.scrollX}px`;
    refreshFmt();
  }
  function hideFmt() { fmt.hidden = true; fmtTarget = null; }
  // Típus (bekezdés/címsor) vagy betűtípus váltása a formázó sávból: újrarenderelés, a szerkesztés folytatható.
  function setTextProp(key, value) {
    const w = fmtTarget && fmtTarget.closest('.flow-block');
    const b = w && blockOf.get(w);
    if (!b) return;
    b.data[key] = value;
    markDirty(); render();
    if (b === selected) renderSettings();
    const node = wrapOf.get(b) && wrapOf.get(b).querySelector('.flow-rich');
    if (!node) return;
    node.focus();
    const r = D.createRange(); r.selectNodeContents(node); r.collapse(false);
    const s = D.getSelection(); s.removeAllRanges(); s.addRange(r);
    showFmt(node);
  }
  function refreshFmt() {
    if (!fmt || fmt.hidden) return;
    for (const x of fmt.querySelectorAll('button[data-cmd]')) {
      if (['bold', 'italic', 'underline', 'strikeThrough'].includes(x.dataset.cmd)) x.classList.toggle('on', D.queryCommandState(x.dataset.cmd));
    }
  }
  // Kép beszúrása a kurzor helyére (szöveg, idézet, táblázatcella)
  function insertImage() {
    const target = fmtTarget, sel = D.getSelection();
    if (!target) return;
    const range = sel.rangeCount && target.contains(sel.getRangeAt(0).startContainer) ? sel.getRangeAt(0).cloneRange() : null;
    openPicker((file) => {
      target.focus();
      const s = D.getSelection(); s.removeAllRanges();
      if (range) s.addRange(range); else { const r = D.createRange(); r.selectNodeContents(target); r.collapse(false); s.addRange(r); }
      const inCell = !!target.closest('td,th');
      D.execCommand('insertHTML', false, `<img src="${esc(file.url)}" alt="${esc(file.alt || '')}" class="ri ri-${inCell ? 's' : 'm'} ri-${inCell ? 'inline' : 'center'}">`);
      target.dispatchEvent(new Event('input'));
    });
  }
  // Kép kijelölése a szövegben: méret, igazítás, helyettesítő szöveg, törlés
  let imgBar = null, imgSel = null;
  function buildImgBar() {
    imgBar = h(D, 'div', { className: 'flow-imgbar', hidden: true });
    const btn = (label, title, fn) => { const x = h(D, 'button', { type: 'button', textContent: label, title }); x.addEventListener('mousedown', (e) => e.preventDefault()); x.addEventListener('click', fn); return x; };
    const sizes = h(D, 'span', { className: 'flow-imgbar-group' }, IMG_SIZES.map(([v, l]) => { const x = btn(l, `Méret: ${l.toLowerCase()}`, () => setImg('size', v)); x.dataset.size = v; return x; }));
    const aligns = h(D, 'span', { className: 'flow-imgbar-group' }, IMG_ALIGNS.map(([v, l]) => { const x = btn(l, `Igazítás: ${l.slice(2).toLowerCase()}`, () => setImg('align', v)); x.dataset.align = v; return x; }));
    const alt = h(D, 'input', { type: 'text', className: 'flow-imgbar-alt', placeholder: 'Helyettesítő szöveg (mit ábrázol?)' });
    alt.addEventListener('input', () => { if (!imgSel) return; imgSel.setAttribute('alt', alt.value); changed(); });
    const del = btn('✕', 'Kép törlése', () => { if (!imgSel) return; const host = imgSel.closest('.flow-rich'); imgSel.remove(); imgSel = null; hideImgBar(); host?.dispatchEvent(new Event('input')); });
    imgBar.append(sizes, aligns, alt, del);
    D.body.append(imgBar);
  }
  function changed() { imgSel?.closest('.flow-rich')?.dispatchEvent(new Event('input')); }
  function setImg(kind, v) {
    if (!imgSel) return;
    const list = kind === 'size' ? IMG_SIZES : IMG_ALIGNS;
    for (const [x] of list) imgSel.classList.remove(`ri-${x}`);
    imgSel.classList.add(`ri-${v}`);
    changed(); showImgBar(imgSel);
  }
  function showImgBar(img) {
    if (!imgBar) buildImgBar();
    if (imgSel && imgSel !== img) imgSel.classList.remove('flow-img-sel');
    imgSel = img; img.classList.add('flow-img-sel');
    imgBar.hidden = false;
    for (const x of imgBar.querySelectorAll('[data-size]')) x.classList.toggle('on', x.dataset.size === imgOpt(img, IMG_SIZES, 'auto'));
    for (const x of imgBar.querySelectorAll('[data-align]')) x.classList.toggle('on', x.dataset.align === imgOpt(img, IMG_ALIGNS, 'inline'));
    const alt = imgBar.querySelector('.flow-imgbar-alt');
    if (D.activeElement !== alt) alt.value = img.getAttribute('alt') || '';
    const r = img.getBoundingClientRect();
    imgBar.style.top = `${r.bottom + D.defaultView.scrollY + 8}px`;
    imgBar.style.left = `${Math.max(8, r.left + D.defaultView.scrollX)}px`;
  }
  function hideImgBar() { if (imgBar) imgBar.hidden = true; if (imgSel) imgSel.classList.remove('flow-img-sel'); imgSel = null; }

  function openLink() {
    const s = D.getSelection();
    if (!fmtTarget || !s.rangeCount) return;
    savedRange = s.getRangeAt(0).cloneRange();
    const n = s.anchorNode && (s.anchorNode.nodeType === 1 ? s.anchorNode : s.anchorNode.parentElement);
    const a = n && n.closest('a');
    const link = fmt.querySelector('.flow-link');
    link.value = a ? a.getAttribute('href') : '';
    link.hidden = false; link.focus();
  }

  // ---------------------------------------------------------------- drag & drop a vásznon
  const draggedType = () => drag && (drag.type || drag.block.type);
  function targetList(target) {
    const list = target.closest ? target.closest('.flow-list') : null;
    if (list) return list;
    return (target === D.body || target === D.documentElement || (target.closest && target.closest('main'))) ? root : null;
  }
  function dropIndex(list, y) {
    const cards = [...list.children].filter((c) => c.classList.contains('flow-block') && !c.classList.contains('is-dragging'));
    const i = cards.findIndex((c) => { const r = c.getBoundingClientRect(); return y < r.top + r.height / 2; });
    return i === -1 ? { index: cards.length, before: null } : { index: i, before: cards[i] };
  }
  const allowed = (list) => fits(Number(list.dataset.depth || 0), list.dataset.parent || '', draggedType(), drag.type ? null : drag.block)
    && !(drag.block && drag.block !== undefined && wrapOf.get(drag.block)?.contains(list)); // magába nem húzható

  function onDragOver(ev) {
    if (!drag) return;
    ev.preventDefault(); // a szerkeszthető mezők se fogadjanak szöveg-dobást
    const list = targetList(ev.target);
    if (!list || !allowed(list)) { marker.remove(); ev.dataTransfer.dropEffect = 'none'; return; }
    ev.dataTransfer.dropEffect = drag.type ? 'copy' : 'move';
    const { before } = dropIndex(list, ev.clientY);
    if (before) list.insertBefore(marker, before); else list.append(marker);
    tools.classList.add('is-faded');
  }
  function onDrop(ev) {
    if (!drag) return;
    ev.preventDefault();
    const list = targetList(ev.target);
    marker.remove();
    if (!list || !allowed(list)) { endDrag(); return; }
    const target = listOf.get(list);
    const { index } = dropIndex(list, ev.clientY);
    let b;
    if (drag.type) b = newBlock(drag.type);
    else { b = drag.block; drag.from.splice(drag.from.indexOf(b), 1); }
    target.splice(Math.min(index, target.length), 0, b);
    drag = null;
    markDirty(); render(); select(b);
  }
  function endDrag() {
    drag = null;
    if (marker) marker.remove();
    for (const w of wrapOf.values()) w.classList.remove('is-dragging');
    if (D) applySelection();
  }

  // ---------------------------------------------------------------- beállítások panel
  let pageBg = null; // az oldal saját háttere (Oldal fül → Háttér)
  // ---------------------------------------------------------------- sávonkénti megjelenés (fejléc, lábléc, oldalsáv: Megjelenés fül)
  // Ugyanaz, mint a szerveren a BlockRenderer::bandStyle().
  function bandStyle(d) {
    const cls = [], vars = {};
    for (const [k, v, c] of [['bandBg', '--band-bg', 'b-cols-bg'], ['bandFg', '--band-fg', 'b-cols-fg'], ['bandAcc', '--band-acc', 'b-cols-acc'], ['bandLineC', '--band-lc', '']]) {
      if (!/^#[0-9a-f]{6}([0-9a-f]{2})?$/i.test(d[k] || '')) continue;
      vars[v] = String(d[k]).toLowerCase(); if (c) cls.push(c);
    }
    for (const [k, v, c, max] of [['bandPy', '--band-py', 'b-cols-py', 200], ['bandH', '--band-h', 'b-cols-h', 400]]) {
      if (d[k] === '' || d[k] == null || !Number.isFinite(Number(d[k]))) continue;
      vars[v] = Math.max(0, Math.min(max, Math.round(Number(d[k])))) + 'px'; cls.push(c);
    }
    if (['s', 'm', 'l'].includes(d.bandFs)) cls.push('b-fs-' + d.bandFs);
    if (['none', 'top', 'bottom', 'both'].includes(d.bandLine)) cls.push('b-line-' + d.bandLine);
    return { cls, vars };
  }
  const BAND_PANE = document.getElementById('band-styles');
  const BAND_NAMES = { '': 'Sor', main: 'Fő sor', top: 'Felső sáv', bar: 'Menüsáv', bottom: 'Alsó sáv', cta: 'Felhívó sáv' };
  const BAND_KEYS = ['bandBg', 'bandFg', 'bandAcc', 'bandPy', 'bandH', 'bandFs', 'bandLine', 'bandLineC'];
  // a kijelölt elemet tartalmazó legfelső szintű Oszlopok (sáv)
  function bandOf(b) {
    let cur = b, guard = 0;
    while (cur && guard++ < 6) {
      const arr = parentOf.get(cur);
      if (arr === blocks) return cur.type === 'columns' ? cur : null;
      const w = wrapOf.get(cur), ow = w && w.parentElement && w.parentElement.closest('.flow-block');
      cur = ow ? blockOf.get(ow) : null;
    }
    return null;
  }
  let bandOpen = null;
  function renderBands() {
    if (!BAND_PANE) return;
    const bands = blocks.filter((x) => x.type === 'columns');
    const cur = selected ? (selected.type === 'columns' && parentOf.get(selected) === blocks ? selected : bandOf(selected)) : null;
    if (cur) bandOpen = cur;
    const box = el('div', { className: 'settings band-settings' }, [el('h3', { className: 'band-h', textContent: 'Sávok megjelenése' }),
      el('p', { className: 'muted small', textContent: 'Minden sor (sáv) külön színezhető és alakítható. Kattints a vásznon egy sávra vagy elemére: itt az ő beállításai nyílnak ki. Üres mező = a téma beállítása.' })]);
    if (!bands.length) box.append(el('p', { className: 'muted small', textContent: 'Ebben a részben még nincs sáv (Oszlopok elem). Szúrj be egyet a ＋ jellel vagy a bal oldali panelről.' }));
    bands.forEach((b, i) => {
      const d = b.data;
      const set = BAND_KEYS.some((k) => d[k] !== undefined && d[k] !== '' && d[k] !== null);
      const det = el('details', { className: 'band-card' + (set ? ' is-set' : '') + (b === cur ? ' is-current' : '') });
      det.open = b === bandOpen;
      det.addEventListener('toggle', () => { if (det.open) { bandOpen = b; for (const o of BAND_PANE.querySelectorAll('details.band-card')) if (o !== det) o.open = false; } });
      const sum = el('summary', {}, [el('span', { className: 'band-n', textContent: String(i + 1) }), el('span', { textContent: BAND_NAMES[d.band || ''] || 'Sor' }), set ? el('span', { className: 'band-dot', title: 'Egyéni beállítás' }) : null]);
      sum.addEventListener('mouseenter', () => { hovered = b; applySelection(); });
      det.append(sum);
      const g = (t) => el('h4', { className: 'field-group', textContent: t });
      det.append(field(b, { k: 'band', t: 'select', label: 'Sáv típusa (a téma színeivel)', re: true, opts: [['', 'Nincs (sima sor)'], ['main', 'Fő sor'], ['top', 'Felső elérhetőségi sáv'], ['bar', 'Menüsáv (sötét)'], ['bottom', 'Alsó sáv vonallal'], ['cta', 'Felhívó sáv (kiemelő színnel)']] }));
      det.append(g('Színek'), colorField(b, { k: 'bandBg', label: 'Háttér' }), colorField(b, { k: 'bandFg', label: 'Szöveg és menüpontok' }), colorField(b, { k: 'bandAcc', label: 'Kiemelés (ikonok, aktív menüpont, címek)' }));
      det.append(g('Méret és szöveg'), numUnitRow(b, 'Függőleges térköz', 'bandPy', 0, 200, null, null, 'téma'), numUnitRow(b, 'Legkisebb magasság', 'bandH', 0, 400, null, null, 'téma'),
        field(b, { k: 'bandFs', t: 'select', label: 'Betűméret', opts: [['', 'A téma szerint'], ['s', 'Kicsi'], ['m', 'Normál'], ['l', 'Nagy']] }));
      det.append(g('Elválasztó vonal'), field(b, { k: 'bandLine', t: 'select', label: 'Vonal', re: true, opts: [['', 'A téma szerint'], ['none', 'Nincs'], ['top', 'Felül'], ['bottom', 'Alul'], ['both', 'Felül és alul']] }));
      if (['top', 'bottom', 'both'].includes(d.bandLine)) det.append(colorField(b, { k: 'bandLineC', label: 'Vonal színe' }));
      const reset = el('button', { type: 'button', className: 'secondary small-btn', textContent: '↺ A téma szerinti megjelenés' });
      reset.addEventListener('click', () => { for (const k of BAND_KEYS) d[k] = ''; markDirty(); render(); renderBands(); });
      const pick = el('button', { type: 'button', className: 'secondary small-btn', textContent: 'Kijelölés a vásznon' });
      pick.addEventListener('click', () => { selected = b; applySelection(); wrapOf.get(b)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); renderBands(); });
      det.append(el('div', { className: 'band-actions' }, [pick, reset]));
      box.append(det);
    });
    BAND_PANE.replaceChildren(box);
  }

  function renderSettings() {
    pageBg?.draw();
    renderBands();
    if (!selected) { settings.replaceChildren(el('p', { className: 'muted', textContent: 'Kattints egy elemre az oldalon a beállításaihoz.' })); return; }
    const b = selected, def = DEFS[b.type];
    const box = el('div', { className: 'settings' }, [el('h3', { textContent: `${def.icon} ${def.label}` })]);
    if (def.rich) box.append(el('p', { className: 'muted small', textContent: 'A szöveget közvetlenül az oldalon írhatod. Jelölj ki egy részt, és a felugró sávval formázhatod (félkövér, dőlt, link…).' }));
    if (['heading', 'hero', 'button', 'list'].includes(b.type)) box.append(el('p', { className: 'muted small', textContent: 'A szöveget az oldalon is átírhatod: kattints bele.' }));
    for (const f of def.fields) if (!f.when || f.when(b.data)) box.append(field(b, f));
    if (b.type === 'columns') box.append(columnsField(b));
    if (BAND_PANE && (b.type === 'columns' || bandOf(b))) {
      const go = el('button', { type: 'button', className: 'secondary small-btn', textContent: '🎨 A sáv színei és stílusa (Megjelenés fül)' });
      go.addEventListener('click', () => { showTab('page'); renderBands(); BAND_PANE.querySelector('details[open]')?.scrollIntoView({ block: 'nearest' }); });
      box.append(el('div', { className: 'band-go' }, [go]));
    }

    const anim = el('fieldset', { className: 'plain' }, [el('legend', { textContent: 'Animáció' })]);
    for (const f of ANIM_FIELDS) anim.append(field(b, f, true));
    const play = el('button', { type: 'button', className: 'secondary small-btn', textContent: '▶ Lejátszás' });
    play.addEventListener('click', () => preview(b));
    anim.append(play);
    box.append(anim);
    if (!IS_HEADER) {
      const pin = el('fieldset', { className: 'plain' }, [el('legend', { textContent: 'Rögzülés' })]);
      for (const f of PIN_FIELDS) if (!f.when || f.when(b.data)) pin.append(field(b, f));
      if (b.data.pin !== 'none') pin.append(el('p', { className: 'muted small', textContent: 'Az elem görgetéskor a helyén marad, amíg a tárolója (pl. az oszlopa) tart. Oszlopban mutat a legjobban: az egyik oldal áll, a másik görög.' }));
      box.append(pin);
    }
    box.append(boxPanel(b));
    {
      // horgony (0.63): erre mutathat egy #nev link vagy az egyoldalas navigáció
      const anc = el('fieldset', { className: 'plain' }, [el('legend', { textContent: 'Horgony' })]);
      const inp = el('input', { type: 'text', value: b.data.anchor || '', placeholder: 'pl. rolunk', maxLength: 60 });
      const hint = el('p', { className: 'muted small' });
      const upd = () => {
        const id = anchorId(inp.value);
        hint.textContent = id ? `Link erre az elemre: #${id} – az egyoldalas navigáció is megtalálja.` : 'Adj nevet az elemnek, és egy #nev linkkel vagy az egyoldalas navigációval ide lehet ugrani.';
      };
      inp.addEventListener('input', () => { b.data.anchor = inp.value; markDirty(); upd(); });
      upd();
      anc.append(el('label', { textContent: 'Név (betűk, számok, kötőjel)' }, [inp]), hint);
      box.append(anc);
    }
    if (IS_HEADER || (b.data.show && b.data.show !== 'always')) {
      const vis = el('fieldset', { className: 'plain' }, [el('legend', { textContent: 'Ragadós fejléc' }), field(b, SHOW_FIELD)]);
      vis.append(el('p', { className: 'muted small', textContent: 'A „Görgetett állapot előnézete” gombbal (Megjelenés fül) nézheted meg és szerkesztheted a görgetett állapotot.' }));
      box.append(vis);
    }

    const actions = el('div', { className: 'settings-actions' });
    for (const [act, label, cls] of [['up', '↑ Feljebb', 'secondary'], ['down', '↓ Lejjebb', 'secondary'], ['copy', '⧉ Másolás', 'secondary'], ['del', '✕ Törlés', 'danger-btn']]) {
      const x = el('button', { type: 'button', className: cls, textContent: label });
      x.addEventListener('click', () => action(act, b));
      actions.append(x);
    }
    box.append(actions);
    settings.replaceChildren(box);
  }

  // ---------------------------------------------------------------- elrendezés és stílus (minden elemre)
  let boxOpen = false;
  const BOX_SEL = {
    bxW: [['auto', 'Automatikus (ahogy az elem kitölti)'], ['fit', 'Tartalomhoz igazodó (a doboz az elemet öleli)'], ['box', 'Dobozos: megadott szélesség'], ['full', 'Teljes szélesség (a képernyő széléig)']],
    bxAlign: [['left', 'Balra'], ['center', 'Középre'], ['right', 'Jobbra']],
    bxH: [['auto', 'Automatikus (a tartalom szerint)'], ['min', 'Legalább ekkora'], ['fixed', 'Pontosan ekkora (a többi görgethető)']],
    bxVa: [['top', 'Fent'], ['center', 'Középen'], ['bottom', 'Lent'], ['stretch', 'Kitölti a magasságot']],
    bxPos: [['static', 'Normál (a helyén)'], ['rel', 'Relatív: a helyéhez képest eltolva'], ['abs', 'Abszolút: szabadon a tárolóján belül']],
    bxAx: [['left', 'balról'], ['right', 'jobbról']], bxAy: [['top', 'fentről'], ['bottom', 'lentről']],
    bxBs: [['solid', 'Folytonos'], ['dashed', 'Szaggatott'], ['dotted', 'Pontozott'], ['double', 'Dupla']],
    bxSh: [['none', 'Nincs'], ['s', 'Finom'], ['m', 'Közepes'], ['l', 'Erős'], ['xl', 'Nagyon erős (lebegő)'], ['inner', 'Belső (bemélyedő)'], ['glow', 'Ragyogás'], ['custom', 'Egyéni (eltolás, elmosás, kiterjedés)']],
  };
  function numInput(b, k, min, max, ph = '') {
    const inp = el('input', { type: 'number', min, max, step: 1, value: b.data[k] ?? '', placeholder: ph, className: 'bx-num' });
    inp.dataset.k = k;
    inp.addEventListener('input', () => {
      const raw = inp.value.trim();
      const was = Number(b.data[k]) > 0;
      b.data[k] = raw === '' || !Number.isFinite(Number(raw)) ? '' : Math.max(min, Math.min(max, Math.round(Number(raw))));
      markDirty(); render();
      if (k === 'bxBw' && was !== Number(b.data[k]) > 0) setTimeout(() => { renderSettings(); settings.querySelector('[data-k=bxBw]')?.focus(); });
    });
    return inp;
  }
  function unitSel(b, k, units) {
    const s = el('select', { className: 'bx-unit' }, units.map((u) => el('option', { value: u, textContent: u, selected: b.data[k] === u })));
    s.dataset.k = k;
    s.addEventListener('change', () => { b.data[k] = s.value; markDirty(); render(); });
    return s;
  }
  function numUnitRow(b, label, k, min, max, uk, units, ph) {
    return el('label', { className: 'bx-row' }, [el('span', { textContent: label }), el('span', { className: 'bx-nu' }, [numInput(b, k, min, max, ph), uk ? unitSel(b, uk, units) : el('span', { className: 'bx-u', textContent: 'px' })])]);
  }
  function sidesField(b, pre, label, min, max) {
    const keys = ['t', 'r', 'b', 'l'].map((s) => pre + s);
    const names = ['Fent', 'Jobbra', 'Lent', 'Balra'];
    const same = keys.every((k) => String(b.data[k]) === String(b.data[keys[0]]));
    const link = el('input', { type: 'checkbox', checked: same });
    const inputs = keys.map((k, i) => {
      const inp = numInput(b, k, min, max, '–');
      inp.title = names[i]; inp.setAttribute('aria-label', `${label}: ${names[i].toLowerCase()}`);
      inp.addEventListener('input', () => {
        if (!link.checked) return;
        for (const [j, o] of inputs.entries()) if (j !== i) { o.value = inp.value; b.data[keys[j]] = b.data[k]; }
        render();
      });
      return inp;
    });
    const grid = el('div', { className: 'bx-sides' }, inputs.map((inp, i) => el('label', {}, [el('small', { textContent: names[i] }), inp])));
    return el('div', { className: 'bx-field' }, [el('span', { className: 'bx-lbl' }, [label, el('label', { className: 'radio bx-link' }, [link, ' egyformán'])]), grid]);
  }
  function boxPanel(b) {
    const d = b.data;
    const sel = (k, label) => field(b, { k, t: 'select', label, re: true, opts: BOX_SEL[k] });
    const det = el('details', { className: 'bx-panel' + (boxStyle(d).cls.length ? ' is-set' : '') });
    det.open = boxOpen;
    det.addEventListener('toggle', () => { boxOpen = det.open; });
    const g = (t) => el('h4', { className: 'field-group', textContent: t });
    det.append(el('summary', { textContent: 'Elrendezés és stílus' }));
    det.append(g('Méret'), sel('bxW', 'Szélesség'));
    if (d.bxW === 'box') det.append(numUnitRow(b, 'Szélesség értéke', 'bxWv', 0, 4000, 'bxWu', ['px', '%', 'vw'], 'pl. 600'), sel('bxAlign', 'Elhelyezés vízszintesen'));
    if (d.bxW === 'fit') det.append(sel('bxAlign', 'Elhelyezés vízszintesen'));
    if (d.bxW === 'full') det.append(el('p', { className: 'muted small', textContent: 'Az elem a képernyő széléig ér (oszlopban, fülben és oldalsávos oldalon a tárolója teljes szélességét kapja).' }));
    det.append(sel('bxH', 'Magasság'));
    if (d.bxH !== 'auto') det.append(numUnitRow(b, 'Magasság értéke', 'bxHv', 0, 4000, 'bxHu', ['px', 'vh'], 'pl. 400'), sel('bxVa', 'A tartalom függőlegesen'));
    det.append(g('Pozíció'), sel('bxPos', 'Elhelyezés'));
    if (d.bxPos !== 'static') {
      det.append(el('div', { className: 'bx-pair' }, [sel('bxAx', 'Vízszintesen'), numUnitRow(b, 'Távolság', 'bxX', -4000, 4000, 'bxXu', ['px', '%'], '0')]));
      det.append(el('div', { className: 'bx-pair' }, [sel('bxAy', 'Függőlegesen'), numUnitRow(b, 'Távolság', 'bxY', -4000, 4000, 'bxYu', ['px', '%'], '0')]));
      det.append(field(b, { k: 'bxPosM', t: 'checkbox', label: 'Mobilon is így (különben mobilon a normál helyén marad)' }));
      if (d.bxPos === 'abs') det.append(el('p', { className: 'muted small', textContent: 'Az abszolút elem kikerül a sorból: a tárolójához (oldal, oszlop, fül) képest helyezkedik el, és más elemek fölé kerülhet. A rétegsorrenddel állíthatod, mi legyen felül.' }));
    }
    det.append(numUnitRow(b, 'Rétegsorrend (z-index)', 'bxZ', -10, 9999, '', null, 'automatikus'));
    det.lastChild.querySelector('.bx-u').textContent = '';
    det.append(g('Térközök'), sidesField(b, 'bxP', 'Belső margó (padding)', 0, 600), sidesField(b, 'bxM', 'Külső margó (margin)', -600, 600));
    det.append(g('Keret és árnyék'), numUnitRow(b, 'Keret vastagsága', 'bxBw', 0, 40, '', null, '0'));
    if (Number(d.bxBw) > 0) det.append(sel('bxBs', 'Keret stílusa'), colorField(b, { k: 'bxBc', label: 'Keret színe', fallback: '#e4e7ec' }));
    det.append(numUnitRow(b, 'Lekerekítés', 'bxR', 0, 1000, 'bxRu', ['px', '%'], '0'), sel('bxSh', 'Árnyék'));
    if (d.bxSh === 'custom') {
      const num = (label, k, min, max, ph, unit = 'px') => { const r = numUnitRow(b, label, k, min, max, '', null, ph); r.querySelector('.bx-u').textContent = unit; return r; };
      det.append(el('div', { className: 'bx-pair' }, [num('Vízszintes eltolás', 'bxShX', -200, 200, '0'), num('Függőleges eltolás', 'bxShY', -200, 200, '8')]));
      det.append(el('div', { className: 'bx-pair' }, [num('Elmosás', 'bxShB', 0, 300, '24'), num('Kiterjedés', 'bxShS', -100, 100, '0')]));
      det.append(num('Erősség', 'bxShO', 0, 100, '20', '%'));
    }
    if (d.bxSh !== 'none') det.append(colorField(b, { k: 'bxShc', label: 'Árnyék színe', fallback: '#1d2330' }));
    if (d.bxSh !== 'none' && boxStyle(d, b.type).cls.includes('bx-fit')) det.append(el('p', { className: 'muted small', textContent: 'Az árnyék az elemet követi: a belső margóval együtt körbeöleli, nem a teljes sort.' }));
    if (d.bxSh !== 'none' && boxStyle(d, b.type).cls.includes('bx-shp')) det.append(el('p', { className: 'muted small', textContent: 'Háttér és keret nélkül az árnyék a látható elem alakját követi (lekerekített sarkok, kép, szöveg). Háttérszínnel vagy kerettel a dobozé lesz, a belső margóval együtt.' }));
    det.append(colorField(b, { k: 'bxBg', label: 'Háttérszín', fallback: '#ffffff' }));
    const reset = el('button', { type: 'button', className: 'secondary small-btn', textContent: '↺ Alaphelyzet' });
    reset.addEventListener('click', () => { Object.assign(b.data, BOX_DEF); markDirty(); render(); renderSettings(); });
    det.append(reset);
    return det;
  }

  // Kép elem: ugyanaz, mint a szerveren a BlockRenderer::imageStyle()
  function imageStyle(d) {
    const cls = ['b-image']; const vars = {};
    if (d.align === 'center' || d.align === 'right') cls.push(`b-align-${d.align}`);
    const w = +d.width || 0, hh = +d.height || 0, mask = d.mask || 'none';
    let ratio = d.ratio || 'auto';
    if (ratio === 'auto' && !hh && ['circle', 'hexagon', 'octagon', 'diamond', 'star', 'heart', 'triangle'].includes(mask)) ratio = '1/1';
    if (w > 0) { cls.push('b-img-w'); vars['--img-w'] = `${w}%`; }
    if (ratio !== 'auto') { cls.push('b-img-fixed'); vars['--img-ratio'] = ratio; }
    else if (hh > 0) { cls.push('b-img-fixed'); vars['--img-h'] = `${hh}px`; }
    if (d.fit === 'contain' || d.fit === 'fill') vars['--img-fit'] = d.fit;
    const x = d.posX ?? 50, y = d.posY ?? 50;
    if (x !== 50 || y !== 50) { vars['--img-x'] = `${x}%`; vars['--img-y'] = `${y}%`; }
    if ((d.zoom || 100) > 100) vars['--img-zoom'] = String(d.zoom / 100);
    if (+d.rotate) vars['--img-rot'] = `${+d.rotate}deg`;
    if (d.flip === 'h' || d.flip === 'both') vars['--img-fx'] = '-1';
    if (d.flip === 'v' || d.flip === 'both') vars['--img-fy'] = '-1';
    if (mask !== 'none') cls.push(`b-mask-${mask}`);
    if (d.radius !== undefined && +d.radius !== 8) vars['--img-r'] = `${+d.radius}px`;
    if ((d.opacity ?? 100) < 100) vars['--img-op'] = String(d.opacity / 100);
    if (['s', 'm', 'l'].includes(d.shadow)) cls.push(`b-img-shadow-${d.shadow}`);
    return { cls, vars };
  }

  // Csúszka számértékkel (élő előnézet húzás közben)
  function rangeField(b, f) {
    const v = b.data[f.k] ?? f.min;
    const out = el('span', { className: 'range-val' });
    const show = (n) => { out.textContent = (n === 0 && f.zero) ? f.zero : `${n}${f.unit || ''}`; };
    const ctrl = el('input', { type: 'range', min: f.min, max: f.max, step: f.step || 1, value: v });
    ctrl.dataset.k = f.k;
    show(+v);
    ctrl.addEventListener('input', () => { b.data[f.k] = Number(ctrl.value); show(b.data[f.k]); markDirty(); render(); });
    const reset = el('button', { type: 'button', className: 'range-reset', textContent: '↺', title: 'Alapérték' });
    reset.addEventListener('click', () => { const def = f.def ?? DEFS[b.type].data()[f.k]; b.data[f.k] = def; ctrl.value = def; show(def); markDirty(); render(); });
    return el('label', { className: 'range-field' }, [el('span', { className: 'range-head' }, [f.label, out, reset]), ctrl]);
  }

  // Képrészlet: a kép kicsinyített mása, kattintással / húzással a fókuszpont
  function focalField(b, f) {
    const wrap = el('div', { className: 'focal' });
    if (!b.data.src) { wrap.append(el('small', { className: 'muted', textContent: 'Előbb válassz képet.' })); return wrap; }
    const img = el('img', { src: safeUrl(b.data.src), alt: '' });
    const dot = el('span', { className: 'focal-dot' });
    const place = () => { dot.style.setProperty('left', `${b.data.posX ?? 50}%`); dot.style.setProperty('top', `${b.data.posY ?? 50}%`); };
    const box = el('div', { className: 'focal-box' }, [img, dot]);
    const setFrom = (ev) => {
      const r = img.getBoundingClientRect();
      b.data.posX = Math.round(Math.max(0, Math.min(100, (ev.clientX - r.left) / r.width * 100)));
      b.data.posY = Math.round(Math.max(0, Math.min(100, (ev.clientY - r.top) / r.height * 100)));
      place(); markDirty(); render();
    };
    let drag = false;
    box.addEventListener('pointerdown', (ev) => { drag = true; box.setPointerCapture(ev.pointerId); setFrom(ev); });
    box.addEventListener('pointermove', (ev) => { if (drag) setFrom(ev); });
    box.addEventListener('pointerup', () => { drag = false; });
    place();
    wrap.append(el('small', { className: 'muted', textContent: f.label }), box);
    return wrap;
  }

  // ---------------------------------------------------------------- ikonok, színek, forduló doboz
  const ICONS = Object.fromEntries(JSON.parse(document.getElementById('icon-config')?.textContent || '[]').map(([k, l, svg]) => [k, { label: l, svg }]));
  function iconSvg(doc, name) {
    const ic = ICONS[name];
    if (!ic) return null;
    const svg = doc.createElementNS('http://www.w3.org/2000/svg', 'svg');
    for (const [k, v] of Object.entries({ class: 'b-icon', viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '1.8',
      'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true' })) svg.setAttribute(k, v);
    svg.innerHTML = ic.svg; // a szerver saját, rögzített ikonkészlete
    return svg;
  }

  function iconField(b, f) {
    const cur = el('span', { className: 'icon-cur' });
    const grid = el('div', { className: 'icon-grid', hidden: true });
    const search = el('input', { type: 'search', placeholder: 'Keresés…', className: 'icon-search' });
    const draw = () => {
      cur.replaceChildren(...[iconSvg(document, b.data[f.k]), ' ', ICONS[b.data[f.k]]?.label || 'nincs kiválasztva'].filter(Boolean));
      const q = search.value.trim().toLowerCase();
      grid.replaceChildren(search, ...Object.entries(ICONS).filter(([k, ic]) => !q || k.includes(q) || ic.label.toLowerCase().includes(q)).map(([k, ic]) => {
        const btn = el('button', { type: 'button', title: ic.label, className: 'icon-opt' + (k === b.data[f.k] ? ' is-on' : '') }, [iconSvg(document, k)]);
        btn.dataset.icon = k;
        btn.addEventListener('click', () => { b.data[f.k] = k; markDirty(); render(); if (f.re) renderSettings(); else draw(); });
        return btn;
      }));
    };
    search.addEventListener('input', () => { const pos = search.selectionStart; draw(); search.focus(); search.setSelectionRange(pos, pos); });
    const toggle = el('button', { type: 'button', className: 'secondary', textContent: 'Választás…' });
    toggle.dataset.iconToggle = f.k;
    toggle.addEventListener('click', () => { grid.hidden = !grid.hidden; });
    draw();
    const row = [cur, toggle];
    if (f.none) {
      const clear = el('button', { type: 'button', className: 'icon-btn', textContent: '✕', title: 'Nincs ikon' });
      clear.addEventListener('click', () => { b.data[f.k] = ''; markDirty(); render(); if (f.re) renderSettings(); else draw(); });
      row.push(clear);
    }
    return el('div', { className: 'icon-field' }, [el('span', { className: 'icon-field-label', textContent: f.label }), el('div', { className: 'pick-row' }, row), grid]);
  }

  function colorField(b, f) {
    const clear = el('button', { type: 'button', className: 'icon-btn', textContent: '✕', title: 'Alapértelmezett' });
    const pick = window.FlowColor.control({ value: b.data[f.k] || '', fallback: f.fallback, label: f.label,
      onInput: (v) => { b.data[f.k] = v; row.classList.remove('is-default'); markDirty(); render(); } });
    const row = el('div', { className: 'color-row' + (b.data[f.k] ? '' : ' is-default') }, [el('span', { textContent: f.label }), pick.el, clear]);
    row.dataset.k = f.k;
    clear.addEventListener('click', () => { b.data[f.k] = ''; pick.set(''); row.classList.add('is-default'); markDirty(); render(); });
    return row;
  }

  const flipBack = new WeakSet(); // a szerkesztőben a hátoldal látszik
  function flipSideField(b) {
    const mk = (back, label) => {
      const btn = el('button', { type: 'button', className: (flipBack.has(b) === back ? '' : 'secondary'), textContent: label });
      btn.dataset.flipSide = back ? 'back' : 'front';
      btn.addEventListener('click', () => { back ? flipBack.add(b) : flipBack.delete(b); render(); renderSettings(); });
      return btn;
    };
    return el('div', { className: 'flip-side' }, [el('span', { className: 'muted small', textContent: 'Szerkesztett oldal:' }), mk(false, 'Előlap'), mk(true, 'Hátoldal')]);
  }

  // Gomb belseje (ugyanaz, mint a CreativeBlocks::buttonInner): ikon, szerkeszthető felirat, másodlagos szöveg
  function buttonInner(a, b, key, sub, icon, iconPos, subMode) {
    const txt = h(D, 'span', { className: 'b-btn-txt' }, [plain(h(D, 'span', { className: 'b-btn-label' }), b, key, 'Felirat')]);
    if (sub && sub.trim()) {
      txt.append(h(D, 'span', { className: 'b-btn-sub', textContent: sub }));
      a.classList.add('has-sub', `sub-${subMode === 'swap' ? 'swap' : 'below'}`);
    }
    const inner = h(D, 'span', { className: 'b-btn-in' }, [txt]);
    if (icon && ICONS[icon]) {
      const svg = iconSvg(D, icon);
      svg.classList.add('b-btn-ic');
      a.classList.add('has-icon', `icon-${iconPos === 'right' ? 'right' : 'left'}`);
      if (iconPos === 'right') inner.append(svg); else inner.prepend(svg);
    }
    a.append(inner);
    a.addEventListener('click', (ev) => ev.preventDefault());
    return a;
  }

  const pick = (v, ok) => (ok.includes(v) ? v : ok[0]);
  function dualheadNode(b) {
    const d = b.data;
    const style = pick(d.style, ['color', 'gradient', 'marker', 'underline', 'outline', 'pill']);
    const node = h(D, 'div', { className: `b-dh b-dh--${style} b-dh--${pick(d.layout, ['inline', 'stacked'])} b-align-${pick(d.align, ['center', 'left', 'right'])}` });
    for (const [k, v] of Object.entries({ '--dh-1': d.c1, '--dh-2': d.c2, '--dh-3': d.c3, '--dh-sub': d.cSub })) if (isColor(v)) node.style.setProperty(k, v);
    if (d.icon && ICONS[d.icon]) { const ic = iconSvg(D, d.icon); ic.classList.add('b-dh-icon'); node.append(ic); }
    if (d.kicker) node.append(h(D, 'p', { className: 'b-dh-kicker', textContent: d.kicker }));
    const lvl = Math.min(6, Math.max(1, +d.level || 2));
    const title = h(D, `h${lvl}`, { className: `b-dh-title ${fontCls(d.font)}`.trim() });
    const sep = () => (d.layout === 'stacked' ? '' : ' ');
    title.append(plain(h(D, 'span', { className: 'b-dh-a' }), b, 'before', 'Első rész'), sep(),
      plain(h(D, 'span', { className: 'b-dh-m' }), b, 'mark', 'Kiemelt rész'), sep(),
      plain(h(D, 'span', { className: 'b-dh-c' }), b, 'after', '…'));
    node.append(title);
    if (d.line) node.append(h(D, 'span', { className: 'b-dh-line' }));
    if (d.sub) node.append(h(D, 'p', { className: 'b-dh-sub', textContent: d.sub }));
    return node;
  }

  function fancyNode(b) {
    const d = b.data;
    const effect = pick(d.effect, ['typing', 'fade-up', 'fade-down', 'fade', 'zoom', 'flip', 'blur', 'slide']);
    const words = String(d.words || '').split(/\r?\n/).map((x) => x.trim()).filter(Boolean).slice(0, 20);
    const tag = pick(d.tag, ['h2', 'h1', 'h3', 'h4', 'p']);
    const node = h(D, tag, { className: `b-fancy b-fancy--${effect} b-align-${pick(d.align, ['center', 'left', 'right'])} ${fontCls(d.font)}`.trim() });
    for (const [k, v] of Object.entries({ '--fy-fg': d.fg, '--fy-ac': d.accent, '--fy-acbg': d.accentBg })) if (isColor(v)) node.style.setProperty(k, v);
    if (isColor(d.accentBg)) node.classList.add('has-bg');
    const wrapW = h(D, 'span', { className: 'b-fancy-words' }, [h(D, 'span', { className: 'b-fancy-w', textContent: words[0] || '…' })]);
    if (effect === 'typing' && d.cursor) wrapW.append(h(D, 'span', { className: 'b-fancy-cursor' }));
    node.append(plain(h(D, 'span', { className: 'b-fancy-pre' }), b, 'prefix', 'Előtte'), ' ', wrapW, ' ', plain(h(D, 'span', { className: 'b-fancy-suf' }), b, 'suffix', 'Utána'));
    Object.assign(node.dataset, { fancy: effect, pause: String(d.pause || 2200), speed: String(d.speed || 70), loop: d.loop ? '1' : '0', words: JSON.stringify(words) });
    setTimeout(() => D.defaultView?.FlowFancy?.init(node), 0);
    return node;
  }

  function langSwitchNode(b) {
    const d = b.data;
    const list = Object.entries(LANG_CFG.list || {});
    if (!LANG_CFG.enabled || list.length < 2) {
      return h(D, 'div', { className: 'flow-ph', textContent: '🌐 Nyelvváltó – akkor jelenik meg, ha az Admin → Beállítások → Nyelvek oldalon bekapcsolod a többnyelvűséget.' });
    }
    const style = pick(d.style, ['inline', 'pills', 'dropdown']);
    const flag = pick(d.flag, ['none', 'before', 'only']);
    const label = (code, name) => (d.label === 'code' ? code.toUpperCase() : d.label === 'both' ? `${name} ${code.toUpperCase()}` : name);
    // a zászló SVG a szerver saját, állandó rajza (Flags.php), nem felhasználói adat
    const fill = (el, code, name) => {
      const svg = flag !== 'none' ? (LANG_CFG.flags || {})[code] || '' : '';
      if (!svg) { el.textContent = label(code, name); return el; }
      el.innerHTML = svg;
      if (flag === 'only') { el.title = name; el.append(h(D, 'span', { className: 'b-ls-sr', textContent: name })); }
      else el.append(h(D, 'span', { className: 'b-ls-txt', textContent: label(code, name) }));
      return el;
    };
    const ul = h(D, 'ul');
    for (const [code, name] of list) {
      const cur = code === LANG_CFG.current;
      if (cur && d.hideCurrent && style !== 'dropdown') continue;
      ul.append(h(D, 'li', {}, [fill(h(D, 'a', { href: '#', className: cur ? 'is-current' : '' }), code, name)]));
    }
    const align = pick(d.align, ['left', 'center', 'right']);
    const fx = flag === 'none' ? '' : ` b-ls--flag-${flag} b-ls--${pick(d.flagShape, ['rect', 'round'])}`;
    if (style === 'dropdown') {
      const det = h(D, 'details', {}, [fill(h(D, 'summary'), LANG_CFG.current, LANG_CFG.list[LANG_CFG.current] || LANG_CFG.current), ul]);
      return h(D, 'div', { className: `b-ls b-ls--dropdown${fx} b-align-${align}` }, [det]);
    }
    return h(D, 'nav', { className: `b-ls b-ls--${style}${fx} b-align-${align}` }, [ul]);
  }

  function ctaNode(b) {
    const d = b.data;
    const layout = pick(d.layout, ['banner', 'center', 'image-left', 'image-right', 'cover']);
    const node = h(D, 'section', { className: `b-cta b-cta--${layout} b-cta-pad-${pick(d.pad, ['m', 's', 'l'])} b-cta-shadow-${pick(d.shadow, ['none', 's', 'm', 'l'])}` });
    for (const [k, v] of Object.entries({ '--cta-bg': d.bg, '--cta-bg2': d.bg2, '--cta-fg': d.fg, '--cta-ac': d.accent, '--cta-acfg': d.accentFg })) if (isColor(v)) node.style.setProperty(k, v);
    if (isColor(d.bg2)) node.classList.add('has-grad');
    if (+d.radius !== 16) node.style.setProperty('--cta-r', `${+d.radius}px`);
    const img = SAFE_BG.test(d.image || '') ? d.image : '';
    if (layout === 'cover' && img) {
      node.classList.add('has-img');
      node.style.setProperty('--cta-img', `url("${img}")`);
      node.style.setProperty('--cta-ov', String((+d.overlay || 0) / 100));
    }
    if (layout === 'image-left' || layout === 'image-right') {
      const m = h(D, 'div', { className: 'b-cta-media' });
      if (img) m.append(h(D, 'img', { src: img, alt: '' }));
      else {
        const pk = h(D, 'button', { type: 'button', className: 'flow-ph-btn', textContent: 'Kép kiválasztása…' });
        pk.addEventListener('click', (ev) => { ev.stopPropagation(); select(b); openPicker((f) => setMedia(b, 'image', f)); });
        m.append(h(D, 'div', { className: 'flow-ph' }, ['🖼', h(D, 'br'), pk]));
      }
      node.append(m);
    }
    const body = h(D, 'div', { className: 'b-cta-body' });
    if (d.icon && ICONS[d.icon]) { const ic = iconSvg(D, d.icon); ic.classList.add('b-cta-icon'); body.append(ic); }
    if (d.kicker) body.append(h(D, 'p', { className: 'b-cta-kicker', textContent: d.kicker }));
    body.append(plain(h(D, 'h2', { className: 'b-cta-title' }), b, 'title', 'Cím'), rich(h(D, 'p', { className: 'b-cta-text' }), b, 'text', 'Rövid szöveg…'));
    const actions = h(D, 'div', { className: 'b-cta-actions' });
    for (const [i, style] of [[1, 'primary'], [2, 'secondary']]) {
      if (!(d[`btn${i}`] || '').trim()) continue;
      const a = h(D, 'a', { className: `b-button b-button--${style} b-cta-btn${i}`, href: safeUrl(d[`href${i}`]) });
      if (d.effect && d.effect !== 'none') a.classList.add('fxb', `fxb-${d.effect}`);
      actions.append(buttonInner(a, b, `btn${i}`, '', '', 'left', 'below'));
    }
    node.append(h(D, 'div', { className: 'b-cta-content' }, [body, actions]));
    return node;
  }

  function infoboxNode(b) {
    const d = b.data;
    const layout = ['left', 'right'].includes(d.layout) ? d.layout : 'top';
    const align = ['left', 'right'].includes(d.align) ? d.align : 'center';
    const node = h(D, 'div', { className: `b-ibox b-ibox--${layout} b-align-${align} b-ibox-hover-${d.hover || 'lift'} b-ibox-shadow-${d.shadow || 's'} b-ibox-pad-${d.pad || 'm'}` });
    const vars = { '--ib-bg': d.bg, '--ib-fg': d.fg, '--ib-bd': d.border, '--ib-ic': d.iconColor, '--ib-icbg': d.iconBg };
    for (const [k, v] of Object.entries(vars)) if (isColor(v)) node.style.setProperty(k, v);
    if (+d.radius !== 12) node.style.setProperty('--ib-r', `${+d.radius}px`);
    if (['16/9', '4/3', '1/1'].includes(d.imgRatio)) node.style.setProperty('--ib-ratio', d.imgRatio);
    if (d.media === 'image') {
      const m = h(D, 'div', { className: 'b-ibox-media b-ibox-img' + (['16/9', '4/3', '1/1'].includes(d.imgRatio) ? ' has-ratio' : '') });
      if (SAFE_BG.test(d.image || '')) m.append(h(D, 'img', { src: d.image, alt: '' }));
      else {
        const pick = h(D, 'button', { type: 'button', className: 'flow-ph-btn', textContent: 'Kép kiválasztása…' });
        pick.addEventListener('click', (ev) => { ev.stopPropagation(); select(b); openPicker((f) => setMedia(b, 'image', f)); });
        m.append(h(D, 'div', { className: 'flow-ph' }, ['🖼', h(D, 'br'), pick]));
      }
      node.append(m);
    } else if (d.media === 'icon' && ICONS[d.icon]) {
      node.append(h(D, 'div', { className: 'b-ibox-media' }, [h(D, 'span', { className: `b-ibox-icon b-icon-${d.iconSize || 'm'} b-icon-shape-${d.iconShape || 'circle'}` }, [iconSvg(D, d.icon)])]));
    }
    const tag = ['h2', 'h4', 'p'].includes(d.titleTag) ? d.titleTag : 'h3';
    const body = h(D, 'div', { className: 'b-ibox-body' }, [plain(h(D, tag, { className: 'b-ibox-title' }), b, 'title', 'Cím'), rich(h(D, 'p', { className: 'b-ibox-text' }), b, 'text', 'Leírás…')]);
    if (d.btnLabel) body.append(h(D, 'span', { className: 'b-ibox-btn', textContent: `${d.btnLabel} →` }));
    node.append(body);
    return node;
  }

  // Látogatószámláló a szerkesztőben: mintaszámokkal (a valódi értékek a kész oldalon töltődnek be)
  const COUNTER_METRICS = [['Views', 'views', 'Összes megtekintés', 'eye', 128450], ['Visitors', 'visitors', 'Összes látogató', 'users', 40312],
    ['Today', 'today', 'Mai megtekintés', 'calendar', 386], ['TodayVisitors', 'todayVisitors', 'Mai látogató', 'user', 142],
    ['Online', 'online', 'Most az oldalon', 'globe', 7], ['Page', 'page', 'Az oldal megtekintései', 'chart', 2210]];
  function counterNode(b) {
    const d = b.data;
    const style = ['text', 'badge', 'digits', 'big'].includes(d.style) ? d.style : 'cards';
    const align = ['left', 'right'].includes(d.align) ? d.align : 'center';
    const node = h(D, 'div', { className: `b-counter b-counter--${style} b-align-${align}` });
    for (const [k, v] of Object.entries({ '--ct-bg': d.bg, '--ct-fg': d.fg, '--ct-ac': d.accent })) if (isColor(v)) node.style.setProperty(k, v);
    if (+d.radius !== 12) node.style.setProperty('--ct-r', `${+d.radius}px`);
    node.dataset.digits = String(d.digits || 6);
    if (d.title) node.append(h(D, 'p', { className: 'b-counter-title', textContent: d.title }));
    const items = h(D, 'div', { className: 'b-counter-items' });
    const values = {};
    for (const [k, metric, label, icon, sample] of COUNTER_METRICS) {
      if (!d['m' + k]) continue;
      values[metric] = sample;
      const item = h(D, 'span', { className: 'b-counter-item' });
      item.dataset.metric = metric;
      if (d.icons && style !== 'text') item.append(h(D, 'span', { className: 'b-counter-ic' }, [iconSvg(D, icon)]));
      item.append(h(D, 'b', { className: 'b-counter-num' }), h(D, 'span', { className: 'b-counter-label', textContent: d['l' + k] || label }));
      items.append(item);
    }
    if (!items.children.length) items.append(h(D, 'div', { className: 'flow-ph', textContent: 'Válassz ki legalább egy mutatót a beállításokban.' }));
    node.append(items);
    const fill = D.defaultView?.FlowCounters?.fill;
    if (fill) fill(node, values);
    return node;
  }

  // Számláló a szerkesztőben: ugyanaz a jelölés, a számok azonnal a végértéken
  function numberNode(b) {
    const d = b.data;
    const style = ['big', 'plain', 'boxes'].includes(d.style) ? d.style : 'cards';
    const node = h(D, 'div', { className: `b-num b-num--${style} b-num-size-${d.size || 'm'} b-align-${d.align || 'center'}` });
    for (const [k, v] of Object.entries({ '--nm-bg': d.bg, '--nm-fg': d.fg, '--nm-ac': d.accent })) if (isColor(v)) node.style.setProperty(k, v);
    if (+d.radius !== 12) node.style.setProperty('--nm-r', `${+d.radius}px`);
    if (d.title) node.append(h(D, 'p', { className: 'b-num-title', textContent: d.title }));
    const items = h(D, 'div', { className: 'b-num-items' });
    const item = (label, icon, pre, suf) => {
      const it = h(D, 'div', { className: 'b-num-item' });
      if (icon) it.append(h(D, 'span', { className: 'b-num-ic' }, [iconSvg(D, icon)]));
      const val = h(D, 'span', { className: 'b-num-val' });
      if (pre) val.append(h(D, 'span', { className: 'b-num-pre', textContent: pre }));
      val.append(h(D, 'b', { className: 'b-num-n', textContent: '0' }));
      if (suf) val.append(h(D, 'span', { className: 'b-num-suf', textContent: suf }));
      it.append(val);
      if (label) it.append(h(D, 'span', { className: 'b-num-label', textContent: label }));
      items.append(it);
      return it;
    };
    if (d.mode === 'countdown') {
      node.dataset.number = 'countdown';
      node.dataset.done = 'zero'; // a szerkesztőben ne tűnjön el
      const ts = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(d.target || '') ? Math.floor(new Date(d.target).getTime() / 1000) : 0;
      node.dataset.target = String(ts);
      [['Days', 'nap'], ['Hours', 'óra'], ['Mins', 'perc'], ['Secs', 'másodperc']].forEach(([u, l]) => {
        if (d['u' + u]) item(d['l' + u] || l, '', '', '').dataset.unit = u.toLowerCase();
      });
      if (!ts) items.append(h(D, 'div', { className: 'flow-ph', textContent: 'Add meg a céldátumot a beállításokban.' }));
    } else {
      node.dataset.number = 'count';
      node.dataset.dec = String(+d.decimals || 0);
      node.dataset.group = d.grouping ? '1' : '0';
      for (let i = 1; i <= Math.max(1, Math.min(4, +d.count || 3)); i++) {
        const v = parseFloat(String(d['v' + i] || '0').replace(/\s/g, '').replace(',', '.'));
        item(d['l' + i], d.icons ? d['i' + i] : '', d['p' + i], d['s' + i]).dataset.to = String(Number.isFinite(v) ? v : 0);
      }
    }
    node.append(items);
    D.defaultView?.FlowNumbers?.init(node, { instant: true });
    return node;
  }

  function flipboxNode(b) {
    const d = b.data;
    const dir = ['left', 'down', 'up'].includes(d.dir) ? d.dir : 'right';
    const node = h(D, 'div', { className: `b-flip b-flip--${dir} b-flip--click b-flip-shadow-${d.shadow || 'm'}${flipBack.has(b) ? ' is-flipped' : ''}` });
    node.style.setProperty('--fl-h', `${+d.height || 300}px`);
    if (+d.radius !== 12) node.style.setProperty('--fl-r', `${+d.radius}px`);
    for (const [k, v] of Object.entries({ '--fl-fbg': d.fBg, '--fl-ffg': d.fFg, '--fl-bbg': d.bBg, '--fl-bfg': d.bFg })) if (isColor(v)) node.style.setProperty(k, v);
    node.style.setProperty('--fl-fo', String((d.fOverlay ?? 40) / 100));
    node.style.setProperty('--fl-bo', String((d.bOverlay ?? 40) / 100));
    const align = ['left', 'right'].includes(d.align) ? d.align : 'center';
    const face = (p) => {
      const k = p[0];
      const f = h(D, 'div', { className: `b-flip-face b-flip-${p}` });
      const c = h(D, 'div', { className: `b-flip-content b-align-${align}` });
      if (d[k + 'Media'] === 'image' && SAFE_BG.test(d[k + 'Image'] || '')) { f.classList.add('has-img'); f.append(h(D, 'img', { className: 'b-flip-bg', src: d[k + 'Image'], alt: '' })); }
      else if (d[k + 'Media'] === 'icon' && ICONS[d[k + 'Icon']]) c.append(h(D, 'span', { className: `b-flip-icon b-icon-${d.iconSize || 'l'}` }, [iconSvg(D, d[k + 'Icon'])]));
      c.append(plain(h(D, 'h3', { className: 'b-flip-title' }), b, k + 'Title', 'Cím'), rich(h(D, 'p', { className: 'b-flip-text' }), b, k + 'Text', 'Szöveg…'));
      if (p === 'back' && d.btnLabel) c.append(h(D, 'span', { className: 'b-flip-btn', textContent: d.btnLabel }));
      f.append(c);
      return f;
    };
    node.append(h(D, 'div', { className: 'b-flip-inner' }, [face('front'), face('back')]));
    return node;
  }

  // Ismétlődő elemek (fülek, harmonika, jellemzők…): kártyák saját mezőkkel, sorrend, másolás, törlés.
  const openItems = new WeakMap(); // blokk -> nyitott elem sorszáma
  function itemsField(b, f) {
    const list = el('div', { className: 'items-list' });
    let timer = 0;
    const later = () => { markDirty(); clearTimeout(timer); timer = setTimeout(render, 350); };
    const items = () => (Array.isArray(b.data[f.k]) ? b.data[f.k] : (b.data[f.k] = []));
    // fülek/harmonika: az elemekhez tartozó blokklisták együtt mozognak az elemekkel
    const kids = () => (ITEM_CONTS.includes(b.type) && f.k === 'items' ? (itemKids(b), b.children) : null);
    const mirror = (fn) => { const k = kids(); if (k) fn(k); };
    const draw = () => {
      const arr = items();
      const open = openItems.get(b) ?? -1;
      list.replaceChildren(...arr.map((it, i) => {
        const head = el('div', { className: 'item-head' });
        const name = el('button', { type: 'button', className: 'item-name', textContent: `${i + 1}. ${String(it[f.title] || '').replace(/<[^>]*>/g, '').slice(0, 40) || '(üres)'}` });
        name.setAttribute('aria-expanded', String(open === i));
        name.addEventListener('click', () => { openItems.set(b, open === i ? -1 : i); draw(); });
        const tool = (txt, title, fn, dis) => { const t = el('button', { type: 'button', className: 'icon-btn', textContent: txt, title, disabled: !!dis }); t.setAttribute('aria-label', title); t.addEventListener('click', fn); return t; };
        head.append(name,
          tool('↑', 'Feljebb', () => { mirror((k) => { [k[i - 1], k[i]] = [k[i], k[i - 1]]; }); [arr[i - 1], arr[i]] = [arr[i], arr[i - 1]]; openItems.set(b, i - 1); markDirty(); render(); draw(); }, i === 0),
          tool('↓', 'Lejjebb', () => { mirror((k) => { [k[i + 1], k[i]] = [k[i], k[i + 1]]; }); [arr[i + 1], arr[i]] = [arr[i], arr[i + 1]]; openItems.set(b, i + 1); markDirty(); render(); draw(); }, i === arr.length - 1),
          tool('⧉', 'Másolat', () => { if (arr.length >= f.max) return; mirror((k) => k.splice(i + 1, 0, clone(k[i]))); arr.splice(i + 1, 0, JSON.parse(JSON.stringify(it))); openItems.set(b, i + 1); markDirty(); render(); draw(); }, arr.length >= f.max),
          tool('✕', 'Törlés', () => { if (arr.length <= 1) return; mirror((k) => k.splice(i, 1)); arr.splice(i, 1); openItems.set(b, -1); markDirty(); render(); draw(); }, arr.length <= 1));
        const card = el('div', { className: 'item-card' + (open === i ? ' is-open' : '') }, [head]);
        if (open === i) {
          const body = el('div', { className: 'item-body' });
          const proxy = { data: it };
          for (const sf of f.sub) {
            if (sf.t === 'icon') { body.append(iconField(proxy, { ...sf, none: true })); continue; }
            if (sf.t === 'color') { body.append(colorField(proxy, sf)); continue; }
            if (sf.t === 'media') { body.append(mediaField(proxy, sf)); continue; }
            let c;
            if (sf.t === 'textarea') c = el('textarea', { rows: sf.rows || 3, value: it[sf.k] ?? '' });
            else if (sf.t === 'checkbox') c = el('input', { type: 'checkbox', checked: !!it[sf.k] });
            else if (sf.t === 'number') c = el('input', { type: 'number', min: sf.min ?? 0, max: sf.max ?? 100, value: it[sf.k] ?? 0 });
            else if (sf.t === 'select') c = el('select', {}, sf.opts.map(([val, lbl]) => el('option', { value: String(val), textContent: lbl, selected: String(val) === String(it[sf.k] ?? sf.opts[0][0]) })));
            else c = el('input', { type: 'text', value: it[sf.k] ?? '' });
            c.dataset.itemK = sf.k;
            c.addEventListener(sf.t === 'checkbox' || sf.t === 'select' ? 'change' : 'input', () => {
              it[sf.k] = sf.t === 'checkbox' ? c.checked : (sf.t === 'number' ? Math.max(sf.min ?? 0, Math.min(sf.max ?? 100, Number(c.value) || 0)) : c.value);
              if (sf.k === f.title) name.textContent = `${i + 1}. ${String(c.value).slice(0, 40) || '(üres)'}`;
              later();
            });
            body.append(sf.t === 'checkbox' ? el('label', { className: 'radio' }, [c, ' ' + sf.label]) : el('label', {}, [sf.label, c]));
          }
          card.append(body);
        }
        return card;
      }));
    };
    const add = el('button', { type: 'button', className: 'secondary item-add', textContent: '+ Új elem' });
    add.addEventListener('click', () => { const arr = items(); if (arr.length >= f.max) return; mirror((k) => k.push({ children: [] })); arr.push(f.add()); openItems.set(b, arr.length - 1); markDirty(); render(); draw(); });
    draw();
    return el('div', { className: 'items-field' }, [el('span', { className: 'icon-field-label', textContent: f.label }), list, add]);
  }

  // Térkép: link vagy koordináta beillesztése → új jelölő (Google, OpenStreetMap, „47.49, 19.04”)
  function parseLocation(s) {
    s = String(s || '').trim();
    const ok = (a, b) => { a = Number(a); b = Number(b); return Number.isFinite(a) && Number.isFinite(b) && Math.abs(a) <= 90 && Math.abs(b) <= 180 ? [a, b] : null; };
    let m;
    if ((m = s.match(/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/))) return ok(m[1], m[2]);
    if ((m = s.match(/@(-?\d+(?:\.\d+)?),\s*(-?\d+(?:\.\d+)?)/))) return ok(m[1], m[2]);
    if ((m = s.match(/#map=\d+\/(-?\d+(?:\.\d+)?)\/(-?\d+(?:\.\d+)?)/))) return ok(m[1], m[2]);
    if ((m = s.match(/[?&]mlat=(-?\d+(?:\.\d+)?)&mlon=(-?\d+(?:\.\d+)?)/))) return ok(m[1], m[2]);
    if ((m = s.match(/[?&](?:q|query|ll)=(-?\d+(?:\.\d+)?)(?:,|%2C)\s*(-?\d+(?:\.\d+)?)/i))) return ok(m[1], m[2]);
    if ((m = s.match(/^(-?\d+(?:[.,]\d+)?)\s*[,;\s]\s*(-?\d+(?:[.,]\d+)?)$/))) return ok(m[1].replace(',', '.'), m[2].replace(',', '.'));
    return null;
  }

  function locateField(b) {
    const inp = el('input', { type: 'text', placeholder: 'Google Térkép / OpenStreetMap link vagy 47.4979, 19.0402' });
    const add = el('button', { type: 'button', className: 'secondary', textContent: '+ Jelölő' });
    const msg = el('p', { className: 'muted small' });
    const find = el('a', { href: 'https://www.openstreetmap.org/', target: '_blank', rel: 'noopener', textContent: 'Hely keresése az OpenStreetMapen ↗' });
    const go = () => {
      const p = parseLocation(inp.value);
      if (!p) { msg.textContent = 'Nem találtam koordinátát. Másold be a térkép címsorában lévő linket (a térképet a helyre görgetve), vagy írd be: szélesség, hosszúság.'; return; }
      const arr = Array.isArray(b.data.markers) ? b.data.markers : (b.data.markers = []);
      if (arr.length >= 30) { msg.textContent = 'Legfeljebb 30 jelölő lehet.'; return; }
      arr.push({ title: `${arr.length + 1}. hely`, text: '', lat: p[0].toFixed(6), lng: p[1].toFixed(6), color: '', open: false });
      openItems.set(b, arr.length - 1);
      inp.value = '';
      markDirty(); render(); renderSettings();
    };
    add.addEventListener('click', go);
    inp.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); go(); } });
    inp.addEventListener('input', () => {
      const q = inp.value.trim();
      find.href = q && !parseLocation(q) && !/^https?:/i.test(q) ? 'https://www.openstreetmap.org/search?query=' + encodeURIComponent(q) : 'https://www.openstreetmap.org/';
    });
    return el('div', { className: 'locate-field' }, [el('span', { className: 'icon-field-label', textContent: 'Új jelölő linkből vagy koordinátából' }),
      el('div', { className: 'locate-row' }, [inp, add]), msg,
      el('p', { className: 'muted small' }, ['Címet írva a link az OpenStreetMap keresőjét nyitja meg: ott a helyre kattintva a címsor linkjét másold vissza ide. ', find])]);
  }

  function field(b, f, isAnim = false) {
    if (f.t === 'items') return itemsField(b, f);
    if (f.t === 'icon') return iconField(b, f);
    if (f.t === 'color') return colorField(b, f);
    if (f.t === 'flipSide') return flipSideField(b);
    if (f.t === 'group') return el('h4', { className: 'field-group', textContent: f.label });
    if (f.t === 'note') return el('p', { className: 'muted small', textContent: f.text });
    if (f.t === 'range') return rangeField(b, f);
    if (f.t === 'focal') return focalField(b, f);
    if (f.t === 'buttonColors') return buttonColors(b);
    if (f.t === 'tableTools') return tableTools(b);
    if (f.t === 'tableColors') return tableColors(b);
    if (f.t === 'csv') return csvField(b);
    if (f.t === 'media') return mediaField(b, f);
    if (f.t === 'locate') return locateField(b);
    const v = b.data[f.k];
    let ctrl;
    if (f.t === 'select') ctrl = el('select', {}, f.opts.map(([val, lbl]) => el('option', { value: String(val), textContent: lbl, selected: String(val) === String(v) })));
    else if (f.t === 'checkbox') ctrl = el('input', { type: 'checkbox', checked: !!v });
    else if (f.t === 'textarea') { ctrl = el('textarea', { rows: f.rows || 3, value: v ?? '', placeholder: f.ph || '' }); if (f.mono) { ctrl.className = 'mono'; ctrl.spellcheck = false; } }
    else if (f.t === 'datetime') ctrl = el('input', { type: 'datetime-local', value: v ?? '', step: 60 });
    else ctrl = el('input', { type: 'text', value: v ?? '', placeholder: f.ph || '' });
    ctrl.dataset.k = f.k;
    ctrl.addEventListener(f.t === 'text' || f.t === 'textarea' ? 'input' : 'change', () => {
      b.data[f.k] = f.t === 'checkbox' ? ctrl.checked : (f.num ? Number(ctrl.value) : ctrl.value);
      markDirty(); render();
      if (f.re) renderSettings();
      if (isAnim) preview(b);
    });
    return f.t === 'checkbox' ? el('label', { className: 'radio' }, [ctrl, ' ' + f.label]) : el('label', {}, [f.label, ctrl]);
  }

  // ---------------------------------------------------------------- képválasztó (médiatár)
  const SAFE_BG = /^(\/uploads\/[A-Za-z0-9/._-]+|https:\/\/[A-Za-z0-9.-]+(\/[A-Za-z0-9/._~%+=&?-]*)?)$/;
  const mediaCfgEl = document.getElementById('media-config');
  const mediaCfg = mediaCfgEl ? JSON.parse(mediaCfgEl.textContent) : null;

  function openPicker(onPick, accept = 'image') {
    if (!mediaCfg || !window.FlowMedia) return;
    const body = el('div', { className: 'picker-body' });
    const close = el('button', { type: 'button', className: 'secondary', textContent: '✕ Bezárás' });
    const what = { image: 'Kép', pdf: 'PDF-fájl', video: 'Videó' }[accept] || 'Fájl';
    const modal = el('div', { className: 'picker-modal', role: 'dialog', ariaLabel: `${what} kiválasztása` }, [
      el('div', { className: 'picker-box' }, [el('div', { className: 'picker-head' }, [el('h2', { textContent: `${what} kiválasztása – tölts fel újat, vagy válassz a médiatárból` }), close]), body]),
    ]);
    const done = () => { modal.remove(); document.removeEventListener('keydown', esc, true); };
    const esc = (e) => { if (e.key === 'Escape') { e.stopPropagation(); done(); } };
    close.addEventListener('click', done);
    modal.addEventListener('click', (e) => { if (e.target === modal) done(); });
    document.addEventListener('keydown', esc, true);
    document.body.append(modal);
    FlowMedia.mount(body, mediaCfg, { picker: true, accept, onPick: (file) => { done(); onPick(file); } });
  }

  function setMedia(b, key, file) {
    b.data[key] = file.url;
    if (b.type === 'image' && !b.data.alt && file.alt) b.data.alt = file.alt;
    markDirty(); render(); renderSettings();
  }

  function mediaField(b, f) {
    const v = b.data[f.k] || '';
    const url = el('input', { type: 'text', value: v, placeholder: 'https://… vagy /uploads/…' });
    url.dataset.k = f.k;
    url.addEventListener('input', () => { b.data[f.k] = url.value.trim(); markDirty(); render(); });
    const browse = el('button', { type: 'button', textContent: v ? 'Csere…' : 'Tallózás…' });
    browse.addEventListener('click', () => openPicker((file) => setMedia(b, f.k, file), f.accept || 'image'));
    const remove = el('button', { type: 'button', className: 'secondary', textContent: '✕', title: 'Kép eltávolítása', hidden: !v });
    remove.addEventListener('click', () => { b.data[f.k] = ''; markDirty(); render(); renderSettings(); });
    const thumb = v && (f.accept || 'image') === 'image' ? el('img', { className: 'thumb-mini', src: v, alt: '' }) : (v ? el('span', { className: 'muted small', textContent: v.split('/').pop() }) : null);
    return el('label', {}, [f.label, el('div', { className: 'pick-row' }, [thumb, browse, remove]), url]);
  }

  // ---------------------------------------------------------------- gombszínek
  // Ugyanaz a kulcs -> CSS-változó leképezés, mint a szerveren (BlockRenderer::BUTTON_VARS).
  const BUTTON_VARS = { bg: '--b-bg', fg: '--b-fg', bd: '--b-bd', bgHover: '--b-bg-h', fgHover: '--b-fg-h', bdHover: '--b-bd-h',
    bgActive: '--b-bg-a', fgActive: '--b-fg-a', bdActive: '--b-bd-a' };
  const isColor = (c) => /^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/i.test(c || '');
  let buttonState = null; // a panelen épp szerkesztett állapot előnézete: null | 'hover' | 'active'

  function applyButtonVars(a, d) {
    for (const [k, v] of Object.entries(BUTTON_VARS)) if (isColor(d[k])) a.style.setProperty(v, d[k]);
    if (isColor(d.bgHover) || isColor(d.fgHover) || isColor(d.bdHover)) a.style.setProperty('--b-hf', '1');
    if (isColor(d.bgActive) || isColor(d.fgActive) || isColor(d.bdActive)) a.style.setProperty('--b-af', '1');
  }

  function buttonColors(b) {
    const states = [['', 'Normál'], ['Hover', 'Egér fölötte'], ['Active', 'Kattintáskor']];
    const parts = [['bg', 'Háttér'], ['fg', 'Szöveg'], ['bd', 'Keret']];
    const box = el('fieldset', { className: 'plain colors' }, [el('legend', { textContent: 'Színek' })]);
    const tabs = el('div', { className: 'state-tabs', role: 'tablist' });
    const body = el('div', { className: 'color-rows' });
    const show = (suffix) => {
      buttonState = suffix ? suffix.toLowerCase() : null;
      for (const t of tabs.children) t.classList.toggle('on', t.dataset.s === suffix);
      body.replaceChildren(...parts.map(([p, label]) => {
        const k = p + suffix;
        // a színválasztó nem lehet üres: az alapértelmezést a téma tényleges színével mutatjuk
        const reset = el('button', { type: 'button', className: 'link', textContent: '↺', title: 'Vissza az alapértelmezésre', hidden: !isColor(b.data[k]) });
        // átlátszósággal; üresen a téma tényleges színe látszik halványan
        const pick = window.FlowColor.control({ value: isColor(b.data[k]) ? b.data[k] : '', fallback: computedColor(b, p, suffix), label,
          onInput: (v) => { b.data[k] = v; reset.hidden = false; markDirty(); render(); } });
        reset.addEventListener('click', () => { b.data[k] = ''; markDirty(); render(); show(suffix); });
        return el('div', { className: 'color-row' }, [el('span', { textContent: label }), pick.el, reset]);
      }));
      render();
    };
    for (const [suffix, label] of states) {
      const t = el('button', { type: 'button', textContent: label });
      t.dataset.s = suffix;
      t.addEventListener('click', () => show(suffix));
      tabs.append(t);
    }
    box.append(tabs, body, el('p', { className: 'muted small', textContent: 'Az „Egér fölötte” és „Kattintáskor” fülön a vásznon is az adott állapot látszik.' }));
    show('');
    return box;
  }

  // A gomb aktuálisan kirajzolt színe (alapértelmezett érték mutatásához).
  function computedColor(b, part, suffix) {
    const a = wrapOf.get(b) && wrapOf.get(b).querySelector('.b-button');
    if (!a) return '#000000';
    const cs = D.defaultView.getComputedStyle(a);
    const v = part === 'bg' ? cs.backgroundColor : part === 'fg' ? cs.color : cs.borderTopColor;
    const m = v.match(/\d+(\.\d+)?/g);
    if (!m || (m.length === 4 && Number(m[3]) === 0)) return '#ffffff';
    return '#' + m.slice(0, 3).map((x) => Math.round(Number(x)).toString(16).padStart(2, '0')).join('');
  }

  // Ha az oldalon írják át a szöveget, a panel mezője is frissüljön.
  function syncPanel(b, key) {
    if (b !== selected) return;
    const c = settings.querySelector(`[data-k="${key}"]`);
    if (c && document.activeElement !== c) c.value = b.data[key];
  }

  function columnsField(b) {
    const sel = el('select', {}, [2, 3, 4].map((n) => el('option', { value: n, textContent: `${n} oszlop`, selected: b.children.length === n })));
    sel.addEventListener('change', () => {
      const n = Number(sel.value);
      while (b.children.length < n) b.children.push({ children: [] });
      if (b.children.length > n) b.children.splice(n).forEach((c) => b.children[n - 1].children.push(...c.children)); // tartalom nem vész el
      markDirty(); render();
    });
    return el('label', {}, ['Oszlopok száma', sel]);
  }

  // ---------------------------------------------------------------- táblázat
  const T_MAX_ROWS = 300, T_MAX_COLS = 20;
  const T_VARS = { headBg: '--t-hbg', headFg: '--t-hfg', bg: '--t-bg', fg: '--t-fg', border: '--t-bd', stripe: '--t-st', hoverBg: '--t-hv' };
  let tFocus = null; // { b, r, c } – az utoljára szerkesztett cella (a sor/oszlop műveletekhez)
  const tRows = (b) => {
    if (!Array.isArray(b.data.rows) || !b.data.rows.length) b.data.rows = [['', ''], ['', '']];
    return b.data.rows;
  };
  const tCols = (b) => Math.max(1, ...tRows(b).map((r) => r.length));
  const textToCell = (t) => esc(String(t ?? '')).replace(/\r\n?|\n/g, '<br>');

  function tableClasses(d) {
    const cls = ['b-table', `b-table--${d.variant || 'lines'}`, `b-table--${d.size || 'm'}`];
    if (d.striped) cls.push('b-table--striped');
    if (d.hover) cls.push('b-table--hover');
    if (d.valign === 'top') cls.push('b-table--top');
    if (d.width === 'auto') cls.push('b-table--auto');
    if (d.align === 'center' || d.align === 'right') cls.push(`b-table--${d.align}`);
    if (fontCls(d.font)) cls.push(fontCls(d.font));
    return cls.join(' ');
  }
  function tableVars(b) {
    const t = wrapOf.get(b)?.querySelector('table');
    if (!t) return;
    for (const [k, v] of Object.entries(T_VARS)) { if (isColor(b.data[k])) t.style.setProperty(v, b.data[k]); else t.style.removeProperty(v); }
  }

  function tableEditor(b) {
    const d = b.data, rows = tRows(b), cols = tCols(b);
    for (const r of rows) while (r.length < cols) r.push('');
    const wrap = h(D, 'div', { className: 'b-table-wrap flow-table' });
    const table = h(D, 'table', { className: tableClasses(d) });
    for (const [k, v] of Object.entries(T_VARS)) if (isColor(d[k])) table.style.setProperty(v, d[k]);
    if ((d.caption || '').trim()) table.append(h(D, 'caption', { textContent: d.caption }));
    const thead = h(D, 'thead'), tbody = h(D, 'tbody');
    rows.forEach((row, r) => {
      const tr = h(D, 'tr');
      row.forEach((_, c) => {
        const isHead = (d.head && r === 0) || (d.headCol && c === 0);
        const cell = h(D, isHead ? 'th' : 'td');
        cell.dataset.r = r; cell.dataset.c = c;
        const ref = { data: {} };
        Object.defineProperty(ref.data, 'v', { get: () => b.data.rows[r]?.[c] ?? '', set: (v) => { if (b.data.rows[r]) b.data.rows[r][c] = v; } });
        rich(cell, ref, 'v', '');
        cell.addEventListener('focus', () => { tFocus = { b, r, c }; });
        cell.addEventListener('keydown', (ev) => cellKey(ev, b, r, c));
        cell.addEventListener('paste', (ev) => cellPaste(ev, b, r, c));
        tr.append(cell);
      });
      (d.head && r === 0 ? thead : tbody).append(tr);
    });
    if (d.head) table.append(thead);
    table.append(tbody);
    wrap.append(table);
    return wrap;
  }
  function focusCell(b, r, c) {
    const cell = wrapOf.get(b)?.querySelector(`[data-r="${r}"][data-c="${c}"]`);
    if (!cell) return;
    cell.focus();
    const sel = D.getSelection(), range = D.createRange();
    range.selectNodeContents(cell); range.collapse(false); sel.removeAllRanges(); sel.addRange(range);
  }
  function tableChanged(b, r, c) { markDirty(); render(); if (r != null) setTimeout(() => focusCell(b, r, c), 0); }
  function cellKey(ev, b, r, c) {
    if (ev.key !== 'Tab') return;
    ev.preventDefault();
    const rows = tRows(b), cols = tCols(b);
    let i = r * cols + c + (ev.shiftKey ? -1 : 1);
    if (i < 0) return;
    if (i >= rows.length * cols) { // az utolsó cellából Tab: új sor
      if (rows.length >= T_MAX_ROWS) return;
      rows.push(Array(cols).fill(''));
      tableChanged(b, rows.length - 1, 0);
      return;
    }
    focusCell(b, Math.floor(i / cols), i % cols);
  }
  // Excelből / táblázatkezelőből másolt több cella beillesztése: a táblázat szükség szerint bővül
  function cellPaste(ev, b, r, c) {
    const text = ev.clipboardData.getData('text/plain');
    if (!/\t|\n./.test(text.replace(/\r/g, '').replace(/\n$/, ''))) return; // egyetlen érték: a szokásos beillesztés
    ev.preventDefault(); ev.stopPropagation();
    const data = parseCsv(text, '\t');
    placeGrid(b, data, r, c);
    tableChanged(b, r, c);
  }
  function placeGrid(b, data, r0, c0) {
    const rows = tRows(b);
    let cols = tCols(b), cut = false;
    data.forEach((line, i) => {
      const r = r0 + i;
      if (r >= T_MAX_ROWS) { cut = true; return; }
      while (rows.length <= r) rows.push(Array(cols).fill(''));
      line.forEach((v, j) => {
        const c = c0 + j;
        if (c >= T_MAX_COLS) { cut = true; return; }
        if (c >= cols) { for (const row of rows) while (row.length <= c) row.push(''); cols = c + 1; }
        rows[r][c] = textToCell(v);
      });
    });
    for (const row of rows) while (row.length < cols) row.push('');
    return cut;
  }

  // CSV: idézőjeles mezők ("a;b", "" = "), sortörés idézőjelen belül; elválasztó automatikusan (; , tab |)
  function detectDelimiter(text) {
    const line = text.split(/\r?\n/).find((l) => l.trim()) || '';
    let best = ';', max = 0;
    for (const dl of [';', ',', '\t', '|']) {
      let n = 0, q = false;
      for (const ch of line) { if (ch === '"') q = !q; else if (!q && ch === dl) n++; }
      if (n > max) { max = n; best = dl; }
    }
    return best;
  }
  function parseCsv(text, delim) {
    text = text.replace(/^﻿/, '');
    const dl = delim === 'auto' || !delim ? detectDelimiter(text) : delim;
    const out = [];
    let row = [], cell = '', q = false;
    for (let i = 0; i < text.length; i++) {
      const ch = text[i];
      if (q) {
        if (ch === '"') { if (text[i + 1] === '"') { cell += '"'; i++; } else q = false; }
        else cell += ch;
      } else if (ch === '"' && cell === '') q = true;
      else if (ch === dl) { row.push(cell); cell = ''; }
      else if (ch === '\n' || ch === '\r') {
        if (ch === '\r' && text[i + 1] === '\n') i++;
        row.push(cell); out.push(row); row = []; cell = '';
      } else cell += ch;
    }
    if (cell !== '' || row.length) { row.push(cell); out.push(row); }
    // a teljesen üres sorok (pl. fájl végi) elhagyása
    return out.filter((r) => r.some((v) => v.trim() !== ''));
  }
  async function readCsvFile(file) {
    const buf = await file.arrayBuffer();
    try { return new TextDecoder('utf-8', { fatal: true }).decode(buf); }
    catch { return new TextDecoder('windows-1250').decode(buf); } // magyar Excel „CSV (pontosvesszővel tagolt)” mentése
  }

  function tableTools(b) {
    const box = el('fieldset', { className: 'plain table-tools' }, [el('legend', { textContent: 'Sorok és oszlopok' })]);
    const pos = () => (tFocus && tFocus.b === b ? tFocus : { r: tRows(b).length - 1, c: tCols(b) - 1 });
    const info = el('p', { className: 'muted small' });
    const upd = () => { info.textContent = `${tRows(b).length} sor × ${tCols(b)} oszlop. A cellákba közvetlenül az oldalon írhatsz; Tab: következő cella. Excelből több cella is beilleszthető.`; };
    const ops = [
      ['＋ Sor alá', () => { const { r, c } = pos(); if (tRows(b).length >= T_MAX_ROWS) return; tRows(b).splice(r + 1, 0, Array(tCols(b)).fill('')); return [r + 1, c]; }],
      ['＋ Sor fölé', () => { const { r, c } = pos(); if (tRows(b).length >= T_MAX_ROWS) return; tRows(b).splice(r, 0, Array(tCols(b)).fill('')); return [r, c]; }],
      ['＋ Oszlop jobbra', () => { const { r, c } = pos(); if (tCols(b) >= T_MAX_COLS) return; for (const row of tRows(b)) row.splice(c + 1, 0, ''); return [r, c + 1]; }],
      ['＋ Oszlop balra', () => { const { r, c } = pos(); if (tCols(b) >= T_MAX_COLS) return; for (const row of tRows(b)) row.splice(c, 0, ''); return [r, c]; }],
      ['✕ Sor törlése', () => { const { r, c } = pos(); if (tRows(b).length <= 1) return; tRows(b).splice(r, 1); return [Math.min(r, tRows(b).length - 1), c]; }],
      ['✕ Oszlop törlése', () => { const { r, c } = pos(); if (tCols(b) <= 1) return; for (const row of tRows(b)) row.splice(c, 1); return [r, Math.min(c, tCols(b) - 1)]; }],
    ];
    const grid = el('div', { className: 'table-ops' });
    for (const [label, fn] of ops) {
      const btn = el('button', { type: 'button', className: label.startsWith('✕') ? 'secondary small-btn danger-text' : 'secondary small-btn', textContent: label });
      btn.addEventListener('mousedown', (e) => e.preventDefault()); // a cella fókusza maradjon
      btn.addEventListener('click', () => { const at = fn(); if (!at) return; tFocus = { b, r: at[0], c: at[1] }; tableChanged(b, at[0], at[1]); upd(); });
      grid.append(btn);
    }
    upd();
    box.append(grid, info);
    return box;
  }

  function csvField(b) {
    const box = el('fieldset', { className: 'plain csv-box' }, [el('legend', { textContent: 'CSV betöltése' })]);
    const file = el('input', { type: 'file', accept: '.csv,.txt,text/csv,text/plain' });
    const area = el('textarea', { rows: 3, placeholder: 'vagy illeszd be ide a CSV szövegét (Excelből másolt cellák is jók)' });
    const delim = el('select', {}, [['auto', 'Elválasztó: automatikus'], [';', 'Pontosvessző ( ; )'], [',', 'Vessző ( , )'], ['\t', 'Tabulátor'], ['|', 'Függőleges vonal ( | )']]
      .map(([v, l]) => el('option', { value: v, textContent: l })));
    const head = el('input', { type: 'checkbox', checked: true });
    const go = el('button', { type: 'button', className: 'small-btn', textContent: '⇪ Betöltés (a táblázat tartalmát lecseréli)' });
    const note = el('p', { className: 'muted small csv-note', role: 'status' });
    go.addEventListener('click', async () => {
      let text = area.value;
      if (file.files[0]) {
        if (file.files[0].size > 2 * 1024 * 1024) { note.textContent = 'A fájl túl nagy (legfeljebb 2 MB).'; return; }
        text = await readCsvFile(file.files[0]);
      }
      const data = parseCsv(text || '', area.value && !file.files[0] && /\t/.test(text) && delim.value === 'auto' ? '\t' : delim.value);
      if (!data.length) { note.textContent = 'Nincs betölthető adat: válassz egy CSV fájlt, vagy illeszd be a szöveget.'; return; }
      b.data.rows = [];
      const cut = placeGrid(b, data, 0, 0);
      b.data.head = head.checked;
      note.textContent = `Betöltve: ${b.data.rows.length} sor × ${tCols(b)} oszlop.` + (cut ? ` A táblázat legfeljebb ${T_MAX_ROWS} sor és ${T_MAX_COLS} oszlop lehet, a többi kimaradt.` : '');
      file.value = ''; area.value = '';
      markDirty(); render(); renderSettings();
      settings.querySelector('.csv-note')?.replaceWith(note);
    });
    box.append(file, area, delim, el('label', { className: 'radio' }, [head, ' Az első sor fejléc']), go, note);
    return box;
  }

  function tableColors(b) {
    const box = el('fieldset', { className: 'plain colors' }, [el('legend', { textContent: 'Színek' })]);
    const rows = [['headBg', 'Fejléc háttere', '#eef0f3'], ['headFg', 'Fejléc szövege', '#1d2330'], ['bg', 'Háttér', '#ffffff'], ['fg', 'Szöveg', '#1d2330'],
      ['border', 'Vonalak, keret', '#d9dce2'], ['stripe', 'Csíkozás', '#f5f6f8'], ['hoverBg', 'Kiemelt sor', '#eaf1fe']];
    for (const [k, label, fallback] of rows) {
      const clear = el('button', { type: 'button', className: 'icon-btn', textContent: '✕', title: 'Alapértelmezett' });
      const pick = window.FlowColor.control({ value: b.data[k] || '', fallback, label,
        onInput: (v) => { b.data[k] = v; row.classList.remove('is-default'); tableVars(b); markDirty(); } });
      const row = el('div', { className: 'color-row' + (b.data[k] ? '' : ' is-default') }, [el('span', { textContent: label }), pick.el, clear]);
      clear.addEventListener('click', () => { b.data[k] = ''; pick.set(''); row.classList.add('is-default'); tableVars(b); markDirty(); });
      box.append(row);
    }
    return box;
  }

  // Animáció előnézete a vásznon (a szerkesztőben egyébként minden látható marad).
  function preview(b) {
    const w = wrapOf.get(b);
    if (!w || b.data.anim === 'none') return;
    const node = w.firstElementChild;
    const cls = ['fx', `fx-${b.data.anim}`, `fx-dur-${b.data.animDur}`, `fx-delay-${b.data.animDelay}`];
    D.documentElement.classList.add('fx-on');
    node.classList.remove('fx-in'); node.classList.add(...cls);
    void node.offsetWidth;
    requestAnimationFrame(() => requestAnimationFrame(() => node.classList.add('fx-in')));
    setTimeout(() => node.classList.remove(...cls, 'fx-in'), b.data.animDur + b.data.animDelay + 150);
  }

  // ---------------------------------------------------------------- fülek, nézetek
  function showTab(name) {
    for (const t of document.querySelectorAll('.tabs [data-tab]')) t.classList.toggle('on', t.dataset.tab === name);
    for (const p of document.querySelectorAll('.tab-pane')) p.hidden = p.dataset.pane !== name;
  }
  document.querySelector('.tabs').addEventListener('click', (ev) => { const t = ev.target.dataset.tab; if (t) showTab(t); });
  document.querySelector('.device-switch').addEventListener('click', (ev) => {
    const btn = ev.target.closest('button');
    if (!btn) return;
    for (const x of document.querySelectorAll('.device-switch button')) x.classList.toggle('on', x === btn);
    document.getElementById('stage-frame').dataset.device = btn.dataset.device;
    setTimeout(applySelection, 350);
  });

  // ---------------------------------------------------------------- billentyűk, mentés
  function onKey(ev) {
    const t = ev.target;
    const editing = t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName);
    if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 's') { ev.preventDefault(); form.requestSubmit(); return; }
    if (editing) { if (ev.key === 'Escape' && t.isContentEditable) t.blur(); return; }
    if (ev.key === 'Escape' && qins && !qins.hidden) { closeQuickIns(); return; }
    if (!selected) return;
    if (ev.key === 'Escape') { selected = null; applySelection(); renderSettings(); showTab('elements'); }
    else if (ev.key === 'Delete') { ev.preventDefault(); action('del', selected); }
    else if (ev.altKey && ev.key === 'ArrowUp') { ev.preventDefault(); action('up', selected); }
    else if (ev.altKey && ev.key === 'ArrowDown') { ev.preventDefault(); action('down', selected); }
  }
  document.addEventListener('keydown', onKey);

  // ---------------------------------------------------------------- sablonrész (fejléc/lábléc/oldalsáv) megjelenése élőben
  const partRegion = () => D && D.querySelector('.flow-part-edit');
  const PART_VARS = { bg: '--part-bg', color: '--part-fg', link: '--part-link', border: '--part-border', bgScrolled: '--part-bg-s', colorScrolled: '--part-fg-s' };
  for (const row of document.querySelectorAll('[data-part-color]')) {
    const k = row.dataset.partColor;
    const hidden = row.querySelector('input[type=hidden]');
    const apply = () => {
      const v = hidden.value, reg = partRegion();
      row.classList.toggle('is-default', !v);
      if (!reg) return;
      if (v) reg.style.setProperty(PART_VARS[k], v); else reg.style.removeProperty(PART_VARS[k]);
      reg.classList.toggle(`part-has-${k}`, !!v);
    };
    const pick = window.FlowColor.control({ value: hidden.value, fallback: row.dataset.fallback || '#ffffff', label: row.textContent.trim(),
      onInput: (v) => { hidden.value = v; apply(); markDirty(); } });
    row.querySelector('span').after(pick.el);
    row.querySelector('[data-part-clear]').addEventListener('click', (e) => { e.preventDefault(); hidden.value = ''; pick.set(''); apply(); markDirty(); });
  }
  for (const sel of document.querySelectorAll('[data-part-class]')) {
    sel.addEventListener('change', () => {
      const reg = partRegion();
      if (!reg) return;
      const prefix = sel.dataset.partClass;
      for (const c of [...reg.classList]) if (c.startsWith(prefix)) reg.classList.remove(c);
      reg.classList.add(prefix + sel.value);
      setTimeout(applySelection, 50);
    });
  }
  // oldalsáv: térközök (CSS-változók), oldal, hol jelenjen meg
  for (const inp of document.querySelectorAll('[data-part-var]')) {
    inp.addEventListener('input', () => {
      const reg = partRegion();
      if (!reg) return;
      const n = Math.max(0, Math.min(200, parseInt(inp.value, 10) || 0));
      if (String(n) === inp.dataset.default) reg.style.removeProperty(inp.dataset.partVar);
      else reg.style.setProperty(inp.dataset.partVar, n + 'px');
      setTimeout(applySelection, 50);
    });
  }
  document.querySelector('[data-part-side]')?.addEventListener('change', (ev) => {
    const body = partRegion()?.closest('.site-body');
    if (!body) return;
    body.classList.remove('sidebar-left', 'sidebar-right');
    body.classList.add('sidebar-' + ev.target.value);
    setTimeout(applySelection, 50);
  });
  const sbShow = document.querySelector('[data-sb-show]');
  const sbPages = document.querySelector('[data-sb-pages]');
  sbShow?.addEventListener('change', () => { sbPages.hidden = !['except', 'only'].includes(sbShow.value); });
  document.querySelector('[data-sb-filter]')?.addEventListener('input', (ev) => {
    const q = ev.target.value.trim().toLowerCase();
    for (const l of sbPages.querySelectorAll('label')) l.hidden = q !== '' && !l.textContent.toLowerCase().includes(q);
  });
  // gépi fordítás: a szerver visszaadja a lefordított blokkokat; csak mentéskor kerülnek az adatbázisba
  for (const box of document.querySelectorAll('.mt-box')) {
    const btn = box.querySelector('[data-mt-run]');
    btn.addEventListener('click', async () => {
      const yes = await window.FlowConfirm('A szerkesztőben lévő szövegek lecserélődnek a gépi fordításra (az elrendezés és a beállítások maradnak). Mentés előtt átnézheted; ha nem mented, semmi sem változik.',
        { title: 'Gépi fordítás', ok: 'Fordítás' });
      if (!yes) return;
      const fd = new FormData();
      fd.append('_csrf', form.querySelector('[name=_csrf]').value);
      fd.append('id', box.dataset.mtId);
      const src = box.querySelector('[data-mt-source]');
      if (src) fd.append('source', src.value);
      const label = btn.textContent;
      btn.disabled = true; btn.textContent = 'Fordítás folyamatban…';
      try {
        const res = await fetch(box.dataset.mtUrl, { method: 'POST', body: fd, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const j = await res.json().catch(() => ({ ok: false, error: 'A szerver váratlan választ adott (' + res.status + ').' }));
        if (!j.ok) throw new Error(j.error || 'Ismeretlen hiba.');
        blocks = normalize(j.blocks);
        selected = null;
        if (j.title) { const t = form.querySelector('input[name=title]'); if (t) t.value = j.title; }
        markDirty(); render(); renderSettings();
        window.FlowAlert(`Kész (${j.provider}, ${j.chars} karakter). Nézd át a szövegeket, majd mentsd el az oldalt.`, { title: 'Lefordítva' });
      } catch (e) {
        window.FlowAlert(e.message, { title: 'A fordítás nem sikerült' });
      } finally {
        btn.disabled = false; btn.textContent = label;
      }
    });
  }
  const stickyBox = document.querySelector('[data-sticky-opts]');
  const stickyCb = document.querySelector('[data-part-toggle="part-sticky"]');
  const syncSticky = () => { if (stickyBox && stickyCb) stickyBox.hidden = !stickyCb.checked; };
  syncSticky();
  for (const cb of document.querySelectorAll('[data-part-toggle]')) {
    cb.addEventListener('change', () => { const reg = partRegion(); if (reg) reg.classList.toggle(cb.dataset.partToggle, cb.checked); syncSticky(); });
  }
  // görgetett állapot előnézete: a vásznon a fejléc .is-scrolled osztályt kap (összemegy, „csak görgetve” elemek)
  const scrolledBtn = document.querySelector('[data-scrolled-preview]');
  let scrolledOn = false;
  const applyScrolled = () => {
    const reg = partRegion();
    if (reg) reg.classList.toggle('is-scrolled', scrolledOn);
    if (scrolledBtn) { scrolledBtn.setAttribute('aria-pressed', String(scrolledOn)); scrolledBtn.classList.toggle('is-on', scrolledOn); }
    setTimeout(applySelection, 320);
  };
  scrolledBtn?.addEventListener('click', () => { scrolledOn = !scrolledOn; applyScrolled(); });
  frame?.addEventListener('load', () => setTimeout(() => { if (scrolledOn) applyScrolled(); }, 0));
  // a fejléc/lábléc animációjának előnézete
  const partAnim = (k) => document.querySelector(`[data-part-anim="${k}"]`);
  const playPart = () => {
    const reg = partRegion(), a = partAnim('anim')?.value, dur = Number(partAnim('dur')?.value || 600);
    if (!reg || !a || a === 'none') return;
    const node = reg.querySelector('.part-inner');
    const cls = ['fx', `fx-${a}`, `fx-dur-${dur}`, 'fx-delay-0'];
    D.documentElement.classList.add('fx-on');
    node.classList.remove('fx-in'); node.classList.add(...cls);
    void node.offsetWidth;
    requestAnimationFrame(() => requestAnimationFrame(() => node.classList.add('fx-in')));
    setTimeout(() => node.classList.remove(...cls, 'fx-in'), dur + 150);
  };
  for (const sel of document.querySelectorAll('[data-part-anim]')) sel.addEventListener('change', () => { markDirty(); playPart(); });
  document.querySelector('[data-part-play]')?.addEventListener('click', playPart);
  // felugró ablak: elhelyezés, méret, animáció és a feltételes mezők élőben
  const ppBox = document.querySelector('[data-popup-settings]');
  if (ppBox) {
    const ppEl = () => D && D.querySelector('.flow-popup');
    const ppVal = (k) => ppBox.querySelector(`[data-pp="${k}"]`)?.value;
    const syncWhen = () => {
      for (const el of ppBox.querySelectorAll('[data-pp-when]')) {
        const [k, vals] = el.dataset.ppWhen.split('=');
        el.hidden = !vals.split(',').includes(ppVal(k));
      }
    };
    const ppClasses = () => {
      const el = ppEl();
      if (!el) return;
      for (const [k, prefix] of [['pos', 'fp-pos-'], ['anim', 'fp-anim-'], ['backdrop', 'fp-bd-'], ['closeBtn', 'fp-close-']]) {
        for (const c of [...el.classList]) if (c.startsWith(prefix)) el.classList.remove(c);
        el.classList.add(prefix + ppVal(k));
      }
      setTimeout(applySelection, 380);
    };
    const ppVars = () => {
      const el = ppEl();
      for (const inp of ppBox.querySelectorAll('[data-pp-var]')) {
        const out = ppBox.querySelector(`[data-pp-out="${inp.name.match(/\[(\w+)\]$/)[1]}"]`);
        if (out) out.textContent = inp.value + ' px';
        el?.style.setProperty(inp.dataset.ppVar, inp.value + inp.dataset.unit);
      }
    };
    const ppPlay = () => {
      const el = ppEl();
      if (!el) return;
      el.classList.remove('is-open');
      void el.offsetWidth;
      setTimeout(() => { el.classList.add('is-open'); setTimeout(applySelection, 450); }, 60);
    };
    for (const sel of ppBox.querySelectorAll('[data-pp]')) sel.addEventListener('change', () => { syncWhen(); ppClasses(); if (sel.dataset.pp === 'anim') ppPlay(); });
    for (const inp of ppBox.querySelectorAll('[data-pp-var]')) inp.addEventListener('input', () => { ppVars(); setTimeout(applySelection, 50); });
    ppBox.querySelector('[data-pp-play]')?.addEventListener('click', ppPlay);
    for (const row of ppBox.querySelectorAll('[data-pp-color]')) {
      const hidden = row.querySelector('input[type=hidden]');
      const apply = () => {
        row.classList.toggle('is-default', !hidden.value);
        const el = ppEl();
        if (el) { if (hidden.value) el.style.setProperty('--fp-ov', hidden.value); else el.style.removeProperty('--fp-ov'); }
      };
      const pick = window.FlowColor.control({ value: hidden.value, fallback: row.dataset.fallback || '#000000', label: row.textContent.trim(),
        onInput: (v) => { hidden.value = v; apply(); markDirty(); } });
      row.querySelector('span').after(pick.el);
      row.querySelector('[data-pp-clear]').addEventListener('click', (e) => { e.preventDefault(); hidden.value = ''; pick.set(''); apply(); markDirty(); });
    }
    ppBox.querySelector('[data-pp-filter]')?.addEventListener('input', (ev) => {
      const q = ev.target.value.trim().toLowerCase();
      for (const l of ppBox.querySelectorAll('.sb-page-list label')) l.hidden = q !== '' && !l.textContent.toLowerCase().includes(q);
    });
    for (const b of ppBox.querySelectorAll('[data-copy]')) {
      b.addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(b.dataset.copy); b.textContent = 'Kimásolva ✓'; } catch { b.textContent = b.dataset.copy; }
        setTimeout(() => { b.textContent = 'Másolás'; }, 1800);
      });
    }
    syncWhen();
    frame?.addEventListener('load', () => setTimeout(() => { ppClasses(); ppVars(); }, 0));
  }
  // Oldal háttere: ugyanazok a beállítások, mint a Megjelenés → Weboldal oldalon; „A weboldal beállítása szerint” = nincs saját.
  const pageBgInput = document.getElementById('page-bg-input');
  const pageBgBox = document.getElementById('page-bg-fields');
  if (pageBgInput && pageBgBox && window.FlowSiteBg) {
    const SITE = JSON.parse(document.getElementById('site-style')?.textContent || '{}');
    const DEF = { bgType: 'inherit', bgColor: '', gradFrom: '', gradTo: '', gradKind: 'linear', gradAngle: '180', bgImage: '', bgSize: 'cover', bgPos: 'center', bgFixed: false,
      bgOpacity: 100, bgBlur: 0, bgMask: 'none', ovColor: '', ovOpacity: 0, pattern: 'none', patColor: '' };
    let saved = {};
    try { saved = JSON.parse(pageBgInput.value || '{}') || {}; } catch { saved = {}; }
    const pb = { type: '_pagebg', data: Object.assign({}, DEF, saved) };
    const has = (...t) => (d) => t.includes(d.bgType);
    const FIELDS = [
      { k: 'bgType', t: 'select', label: 'Háttér', re: true, opts: [['inherit', 'A weboldal beállítása szerint'], ['none', 'A téma alapháttere'], ['color', 'Szín'], ['gradient', 'Színátmenet'], ['image', 'Kép']] },
      { k: 'bgColor', t: 'color', label: 'Háttérszín', fallback: '#eef1f6', when: has('color', 'image') },
      { k: 'gradFrom', t: 'color', label: 'Kezdőszín', fallback: '#7c3aed', when: has('gradient') },
      { k: 'gradTo', t: 'color', label: 'Végszín', fallback: '#2f6fed', when: has('gradient') },
      { k: 'gradKind', t: 'select', label: 'Forma', opts: [['linear', 'Egyenes'], ['radial', 'Kör alakú']], when: has('gradient') },
      { k: 'gradAngle', t: 'select', label: 'Irány', opts: [['180', '↓ Fentről lefelé'], ['135', '↘ Átlósan'], ['90', '→ Balról jobbra'], ['45', '↗ Átlósan felfelé'], ['0', '↑ Lentről felfelé']], when: (d) => d.bgType === 'gradient' && d.gradKind !== 'radial' },
      { k: 'bgImage', t: 'media', label: 'Kép', when: has('image') },
      { k: 'bgSize', t: 'select', label: 'Méret', opts: [['cover', 'Kitölti a hátteret'], ['contain', 'Teljes kép látszik'], ['repeat', 'Ismétlődő minta'], ['auto', 'Eredeti méret']], when: has('image') },
      { k: 'bgPos', t: 'select', label: 'Helyzet', opts: [['center', 'Középen'], ['top', 'Fent'], ['bottom', 'Lent']], when: has('image') },
      { k: 'bgFixed', t: 'checkbox', label: 'Rögzített (görgetéskor nem mozdul)', when: has('image') },
      { k: 'bgOpacity', t: 'range', label: 'Átlátszóság (fedettség)', min: 5, max: 100, unit: '%', def: 100, when: has('image', 'gradient') },
      { k: 'bgBlur', t: 'range', label: 'Elmosás', min: 0, max: 20, unit: ' px', def: 0, when: has('image', 'gradient') },
      { k: 'bgMask', t: 'select', label: 'Maszk', opts: [['none', 'Nincs'], ['fade-bottom', 'Lefelé elhalványul'], ['fade-top', 'Felfelé elhalványul'], ['fade-sides', 'Oldalt elhalványul'], ['vignette', 'Széleken elhalványul'], ['diagonal', 'Átlósan elhalványul']], when: has('image', 'gradient') },
      { k: 'ovOpacity', t: 'range', label: 'Sötétítés / színezés', min: 0, max: 90, unit: '%', def: 0, when: has('color', 'gradient', 'image') },
      { k: 'ovColor', t: 'color', label: 'A sötétítés színe', fallback: '#000000', when: (d) => has('color', 'gradient', 'image')(d) && Number(d.ovOpacity) > 0 },
      { k: 'pattern', t: 'select', label: 'Minta a háttér fölött', re: true, opts: [['none', 'Nincs'], ['dots', 'Pöttyök'], ['grid', 'Rács'], ['lines', 'Átlós vonalak']], when: has('color', 'gradient', 'image') },
      { k: 'patColor', t: 'color', label: 'A minta színe', fallback: '#1d233026', when: (d) => has('color', 'gradient', 'image')(d) && d.pattern !== 'none' },
    ];
    let lastOv = Number(pb.data.ovOpacity) > 0;
    pageBg = {
      reset() { pb.data = Object.assign({}, DEF); lastOv = false; pageBg.draw(); pageBg.apply(); },
      draw() { pageBgBox.replaceChildren(...FIELDS.filter((f) => !f.when || f.when(pb.data)).map((f) => field(pb, f))); },
      apply() {
        pageBgInput.value = JSON.stringify(pb.data);
        const ov = Number(pb.data.ovOpacity) > 0;
        if (ov !== lastOv) { lastOv = ov; setTimeout(() => pageBg.draw()); } // a sötétítés színe csak bekapcsolva látszik
        if (!D) return;
        const s = pb.data.bgType === 'inherit' ? SITE : Object.assign({}, SITE, pb.data);
        window.FlowSiteBg.apply(D.body, s);
      },
    };
    pageBg.draw();
  }

  // Oldal elrendezése (oldalsáv): a vászon újratöltődik a választott oldalsávval; a blokkok megmaradnak.
  const layoutSel = document.getElementById('layout-select');
  if (layoutSel) layoutSel.addEventListener('change', () => {
    const url = new URL(frame.src, location.href);
    url.searchParams.set('layout', layoutSel.value);
    frame.src = url.pathname + url.search;
  });
  // Oldal témája: a vászon a választott témával töltődik újra
  const themeSel = document.getElementById('theme-select');
  if (themeSel) themeSel.addEventListener('change', () => {
    const url = new URL(frame.src, location.href);
    url.searchParams.set('theme', themeSel.value);
    frame.src = url.pathname + url.search;
  });
  // Alapértékek (0.51): az oldal saját témája és háttere, illetve minden elem „Elrendezés és stílus” beállítása
  for (const btn of document.querySelectorAll('[data-page-reset]')) btn.addEventListener('click', async () => {
    if (btn.dataset.pageReset === 'page') {
      if (pageBg) { pageBg.reset(); }
      if (themeSel && themeSel.value !== '') { themeSel.value = ''; themeSel.dispatchEvent(new Event('change')); }
      markDirty();
      return;
    }
    const ok = window.FlowConfirm ? await window.FlowConfirm('Minden elem elrendezés- és stílusbeállítását (méret, pozíció, margók, keret, árnyék, háttér) alapértékre állítod ezen az oldalon? Mentésig visszavonható.', { ok: 'Alapértékre' }) : true;
    if (!ok) return;
    const walk = (list) => { for (const x of list || []) { if (x && x.data) Object.assign(x.data, BOX_DEF); walk(x.children); } };
    walk(blocks);
    markDirty(); render(); renderSettings();
  });
  form.addEventListener('input', (ev) => { if (ev.target.closest('.builder-bar, [data-pane=page]')) markDirty(); });
  form.addEventListener('submit', () => { input.value = JSON.stringify(blocks); dirty = false; });
  window.FlowLeaveGuard?.(() => dirty);
  const flash = document.getElementById('flash');
  if (flash) setTimeout(() => flash.classList.add('fade-out'), 3000);

  // ---------------------------------------------------------------- vászon indítása
  function initCanvas() {
    if (D === frame.contentDocument) return;
    imgBar = null; imgSel = null;
    D = frame.contentDocument;
    root = D && D.getElementById('content');
    if (!root) { D = null; return; }
    D.documentElement.classList.add('flow-editing');
    marker = h(D, 'div', { className: 'flow-marker' });
    buildTools();
    buildFmt();
    buildIns();

    // Ha az egér elhagyja az elemet, kis türelmi idő után tűnik el a kiemelés, így az
    // eszközsávhoz (amely az elem fölött van) át lehet vinni az egeret.
    let leaveTimer = null;
    const setHover = (b) => { clearTimeout(leaveTimer); if (b !== hovered) { hovered = b; applySelection(); } };
    D.addEventListener('mousemove', (ev) => {
      if (drag) return;
      if (tools.contains(ev.target) || insOwn(ev.target)) { clearTimeout(leaveTimer); return; }
      const w = ev.target.closest && ev.target.closest('.flow-block');
      const b = w ? blockOf.get(w) : null;
      if (b) setHover(b);
      else if (hovered) { clearTimeout(leaveTimer); leaveTimer = setTimeout(() => setHover(null), 400); }
    });
    D.addEventListener('mouseleave', () => { leaveTimer = setTimeout(() => setHover(null), 400); });
    D.addEventListener('click', (ev) => {
      if (ev.target.closest('a')) ev.preventDefault(); // a vásznon a linkek nem navigálnak
      if (tools.contains(ev.target) || fmt.contains(ev.target) || (imgBar && imgBar.contains(ev.target))) return;
      if (insOwn(ev.target)) return;
      const ea = ev.target.closest('.flow-empty');
      if (ea && emptyOf.has(ea) && Number(ea.parentElement?.dataset.depth || 0) > 0) { ev.preventDefault(); openQuickIns({ arr: emptyOf.get(ea), at: 0 }, ea.getBoundingClientRect(), ea); return; }
      if (qins && !qins.hidden) closeQuickIns();
      if (ev.target.nodeName === 'IMG' && ev.target.closest('.flow-rich')) showImgBar(ev.target); else hideImgBar();
      const w = ev.target.closest('.flow-block');
      const b = w ? blockOf.get(w) : null;
      if (b && b === selected && b.type === 'hotspots' && placeHotspot(b, ev)) return;
      if (b) { if (b !== selected) select(b); }
      else { selected = null; applySelection(); renderSettings(); }
    });
    D.addEventListener('dragover', onDragOver, true);
    D.addEventListener('drop', onDrop, true);
    D.addEventListener('dragleave', (ev) => { if (!ev.relatedTarget) marker.remove(); });
    D.addEventListener('keydown', onKey);
    D.addEventListener('paste', (ev) => {
      const t = ev.target.nodeType === 1 ? ev.target : ev.target.parentElement;
      if (!t || !t.closest('[contenteditable]')) return;
      ev.preventDefault();
      D.execCommand('insertText', false, ev.clipboardData.getData('text/plain'));
    });
    D.defaultView.addEventListener('scroll', () => { placeTools(); if (fmtTarget) showFmt(fmtTarget); if (imgSel) showImgBar(imgSel); }, { passive: true });
    D.defaultView.addEventListener('resize', applySelection);
    render();
  }
  frame.addEventListener('load', initCanvas);
  if (frame.contentDocument && frame.contentDocument.readyState === 'complete') initCanvas();
})();

// Tudásbázis-cikk: a webcím előtagja a kiválasztott témával (Oldal fül → Tudásbázis)
(() => {
  const sel = document.querySelector('[data-kb-cat]');
  const out = document.querySelector('[data-kb-slugcat]');
  if (!sel || !out) return;
  const upd = () => { out.textContent = sel.selectedOptions[0]?.dataset.slug || 'cikk'; };
  sel.addEventListener('change', upd);
  upd();
})();
