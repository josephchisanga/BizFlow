<?php
/** Reports page head: the Summary / Statement / Profit & loss tabs and
 *  one Download PDF button for the open tab (or Print / Save PDF when this
 *  server cannot make PDFs). Each tab link keeps
 *  the period being looked at. Expects $reportTab ('summary', 'statement' or
 *  'profit-loss') and either $period / $from / $to or $month (Profit & loss). */
if ($reportTab === 'profit-loss') {
    // Turn the chosen month into the matching period for the other tabs.
    $__first = $month . '-01';
    if ($month === date('Y-m')) {
        $__q = 'period=this-month';
    } elseif ($month === date('Y-m', strtotime('first day of last month'))) {
        $__q = 'period=last-month';
    } else {
        $__q = \App\ReportPeriod::query('custom', $__first, date('Y-m-t', strtotime($__first)));
    }
    $__plQ = 'month=' . $month;
} else {
    $__q = \App\ReportPeriod::query($period, $from, $to);
    // Profit & loss shows one month: open the month being looked at when the period is exactly one month.
    $__plQ = ($from && $to && substr($from, 8) === '01' && $to === date('Y-m-t', strtotime($from)))
        ? 'month=' . substr($from, 0, 7) : '';
}
$__tabs = [
    'summary'     => ['Summary', 'reports', $__q],
    'statement'   => ['Statement', 'reports/statement', $__q],
    'profit-loss' => ['Profit & loss', 'reports/profit-loss', $__plQ],
];
// The open tab as a PDF: same period (or month) as on screen.
[, $__openPath] = $__tabs[$reportTab];
$__pdfQ = $reportTab === 'profit-loss' ? 'month=' . $month : $__q;
$__pdfUrl = url($__openPath . '/pdf') . '?' . $__pdfQ;
?>
<!-- The page name is already shown in the side menu, so the heading is for screen readers only. -->
<div class="report-head no-print">
  <h1 class="sr-only">Reports</h1>
  <nav class="report-tabs" aria-label="Reports">
    <?php foreach ($__tabs as $__key => [$__label, $__path, $__query]): ?>
      <a class="report-tabs__tab <?= $reportTab === $__key ? 'is-active' : '' ?>"
         href="<?= e(url($__path) . ($__query !== '' ? '?' . $__query : '')) ?>"
         <?= $reportTab === $__key ? 'aria-current="page"' : '' ?>><?= e($__label) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php if (\App\Pdf::available()): ?>
    <a class="btn btn--ghost report-head__pdf" href="<?= e($__pdfUrl) ?>">Download PDF</a>
  <?php else: ?>
    <button class="btn btn--ghost report-head__pdf" type="button" onclick="window.print()">Print / Save PDF</button>
  <?php endif; ?>
</div>
<?php if (($_GET['print'] ?? '') === '1'): ?>
  <script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script>
<?php endif; ?>
