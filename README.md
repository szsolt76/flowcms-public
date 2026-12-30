<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/images/logo-dark.svg">
    <img src="docs/images/logo-light.svg" alt="FlowCMS" width="320">
  </picture>
</p>

<p align="center"><b>Gyors, biztonságos magyar tartalomkezelő élő vizuális szerkesztővel.</b></p>

<p align="center">
  <a href="https://github.com/szsolt76/flowcms-public/releases/latest">Letöltés</a> ·
  <a href="#telepítés">Telepítés</a> ·
  <a href="CHANGELOG.md">Változások</a> ·
  <a href="README.en.md">English</a>
</p>

![A FlowCMS élő szerkesztője](docs/images/szerkeszto.webp)

A FlowCMS weboldalak és blogok készítésére való, a Pro kiegészítővel webáruházhoz és időpontfoglaláshoz is. Az oldalt közvetlenül a kész kinézetében
szerkeszted: behúzod az elemeket, átírod a szöveget, és azonnal látod az eredményt. Saját tárhelyen vagy
szerveren fut, és nem kell hozzá sem bővítményeket gyűjteni, sem programozni.

## Mit tud?

**Szerkesztés**
- Élő, húzd-és-ejtsd szerkesztő több mint 70 elemmel: szöveg, kép, galéria, diavetítő, fülek, árazótábla, térkép, űrlap, diagram, PDF-megtekintő és sok más
- Külön szerkeszthető fejléc, lábléc, oldalsáv, menü (mega menü is) és időzíthető felugró ablakok
- Korábbi változatok, vázlatok, időzített közzététel

**Megjelenés**
- 29 beépített téma saját fejléccel, lábléccel és mintatartalommal, élő előnézettel
- Saját témák színekkel, betűtípusokkal, exporttal és importtal
- Helyben kiszolgált Google-betűtípusok, mobilra igazodó oldalak

**Tartalom és látogatók**
- Oldalak, bejegyzések, kategóriák, médiatár, kereső, eseménynaptár, űrlapok
- Többnyelvű weboldal gépi fordítási segítséggel
- Süti-hozzájárulás kezelése és adatkezelési mintatájékoztató
- Süti nélküli látogatottsági statisztika, IP-címek tárolása nélkül

**Üzemeltetés**
- Statikus gyorsítótár: a kész oldalakat a webszerver PHP nélkül szolgálja ki
- Felhasználók, szerepkörök, részletes jogosultságok
- Mentés és visszaállítás, akár WebDAV-tárhelyre (pl. Nextcloud) is
- Egykattintásos frissítés az admin felületről

**Pro kiegészítő** (külön csomag, fizetős licenccel)
- **Webáruház**: termékek és változatok, kosár, kuponok, bankkártyás fizetés (SimplePay), számlázás (Számlázz.hu), FOXPOST, termékimport CSV és XLSX fájlból
- **Időpontfoglaló**: szolgáltatások, munkatársak, munkarend, foglalási naptár
- **Tudásbázis**: súgóközpont kategóriákkal, keresővel és visszajelzéssel

## Képek

| | |
|---|---|
| ![Weboldal a Vándor témával](docs/images/weboldal.webp)<br>Weboldal a Vándor témával | ![Vezérlőpult](docs/images/vezerlopult.webp)<br>Vezérlőpult |
| ![Webáruház](docs/images/webaruhaz.webp)<br>Webáruház (Pro) | ![Időpontfoglaló](docs/images/foglalas.webp)<br>Időpontfoglaló (Pro) |
| ![Tudásbázis](docs/images/tudasbazis.webp)<br>Tudásbázis (Pro) | ![Témák](docs/images/temak.webp)<br>Válogatás a beépített témákból |

## Telepítés

**Ami kell hozzá:** PHP 8.3 vagy újabb (`pdo_sqlite` vagy `pdo_mysql`, `mbstring`; a frissítéshez `zip` és `curl`,
a képek átméretezéséhez `gd`), valamint Apache vagy Nginx. Az adatbázis lehet SQLite, MySQL vagy MariaDB.

1. Töltsd le a [legújabb kiadást](https://github.com/szsolt76/flowcms-public/releases/latest) (*Source code (zip)*), és csomagold ki a tárhelyedre.
2. A webszerver dokumentumgyökere a `public/` mappa legyen. Ha a tárhelyen ez nem állítható, Apache alatt a
   mellékelt `.htaccess` odairányít.
3. A `config/`, `storage/` és `public/` mappa legyen írható a webszerver számára. Az egykattintásos frissítéshez a többi fájl is.
4. Nyisd meg az oldalt a böngészőben: a telepítő varázsló végigvezet a többin.

Nginxhez minta: [`deploy/nginx.conf.example`](deploy/nginx.conf.example). Az időzített feladatokhoz (ajánlott)
futtasd ütemezve, például 5 percenként: `php bin/cron.php`.

### Kipróbálás a saját gépeden

```bash
php -d upload_max_filesize=20M -d post_max_size=25M -S 127.0.0.1:8000 -t public bin/dev-router.php
```

Utána nyisd meg: <http://127.0.0.1:8000>. Ubuntu és Debian alatt a szükséges csomagok:
`sudo apt install php-cli php-sqlite3 php-mbstring php-zip php-curl php-gd` (MySQL-hez `php-mysql` is).

### Feltöltési méretkorlát

A médiatár legfeljebb 20 MB-os fájlokat fogad, de a PHP saját korlátja ennél kisebb lehet. Az érvényes korlát a
Médiatárban, a gombsor jobb oldalán látszik. Emelése:

- **Megosztott tárhely:** a mellékelt `public/.user.ini` beállítja, néhány perc alatt lép érvénybe. Sok helyen a tárhely vezérlőpultján is átírható.
- **Apache mod_php:** a `public/.htaccess` `php_value` sorai állítják be.
- **Saját szerver:** a `php.ini`-ben `upload_max_filesize = 20M` és `post_max_size = 25M`, majd a PHP-FPM újraindítása. Nginx alatt a `client_max_body_size` is legyen legalább 25m.

## Frissítés

Admin → **Beállítások → Frissítés**: a FlowCMS itt, ebben a tárolóban keresi az új kiadást, és egy kattintással telepíti.
Előtte mentést készít a lecserélt fájlokról, hiba esetén pedig magától visszaáll. A beállításaidhoz, a feltöltött
fájljaidhoz és a tartalmadhoz nem nyúl.

## Pro kiegészítő

A webáruház, az időpontfoglaló és a tudásbázis kódja nincs ebben a tárolóban: a licenckulcs mellé külön ZIP-csomagban
kapod. Telepítése:

1. Csomagold ki: egy `pro` és egy `public` mappa lesz benne.
2. Másold mindkettőt a FlowCMS mappájába. A `public` a meglévővel egyesül, abból semmit ne törölj.
3. Add meg a licenckulcsot az Admin → **Beállítások → Licenc** oldalon. Az adatbázis magától kiegészül.

A FlowCMS frissítései a kiegészítőhöz és az adataihoz nem nyúlnak. A kiegészítő új verzióját ugyanígy kell felmásolni.

## Parancssor

```bash
php bin/flow migrate          # új adatbázis-módosítások futtatása
php bin/flow cache:clear      # statikus gyorsítótár törlése
php bin/flow user:list        # felhasználók listája
php bin/flow user:password    # elfelejtett jelszó visszaállítása
php bin/flow user:unlock      # túl sok hibás belépés miatti zárolás feloldása
```

## Licenc

| Szint | Mire jó |
|---|---|
| **Ingyenes** | Kulcs nélkül minden, ami ebben a tárolóban van |
| **Támogatói** | A FlowCMS támogatóinak, bármely domainen; a Pro kiegészítőt nem tartalmazza |
| **1 domain** | A Pro kiegészítővel együtt egy webhelyen, 1 évre vagy örökre |
| **Korlátlan domain** | A Pro kiegészítővel együtt bármennyi webhelyen, 1 évre vagy örökre |

A kulcsot az Admin → Beállítások → Licenc oldalon kell megadni. Bővebben: [flowsoft.hu](https://flowsoft.hu).

© FlowSoft. Minden jog fenntartva. A mellékelt külső összetevők (Leaflet, PDF.js) a saját licencük szerint
használhatók, lásd a `public/assets/vendor/` mappát.
