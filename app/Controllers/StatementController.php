<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Models\Transaction;
use App\Models\Report;
use App\Pdf;
use App\ReportPeriod;

/**
 * Financial Statement, a clean, bank-statement-style ledger of the trader's
 * mobile-money activity (money in, money out, provider charges, running
 * balance). This is the document an SME can show a bank or investor.
 */
final class StatementController
{
    public function index(): void
    {
        require_auth();
        view_app('statement/index', ['title' => 'Financial statement, BizFlow'] + $this->data());
    }

    /** GET /reports/statement/pdf, the same statement as a PDF download. */
    public function pdf(): void
    {
        require_auth();
        $data = $this->data();
        // Drawn directly (not laid out as HTML) so long statements still download in a second.
        Pdf::download(static fn (\Dompdf\Dompdf $dompdf): string => (new \App\StatementPdf($dompdf))->build($data),
            $data, 'Statement', $data['periodLabel'],
            'reports/statement?' . ReportPeriod::query($data['period'], $data['from'], $data['to']));
    }

    private function data(): array
    {
        $user = Auth::user();
        $userId = (int) $user['id'];

        [$period, $from, $to, $label] = ReportPeriod::resolve($_GET);

        $opening = Transaction::openingBalance($userId, $from);
        // All business-wallet money (incl. owner money and own transfers), so the
        // totals add up to the closing balance: income / expense / fees / net / count.
        $totals  = Report::summary($userId, $from, $to, 'cash');

        return [
            'user'        => $user,
            'period'      => $period,
            'from'        => $from,
            'to'          => $to,
            'periodLabel' => $label,
            'ledger'      => Transaction::ledger($userId, $from, $to),
            'opening'     => $opening,
            'closing'     => $opening + $totals['net'],
            'totals'      => $totals,
            'personal'    => Report::summary($userId, $from, $to, 'personal'),
            'generatedAt' => date('j M Y, g:i A'),
        ];
    }
}
