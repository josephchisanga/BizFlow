<?php
/** "Add transaction" drop-down: choose how to add, then go straight there.
 *  Optional: $addMenuStyle = 'button' (default, a pill button) or 'quick'
 *  (the round dashboard quick-action). */
$__style = $addMenuStyle ?? 'button';
$__ic = static function (string $name): string { ob_start(); include BASE_DIR . '/views/partials/icons/' . $name . '.php'; return (string) ob_get_clean(); };
?>
<details class="add-menu add-menu--<?= e($__style) ?>" data-menu>
  <?php if ($__style === 'quick'): ?>
    <summary class="quick-action" aria-label="Add a transaction">
      <span class="quick-action__circle"><?= $__ic('plus') ?></span><span>Add</span>
    </summary>
  <?php else: ?>
    <summary class="btn btn--primary add-menu__button">
      <?= $__ic('plus') ?><span>Add transaction</span><span class="add-menu__chev"><?= $__ic('chevron-down') ?></span>
    </summary>
  <?php endif; ?>
  <ul class="add-menu__list">
    <li><a href="<?= e(url('transactions/create')) ?>"><?= $__ic('pencil') ?><span>Type it in</span></a></li>
    <li><a href="<?= e(url('transactions/upload-photos')) ?>"><?= $__ic('image') ?><span>Upload photos / screenshots</span></a></li>
    <li><a href="<?= e(url('transactions/upload-pdf')) ?>"><?= $__ic('pdf') ?><span>Upload PDF statement</span></a></li>
  </ul>
</details>
