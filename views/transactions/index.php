<?php
/** @var array $result @var array $totals @var array $filters @var bool $hasFilters
 *  @var string $period @var array $periods @var array $categories @var array $providers */
use App\Models\Transaction;

$rows = $result['rows'];
// Keep the chosen filters when moving between pages of results.
$keep = ['q' => $filters['q'], 'scope' => $filters['scope'], 'category' => $filters['category'],
         'provider' => $filters['provider'], 'period' => $period];
if ($period === 'custom') { $keep['from'] = $filters['from']; $keep['to'] = $filters['to']; }
$filterQuery = http_build_query(array_filter($keep, static fn ($v) => trim((string) $v) !== '' && $v !== 'all'));
$net = $totals['net'];
?>
<div class="page-head page-head--actions">
  <h1 class="sr-only">Transactions</h1>
  <div class="page-head__actions">
    <?php include BASE_DIR . '/views/partials/add-menu.php'; ?>
  </div>
</div>

<!-- Summary for what is shown below -->
<dl class="summary-strip">
  <div><dt>Money in</dt><dd class="is-income"><?= e(money($totals['income'])) ?></dd></div>
  <div><dt>Money out</dt><dd class="is-expense"><?= e(money($totals['expense'])) ?></dd></div>
  <div><dt>Network fees</dt><dd class="is-expense"><?= e(money($totals['fees'])) ?></dd></div>
  <div><dt>Balance</dt><dd class="<?= $net >= 0 ? 'is-income' : 'is-expense' ?>"><?= e(money($net)) ?></dd></div>
  <div><dt>Transactions</dt><dd><?= (int) $totals['count'] ?></dd></div>
</dl>

<!-- Filters: one slim bar. Choosing an option updates the list straight away. -->
<form class="toolbar" method="get" action="<?= e(url('transactions')) ?>" id="txn-filters">
  <input class="toolbar__search" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Search" aria-label="Search transactions" />

  <?php
    // When custom dates are in use, the Period box shows the range itself.
    $rangeText = '';
    if ($period === 'custom') {
        $fmt = static fn (string $d): string => $d !== '' ? date('j M Y', strtotime($d)) : '…';
        $rangeText = $fmt($filters['from']) . ' – ' . $fmt($filters['to']);
    }
  ?>
  <div class="toolbar__period">
    <label class="toolbar__pick">
      <span>Period</span>
      <select name="period" id="filter-period" data-range-select>
        <?php foreach ($periods as $key => $label): ?>
          <option value="<?= e($key) ?>" <?= $period === $key ? 'selected' : '' ?>><?= e($key === 'custom' && $rangeText !== '' ? $rangeText : $label) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php if ($period === 'custom'): ?>
      <button class="toolbar__icon" type="button" data-open-range aria-expanded="false" aria-label="Change dates">
        <?php include BASE_DIR . '/views/partials/icons/calendar.php'; ?>
      </button>
    <?php endif; ?>
    <?php $rpFrom = $period === 'custom' ? $filters['from'] : ''; $rpTo = $period === 'custom' ? $filters['to'] : '';
          include BASE_DIR . '/views/partials/range-picker.php'; ?>
  </div>

  <label class="toolbar__pick">
    <span>Purpose</span>
    <select name="scope">
      <option value="">All</option>
      <?php foreach (Transaction::SCOPE_LABELS as $sv => $sl): ?>
        <option value="<?= e($sv) ?>" <?= $filters['scope'] === $sv ? 'selected' : '' ?>><?= e($sl) ?></option>
      <?php endforeach; ?>
    </select>
  </label>

  <label class="toolbar__pick">
    <span>Type</span>
    <select name="category">
      <option value="">All</option>
      <?php foreach ($categories as $c): ?>
        <option value="<?= e($c) ?>" <?= $filters['category'] === $c ? 'selected' : '' ?>><?= e(Transaction::label($c)) ?></option>
      <?php endforeach; ?>
    </select>
  </label>

  <label class="toolbar__pick">
    <span>Provider</span>
    <select name="provider">
      <option value="">All</option>
      <?php foreach ($providers as $p): ?>
        <option value="<?= e($p) ?>" <?= $filters['provider'] === $p ? 'selected' : '' ?>><?= e($p) ?></option>
      <?php endforeach; ?>
    </select>
  </label>

  <?php if ($hasFilters): ?>
    <a class="toolbar__clear" href="<?= e(url('transactions')) ?>">Clear</a>
  <?php endif; ?>
  <noscript><button class="toolbar__go" type="submit">Show</button></noscript>
</form>

<div class="panel panel--flush" id="txn-list-panel">
  <?php if (empty($rows)): ?>
    <div class="empty">
      <p class="empty__title"><?= $hasFilters ? 'No matching transactions' : 'No transactions yet' ?></p>
      <p class="empty__text">
        <?= $hasFilters ? 'Try adjusting or clearing your filters.' : 'Record your first mobile-money transaction to get started.' ?>
      </p>
      <?php if (!$hasFilters): ?>
        <?php include BASE_DIR . '/views/partials/add-menu.php'; ?>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <label class="flag-toggle no-print">
      <input type="checkbox" id="only-flagged" /> Show only rows to check
    </label>
    <div class="table-scroll" id="txn-table-wrap">
      <table class="data-table" id="txn-table">
        <thead>
          <tr>
            <th>Date</th><th>Type</th><th>Provider</th>
            <th class="ta-right">Amount</th><th class="ta-right">Network fee</th><th class="ta-right">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $t): $op = strtolower($t['category']);
            $fee = (float) $t['fee'];
            $src = (float) ($t['source_fee'] ?? 0);
            $discrepancy = $src > 0 && abs($fee - $src) > 0.01;
            $flagged = $discrepancy || !empty($t['data_flag']);
          ?>
            <tr class="<?= $flagged ? 'row-flagged' : '' ?>" data-flagged="<?= $flagged ? '1' : '0' ?>">
              <td class="nowrap"><?= e(date('j M Y', strtotime($t['occurred_on']))) ?></td>
              <td>
                <span class="tag tag--<?= e($op) ?>"><?= e(Transaction::label($t['category'])) ?></span>
                <?php if (($t['scope'] ?? 'business') !== 'business'): ?><span class="tag tag--personal"><?= e(Transaction::SCOPE_LABELS[$t['scope']] ?? '') ?></span><?php endif; ?>
                <?php if (!empty($t['data_flag'])): ?><span class="tag tag--flag" title="<?= e(Transaction::FLAG_HELP[$t['data_flag']] ?? Transaction::FLAG_HELP['unclassified']) ?>">check</span><?php endif; ?>
              </td>
              <td class="muted"><?= e($t['provider'] ?: '') ?></td>
              <td class="ta-right nowrap amount"><?= e(money($t['amount'])) ?></td>
              <td class="ta-right nowrap">
                <?= $fee > 0 ? e(money($fee)) : '' ?>
                <?php if ($discrepancy): ?>
                  <span class="charge-flag" title="Statement showed <?= e(money($src)) ?>, expected <?= e(money($fee)) ?>">shown <?= e(money($src)) ?></span>
                <?php endif; ?>
              </td>
              <td class="ta-right nowrap">
                <a class="link-action" href="<?= e(url('transactions/' . $t['id'] . '/edit')) ?>">Edit</a>
                <form class="inline-form" method="post" action="<?= e(url('transactions/' . $t['id'] . '/delete')) ?>"
                      onsubmit="return confirm('Delete this transaction? This cannot be undone.');">
                  <?= csrf_field() ?>
                  <button class="link-action link-action--danger" type="submit">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- Phones: the same rows as the dashboard. Tap a row to see, edit or delete it. -->
    <?php
      $__icon = static function (string $name): string { ob_start(); include BASE_DIR . '/views/partials/icons/' . $name . '.php'; return (string) ob_get_clean(); };
      $__verb = static fn (array $t): string => match ($t['category']) {
          'Deposit' => $t['type'] === 'income' ? 'Received' : 'Float top-up',
          'Withdraw' => $t['type'] === 'income' ? 'Agent cash-out' : 'Cash out',
          'Send' => 'Sent',
          default => 'Paid',
      };
    ?>
    <ul class="txn-cards" id="txn-cards">
      <?php foreach ($rows as $t):
        $in = $t['type'] === 'income';
        $fee = (float) $t['fee'];
        $src = (float) ($t['source_fee'] ?? 0);
        $flagged = ($src > 0 && abs($fee - $src) > 0.01) || !empty($t['data_flag']);
        $title = trim((string) ($t['note'] ?? '')) !== '' ? $t['note'] : Transaction::label($t['category']);
      ?>
        <li class="<?= $flagged ? 'row-flagged' : '' ?>" data-flagged="<?= $flagged ? '1' : '0' ?>">
          <a class="dash-txn" href="<?= e(url('transactions/' . $t['id'] . '/edit')) ?>">
            <span class="dash-txn__icon dash-txn__icon--<?= $in ? 'in' : 'out' ?>" aria-hidden="true"><?= $__icon($in ? 'arrow-down' : 'arrow-up') ?></span>
            <span class="dash-txn__main">
              <span class="dash-txn__name"><?= e($title) ?></span>
              <span class="dash-txn__meta">
                <?= trim((string) ($t['note'] ?? '')) !== '' ? e($__verb($t)) . ' · ' : '' ?><?= e(date('j M Y', strtotime($t['occurred_on']))) ?><?= $t['provider'] ? ' · ' . e(str_replace(' Money', '', $t['provider'])) : '' ?>
                <?php if (($t['scope'] ?? 'business') !== 'business'): ?><span class="tag tag--personal"><?= e(Transaction::SCOPE_LABELS[$t['scope']] ?? '') ?></span><?php endif; ?>
                <?php if ($flagged): ?><span class="tag tag--flag">check</span><?php endif; ?>
              </span>
            </span>
            <span class="dash-txn__amounts">
              <span class="dash-txn__amt <?= $in ? 'is-income' : '' ?>"><?= ($in ? '+' : '-') . e(money($t['amount'])) ?></span>
              <span class="dash-txn__fee"><?= $fee > 0 ? 'Fee ' . e(money($fee)) : 'No fee' ?></span>
            </span>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>

    <?php if ($result['pages'] > 1): ?>
      <div class="pagination">
        <?php for ($p = 1; $p <= $result['pages']; $p++): ?>
          <?php $qs = $filterQuery . ($filterQuery ? '&' : '') . 'page=' . $p; ?>
          <a class="pagination__link <?= $p === $result['page'] ? 'is-current' : '' ?>"
             href="<?= e(url('transactions') . '?' . $qs) ?>"><?= $p ?></a>
        <?php endfor; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<script>
// Client-side filter only, toggles row visibility. PHP remains the single
// source of truth for every amount and fee; nothing is recomputed here.
// Filter bar: a drop-down choice updates the list straight away. The Period
// list is handled by date-picker.js ("Custom dates…" opens the calendar).
(function () {
  var form = document.getElementById('txn-filters');
  if (!form) return;
  form.querySelectorAll('select:not([data-range-select])').forEach(function (sel) {
    sel.addEventListener('change', function () { form.submit(); });
  });
})();

(function () {
  var cb = document.getElementById('only-flagged');
  if (!cb) return;
  cb.addEventListener('change', function () {
    document.querySelectorAll('#txn-table tbody tr, #txn-cards > li').forEach(function (tr) {
      tr.hidden = cb.checked && tr.getAttribute('data-flagged') !== '1';
    });
  });
})();
</script>
<script src="<?= e(asset('assets/js/date-picker.js')) ?>"></script>
