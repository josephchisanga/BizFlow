<?php
/** @var array $user @var string $month @var string $monthLabel @var string $prevMonth
 *  @var ?string $nextMonth @var array $summary @var array $incomeByCategory
 *  @var array $expenseByCategory @var array $history @var float $avgProfit
 *  @var int $activeMonths @var string $generatedAt */
?>
<?php $reportTab = 'profit-loss'; include BASE_DIR . '/views/partials/report-tabs.php'; ?>

<!-- Month picker -->
<form class="toolbar no-print" method="get" action="<?= e(url('reports/profit-loss')) ?>">
  <a class="toolbar__icon" href="<?= e(url('reports/profit-loss') . '?month=' . $prevMonth) ?>" aria-label="Previous month">‹</a>
  <div class="toolbar__pick toolbar__pick--date">
    <span>Month</span>
    <?php $dfName = 'month'; $dfValue = $month; $dfId = 'pl-month'; $dfMonth = true; $dfSubmit = true; $dfError = false; $dfLabel = 'Choose month';
          include BASE_DIR . '/views/partials/date-field.php'; ?>
  </div>
  <?php if ($nextMonth): ?>
    <a class="toolbar__icon" href="<?= e(url('reports/profit-loss') . '?month=' . $nextMonth) ?>" aria-label="Next month">›</a>
  <?php else: ?>
    <span class="toolbar__icon is-disabled" aria-hidden="true">›</span>
  <?php endif; ?>
</form>
<script src="<?= e(asset('assets/js/date-picker.js')) ?>" defer></script>

<?php include BASE_DIR . '/views/reports/pl-doc.php'; ?>
