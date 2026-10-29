<?php

declare(strict_types=1);

namespace App\Models;

use App\Database;

/**
 * Report model, aggregate queries that power the Financial Reporting section.
 * Every figure is computed live from the user's own transaction records over a
 * given (optional) date range. All queries are prepared and user-scoped.
 */
final class Report
{
    /**
     * Build the shared WHERE clause and params for a user + date range, and the
     * extra condition that limits income and spending to trading rows.
     *   'business' (default) - profit: income and spending from trading rows
     *                only; network fees from every business-wallet row (owner
     *                money and own transfers cost fees too, but are not income
     *                or spending)
     *   'cash'     - all business-wallet money (the Statement's balance)
     *   'personal' - personal rows only, which never distort business figures
     * @return array{0:string,1:array,2:string}
     */
    private static function scope(int $userId, ?string $from, ?string $to, string $txScope = 'business'): array
    {
        if ($txScope === 'personal') {
            $where = "user_id = ? AND scope = 'personal'";
        } else {
            $where = "user_id = ? AND scope IN ('business','owner','transfer')";
        }
        $trade = $txScope === 'business' ? " AND scope = 'business'" : '';
        $params = [$userId];
        if ($from) { $where .= ' AND occurred_on >= ?'; $params[] = $from; }
        if ($to)   { $where .= ' AND occurred_on <= ?'; $params[] = $to; }
        return [$where, $params, $trade];
    }

    /**
     * Headline totals for the range (business rows by default; pass
     * 'personal' for the separate personal-spending line).
     * @return array{income:float,expense:float,net:float,count:int}
     */
    public static function summary(int $userId, ?string $from = null, ?string $to = null, string $txScope = 'business'): array
    {
        [$where, $params, $trade] = self::scope($userId, $from, $to, $txScope);
        $row = Database::first(
            "SELECT
                COALESCE(SUM(CASE WHEN type='income'{$trade} THEN amount END),0) AS income,
                COALESCE(SUM(CASE WHEN type='expense'{$trade} THEN amount END),0) AS expense,
                COALESCE(SUM(fee),0) AS fees,
                COALESCE(SUM(levy),0) AS levy,
                COALESCE(SUM(source_fee),0) AS source_fees,
                COALESCE(SUM(GREATEST(fee - source_fee, 0)),0) AS hidden_fees,
                COALESCE(SUM(CASE WHEN ABS(fee - source_fee) > 0.01 AND source_fee > 0 THEN 1 ELSE 0 END),0) AS flagged,
                COUNT(*) AS count
             FROM transactions WHERE {$where}",
            $params
        ) ?? ['income' => 0, 'expense' => 0, 'fees' => 0, 'levy' => 0, 'source_fees' => 0, 'hidden_fees' => 0, 'flagged' => 0, 'count' => 0];

        $income = (float) $row['income'];
        $expense = (float) $row['expense'];
        $fees = (float) $row['fees'];
        return [
            'income'      => $income,
            'expense'     => $expense,
            'fees'        => $fees,
            'levy'        => (float) $row['levy'],   // government levy inside fees
            'source_fees' => (float) $row['source_fees'],
            'hidden_fees' => (float) $row['hidden_fees'],
            'flagged'     => (int) $row['flagged'],
            'net'         => $income - $expense - $fees,
            'count'       => (int) $row['count'],
        ];
    }

    /**
     * Money that moved through the business wallets but is not profit: the
     * owner's own money put in or taken out, and transfers between the owner's
     * wallets. Shown on the Profit & loss so nothing is hidden.
     * @return array{owner_in: float, owner_out: float, transfer_in: float, transfer_out: float, count: int}
     */
    public static function notProfit(int $userId, ?string $from = null, ?string $to = null): array
    {
        [$where, $params] = self::scope($userId, $from, $to, 'cash');
        $row = Database::first(
            "SELECT
                COALESCE(SUM(CASE WHEN scope='owner'    AND type='income'  THEN amount END),0) AS owner_in,
                COALESCE(SUM(CASE WHEN scope='owner'    AND type='expense' THEN amount END),0) AS owner_out,
                COALESCE(SUM(CASE WHEN scope='transfer' AND type='income'  THEN amount END),0) AS transfer_in,
                COALESCE(SUM(CASE WHEN scope='transfer' AND type='expense' THEN amount END),0) AS transfer_out,
                COALESCE(SUM(CASE WHEN scope IN ('owner','transfer') THEN 1 ELSE 0 END),0) AS count
             FROM transactions WHERE {$where}",
            $params
        ) ?? [];
        return [
            'owner_in'     => (float) ($row['owner_in'] ?? 0),
            'owner_out'    => (float) ($row['owner_out'] ?? 0),
            'transfer_in'  => (float) ($row['transfer_in'] ?? 0),
            'transfer_out' => (float) ($row['transfer_out'] ?? 0),
            'count'        => (int) ($row['count'] ?? 0),
        ];
    }

    /**
     * Breakdown by category for one type ('income' or 'expense'), largest first.
     * @return array<int, array{category:string,total:float,count:int}>
     */
    public static function byCategory(int $userId, string $type, ?string $from = null, ?string $to = null): array
    {
        [$where, $params, $trade] = self::scope($userId, $from, $to);
        $where .= ' AND type = ?' . $trade;
        $params[] = $type;

        $rows = Database::all(
            "SELECT category, SUM(amount) AS total, COUNT(*) AS count
             FROM transactions WHERE {$where}
             GROUP BY category
             ORDER BY total DESC",
            $params
        );
        return array_map(static fn ($r) => [
            'category' => (string) $r['category'],
            'total'    => (float) $r['total'],
            'count'    => (int) $r['count'],
        ], $rows);
    }

    /**
     * Monthly cash-flow trend across the range (income, expense, fees, net per
     * month). Net = income - spending - network fees, the same as every other
     * figure in BizFlow, so the chart agrees with the cards and the statement.
     * @return array<int, array{ym:string,label:string,income:float,expense:float,fees:float,net:float}>
     */
    public static function monthlyTrend(int $userId, ?string $from = null, ?string $to = null): array
    {
        [$where, $params, $trade] = self::scope($userId, $from, $to);
        $rows = Database::all(
            "SELECT DATE_FORMAT(occurred_on, '%Y-%m') AS ym,
                    COALESCE(SUM(CASE WHEN type='income'{$trade} THEN amount END),0) AS income,
                    COALESCE(SUM(CASE WHEN type='expense'{$trade} THEN amount END),0) AS expense,
                    COALESCE(SUM(fee),0) AS fees
             FROM transactions WHERE {$where}
             GROUP BY ym ORDER BY ym ASC",
            $params
        );
        return array_map(static function ($r) {
            $income = (float) $r['income'];
            $expense = (float) $r['expense'];
            $fees = (float) $r['fees'];
            return [
                'ym'      => (string) $r['ym'],
                'label'   => date('M Y', strtotime($r['ym'] . '-01')),
                'income'  => $income,
                'expense' => $expense,
                'fees'    => $fees,
                'net'     => $income - $expense - $fees,
            ];
        }, $rows);
    }

    /**
     * Breakdown by provider / payment channel (both types combined).
     * @return array<int, array{provider:string,income:float,expense:float,count:int}>
     */
    public static function byProvider(int $userId, ?string $from = null, ?string $to = null): array
    {
        [$where, $params, $trade] = self::scope($userId, $from, $to);
        $rows = Database::all(
            "SELECT COALESCE(NULLIF(provider, ''), 'Not specified') AS provider,
                    COALESCE(SUM(CASE WHEN type='income'{$trade} THEN amount END),0) AS income,
                    COALESCE(SUM(CASE WHEN type='expense'{$trade} THEN amount END),0) AS expense,
                    COALESCE(SUM(fee),0) AS fees,
                    COUNT(*) AS count
             FROM transactions WHERE {$where}
             GROUP BY provider
             ORDER BY SUM(amount) DESC",
            $params
        );
        return array_map(static fn ($r) => [
            'provider' => (string) $r['provider'],
            'income'   => (float) $r['income'],
            'expense'  => (float) $r['expense'],
            'fees'     => (float) $r['fees'],
            'count'    => (int) $r['count'],
        ], $rows);
    }

    /**
     * Day-by-day business money in, money out and fees for an inclusive date
     * range, one entry per day (days with nothing recorded are zeros), oldest
     * first. Used for the dashboard's "last 30 days" chart.
     * @return array<int, array{date:string,income:float,expense:float,fees:float}>
     */
    public static function dailyTotals(int $userId, string $from, string $to): array
    {
        [$where, $params, $trade] = self::scope($userId, $from, $to);
        $rows = Database::all(
            "SELECT occurred_on AS d,
                    COALESCE(SUM(CASE WHEN type='income'{$trade} THEN amount END),0) AS income,
                    COALESCE(SUM(CASE WHEN type='expense'{$trade} THEN amount END),0) AS expense,
                    COALESCE(SUM(fee),0) AS fees
             FROM transactions WHERE {$where}
             GROUP BY occurred_on",
            $params
        );
        $byDay = [];
        foreach ($rows as $r) {
            $byDay[$r['d']] = $r;
        }
        $out = [];
        for ($d = new \DateTimeImmutable($from), $end = new \DateTimeImmutable($to); $d <= $end; $d = $d->modify('+1 day')) {
            $k = $d->format('Y-m-d');
            $r = $byDay[$k] ?? ['income' => 0, 'expense' => 0, 'fees' => 0];
            $out[] = ['date' => $k, 'income' => (float) $r['income'], 'expense' => (float) $r['expense'], 'fees' => (float) $r['fees']];
        }
        return $out;
    }

    /**
     * Month-by-month profit or loss for the N months ending with $endYm
     * (e.g. '2026-10'), oldest first. Months with no records are included as
     * zeros so a lender sees every month. Profit = income - spending - fees.
     * @return array<int, array{ym:string,label:string,income:float,expense:float,fees:float,profit:float,count:int}>
     */
    public static function monthlyProfitLoss(int $userId, string $endYm, int $months = 6): array
    {
        $end   = new \DateTimeImmutable($endYm . '-01');
        $start = $end->modify('-' . ($months - 1) . ' months');

        [$where, $params, $trade] = self::scope($userId, $start->format('Y-m-01'), $end->format('Y-m-t'));
        $rows = Database::all(
            "SELECT DATE_FORMAT(occurred_on, '%Y-%m') AS ym,
                    COALESCE(SUM(CASE WHEN type='income'{$trade} THEN amount END),0) AS income,
                    COALESCE(SUM(CASE WHEN type='expense'{$trade} THEN amount END),0) AS expense,
                    COALESCE(SUM(fee),0) AS fees,
                    COUNT(*) AS count
             FROM transactions WHERE {$where}
             GROUP BY ym",
            $params
        );
        $byYm = [];
        foreach ($rows as $r) {
            $byYm[$r['ym']] = $r;
        }

        $out = [];
        for ($m = $start; $m <= $end; $m = $m->modify('+1 month')) {
            $ym = $m->format('Y-m');
            $r = $byYm[$ym] ?? ['income' => 0, 'expense' => 0, 'fees' => 0, 'count' => 0];
            $income  = (float) $r['income'];
            $expense = (float) $r['expense'];
            $fees    = (float) $r['fees'];
            $out[] = [
                'ym'      => $ym,
                'label'   => $m->format('M Y'),
                'income'  => $income,
                'expense' => $expense,
                'fees'    => $fees,
                'profit'  => $income - $expense - $fees,
                'count'   => (int) $r['count'],
            ];
        }
        return $out;
    }
}
