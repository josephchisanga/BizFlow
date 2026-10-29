<?php
/** The Summary as a document, used for the Summary tab's PDF download (the
 *  screen shows the same figures as cards and bars). Expects $user,
 *  $periodLabel, $summary, $personal, $trend, $incomeByCategory,
 *  $expenseByCategory, $providers. */
$pct = static fn ($v, $total) => $total > 0 ? round($v / $total * 100) : 0;
$signed = static fn (float $v): string => ($v >= 0 ? '+ ' : '- ') . money(abs($v));
?>
<div class="statement" id="summary-doc">
  <header class="statement__head">
    <h2 class="statement__title">BUSINESS SUMMARY</h2>
    <div class="statement__party">
      <?php include BASE_DIR . '/views/partials/doc-logo.php'; ?>
      <dl class="statement__customer">
        <div><dt>Trader name:</dt><dd><?= e($user['name']) ?></dd></div>
        <div><dt>Business name:</dt><dd><?= e($user['business_name'] ?? '') ?: 'Not provided' ?></dd></div>
        <div><dt>Period:</dt><dd><?= e($periodLabel) ?></dd></div>
        <div><dt>Prepared on:</dt><dd><?= e(date('j M Y')) ?></dd></div>
      </dl>
    </div>
  </header>

  <div class="pl-result <?= $summary['net'] >= 0 ? 'pl-result--profit' : 'pl-result--loss' ?>">
    <span>Money left after costs (<?= (int) $summary['count'] ?> business transaction<?= $summary['count'] === 1 ? '' : 's' ?>)</span>
    <strong><?= e(($summary['net'] < 0 ? '- ' : '') . money(abs($summary['net']))) ?></strong>
  </div>

  <table class="statement-table">
    <thead><tr><th>Item</th><th class="ta-right">Amount</th></tr></thead>
    <tbody>
      <tr><td>Money in</td><td class="ta-right nowrap is-income"><?= e(money($summary['income'])) ?></td></tr>
      <tr><td>Spent</td><td class="ta-right nowrap is-expense"><?= e(money($summary['expense'])) ?></td></tr>
      <tr><td>Network fees</td><td class="ta-right nowrap is-expense"><?= e(money($summary['fees'])) ?></td></tr>
      <tr><td class="pl-indent">of which government levy</td><td class="ta-right nowrap"><?= e(money($summary['levy'])) ?></td></tr>
      <tr class="pl-grand"><td>Money left after costs</td><td class="ta-right nowrap <?= $summary['net'] >= 0 ? 'is-income' : 'is-expense' ?>"><?= e($signed($summary['net'])) ?></td></tr>
    </tbody>
  </table>
  <?php if (($personal['count'] ?? 0) > 0): ?>
    <p class="pl-average">Personal spending in this period, kept out of the figures above:
      <strong><?= e(money($personal['expense'] + $personal['fees'])) ?></strong><?php if ($personal['income'] > 0): ?>
      · personal money received: <strong><?= e(money($personal['income'])) ?></strong><?php endif; ?></p>
  <?php endif; ?>

  <?php if ($summary['count'] === 0): ?>
    <p class="pl-average">No business transactions were recorded in this period.</p>
  <?php else: ?>
    <h3 class="pl-subtitle">Money in and out, by month</h3>
    <table class="statement-table">
      <thead><tr><th>Month</th><th class="ta-right">Money in</th><th class="ta-right">Spent</th><th class="ta-right">Network fees</th><th class="ta-right">Left over</th></tr></thead>
      <tbody>
        <?php foreach ($trend as $t): ?>
          <tr>
            <td class="nowrap"><?= e($t['label']) ?></td>
            <td class="ta-right nowrap"><?= e(money($t['income'])) ?></td>
            <td class="ta-right nowrap"><?= e(money($t['expense'])) ?></td>
            <td class="ta-right nowrap"><?= e(money($t['fees'])) ?></td>
            <td class="ta-right nowrap <?= $t['net'] >= 0 ? 'is-income' : 'is-expense' ?>"><strong><?= e($signed($t['net'])) ?></strong></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <h3 class="pl-subtitle">Income and money spent, by type</h3>
    <table class="statement-table">
      <thead><tr><th>Type</th><th class="ta-right">Transactions</th><th class="ta-right">Share</th><th class="ta-right">Amount</th></tr></thead>
      <tbody>
        <tr class="pl-section"><td colspan="4">Income</td></tr>
        <?php if (empty($incomeByCategory)): ?><tr><td colspan="4" class="pl-indent">No income recorded in this period.</td></tr><?php endif; ?>
        <?php foreach ($incomeByCategory as $row): ?>
          <tr>
            <td class="pl-indent"><?= e(\App\Models\Transaction::label($row['category'])) ?></td>
            <td class="ta-right"><?= (int) $row['count'] ?></td>
            <td class="ta-right nowrap"><?= $pct($row['total'], $summary['income']) ?>%</td>
            <td class="ta-right nowrap is-income"><?= e(money($row['total'])) ?></td>
          </tr>
        <?php endforeach; ?>
        <tr class="pl-section"><td colspan="4">Money spent</td></tr>
        <?php if (empty($expenseByCategory)): ?><tr><td colspan="4" class="pl-indent">No money spent in this period.</td></tr><?php endif; ?>
        <?php foreach ($expenseByCategory as $row): ?>
          <tr>
            <td class="pl-indent"><?= e(\App\Models\Transaction::label($row['category'])) ?></td>
            <td class="ta-right"><?= (int) $row['count'] ?></td>
            <td class="ta-right nowrap"><?= $pct($row['total'], $summary['expense']) ?>%</td>
            <td class="ta-right nowrap is-expense"><?= e(money($row['total'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <?php if (!empty($providers)): ?>
      <h3 class="pl-subtitle">By network (Airtel / MTN)</h3>
      <table class="statement-table">
        <thead><tr><th>Network</th><th class="ta-right">Income</th><th class="ta-right">Money spent</th><th class="ta-right">Network fees</th><th class="ta-right">Left over</th><th class="ta-right">Transactions</th></tr></thead>
        <tbody>
          <?php foreach ($providers as $p): $net = $p['income'] - $p['expense'] - $p['fees']; ?>
            <tr>
              <td class="nowrap"><?= e($p['provider']) ?></td>
              <td class="ta-right nowrap"><?= e(money($p['income'])) ?></td>
              <td class="ta-right nowrap"><?= e(money($p['expense'])) ?></td>
              <td class="ta-right nowrap"><?= e(money($p['fees'])) ?></td>
              <td class="ta-right nowrap <?= $net >= 0 ? 'is-income' : 'is-expense' ?>"><?= e($signed($net)) ?></td>
              <td class="ta-right"><?= (int) $p['count'] ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  <?php endif; ?>

  <footer class="statement__legal">
    <p class="statement__disclaimer">
      <strong>Disclaimer:</strong> This summary shows business transactions only;
      personal transactions are excluded. <?= e(\App\MobileMoneyCharges::feeNote()) ?>
      This document may contain personal information and must be handled in
      line with the Data Protection Act.
    </p>
  </footer>
</div>
