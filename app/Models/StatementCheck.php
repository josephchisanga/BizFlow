<?php

declare(strict_types=1);

namespace App\Models;

use App\Database;

/**
 * Checks of imported statements against their own balances (table
 * statement_checks): opening balance + the rows BizFlow recorded should give
 * the statement's closing balance.
 */
final class StatementCheck
{
    /** Two balances agree when they differ by less than half a ngwee. */
    public const TOLERANCE = 0.005;

    /**
     * Work out and save one check. $movement = money in minus money out minus
     * fees over the rows BizFlow recorded. Returns the saved check.
     * @return array{provider: string, period_label: string, rows_read: int, opening: float, statement_closing: float, bizflow_closing: float, matches: bool}
     */
    public static function record(int $userId, string $provider, string $period, int $rows, float $opening, float $closing, float $movement): array
    {
        $bizflow = round($opening + $movement, 3);
        $check = [
            'provider'          => $provider,
            'period_label'      => $period,
            'rows_read'         => $rows,
            'opening'           => round($opening, 3),
            'statement_closing' => round($closing, 3),
            'bizflow_closing'   => $bizflow,
            'matches'           => abs($bizflow - $closing) < self::TOLERANCE,
        ];
        Database::insert(
            'INSERT INTO statement_checks (user_id, provider, period_label, rows_read, opening, statement_closing, bizflow_closing, matches)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$userId, $provider, $period !== '' ? $period : null, $rows, $check['opening'], $check['statement_closing'], $bizflow, $check['matches'] ? 1 : 0]
        );
        return $check;
    }

    /** The user's most recent checks, newest first. */
    public static function recent(int $userId, int $limit = 5): array
    {
        return Database::all(
            'SELECT * FROM statement_checks WHERE user_id = ? ORDER BY id DESC LIMIT ' . max(1, $limit),
            [$userId]
        );
    }
}
