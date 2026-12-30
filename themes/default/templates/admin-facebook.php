<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $cfg @var array $cached @var array $ttls @var string $siteUrl @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
$connected = $cfg['pages'] !== [];
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Facebook']) ?>
<main class="wrap fb-admin">
  <h1>Facebook</h1>
  <section class="card wide fb-modes">
    <h2>Két mód közül választhatsz</h2>
    <div class="fb-modes-grid">
      <div>
        <h3>Egyszerű mód – kulcs nélkül</h3>
        <p>A <b>Facebook feed</b> elemnél válaszd az „Egyszerű” módot, és írd be az oldalad linkjét (pl. <code>https://www.facebook.com/oldalneved</code>). Ennyi, itt semmit nem kell beállítani.</p>
        <ul class="small">
          <li>A Facebook saját dobozát (oldal-beépülőjét) mutatja: legfeljebb 500 px széles, a kinézete a Facebooké, a színei nem állíthatók.</li>
          <li>A doboz a <b>látogató böngészőjében a Facebookról töltődik be</b>, ezért a Facebook sütiket tehet le és láthatja, ki nézi az oldalt.</li>
          <li>Ha a <a href="<?= $attr($admin . '/consent') ?>">Sütik</a> kezelése be van kapcsolva, csak a <b>marketing sütik</b> elfogadása után töltődik be; addig egy „Facebook-bejegyzések megjelenítése” gomb látszik. Ha nincs sütikezelés, azonnal betöltődik – ezért ajánlott a sütisávot bekapcsolni.</li>
          <li>Csak nyilvános Facebook-<b>oldallal</b> működik (személyes profillal és zárt csoporttal nem).</li>
        </ul>
      </div>
      <div>
        <h3>Saját dizájn – kapcsolt oldallal</h3>
        <p>Kapcsold össze lent a Facebook-oldaladat: a bejegyzések és a képek a saját szervereden tárolódnak, és a FlowCMS saját elrendezéseiben jelennek meg (kártyák, kőfal, lista, színek).</p>
        <ul class="small">
          <li>A látogatók böngészője semmit nem tölt be a Facebookról: nincs süti, nincs követés, nem kell hozzájárulás.</li>
          <li>Gyorsabb, és illeszkedik a webhely kinézetéhez.</li>
          <li>Egyszeri beállítás kell hozzá: Meta alkalmazás és hozzáférési kulcs (lent lépésről lépésre).</li>
        </ul>
      </div>
    </div>
  </section>

  <?php if ($connected): ?>
  <section class="card wide fb-status">
    <h2>Kapcsolt oldalak</h2>
    <?php if ($cfg['lastError'] !== ''): ?><p class="flash flash--error"><?= $e($cfg['lastError']) ?></p><?php endif ?>
    <ul class="fb-pages">
      <?php foreach ($cfg['pages'] as $p): $c = $cached[$p['id']] ?? null; ?>
      <li>
        <?php if ($c && $c['page']['picture'] !== ''): ?><img src="<?= $attr($c['page']['picture']) ?>" alt="" width="40" height="40"><?php else: ?><span class="fb-ph">f</span><?php endif ?>
        <div><b><?= $e($p['name']) ?></b><br><small class="muted">Azonosító: <?= $e($p['id']) ?> · <?= $c ? count($c['posts']) . ' bejegyzés letöltve, ' . $e(date('Y.m.d. H:i', (int)$c['fetched'])) : 'még nincs letöltve' ?></small></div>
        <form method="post" action="<?= $attr($admin . '/facebook/disconnect') ?>" class="js-confirm" data-confirm="Bontod a kapcsolatot ezzel az oldallal: <?= $attr($p['name']) ?>?">
          <?= Csrf::field() ?><input type="hidden" name="page" value="<?= $attr($p['id']) ?>"><button class="link danger small">Kapcsolat bontása</button></form>
      </li>
      <?php endforeach ?>
    </ul>
    <form method="post" action="<?= $attr($admin . '/facebook/refresh') ?>" class="fb-refresh"><?= Csrf::field() ?>
      <button type="submit">↻ Frissítés most</button>
      <span class="muted small">Utolsó frissítés: <?= $cfg['lastSync'] ? $e(date('Y.m.d. H:i', $cfg['lastSync'])) : 'még soha' ?> · magától <?= (int)$cfg['ttl'] ?> percenként (látogatáskor vagy cronból)</span>
    </form>
  </section>
  <?php endif ?>

  <div class="fb-grid">
    <section class="card wide">
      <h2>1. Meta alkalmazás</h2>
      <form method="post" action="<?= $attr($admin . '/facebook/options') ?>" class="fb-form"><?= Csrf::field() ?>
        <label>Alkalmazásazonosító (App ID)<input name="appId" inputmode="numeric" maxlength="25" value="<?= $attr($cfg['appId']) ?>" placeholder="pl. 1234567890123456"></label>
        <label>Titkos alkalmazáskulcs (App Secret)<input name="appSecret" type="password" maxlength="64" autocomplete="off" placeholder="<?= $cfg['appSecret'] !== '' ? '•••••••• (elmentve; csak cseréhez írd be)' : '32 karakter' ?>"></label>
        <div class="grid2">
          <label>Frissítés gyakorisága<select name="ttl"><?php foreach ($ttls as $t): ?><option value="<?= $t ?>" <?= $cfg['ttl'] === $t ? 'selected' : '' ?>><?= $t < 60 ? $t . ' percenként' : ($t / 60) . ' óránként' ?></option><?php endforeach ?></select></label>
          <label>Graph API verzió<input name="apiVersion" maxlength="6" value="<?= $attr($cfg['version']) ?>"></label>
        </div>
        <button type="submit" class="secondary">Mentés</button>
      </form>

      <h2>2. Oldal összekapcsolása</h2>
      <form method="post" action="<?= $attr($admin . '/facebook/connect') ?>" class="fb-form"><?= Csrf::field() ?>
        <label>Felhasználói hozzáférési token (a Graph API Explorerből)<textarea name="userToken" rows="3" maxlength="1000" autocomplete="off" placeholder="EAAG…"></textarea></label>
        <p class="muted small">A rendszer ebből lejárat nélküli oldaltokent kér minden oldaladhoz, amelyet kezelsz, és titkosítva tárolja. Magát a beírt tokent nem menti el.</p>
        <button type="submit" <?= $cfg['appId'] === '' || $cfg['appSecret'] === '' ? 'disabled title="Előbb mentsd el az alkalmazás adatait"' : '' ?>>Összekapcsolás</button>
      </form>
      <details class="fb-alt">
        <summary>Már van oldaltokenem (haladó)</summary>
        <form method="post" action="<?= $attr($admin . '/facebook/page-token') ?>" class="fb-form"><?= Csrf::field() ?>
          <label>Oldalazonosító<input name="pageId" inputmode="numeric" maxlength="25"></label>
          <label>Oldal hozzáférési tokenje<textarea name="pageToken" rows="3" maxlength="1000" autocomplete="off"></textarea></label>
          <p class="muted small">Ilyenkor nem kell az alkalmazás azonosítója és kulcsa, de a rövid életű oldaltoken órák alatt lejár – a fenti út a tartós megoldás.</p>
          <button type="submit" class="secondary">Összekapcsolás oldaltokennel</button>
        </form>
      </details>
    </section>

    <aside class="card wide fb-help">
      <h2>Útmutató: így szerzed meg</h2>
      <ol>
        <li>Lépj be a <a href="https://developers.facebook.com/apps" target="_blank" rel="noopener">Meta for Developers</a> oldalra azzal a Facebook-fiókkal, amelyik az oldal adminja. Ha még nem vagy fejlesztő, a „Kezdés” gombbal regisztrálj (ingyenes).</li>
        <li><b>Alkalmazás létrehozása</b>: adj neki nevet (pl. „<?= $e(parse_url($siteUrl, PHP_URL_HOST) ?: 'Weboldal') ?> feed”), a felhasználási esetek közül válaszd a <b>„Manage everything on your Page”</b> (Oldal kezelése) lehetőséget, vállalkozásnál maradhat az üres / saját vállalkozás.</li>
        <li>Az alkalmazás <b>Irányítópult → Felhasználási esetek → Testreszabás</b> részén add hozzá a <code>pages_read_engagement</code> engedélyt (a <code>pages_show_list</code> alapból benne van).</li>
        <li><b>Alkalmazásbeállítások → Alapvető</b>: másold ki az <b>Alkalmazásazonosítót</b> és a <b>Titkos alkalmazáskulcsot</b> (Megjelenítés gomb), írd be balra, és mentsd.</li>
        <li>Nyisd meg a <a href="https://developers.facebook.com/tools/explorer/" target="_blank" rel="noopener">Graph API Explorert</a>. Jobbra fent válaszd ki az <b>alkalmazásodat</b>, a „Felhasználó vagy oldal” mezőben a <b>Felhasználói token</b> legyen, és az engedélyekhez add hozzá: <code>pages_show_list</code>, <code>pages_read_engagement</code>.</li>
        <li>Kattints a <b>Generate Access Token</b> gombra; a felugró ablakban válaszd ki az oldaladat, és engedélyezd.</li>
        <li>Másold ki a kapott tokent (az „Access Token” mező tartalma, „EAA…”-val kezdődik), illeszd be balra, és kattints az <b>Összekapcsolás</b> gombra. Kész – a bejegyzések pár másodperc múlva megjelennek.</li>
      </ol>
      <p class="small"><b>Fontos:</b> amíg csak a saját oldaladat olvasod, és te vagy az alkalmazás adminja, az alkalmazás maradhat <b>fejlesztői módban</b>, nem kell Meta-ellenőrzés. Ha megváltoztatod a Facebook-jelszavadat, vagy elveszted az oldal admin jogát, a token érvénytelenné válik: ilyenkor itt hibaüzenet jelenik meg, és elég az 5–7. lépést megismételni.</p>
      <p class="small muted">A titkos kulcs és az oldaltokenek titkosítva kerülnek az adatbázisba; a mentésekben is így szerepelnek.</p>
    </aside>
  </div>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
