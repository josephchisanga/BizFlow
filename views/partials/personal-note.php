<?php
/** One-line note of personal money kept out of the business figures.
 *  Expects $personal (summary array) and $personalLabel (e.g. "this month"). */
if (($personal['count'] ?? 0) > 0):
    $__spent = $personal['expense'] + $personal['fees'];
?>
  <p class="personal-note">
    <strong>Personal spending <?= e($personalLabel) ?>: <span class="js-amount"><?= e(money($__spent)) ?></span></strong>
    <?php if ($personal['income'] > 0): ?>
      · personal money received: <span class="js-amount"><?= e(money($personal['income'])) ?></span>
    <?php endif; ?>
    <a class="personal-note__link no-print" href="<?= e(url('transactions') . '?scope=personal') ?>">View</a>
  </p>
<?php endif; ?>
