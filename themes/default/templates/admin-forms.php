<?php
/** @var callable $e @var callable $attr @var callable $asset @var View $view @var string $admin @var array $forms @var array $mailCfg @var string $nonce @var string $version */
use Flow\Core\View; use Flow\Security\Csrf;
?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => 'Űrlapok']) ?>
<main class="wrap">
  <div class="heading-row">
    <h1>Űrlapok</h1>
    <form method="post" action="<?= $attr($admin . '/forms/create') ?>" class="inline-new">
      <?= Csrf::field() ?><input name="name" maxlength="120" required placeholder="Új űrlap neve, pl. Kapcsolat" aria-label="Új űrlap neve"><button type="submit">+ Új űrlap</button>
    </form>
  </div>
  <p class="muted">Építsd fel az űrlapot mezőkből, majd bármelyik oldalra kiteheted a szerkesztőben az <b>Űrlap</b> elemmel. A kitöltések itt jelennek meg, és e-mailben is kérheted őket.</p>
  <?php if ($mailCfg['transport'] === 'mail' && $mailCfg['from'] === ''): ?>
    <p class="notice small" data-dismiss="forms-mail">Az e-mail értesítésekhez érdemes beállítani a feladót és (ha a tárhelyed nem küld levelet) az SMTP-t: <a href="<?= $attr($admin . '/mail') ?>">Beállítások → E-mail küldés</a>. <button type="button" class="link js-dismiss" aria-label="Bezárás">✕</button></p>
  <?php endif ?>
  <?php if (!$forms): ?>
    <div class="card empty-state"><p>Még nincs űrlap. Adj nevet fent, és kattints az <b>Új űrlap</b> gombra – egy kész kapcsolati űrlappal indulsz (név, e-mail, üzenet).</p></div>
  <?php else: ?>
  <table class="table">
    <thead><tr><th>Név</th><th>Mezők</th><th>Kitöltések</th><th>Módosítva</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($forms as $f): ?>
        <tr>
          <td><a href="<?= $attr($admin . '/forms/edit/' . $f['id']) ?>"><strong><?= $e($f['name']) ?></strong></a></td>
          <td><?= (int)$f['fields'] ?></td>
          <td><a href="<?= $attr($admin . '/forms/entries/' . $f['id']) ?>"><?= (int)$f['entries'] ?></a><?php if ($f['unread']): ?> <span class="badge badge--new"><?= (int)$f['unread'] ?> új</span><?php endif ?></td>
          <td><?= $e(date('Y.m.d. H:i', $f['updated_at'])) ?></td>
          <td class="right row-actions">
            <a class="link small" href="<?= $attr($admin . '/forms/entries/' . $f['id']) ?>">Kitöltések</a>
            <form method="post" action="<?= $attr($admin . '/forms/duplicate') ?>"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="link small">Másolat</button></form>
            <form method="post" action="<?= $attr($admin . '/forms/delete') ?>" class="js-confirm" data-confirm="Törlöd a(z) „<?= $attr($f['name']) ?>” űrlapot és mind a <?= (int)$f['entries'] ?> kitöltését? Az oldalakon az Űrlap elem üres lesz.">
              <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="link danger small">Törlés</button></form>
          </td>
        </tr>
      <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
