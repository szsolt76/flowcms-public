<?php /** @var callable $e @var callable $attr @var View $view @var string $type @var array $label @var array $items @var string $admin */ use Flow\Core\View; use Flow\Security\Csrf; ?>
<?= $view->render('admin-header', get_defined_vars() + ['pageTitle' => $label[0]]) ?>
<main class="wrap">
  <div class="heading-row">
    <h1><?= $e($label[0]) ?></h1>
    <a class="button" href="<?= $attr("{$admin}/content/{$type}/new") ?>">+ Új <?= $e($label[1]) ?></a>
  </div>
  <?php if (!$items): ?>
    <p class="muted">Még nincs egy <?= $e($label[1]) ?> sem.</p>
  <?php else: ?>
  <table class="table">
    <thead><tr><th>Cím</th><th>Állapot</th><th>Szerző</th><th>Módosítva</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $it): ?>
      <tr>
        <td><a href="<?= $attr("{$admin}/content/edit/{$it['id']}") ?>"><strong><?= $e($it['title']) ?></strong></a><?php if (isset($special[(int)$it['id']])): ?> <a class="badge badge--special" href="<?= $attr($admin . '/special') ?>"><?= $e($special[(int)$it['id']]) ?></a><?php endif ?><?php if (\Flow\I18n\Languages::enabled()): ?> <span class="lang-badge"><?= $e(strtoupper(\Flow\I18n\Languages::code((string)($it['lang'] ?? '')))) ?></span><?php endif ?><br><small class="muted"><?= $e(\Flow\I18n\Languages::url($it)) ?></small></td>
        <td><?php if ($it['status'] === 'published' && (int)$it['published_at'] > time()): ?><span class="badge badge--scheduled" title="Ekkor jelenik meg">Időzítve</span><br><small class="muted"><?= $e(date('Y.m.d. H:i', (int)$it['published_at'])) ?></small>
          <?php else: ?><span class="badge badge--<?= $attr($it['status']) ?>"><?= $it['status'] === 'published' ? 'Közzétéve' : 'Piszkozat' ?></span><?php endif ?></td>
        <td><?= $e($it['author'] ?? '–') ?></td>
        <td><?= $e(date('Y.m.d. H:i', (int)$it['updated_at'])) ?></td>
        <td class="right row-actions">
          <?php $live = $it['status'] === 'published' && (int)$it['published_at'] <= time(); ?>
          <a class="link small" href="<?= $attr($live ? \Flow\I18n\Languages::url($it) : "{$admin}/content/preview/{$it['id']}") ?>" target="_blank" rel="noopener" title="<?= $live ? 'Megnyitás a weboldalon' : 'Előnézet (még nem nyilvános)' ?>"><?= $live ? 'Megtekintés' : 'Előnézet' ?> ↗</a>
          <details class="row-menu">
            <summary class="link small">Klónozás</summary>
            <div class="row-menu-pop">
              <form method="post" action="<?= $attr("{$admin}/content/duplicate/{$it['id']}") ?>"><?= Csrf::field() ?><button class="link">Másolat (ugyanezen a nyelven)</button></form>
              <?php if (\Flow\I18n\Languages::enabled()): foreach (\Flow\I18n\Languages::all() as $code => $name): if ($code === \Flow\I18n\Languages::code((string)($it['lang'] ?? ''))) continue; ?>
                <form method="post" action="<?= $attr("{$admin}/content/duplicate/{$it['id']}") ?>"><?= Csrf::field() ?><input type="hidden" name="lang" value="<?= $attr($code) ?>"><button class="link">Fordításként: <?= $e($name) ?> <span class="lang-badge"><?= $e(strtoupper($code)) ?></span></button></form>
              <?php endforeach; endif ?>
            </div>
          </details>
          <?php if ($canDelete ?? true): ?>
          <form method="post" action="<?= $attr("{$admin}/content/delete/{$it['id']}") ?>" class="js-confirm" data-confirm="Biztosan törlöd: <?= $attr($it['title']) ?>?">
            <?= Csrf::field() ?><button class="link danger">Törlés</button>
          </form>
          <?php endif ?>
        </td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</main>
<script src="<?= $asset('/assets/admin.js') ?>" nonce="<?= $attr($nonce) ?>"></script>
<?= $view->render('admin-footer', ['version' => $version]) ?>
