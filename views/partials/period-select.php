<?php
/** "Period" drop-down list for Reports and Statement. Changes the page as soon
 *  as a period is picked; "Custom dates…" opens the one-calendar date picker.
 *  Expects $presets (key => label), $period (current key), $from / $to and
 *  $periodPage (e.g. 'reports'). */
$__fmt = static fn (?string $d): string => $d ? date('j M Y', strtotime($d)) : '…';
$__custom = $period === 'custom' ? $__fmt($from ?? null) . ' – ' . $__fmt($to ?? null) : 'Custom dates…';
?>
<form class="period-bar__pick toolbar__period" method="get" action="<?= e(url($periodPage)) ?>">
  <label class="toolbar__pick">
    <span>Period</span>
    <select name="period" id="period-select" data-range-select>
      <?php foreach ($presets as $key => $lbl): ?>
        <option value="<?= e($key) ?>" <?= $period === $key ? 'selected' : '' ?>><?= e($lbl) ?></option>
      <?php endforeach; ?>
      <option value="custom" <?= $period === 'custom' ? 'selected' : '' ?>><?= e($__custom) ?></option>
    </select>
  </label>
  <?php if ($period === 'custom'): ?>
    <button class="toolbar__icon" type="button" data-open-range aria-expanded="false" aria-label="Change dates">
      <?php include BASE_DIR . '/views/partials/icons/calendar.php'; ?>
    </button>
  <?php endif; ?>
  <?php $rpFrom = $from ?? ''; $rpTo = $to ?? ''; include BASE_DIR . '/views/partials/range-picker.php'; ?>
</form>
<script src="<?= e(asset('assets/js/date-picker.js')) ?>" defer></script>
