<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\LoginThrottle;
use App\Models\Report;
use App\Models\Transaction;
use App\Models\User;

/**
 * Authenticated dashboard, the hub of the app.
 * All figures shown are computed live from the signed-in user's own database
 * records (no hardcoded values).
 *
 * Amounts are protected: the page itself is sent WITHOUT any money figures.
 * They are only sent (by /dashboard/amounts) after the trader re-enters their
 * password (/dashboard/unlock). The permission is a random key the browser
 * keeps for that window only (sessionStorage), so closing the window means
 * the password is needed again.
 */
final class DashboardController
{
    /** Days shown in the dashboard chart. */
    private const CHART_DAYS = 30;

    public function index(): void
    {
        require_auth();
        $user = Auth::user();
        $userId = (int) $user['id'];
        $monthStart = date('Y-m-01');
        $monthEnd   = date('Y-m-t');

        $month    = Transaction::summary($userId, $monthStart, $monthEnd, 'business');
        $personal = Transaction::summary($userId, $monthStart, $monthEnd, 'personal');

        view_app('dashboard/index', [
            'title'        => 'Dashboard, BizFlow',
            'user'         => $user,
            'monthLabel'   => date('F Y'),
            'hasPersonal'  => $personal['count'] > 0,
            'hasPersonalIncome' => $personal['income'] > 0,
            'allTimeCount' => Transaction::countForUser($userId),
        ]);
    }

    /**
     * POST /dashboard/unlock, check the password and show the amounts for the
     * rest of this sign-in (every window). It ends when the trader signs out,
     * is signed out after 2 hours without use, or the account is deleted.
     */
    public function unlock(): void
    {
        if (!Auth::check() || current_user() === null) {
            json(['error' => 'signed_out'], 401);
        }
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            json(['error' => 'csrf'], 403);
        }
        $user = Auth::user();

        // Same protection as sign-in: 5 wrong passwords in 15 minutes pauses it.
        $wait = LoginThrottle::minutesLeft($user['email']);
        if ($wait > 0) {
            json(['error' => 'paused', 'message' => "Too many wrong passwords. Please try again in {$wait} minute" . ($wait === 1 ? '' : 's') . '.'], 429);
        }
        if (!User::verifyPassword($user, (string) ($_POST['password'] ?? ''))) {
            LoginThrottle::fail($user['email']);
            json(['error' => 'wrong', 'message' => 'That password is not correct.'], 422);
        }
        LoginThrottle::clear($user['email']);

        $_SESSION['amounts_unlocked'] = true;
        json(['ok' => true]);
    }

    /** GET /dashboard/amounts, the money figures, only after the password was entered in this sign-in. */
    public function amounts(): void
    {
        if (!Auth::check() || current_user() === null) {
            json(['error' => 'signed_out'], 401);
        }
        if (empty($_SESSION['amounts_unlocked'])) {
            json(['error' => 'locked'], 403);
        }

        $userId = (int) Auth::id();
        $monthStart = date('Y-m-01');
        $monthEnd   = date('Y-m-t');
        // Money in / spent / fees are the month's business performance (owner
        // money and own transfers are not income or spending)...
        $month    = Transaction::summary($userId, $monthStart, $monthEnd, 'profit');
        $personal = Transaction::summary($userId, $monthStart, $monthEnd, 'personal');
        // ...while the Balance follows the business wallets, owner money and
        // transfers included. Ongoing bookkeeping: last month's closing balance
        // is this month's opening balance (the same rule as the Statement).
        $cash = Transaction::summary($userId, $monthStart, $monthEnd, 'cash');
        $broughtForward = Transaction::openingBalance($userId, $monthStart);
        $balance = $broughtForward + $cash['net'];
        [$whole, $cents] = explode('.', number_format(abs($balance), 2));

        $out = [
            'balance'          => ($balance < 0 ? '- ' : '') . 'K ' . $whole,
            'balance_cents'    => '.' . $cents,
            'brought_forward'  => money($broughtForward),
            'month_net'        => ($cash['net'] >= 0 ? '+ ' : '- ') . money(abs($cash['net'])),
            'income'           => money($month['income']),
            'expense'          => money($month['expense']),
            'fees'             => money($month['fees']),
            'personal_spent'   => money($personal['expense'] + $personal['fees']),
            'personal_income'  => money($personal['income']),
        ];
        header('Cache-Control: no-store');
        json(['ok' => true, 'amounts' => $out, 'chart' => $this->chart($userId)]);
    }

    /**
     * Business performance over the last 30 days: money in and out per day,
     * plus the profit or loss and how it compares with the 30 days before.
     * Business transactions only, the same rule as every report.
     */
    private function chart(int $userId): array
    {
        $to    = date('Y-m-d');
        $from  = date('Y-m-d', strtotime('-' . (self::CHART_DAYS - 1) . ' days'));
        $pFrom = date('Y-m-d', strtotime('-' . (2 * self::CHART_DAYS - 1) . ' days'));
        $pTo   = date('Y-m-d', strtotime('-' . self::CHART_DAYS . ' days'));

        $days = array_map(static fn ($d) => [
            'date'    => $d['date'],
            'label'   => date('j M', strtotime($d['date'])),
            'income'  => $d['income'],
            'expense' => $d['expense'] + $d['fees'],      // money out includes the network fees
            'in_text' => money($d['income']),
            'out_text'=> money($d['expense'] + $d['fees']),
        ], Report::dailyTotals($userId, $from, $to));

        $now  = Report::summary($userId, $from, $to);
        $prev = Report::summary($userId, $pFrom, $pTo);
        $best = null;
        foreach ($days as $d) {
            if ($d['income'] > 0 && ($best === null || $d['income'] > $best['income'])) {
                $best = $d;
            }
        }

        return [
            'days'      => $days,
            'count'     => $now['count'],
            'profit'    => $now['net'],
            'profit_text' => money(abs($now['net'])),
            'in_text'   => money($now['income']),
            'out_text'  => money($now['expense']),
            'fees_text' => money($now['fees']),
            'prev_count'  => $prev['count'],
            'change'      => $now['net'] - $prev['net'],
            'change_text' => money(abs($now['net'] - $prev['net'])),
            'best_label'  => $best ? date('j M', strtotime($best['date'])) : '',
            'best_text'   => $best ? money($best['income']) : '',
        ];
    }
}
