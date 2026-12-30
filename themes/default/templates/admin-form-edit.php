<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $form @var array $types @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
$s = $form['settings'];
$json = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
$typeIcons = [
  'text' => 'M4 7h16M4 12h10M4 17h7', 'email' => 'M3 6h18v12H3zM3 7l9 6 9-6', 'tel' => 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2',
  'url' => 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1', 'number' => 'M9 4 7 20M17 4l-2 16M4 9h16M3 15h16',
  'date' => 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4', 'textarea' => 'M4 5h16v14H4zM7 9h10M7 13h10M7 17h6', 'select' => 'M4 6h16v5H4zM15 8l1.5 1.5L18 8M4 14h16M4 18h10',
  'radio' => 'M7 8m-2.5 0a2.5 2.5 0 1 0 5 0a2.5 2.5 0 1 0-5 0M7 16m-2.5 0a2.5 2.5 0 1 0 5 0a2.5 2.5 0 1 0-5 0M13 8h7M13 16h7',
  'checkboxes' => 'M4 5h6v6H4zM5.5 8l1.5 1.5L9.5 6.5M4 14h6v6H4zM14 8h6M14 17h6', 'checkbox' => 'M4 4h16v16H4zM8 12l3 3 5-6', 'heading' => 'M6 4v16M18 4v16M6 12h12',
];
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Űrlap – ' . $form['name']]) ?>
<main class="wrap wrap--wide">
  <p class="small"><a href="<?= $attr($admin . '/forms') ?>">← Űrlapok</a></p>
  <form method="post" action="<?= $attr($admin . '/forms/save') ?>" id="form-edit" class="fb">
    <?= Csrf::field() ?>
    <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
    <input type="hidden" name="fields" id="fb-fields" value="">
    <div class="heading-row">
      <label class="fb-name">Űrlap neve<input name="name" value="<?= $attr($form['name']) ?>" maxlength="120" required></label>
      <div class="row-actions">
        <a class="button secondary" href="<?= $attr($admin . '/forms/entries/' . $form['id']) ?>">Kitöltések</a>
        <button type="submit" data-busy="Mentés…">Mentés</button>
      </div>
    </div>

    <div class="fb-layout">
      <section class="fb-canvas" aria-label="Mezők">
        <div class="fb-canvas-head"><h2>Mezők</h2><span class="muted small">Húzd a mezőket a sorrend módosításához, kattints rájuk a beállításokhoz.</span></div>
        <ol id="fb-list" class="fb-list"></ol>
        <p id="fb-empty" class="fb-empty" hidden>Még nincs mező. Válassz egyet jobbra a <b>Mező hozzáadása</b> listából.</p>
      </section>

      <aside class="fb-side">
        <div class="card fb-card">
          <h2>Mező hozzáadása</h2>
          <div class="fb-add">
            <?php foreach ($types as $t => $label): ?>
              <button type="button" class="fb-add-btn" data-add="<?= $attr($t) ?>" title="<?= $attr($label) ?>">
                <svg viewBox="0 0 24 24" class="fb-ic" aria-hidden="true"><path d="<?= $typeIcons[$t] ?? 'M4 12h16' ?>"/></svg>
                <span><?= $e(preg_replace('/\s*\(.*$/', '', $label)) ?></span>
              </button>
            <?php endforeach ?>
          </div>
        </div>

        <div class="card fb-card">
          <h2>Beküldés után</h2>
          <label>Gomb felirata<input name="submit" value="<?= $attr($s['submit']) ?>" maxlength="60"></label>
          <label>Köszönő üzenet<textarea name="success" rows="2" maxlength="500"><?= $e($s['success']) ?></textarea></label>
          <label>Átirányítás másik oldalra <small>(nem kötelező, pl. /koszonjuk)</small><input name="redirect" value="<?= $attr($s['redirect']) ?>" maxlength="300" placeholder="/koszonjuk"></label>
          <label class="radio"><input type="checkbox" name="store" value="1" <?= $s['store'] ? 'checked' : '' ?>> <span>Kitöltések mentése az adminba</span></label>
        </div>

        <div class="card fb-card">
          <h2>E-mail értesítés</h2>
          <label>Címzettek <small>(vesszővel elválasztva, max. 5)</small><input name="notify" value="<?= $attr($s['notify']) ?>" maxlength="500" placeholder="info@cegem.hu"></label>
          <label>Levél tárgya<input name="subject" value="<?= $attr($s['subject']) ?>" maxlength="150" placeholder="Új kitöltés: <?= $attr($form['name']) ?>"></label>
          <label>Válaszcím mező <small>(a „Válasz” erre a címre megy)</small>
            <select name="replyTo" id="fb-replyto" data-value="<?= $attr($s['replyTo']) ?>"><option value="">Az első e-mail mező</option></select></label>
          <p class="small muted">A levelek küldését itt állíthatod be: <a href="<?= $attr($admin . '/mail') ?>">E-mail küldés</a>.</p>
        </div>
      </aside>
    </div>
  </form>
  <script type="application/json" id="fb-config"><?= json_encode(['fields' => $form['fields'], 'types' => $types, 'icons' => $typeIcons], $json) ?></script>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<script src="<?= $asset('/assets/form-builder.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
