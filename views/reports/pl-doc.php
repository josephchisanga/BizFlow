<?php
/** The Profit and loss document, shown on the Profit & loss tab and in its PDF
 *  download. Expects $user, $month, $monthLabel, $summary, $notProfit, $incomeByCategory,
 *  $expenseByCategory, $history, $avgProfit, $activeMonths, $generatedAt.
 *  Profit counts business (trading) money only; owner money and transfers
 *  between the owner's wallets are listed separately, their fees are costs. */
// Plain-English names for each operation, by direction.
$incomeNames = [
    'Deposit'  => 'Payments received from customers',
    'Withdraw' => 'Agent cash-out sales',
];
$expenseNames = [
    'Withdraw' => 'Cash withdrawn for the business',
    'Deposit'  => 'Agent float top-ups',
    'Send'     => 'Money sent (suppliers, rent, wages)',
    'Payment'  => 'Payments and purchases',
];
$profit  = $summary['net'];
$isProfit = $profit >= 0;
$totalSpend = $summary['expense'] + $summary['fees'];
$signed = static fn (float $v): string => ($v < 0 ? '- ' : '') . money(abs($v));
?>
<div class="statement pl" id="profit-loss">
  <header class="statement__head">
    <h2 class="statement__title">PROFIT AND LOSS SUMMARY</h2>
    <div class="statement__party">
      <?php include BASE_DIR . '/views/partials/doc-logo.php'; ?>
      <dl class="statement__customer">
        <div><dt>Trader name:</dt><dd><?= e($user['name']) ?></dd></div>
        <div><dt>Business name:</dt><dd><?= e($user['business_name'] ?? '') ?: 'Not provided' ?></dd></div>
        <div><dt>Period:</dt><dd><?= e($monthLabel) ?></dd></div>
        <div><dt>Prepared on:</dt><dd><?= e($generatedAt) ?></dd></div>
      </dl>
    </div>
  </header>

  <!-- Result in plain words -->
  <div class="pl-result <?= $isProfit ? 'pl-result--profit' : 'pl-result--loss' ?>">
    <?php if ($summary['count'] === 0): ?>
      <strong>No business transactions were recorded in <?= e($monthLabel) ?>.</strong>
    <?php elseif ($isProfit): ?>
      <span>In <?= e($monthLabel) ?> the business made a</span>
      <strong>profit of <?= e(money($profit)) ?></strong>
    <?php else: ?>
      <span>In <?= e($monthLabel) ?> the business made a</span>
      <strong>loss of <?= e(money(abs($profit))) ?></strong>
    <?php endif; ?>
  </div>

  <!-- The month's profit and loss -->
  <div class="table-scroll">
    <table class="statement-table pl-table">
      <thead><tr><th>Item</th><th class="ta-right">Amount</th></tr></thead>
      <tbody>
        <tr class="pl-section"><td colspan="2">Money in (income)</td></tr>
        <?php if (empty($incomeByCategory)): ?>
          <tr><td class="pl-indent muted">No income recorded</td><td class="ta-right nowrap">K 0.00</td></tr>
        <?php endif; ?>
        <?php foreach ($incomeByCategory as $row): ?>
          <tr>
            <td class="pl-indent"><?= e($incomeNames[$row['category']] ?? $row['category']) ?> <span class="statement-note">(<?= (int) $row['count'] ?> transaction<?= $row['count'] === 1 ? '' : 's' ?>)</span></td>
            <td class="ta-right nowrap"><?= e(money($row['total'])) ?></td>
          </tr>
        <?php endforeach; ?>
        <tr class="pl-total"><td>Total income</td><td class="ta-right nowrap is-income"><?= e(money($summary['income'])) ?></td></tr>

        <tr class="pl-section"><td colspan="2">Money out (spending)</td></tr>
        <?php foreach ($expenseByCategory as $row): ?>
          <tr>
            <td class="pl-indent"><?= e($expenseNames[$row['category']] ?? $row['category']) ?> <span class="statement-note">(<?= (int) $row['count'] ?> transaction<?= $row['count'] === 1 ? '' : 's' ?>)</span></td>
            <td class="ta-right nowrap"><?= e(money($row['total'])) ?></td>
          </tr>
        <?php endforeach; ?>
        <tr>
          <td class="pl-indent">Mobile money charges <span class="statement-note">(Airtel / MTN fees)</span></td>
          <td class="ta-right nowrap"><?= e(money($summary['fees'] - $summary['levy'])) ?></td>
        </tr>
        <tr>
          <td class="pl-indent">Government mobile money levy</td>
          <td class="ta-right nowrap"><?= e(money($summary['levy'])) ?></td>
        </tr>
        <tr class="pl-total"><td>Total spending</td><td class="ta-right nowrap is-expense"><?= e(money($totalSpend)) ?></td></tr>

        <tr class="pl-grand">
          <td><?= $isProfit ? 'Profit' : 'Loss' ?> for the month</td>
          <td class="ta-right nowrap <?= $isProfit ? 'is-income' : 'is-expense' ?>"><?= e($signed($profit)) ?></td>
        </tr>

        <?php $np = $notProfit ?? ['count' => 0]; if ($np['count'] > 0): ?>
          <!-- Shown so nothing is hidden, but not part of the profit above. -->
          <tr class="pl-section"><td colspan="2">Not counted in profit</td></tr>
          <?php foreach ([['owner_in', 'Owner money put into the business'], ['owner_out', 'Owner money taken out'],
                          ['transfer_in', 'Moved in from your other wallets'], ['transfer_out', 'Moved out to your other wallets']] as [$k, $label]): ?>
            <?php if ($np[$k] > 0): ?>
              <tr><td class="pl-indent"><?= e($label) ?></td><td class="ta-right nowrap"><?= e(money($np[$k])) ?></td></tr>
            <?php endif; ?>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Six-month history -->
  <h3 class="pl-subtitle">Last 6 months</h3>
  <div class="table-scroll">
    <table class="statement-table">
      <thead>
        <tr><th>Month</th><th class="ta-right">Income</th><th class="ta-right">Spending</th><th class="ta-right">Network fees</th><th class="ta-right">Profit / loss</th></tr>
      </thead>
      <tbody>
        <?php foreach ($history as $h): ?>
          <tr class="<?= $h['ym'] === $month ? 'pl-current' : '' ?>">
            <td class="nowrap"><?= e($h['label']) ?></td>
            <?php if ($h['count'] === 0): ?>
              <td colspan="4" class="muted">No records</td>
            <?php else: ?>
              <td class="ta-right nowrap"><?= e(money($h['income'])) ?></td>
              <td class="ta-right nowrap"><?= e(money($h['expense'])) ?></td>
              <td class="ta-right nowrap"><?= e(money($h['fees'])) ?></td>
              <td class="ta-right nowrap <?= $h['profit'] >= 0 ? 'is-income' : 'is-expense' ?>"><strong><?= e($signed($h['profit'])) ?></strong></td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($activeMonths > 0): ?>
    <p class="pl-average">
      Average monthly <?= $avgProfit >= 0 ? 'profit' : 'loss' ?> over <?= (int) $activeMonths ?> month<?= $activeMonths === 1 ? '' : 's' ?> with records:
      <strong class="<?= $avgProfit >= 0 ? 'is-income' : 'is-expense' ?>"><?= e(money(abs($avgProfit))) ?></strong>
    </p>
  <?php endif; ?>

  <footer class="statement__legal">
    <p class="statement__disclaimer">
      <strong>Disclaimer:</strong> This summary is based on the mobile money transactions
      recorded in BizFlow; cash not recorded is not included. Only business transactions
      are included; personal transactions are excluded. Profit is income minus spending
      and network fees. Owner money and moving money between your own wallets are not
      income or spending, so they are listed separately; their network fees are costs. <?= e(\App\MobileMoneyCharges::feeNote()) ?> This document may
      contain personal information and must be handled in line with the Data Protection Act.
    </p>
  </footer>
</div>
