<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Models\Report;
use App\Pdf;
use App\ReportPeriod;

/**
 * Financial Reporting, income, expenditure and cash-flow summaries computed
 * live from the signed-in user's transactions, filterable by period.
 */
final class ReportController
{
    public function index(): void
    {
        require_auth();
        view_app('reports/index', ['title' => 'Financial reports, BizFlow'] + $this->summaryData());
    }

    /** GET /reports/pdf, the Summary as a PDF download. */
    public function summaryPdf(): void
    {
        require_auth();
        $data = $this->summaryData();
        Pdf::download('reports/summary-doc', $data, 'Summary', $data['periodLabel'],
            'reports?' . ReportPeriod::query($data['period'], $data['from'], $data['to']));
    }

    /**
     * GET /reports/profit-loss, a one-month profit and loss summary (business
     * transactions only) with the six months leading up to it, laid out to be
     * printed or downloaded as PDF for a loan application.
     */
    public function profitLoss(): void
    {
        require_auth();
        view_app('reports/profit-loss', ['title' => 'Profit and loss, BizFlow'] + $this->profitLossData());
    }

    /** GET /reports/profit-loss/pdf, the same month's profit and loss as a PDF download. */
    public function profitLossPdf(): void
    {
        require_auth();
        $data = $this->profitLossData();
        Pdf::download('reports/pl-doc', $data, 'Profit & loss', $data['monthLabel'],
            'reports/profit-loss?month=' . $data['month']);
    }

    private function summaryData(): array
    {
        $user = Auth::user();
        $userId = (int) $user['id'];

        [$period, $from, $to, $label] = ReportPeriod::resolve($_GET);

        return [
            'user'             => $user,
            'period'           => $period,
            'from'             => $from,
            'to'               => $to,
            'periodLabel'      => $label,
            'summary'          => Report::summary($userId, $from, $to),
            'personal'         => Report::summary($userId, $from, $to, 'personal'),
            'incomeByCategory' => Report::byCategory($userId, 'income', $from, $to),
            'expenseByCategory'=> Report::byCategory($userId, 'expense', $from, $to),
            'trend'            => Report::monthlyTrend($userId, $from, $to),
            'providers'        => Report::byProvider($userId, $from, $to),
        ];
    }

    private function profitLossData(): array
    {
        $user = Auth::user();
        $userId = (int) $user['id'];

        // ?month=YYYY-MM, defaulting to the current month; future months are not allowed.
        $thisMonth = date('Y-m');
        $month = (string) ($_GET['month'] ?? $thisMonth);
        $dt = \DateTime::createFromFormat('!Y-m', $month);
        if (!$dt || $dt->format('Y-m') !== $month || $month > $thisMonth) {
            $month = $thisMonth;
        }

        $from = $month . '-01';
        $to   = date('Y-m-t', strtotime($from));

        $history = Report::monthlyProfitLoss($userId, $month, 6);
        $months  = array_filter($history, static fn ($h) => $h['count'] > 0);

        return [
            'user'        => $user,
            'month'       => $month,
            'monthLabel'  => date('F Y', strtotime($from)),
            'prevMonth'   => date('Y-m', strtotime($from . ' -1 month')),
            'nextMonth'   => $month < $thisMonth ? date('Y-m', strtotime($from . ' +1 month')) : null,
            'summary'     => Report::summary($userId, $from, $to),
            'notProfit'   => Report::notProfit($userId, $from, $to),
            'incomeByCategory'  => Report::byCategory($userId, 'income', $from, $to),
            'expenseByCategory' => Report::byCategory($userId, 'expense', $from, $to),
            'history'     => $history,
            'avgProfit'   => $months ? array_sum(array_column($months, 'profit')) / count($months) : 0.0,
            'activeMonths'=> count($months),
            'generatedAt' => date('j M Y'),
        ];
    }
}
