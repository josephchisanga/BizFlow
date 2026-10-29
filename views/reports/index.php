<?php
/** @var string $period @var ?string $from @var ?string $to @var string $periodLabel
 *  @var array $summary @var array $incomeByCategory @var array $expenseByCategory
 *  @var array $trend @var array $providers */
$presets = \App\ReportPeriod::PRESETS;
$hasData = $summary['count'] > 0;
// Scale for the trend chart.
$maxTrend = 1.0;
foreach ($trend as $t) { $maxTrend = max($maxTrend, $t['income'], $t['expense']); }
$pct = static fn ($v, $total) => $total > 0 ? round($v / $total * 100) : 0;
?>
<?php $reportTab = 'summary'; include BASE_DIR . '/views/partials/report-tabs.php'; ?>

<!-- Period selector -->
<div class="period-bar no-print">
  <?php $periodPage = 'reports'; include BASE_DIR . '/views/partials/period-select.php'; ?>
</div>

<!-- Headline summary (same card as the dashboard) -->
<?php [$__w, $__c] = explode('.', number_format(abs($summary['net']), 2)); ?>
<section class="balance-card summary-card" aria-labelledby="summary-label">
  <p class="balance-card__label" id="summary-label">Money left after costs · <?= e($periodLabel) ?></p>
  <p class="balance-card__amount <?= $summary['net'] < 0 ? 'is-negative' : '' ?>">
    <?= $summary['net'] < 0 ? '- ' : '' ?>K <?= e($__w) ?><span class="balance-card__cents">.<?= e($__c) ?></span>
  </p>
  <p class="balance-card__sub"><?= (int) $summary['count'] ?> business transactions</p>
  <dl class="balance-card__row">
    <div><dt>Money in</dt><dd><?= e(money($summary['income'])) ?></dd></div>
    <div><dt>Spent</dt><dd><?= e(money($summary['expense'])) ?></dd></div>
    <div><dt>Network fees</dt><dd><?= e(money($summary['fees'])) ?></dd></div>
  </dl>
</section>
<?php $personalLabel = 'in this period'; include BASE_DIR . '/views/partials/personal-note.php'; ?>

<?php if (!$hasData): ?>
  <div class="panel">
    <div class="empty">
      <p class="empty__title">No business transactions in this period</p>
      <p class="empty__text">Choose a different period, or record transactions to see your reports.</p>
    </div>
  </div>
<?php else: ?>

  <!-- Money in and out by month -->
  <section class="panel">
    <div class="panel__head"><h2 class="panel__title">Money in and out, by month</h2></div>
    <?php if (count($trend) === 0): ?>
      <p class="muted">No monthly data.</p>
    <?php else: ?>
      <div class="chart">
        <?php foreach ($trend as $t): ?>
          <div class="chart__col">
            <div class="chart__bars">
              <div class="chart__bar chart__bar--income" style="height: <?= (int) round($t['income'] / $maxTrend * 100) ?>%"
                   title="Income: <?= e(money($t['income'])) ?>"></div>
              <div class="chart__bar chart__bar--expense" style="height: <?= (int) round($t['expense'] / $maxTrend * 100) ?>%"
                   title="Money spent: <?= e(money($t['expense'])) ?> · Network fees: <?= e(money($t['fees'])) ?>"></div>
            </div>
            <span class="chart__label"><?= e($t['label']) ?></span>
            <span class="chart__net <?= $t['net'] >= 0 ? 'is-income' : 'is-expense' ?>" title="Left over after spending and network fees"><?= ($t['net'] >= 0 ? '+' : '-') . e(money(abs($t['net']))) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="chart__legend">
        <span><i class="swatch swatch--income"></i> Income</span>
        <span><i class="swatch swatch--expense"></i> Money spent</span>
      </div>
    <?php endif; ?>
  </section>

  <div class="report-cols">
    <!-- Income by category -->
    <section class="panel">
      <div class="panel__head"><h2 class="panel__title">Income by category</h2></div>
      <?php if (empty($incomeByCategory)): ?>
        <p class="muted">No income recorded in this period.</p>
      <?php else: ?>
        <?php foreach ($incomeByCategory as $row): ?>
          <div class="bd-row">
            <div class="bd-row__top">
              <span class="bd-row__name"><?= e(\App\Models\Transaction::label($row['category'])) ?> <span class="bd-row__count">(<?= (int) $row['count'] ?>)</span></span>
              <span class="bd-row__val is-income"><?= e(money($row['total'])) ?></span>
            </div>
            <div class="bd-bar"><div class="bd-bar__fill bd-bar__fill--income" style="width: <?= $pct($row['total'], $summary['income']) ?>%"></div></div>
            <span class="bd-row__pct"><?= $pct($row['total'], $summary['income']) ?>% of income</span>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>

    <!-- Money spent by category -->
    <section class="panel">
      <div class="panel__head"><h2 class="panel__title">Money spent by category</h2></div>
      <?php if (empty($expenseByCategory)): ?>
        <p class="muted">No money spent in this period.</p>
      <?php else: ?>
        <?php foreach ($expenseByCategory as $row): ?>
          <div class="bd-row">
            <div class="bd-row__top">
              <span class="bd-row__name"><?= e(\App\Models\Transaction::label($row['category'])) ?> <span class="bd-row__count">(<?= (int) $row['count'] ?>)</span></span>
              <span class="bd-row__val is-expense"><?= e(money($row['total'])) ?></span>
            </div>
            <div class="bd-bar"><div class="bd-bar__fill bd-bar__fill--expense" style="width: <?= $pct($row['total'], $summary['expense']) ?>%"></div></div>
            <span class="bd-row__pct"><?= $pct($row['total'], $summary['expense']) ?>% of money spent</span>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>
  </div>

  <!-- Provider breakdown -->
  <?php if (!empty($providers)): ?>
    <section class="panel panel--flush">
      <div class="panel__head" style="padding: 1.3rem 1.3rem 0;"><h2 class="panel__title">By network (Airtel / MTN)</h2></div>
      <div class="table-scroll">
        <table class="data-table">
          <thead><tr><th>Network</th><th class="ta-right">Income</th><th class="ta-right">Money spent</th><th class="ta-right">Network fees</th><th class="ta-right">Left over</th><th class="ta-right">Number of transactions</th></tr></thead>
          <tbody>
            <?php foreach ($providers as $p): $net = $p['income'] - $p['expense'] - $p['fees']; ?>
              <tr>
                <td class="nowrap"><?= e($p['provider']) ?></td>
                <td class="ta-right nowrap is-income"><?= e(money($p['income'])) ?></td>
                <td class="ta-right nowrap is-expense"><?= e(money($p['expense'])) ?></td>
                <td class="ta-right nowrap is-expense"><?= e(money($p['fees'])) ?></td>
                <td class="ta-right nowrap <?= $net >= 0 ? 'is-income' : 'is-expense' ?>"><?= ($net >= 0 ? '+ ' : '- ') . e(money(abs($net))) ?></td>
                <td class="ta-right"><?= (int) $p['count'] ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php endif; ?>

<?php endif; ?>
