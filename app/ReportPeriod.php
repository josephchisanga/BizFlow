<?php

declare(strict_types=1);

namespace App;

/**
 * The one Period choice shared by the Reports tabs (Summary and Statement),
 * so a period picked on one tab means exactly the same dates on the other.
 */
final class ReportPeriod
{
    /** Period choices shown in the list (key => label). "Custom dates…" is added by the list itself. */
    public const PRESETS = [
        'this-month' => 'This month',
        'last-month' => 'Last month',
        'last-30'    => 'Last 30 days',
        'this-year'  => 'This year',
        'all'        => 'All time',
    ];

    /**
     * The requested period (from the address) as [key, fromDate|null, toDate|null, label].
     * Unknown or empty choices fall back to this month.
     */
    public static function resolve(array $query): array
    {
        $period = (string) ($query['period'] ?? 'this-month');

        switch ($period) {
            case 'last-month':
                $from = date('Y-m-01', strtotime('first day of last month'));
                $to   = date('Y-m-t', strtotime('last day of last month'));
                return [$period, $from, $to, date('F Y', strtotime($from))];

            case 'last-30':
                return [$period, date('Y-m-d', strtotime('-29 days')), date('Y-m-d'), 'Last 30 days'];

            case 'this-year':
                return [$period, date('Y-01-01'), date('Y-12-31'), 'Year ' . date('Y')];

            case 'all':
                return [$period, null, null, 'All time'];

            case 'custom':
                $from = self::validDate((string) ($query['from'] ?? '')) ? $query['from'] : null;
                $to   = self::validDate((string) ($query['to'] ?? '')) ? $query['to'] : null;
                if ($from === null && $to === null) {
                    break;                                   // nothing usable: this month
                }
                $fmt = static fn (?string $d): string => $d ? date('j M Y', strtotime($d)) : '…';
                return [$period, $from, $to, $fmt($from) . ' – ' . $fmt($to)];
        }
        return ['this-month', date('Y-m-01'), date('Y-m-t'), date('F Y')];
    }

    /** The address part that keeps this period when switching tabs, e.g. "period=custom&from=…&to=…". */
    public static function query(string $period, ?string $from, ?string $to): string
    {
        $q = ['period' => $period];
        if ($period === 'custom') {
            $q['from'] = $from;
            $q['to'] = $to;
        }
        return http_build_query(array_filter($q, static fn ($v) => $v !== null && $v !== ''));
    }

    private static function validDate(string $val): bool
    {
        $dt = \DateTime::createFromFormat('Y-m-d', $val);
        return $dt && $dt->format('Y-m-d') === $val;
    }
}
