<?php

declare(strict_types=1);

namespace App\Models;

use App\Database;

/**
 * Transaction model, data access for the `transactions` table.
 * Every method is scoped to a user id so one trader can never read or modify
 * another's records. All queries use prepared statements.
 */
final class Transaction
{
    public const TYPES = ['income', 'expense'];

    /** Mobile-money operations a trader records (stored in `category`). */
    public const OPERATIONS = ['Deposit', 'Withdraw', 'Send', 'Payment'];

    /** Mobile-money providers whose charge tables are embedded in the system. */
    public const PROVIDERS = [
        'Airtel Money', 'MTN Money',
    ];

    /**
     * Names shown on screen for each operation. The stored value stays the
     * same (Deposit, Withdraw, Send, Payment); only the wording shown changes.
     * Short names for lists, long names (with the network's own word) for
     * choosing.
     */
    public const LABELS = [
        'Deposit'  => ['Money received', 'Money received (Deposit)'],
        'Withdraw' => ['Cash out',       'Cash out (Withdraw)'],
        'Send'     => ['Send money',     'Send money'],
        'Payment'  => ['Payment',        'Payment (bills, airtime, shops)'],
    ];

    /** The name shown for an operation (short, or long for drop-down lists). */
    public static function label(string $operation, bool $long = false): string
    {
        return self::LABELS[$operation][$long ? 1 : 0] ?? $operation;
    }

    /**
     * What the money is:
     *   business - trading (sales, stock, business costs): counts in profit
     *   owner    - the owner's own money put in, or taken out for themselves
     *   transfer - moving money between the owner's own wallets or bank
     *   personal - not the business at all
     * Owner money and transfers are business-wallet cash, so they appear on
     * the Statement and its balance, but they are not income or spending.
     * Their network fees are still business costs.
     */
    public const SCOPES = ['business', 'personal', 'owner', 'transfer'];
    public const CASH_SCOPES = ['business', 'owner', 'transfer'];
    public const SCOPE_LABELS = [
        'business' => 'Business',
        'personal' => 'Personal',
        'owner'    => 'Owner money',
        'transfer' => 'Own transfer',
    ];

    /**
     * Why an imported row needs checking, with the explanation shown to the trader:
     * the type could not be told, the row did not add up to the statement's
     * running balance, or no network fee band explains the amount.
     */
    public const DATA_FLAGS = ['unclassified', 'balance_mismatch', 'fee_unknown'];
    public const FLAG_HELP = [
        'unclassified'     => 'Please check this one: BizFlow could not tell what kind of transaction it was',
        'balance_mismatch' => 'Please check this one: on the statement this row did not add up to the balance shown',
        'fee_unknown'      => 'Please check this one: BizFlow could not work out the network fee inside this amount',
    ];

    /* ---------------------------- Reads --------------------------------- */

    /** Find one transaction owned by the user, or null. */
    public static function find(int $id, int $userId): ?array
    {
        return Database::first(
            'SELECT * FROM transactions WHERE id = ? AND user_id = ? LIMIT 1',
            [$id, $userId]
        );
    }

    /**
     * Build the shared WHERE clause + params for list/count/summary from filters.
     * @return array{0:string,1:array}
     */
    private static function buildWhere(int $userId, array $f): array
    {
        $where = 'user_id = ?';
        $params = [$userId];

        if (!empty($f['type']) && in_array($f['type'], self::TYPES, true)) {
            $where .= ' AND type = ?';
            $params[] = $f['type'];
        }
        if (!empty($f['scope']) && in_array($f['scope'], self::SCOPES, true)) {
            $where .= ' AND scope = ?';
            $params[] = $f['scope'];
        } elseif (in_array($f['scope'] ?? '', ['cash', 'profit'], true)) {
            // All business-wallet money (see CASH_SCOPES); 'profit' then counts
            // only trading rows as income and spending (totals()).
            $where .= " AND scope IN ('business','owner','transfer')";
        }
        if (!empty($f['category'])) {
            $where .= ' AND category = ?';
            $params[] = $f['category'];
        }
        if (!empty($f['provider'])) {
            $where .= ' AND provider = ?';
            $params[] = $f['provider'];
        }
        if (!empty($f['from'])) {
            $where .= ' AND occurred_on >= ?';
            $params[] = $f['from'];
        }
        if (!empty($f['to'])) {
            $where .= ' AND occurred_on <= ?';
            $params[] = $f['to'];
        }
        if (isset($f['q']) && trim((string) $f['q']) !== '') {
            $where .= ' AND (category LIKE ? OR note LIKE ? OR reference LIKE ?)';
            $term = '%' . trim((string) $f['q']) . '%';
            array_push($params, $term, $term, $term);
        }

        return [$where, $params];
    }

    /**
     * Paginated, filtered list for a user.
     * @return array{rows:array,total:int,page:int,perPage:int,pages:int}
     */
    public static function paginate(int $userId, array $filters = [], int $page = 1, int $perPage = 15): array
    {
        [$where, $params] = self::buildWhere($userId, $filters);

        $totalRow = Database::first("SELECT COUNT(*) AS c FROM transactions WHERE {$where}", $params);
        $total = (int) ($totalRow['c'] ?? 0);

        $perPage = max(1, min(100, $perPage));
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * $perPage;

        $rows = Database::all(
            "SELECT * FROM transactions WHERE {$where}
             ORDER BY occurred_on DESC, id DESC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        return compact('rows', 'total', 'page', 'perPage', 'pages');
    }

    /**
     * Income/expense/net totals for a filter set (used on the list page).
     * @return array{income:float,expense:float,net:float,count:int}
     */
    public static function totals(int $userId, array $filters = []): array
    {
        [$where, $params] = self::buildWhere($userId, $filters);
        // Profit: owner money and own transfers are not income or spending.
        $trade = ($filters['scope'] ?? '') === 'profit' ? " AND scope = 'business'" : '';
        $row = Database::first(
            "SELECT
                COALESCE(SUM(CASE WHEN type='income'  {$trade} THEN amount END),0) AS income,
                COALESCE(SUM(CASE WHEN type='expense' {$trade} THEN amount END),0) AS expense,
                COALESCE(SUM(fee),0) AS fees,
                COALESCE(SUM(levy),0) AS levy,
                COALESCE(SUM(source_fee),0) AS source_fees,
                -- Hidden fees: the part of the true charge the statement did NOT show
                -- (Airtel prints no fee, so its whole charge is hidden; MoMo prints it,
                --  so only an under-reported difference counts).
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
            // The government levy inside `fees` (the rest is the networks' own charge).
            'levy'        => (float) $row['levy'],
            'source_fees' => (float) $row['source_fees'],
            'hidden_fees' => (float) $row['hidden_fees'],
            'flagged'     => (int) $row['flagged'],
            // True cash position = money in - money out - provider charges.
            'net'         => $income - $expense - $fees,
            'count'       => (int) $row['count'],
        ];
    }

    /**
     * Summary over an inclusive date range (used by the dashboard). Pass a
     * scope ('business', 'personal', 'owner', 'transfer') to count only those
     * rows, 'profit' for trading income and spending plus every business-wallet
     * fee, or 'cash' for all business-wallet money (the balance).
     */
    public static function summary(int $userId, ?string $from = null, ?string $to = null, ?string $scope = null): array
    {
        return self::totals($userId, ['from' => $from, 'to' => $to, 'scope' => $scope]);
    }

    public static function countForUser(int $userId): int
    {
        return self::totals($userId)['count'];
    }

    public static function recent(int $userId, int $limit = 5): array
    {
        return self::paginate($userId, [], 1, $limit)['rows'];
    }

    /**
     * Business-wallet transactions in a period (trading, owner money and own
     * transfers), OLDEST first, for the bank-style statement.
     */
    public static function ledger(int $userId, ?string $from = null, ?string $to = null): array
    {
        [$where, $params] = self::buildWhere($userId, ['from' => $from, 'to' => $to, 'scope' => 'cash']);
        return Database::all(
            "SELECT * FROM transactions WHERE {$where} ORDER BY occurred_on ASC, id ASC",
            $params
        );
    }

    /**
     * Net balance of business-wallet transactions (trading, owner money and
     * own transfers) BEFORE a date: the opening balance for a statement
     * period. Balance = money in - money out - charges.
     */
    public static function openingBalance(int $userId, ?string $from): float
    {
        if (!$from) {
            return 0.00;
        }
        $row = Database::first(
            "SELECT COALESCE(SUM(CASE WHEN type='income' THEN amount ELSE -amount END), 0)
                    - COALESCE(SUM(fee), 0) AS bal
             FROM transactions WHERE user_id = ? AND scope IN ('business','owner','transfer') AND occurred_on < ?",
            [$userId, $from]
        );
        return (float) ($row['bal'] ?? 0);
    }

    /* ---------------------------- Writes -------------------------------- */

    /** Insert a new transaction for the user; returns the new id. */
    public static function create(int $userId, array $data): int
    {
        return Database::insert(
            'INSERT INTO transactions (user_id, type, category, is_agent, scope, amount, fee, levy, charge_kind, source_fee, provider, reference, note, data_flag, client_ref, occurred_on)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $userId,
                $data['type'],
                $data['category'],
                !empty($data['is_agent']) ? 1 : 0,
                $data['scope'] ?? 'business',
                $data['amount'],
                $data['fee'] ?? 0,
                $data['levy'] ?? 0,
                ($data['charge_kind'] ?? '') ?: null,
                $data['source_fee'] ?? 0,
                $data['provider'] ?: null,
                $data['reference'] ?: null,
                $data['note'] ?: null,
                $data['data_flag'] ?: null,
                ($data['client_ref'] ?? '') ?: null,
                $data['occurred_on'],
            ]
        );
    }

    /** Find a transaction the user already saved from an offline entry id, or null. */
    public static function findByClientRef(int $userId, string $clientRef): ?array
    {
        return Database::first(
            'SELECT * FROM transactions WHERE user_id = ? AND client_ref = ? LIMIT 1',
            [$userId, $clientRef]
        );
    }

    /**
     * Is this imported row already recorded for the user? Matched on the
     * network's transaction ID (Airtel / MoMo reference) on the same network
     * when there is one; otherwise, or against older rows saved without an ID,
     * on the same date, amount, type, network and statement text. A row with
     * neither an ID nor any text is never treated as a repeat, because two real
     * transactions can look the same.
     */
    public static function alreadyRecorded(int $userId, array $data, string $oldNote = ''): bool
    {
        $ref = trim((string) ($data['reference'] ?? ''));
        $provider = ($data['provider'] ?? '') ?: null;
        if ($ref !== '') {
            // The network's own transaction ID is exact: the same ID on the same
            // network is the same transaction, a different ID never is.
            if (Database::first(
                'SELECT 1 FROM transactions WHERE user_id = ? AND reference = ? AND provider <=> ? LIMIT 1',
                [$userId, $ref, $provider]
            ) !== null) {
                return true;
            }
        }
        $note = trim((string) ($data['note'] ?? ''));
        if ($note === '') {
            return false;
        }
        // Same date, amount, type, network and statement text: the text as now
        // written, or as BizFlow wrote it before descriptions were cleaned
        // ($oldNote). When the new row has an ID, only rows saved WITHOUT one
        // (imported before IDs were kept) are compared, so two real transactions
        // with different IDs are both kept.
        $notes = array_values(array_unique(array_filter([$note, mb_substr(trim($oldNote), 0, 255)], 'strlen')));
        return Database::first(
            'SELECT 1 FROM transactions
              WHERE user_id = ? AND occurred_on = ? AND amount = ? AND category = ? AND provider <=> ?
                AND note IN (' . implode(',', array_fill(0, count($notes), '?')) . ')'
              . ($ref !== '' ? " AND (reference IS NULL OR reference = '')" : '') . '
              LIMIT 1',
            array_merge([$userId, $data['occurred_on'], $data['amount'], $data['category'], $provider], $notes)
        ) !== null;
    }

    /** Update a transaction the user owns; returns affected row count. */
    public static function update(int $id, int $userId, array $data): int
    {
        return Database::run(
            'UPDATE transactions
                SET type = ?, category = ?, is_agent = ?, scope = ?, amount = ?, fee = ?, levy = ?, charge_kind = ?, source_fee = ?, provider = ?, reference = ?, note = ?, data_flag = ?, occurred_on = ?
              WHERE id = ? AND user_id = ?',
            [
                $data['type'],
                $data['category'],
                !empty($data['is_agent']) ? 1 : 0,
                $data['scope'] ?? 'business',
                $data['amount'],
                $data['fee'] ?? 0,
                $data['levy'] ?? 0,
                ($data['charge_kind'] ?? '') ?: null,
                $data['source_fee'] ?? 0,
                $data['provider'] ?: null,
                $data['reference'] ?: null,
                $data['note'] ?: null,
                $data['data_flag'] ?: null,
                $data['occurred_on'],
                $id,
                $userId,
            ]
        );
    }

    /** Delete a transaction the user owns; returns affected row count. */
    public static function delete(int $id, int $userId): int
    {
        return Database::run('DELETE FROM transactions WHERE id = ? AND user_id = ?', [$id, $userId]);
    }
}
