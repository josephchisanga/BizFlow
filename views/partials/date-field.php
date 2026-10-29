<?php
/** A date box that opens the shared BizFlow calendar (one look everywhere).
 *  Expects $dfName, $dfValue ('YYYY-MM-DD', or 'YYYY-MM' when $dfMonth),
 *  optional $dfId, $dfMonth (true = choose a month), $dfSubmit (submit the
 *  form when chosen), $dfError (adds the error style), $dfLabel (aria). */
$__month = !empty($dfMonth);
$__text = $dfValue
    ? ($__month ? date('F Y', strtotime($dfValue . '-01')) : date('j M Y', strtotime($dfValue)))
    : 'Choose';
?>
<span class="date-field" <?= $__month ? 'data-month-field' : 'data-date-field' ?> data-max="<?= e($__month ? date('Y-m') : date('Y-m-d')) ?>"<?= !empty($dfSubmit) ? ' data-submit' : '' ?>>
  <input type="hidden" name="<?= e($dfName) ?>" value="<?= e($dfValue) ?>" <?= $__month ? 'data-month-value' : 'data-date-value' ?> />
  <button type="button" class="field__input date-field__btn<?= !empty($dfError) ? ' field__input--error' : '' ?>"<?= !empty($dfId) ? ' id="' . e($dfId) . '"' : '' ?>
          aria-haspopup="dialog" aria-expanded="false"<?= !empty($dfLabel) ? ' aria-label="' . e($dfLabel) . '"' : '' ?>>
    <span data-date-text><?= e($__text) ?></span>
    <?php include BASE_DIR . '/views/partials/icons/calendar.php'; ?>
  </button>
</span>
