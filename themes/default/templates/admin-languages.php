<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $cfg @var array $counts @var array $presets @var array $flagNames @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Nyelvek']) ?>
<main class="wrap lang-page">
  <h1>Nyelvek</h1>
  <form method="post" action="<?= $attr($admin . '/languages') ?>" class="lang-grid" id="lang-form">
    <?= Csrf::field() ?>
    <div class="card lang-card">
      <label class="radio lang-switch"><input type="checkbox" name="enabled" value="1" <?= $cfg['enabled'] ? 'checked' : '' ?>>
        <span><b>Többnyelvű weboldal</b><br><span class="muted small">Bekapcsolva a nem alapértelmezett nyelvek saját webcímet kapnak (pl. <code>/en/…</code>), és megjelennek a fordítási lehetőségek.</span></span></label>
      <table class="lang-table">
        <thead><tr><th>Alap</th><th>Kód</th><th>Név (a nyelv saját nyelvén)</th><th>Zászló</th><th>Tartalmak</th><th></th></tr></thead>
        <tbody id="lang-rows">
          <?php foreach ($cfg['list'] as $code => $name): ?>
            <tr>
              <td><input type="radio" name="default" value="<?= $attr($code) ?>" <?= $code === $cfg['default'] ? 'checked' : '' ?> aria-label="Alapnyelv"></td>
              <td><input name="code[]" value="<?= $attr($code) ?>" class="lang-code" maxlength="5" required pattern="[a-z]{2}(-[a-z]{2})?"></td>
              <td><input name="name[]" value="<?= $attr($name) ?>" maxlength="40"></td>
              <td class="lang-flag"><?php $fc = \Flow\I18n\Flags::country($code, $cfg['flags'][$code] ?? null); ?><?= \Flow\I18n\Flags::svg($fc, 'lang-flag-img') ?>
                <select name="flag[]" aria-label="Zászló"><option value="">Automatikus</option>
                <?php foreach ($flagNames as $cc => $cn): ?><option value="<?= $attr($cc) ?>"<?= ($cfg['flags'][$code] ?? '') === $cc ? ' selected' : '' ?>><?= $e($cn) ?></option><?php endforeach ?></select></td>
              <td class="muted"><?= (int)($counts[$code] ?? 0) ?></td>
              <td><button type="button" class="secondary small-btn danger-text js-lang-remove" aria-label="Eltávolítás"<?= $code === $cfg['default'] ? ' disabled' : '' ?>>✕</button></td>
            </tr>
          <?php endforeach ?>
        </tbody>
      </table>
      <div class="lang-add">
        <select id="lang-preset" aria-label="Nyelv hozzáadása">
          <option value="">+ Nyelv hozzáadása…</option>
          <?php foreach ($presets as $code => $name): ?><option value="<?= $attr($code) ?>" data-name="<?= $attr($name) ?>"<?= isset($cfg['list'][$code]) ? ' disabled' : '' ?>><?= $e($name) ?> (<?= $e($code) ?>)</option><?php endforeach ?>
          <option value="*">Egyéb (kézi kód)</option>
        </select>
      </div>
      <div><button type="submit">Mentés</button></div>
    </div>
    <div class="card lang-help">
      <h2>Hogyan működik?</h2>
      <ol class="small">
        <li>Add hozzá a nyelveket, és kapcsold be a többnyelvűséget.</li>
        <li>Nyisd meg egy oldal szerkesztőjét → <b>Oldal</b> fül → <b>Nyelv és fordítások</b>: egy kattintással létrejön a fordítás (az eredeti másolata, piszkozatként), amit átírhatsz és közzétehetsz.</li>
        <li>A kezdőlap fordítása lesz az adott nyelv kezdőlapja (pl. <code>/en</code>).</li>
        <li>Menük: a menü szerkesztésénél válaszd ki a nyelvét. Fejléc és lábléc: Megjelenés → Elrendezés → <b>+ nyelvi változat</b>. Ha egy nyelvnek nincs saját változata, az alapnyelvé látszik.</li>
        <li>Tedd ki a <b>Nyelvváltó</b> elemet a fejlécbe (névvel, kóddal vagy zászlóval). A zászlót a nyelv alapján választjuk (pl. angol → brit); a <b>Zászló</b> oszlopban átállíthatod (pl. amerikaira). A keresők a <code>hreflang</code> jelölésből tudják, melyik oldal melyiknek a fordítása.</li>
      </ol>
      <p class="muted small">Egy nyelv csak akkor vehető ki, ha nincs rajta tartalom. Az alapnyelv tartalmai előtag nélküli címen maradnak.</p>
    </div>
  </form>
  <form method="post" action="<?= $attr($admin . '/languages/translator') ?>" class="card mt-card" id="forditas">
    <?= Csrf::field() ?>
    <h2>Gépi fordítás</h2>
    <p class="muted small">A szerkesztőben egy fordítás „Nyelv és fordítások” részénél a <b>Gépi fordítás</b> gomb lefordítja egy másik nyelvi változat összes szövegét; az elrendezés és a beállítások maradnak. Mentés előtt átnézheted.</p>
    <div class="mt-grid">
      <label class="radio"><input type="radio" name="provider" value="mymemory" <?= $mt['provider'] === 'mymemory' ? 'checked' : '' ?>>
        <span><b>MyMemory</b> – ingyenes, kulcs nélkül<br><span class="muted small">Naponta kb. 5 000 karakter; az alábbi e-mail címmel kb. 50 000. A szöveget a mymemory.translated.net kapja meg.</span></span></label>
      <label class="radio"><input type="radio" name="provider" value="deepl" <?= $mt['provider'] === 'deepl' ? 'checked' : '' ?>>
        <span><b>DeepL</b> – saját API-kulccsal (az ingyenes csomag havi 500 000 karakter)<br><span class="muted small">Jobb minőség, a formázást (félkövér, linkek) is megtartja. Kulcs: deepl.com → API.</span></span></label>
    </div>
    <label>E-mail cím a MyMemory számára <small class="muted">(nem kötelező, a nagyobb napi kerethez)</small>
      <input type="email" name="email" value="<?= $attr($mt['email']) ?>" maxlength="190" autocomplete="email"></label>
    <label>DeepL API-kulcs <small class="muted"><?= $mt['hasKey'] ? '(el van mentve, titkosítva – üresen hagyva megmarad)' : '(titkosítva tárolódik)' ?></small>
      <input type="password" name="deepl_key" value="" autocomplete="off" maxlength="90" placeholder="<?= $mt['hasKey'] ? '••••••••••••' : 'xxxxxxxx-xxxx-…:fx' ?>"></label>
    <?php if ($mt['hasKey']): ?><label class="radio"><input type="checkbox" name="clear_key" value="1"> <span>Mentett DeepL kulcs törlése</span></label><?php endif ?>
    <div><button type="submit">Mentés</button></div>
  </form>
</main>
<template id="lang-row">
  <tr>
    <td><input type="radio" name="default" aria-label="Alapnyelv"></td>
    <td><input name="code[]" class="lang-code" maxlength="5" required pattern="[a-z]{2}(-[a-z]{2})?"></td>
    <td><input name="name[]" maxlength="40"></td>
    <td class="lang-flag"><select name="flag[]" aria-label="Zászló"><option value="">Automatikus</option><?php foreach ($flagNames as $cc => $cn): ?><option value="<?= $attr($cc) ?>"><?= $e($cn) ?></option><?php endforeach ?></select></td>
    <td class="muted">0</td>
    <td><button type="button" class="secondary small-btn danger-text js-lang-remove" aria-label="Eltávolítás">✕</button></td>
  </tr>
</template>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/languages.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
