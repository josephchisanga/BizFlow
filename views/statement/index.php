<?php
/** @var array $user @var string $period @var ?string $from @var ?string $to
 *  @var string $periodLabel @var array $ledger @var float $opening @var float $closing
 *  @var array $totals @var string $generatedAt */
$presets = \App\ReportPeriod::PRESETS;
?>
<?php $reportTab = 'statement'; include BASE_DIR . '/views/partials/report-tabs.php'; ?>

<!-- Period selector -->
<div class="period-bar no-print">
  <?php $periodPage = 'reports/statement'; include BASE_DIR . '/views/partials/period-select.php'; ?>
</div>
<div class="no-print"><?php $personalLabel = 'in this period'; include BASE_DIR . '/views/partials/personal-note.php'; ?></div>

<!-- The statement document -->
<?php include BASE_DIR . '/views/reports/statement-doc.php'; ?>
