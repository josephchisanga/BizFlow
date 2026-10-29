<?php
/** The Statement document, shown on the Statement tab and in its PDF download.
 *  Expects $user, $periodLabel, $from, $to, $ledger, $opening, $closing, $totals. */
$balance = $opening;
?>
<div class="statement" id="statement">
  <header class="statement__head">
    <h2 class="statement__title">BizFlow MOBILE MONEY FINANCIAL STATEMENT</h2>
    <div class="statement__party">
      <?php include BASE_DIR . '/views/partials/doc-logo.php'; ?>
      <dl class="statement__customer">
        <div><dt>Customer Name:</dt><dd><?= e($user['name']) ?></dd></div>
        <div><dt>Email Address:</dt><dd><?= e($user['email']) ?></dd></div>
        <div><dt>Statement Period:</dt><dd><?= e($periodLabel) ?></dd></div>
        <div><dt>Request Date:</dt><dd><?= e(date('j M Y')) ?></dd></div>
      </dl>
    </div>
  </header>

  <div class="table-scroll">
    <table class="statement-table">
      <thead>
        <tr>
          <th>Date</th>
          <th>Description</th>
          <th class="ta-right">Money in</th>
          <th class="ta-right">Money out</th>
          <th class="ta-right">Charge</th>
          <th class="ta-right">Balance</th>
        </tr>
      </thead>
      <tbody>
        <tr class="statement-row--opening">
          <td class="nowrap"><?= e($from ? date('j M Y', strtotime($from)) : '') ?></td>
          <td><strong>Opening balance</strong></td>
          <td></td><td></td><td></td>
          <td class="ta-right nowrap"><strong><?= e(money($opening)) ?></strong></td>
        </tr>

        <?php if (empty($ledger)): ?>
          <tr><td colspan="6" class="statement-empty">No transactions in this period.</td></tr>
        <?php else: ?>
          <?php foreach ($ledger as $t): ?>
            <?php
              $in  = $t['type'] === 'income' ? (float) $t['amount'] : 0.0;
              $out = $t['type'] === 'expense' ? (float) $t['amount'] : 0.0;
              $charge = (float) $t['fee'];
              $balance += $in - $out - $charge;
              $desc = \App\Models\Transaction::label($t['category']);
              if (!empty($t['provider'])) { $desc .= ' (' . $t['provider'] . ')'; }
              // Owner money and own transfers are on the statement but not in profit.
              if (in_array($t['scope'] ?? 'business', ['owner', 'transfer'], true)) { $desc .= ' · ' . \App\Models\Transaction::SCOPE_LABELS[$t['scope']]; }
              $extra = trim(($t['reference'] ? 'Ref ' . $t['reference'] : '') . ' ' . ($t['note'] ?? ''));
            ?>
            <tr>
              <td class="nowrap"><?= e(date('j M Y', strtotime($t['occurred_on']))) ?></td>
              <td>
                <?= e($desc) ?>
                <?php if ($extra !== ''): ?><span class="statement-note"><?= e($extra) ?></span><?php endif; ?>
              </td>
              <td class="ta-right nowrap is-income"><?= $in > 0 ? e(money($in)) : '' ?></td>
              <td class="ta-right nowrap is-expense"><?= $out > 0 ? e(money($out)) : '' ?></td>
              <td class="ta-right nowrap is-expense"><?= $charge > 0 ? e(money($charge)) : '' ?></td>
              <td class="ta-right nowrap"><?= e(money($balance)) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>

        <tr class="statement-row--closing">
          <td class="nowrap"><?= e($to ? date('j M Y', strtotime($to)) : date('j M Y')) ?></td>
          <td><strong>Closing balance</strong></td>
          <td></td><td></td><td></td>
          <td class="ta-right nowrap"><strong><?= e(money($closing)) ?></strong></td>
        </tr>
      </tbody>
    </table>
  </div>

  <!-- Summary -->
  <div class="statement-summary">
    <div class="statement-summary__item"><span>Total money in</span><strong class="is-income"><?= e(money($totals['income'])) ?></strong></div>
    <div class="statement-summary__item"><span>Total money out</span><strong class="is-expense"><?= e(money($totals['expense'])) ?></strong></div>
    <div class="statement-summary__item"><span>Total network fees</span><strong class="is-expense"><?= e(money($totals['fees'])) ?></strong></div>
    <div class="statement-summary__item"><span>of which government levy</span><strong><?= e(money($totals['levy'])) ?></strong></div>
    <div class="statement-summary__item"><span>Money left after costs</span><strong class="<?= $totals['net'] >= 0 ? 'is-income' : 'is-expense' ?>"><?= ($totals['net'] >= 0 ? '+ ' : '- ') . e(money(abs($totals['net']))) ?></strong></div>
    <div class="statement-summary__item statement-summary__item--balance"><span>Closing balance</span><strong><?= e(money($closing)) ?></strong></div>
  </div>

  <footer class="statement__legal">
    <p class="statement__disclaimer">
      <strong>Disclaimer:</strong> This statement shows the business's money, including
      owner money and transfers between your own wallets; personal transactions are
      excluded. <?= e(\App\MobileMoneyCharges::feeNote()) ?>
      This document may contain personal information and must be handled in
      line with the Data Protection Act.
    </p>
  </footer>
</div>
