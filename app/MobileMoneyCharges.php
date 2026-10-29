<?php

declare(strict_types=1);

namespace App;

/**
 * Zambian mobile-money charge tables (Airtel Money & MTN MoMo) + the business
 * rules that turn a raw mobile-money transaction into a bookkeeping entry.
 *
 * WHY THIS EXISTS: a provider statement shows the transaction AMOUNT but often
 * hides the CHARGE (Airtel puts it inside the debit; older statements only in
 * the running balance). Traders therefore miss their real costs. We embed the
 * published tariffs and show every charge explicitly, with the government
 * levy on its own line.
 *
 * Operations recorded and how each is charged (the "kind" of charge):
 *   - Deposit  (money in)                     -> none: deposits are free
 *   - Withdraw (cash out at an agent)          -> withdraw
 *   - Send     to a number on the same network -> send           (charge + levy)
 *              to another network or wallet    -> other_network  (charge + levy)
 *              to a bank account               -> bank
 *   - Payment  airtime or a bill               -> none: free
 *              a shop or merchant              -> merchant
 *
 * Whether a Deposit/Withdraw is INCOME or EXPENSE for the business depends on
 * whether the line is an agent number:
 *   - Agent line:     Withdraw = a sale  -> INCOME ;  Deposit -> EXPENSE
 *   - Ordinary line:  Deposit  = a sale  -> INCOME ;  Withdraw -> EXPENSE
 * A Send or Payment is always money leaving the account -> EXPENSE.
 *
 * Prices are subject to change by the carriers; update TARIFFS if they do.
 */
final class MobileMoneyCharges
{
    /** Every operation the system understands (used for validation). */
    public const OPERATIONS = ['Deposit', 'Withdraw', 'Send', 'Payment'];

    /** The operations offered when typing a transaction. */
    public const MANUAL_OPERATIONS = ['Deposit', 'Withdraw', 'Send', 'Payment'];

    /** The kinds of charge each operation can carry; the first is the default. */
    public const KINDS_BY_OPERATION = [
        'Deposit'  => ['none'],
        'Withdraw' => ['withdraw'],
        'Send'     => ['send', 'other_network', 'bank'],
        'Payment'  => ['none', 'merchant'],
    ];

    /** Plain words for each kind, for the "Sent to" / "Paid for" choice. */
    public const KIND_LABELS = [
        'send'          => 'A number on the same network',
        'other_network' => 'Another network or wallet',
        'bank'          => 'A bank account',
        'none'          => 'Airtime or a bill (no fee)',
        'merchant'      => 'A shop or merchant',
        'withdraw'      => 'Cash out at an agent',
    ];

    /**
     * Charge bands per network and kind: [upper_amount, network_charge, govt_levy]
     * (amount <= upper; amounts above the last band use the last band). The
     * total fee is charge + levy. Kinds missing for a network fall back to that
     * operation's default kind.
     */
    private const TARIFFS = [
        'Airtel' => [
            'source' => "Airtel Zambia tariff guide, effective 4 January 2026",
            'withdraw' => [
                [150.00, 2.50, 0.00], [300.00, 5.00, 0.00], [500.00, 10.00, 0.00], [1000.00, 20.00, 0.00],
                [3000.00, 35.00, 0.00], [5000.00, 55.00, 0.00], [10000.00, 60.00, 0.00],
            ],
            // Airtel Money transfer to another registered Airtel Money number.
            'send' => [
                [150.00, 0.42, 0.32], [300.00, 0.90, 0.40], [500.00, 0.80, 0.80], [1000.00, 1.00, 2.00],
                [3000.00, 2.00, 4.00], [5000.00, 3.00, 7.50], [10000.00, 4.00, 8.00],
            ],
            // Airtel Money transfer to other networks and wallets.
            'other_network' => [
                [150.00, 2.50, 0.32], [300.00, 5.00, 0.40], [500.00, 10.00, 0.80], [1000.00, 14.50, 2.00],
                [3000.00, 19.20, 4.00], [5000.00, 29.00, 7.50], [10000.00, 48.50, 8.00],
            ],
            // Airtel Money wallet-to-bank transfer (no levy).
            'bank' => [
                [150.00, 2.50, 0.00], [300.00, 3.50, 0.00], [500.00, 5.00, 0.00], [1000.00, 15.00, 0.00],
                [3000.00, 20.00, 0.00], [5000.00, 30.00, 0.00], [10000.00, 50.00, 0.00],
            ],
            'merchant' => [[500.00, 2.00, 0.00], [10000.00, 5.00, 0.00]],
        ],
        'MTN' => [
            // MTN does not publish a tariff table online; imported MoMo fees come
            // from the statement itself. These figures apply to typed entries.
            'source' => "BizFlow's built-in MTN MoMo table (MTN does not publish its tariff online; imported MoMo fees are taken from the statement)",
            'withdraw' => [
                [150.00, 2.50, 0.00], [300.00, 5.00, 0.00], [500.00, 10.00, 0.00], [1000.00, 20.00, 0.00],
                [3000.00, 30.00, 0.00], [5000.00, 50.00, 0.00], [10000.00, 100.00, 0.00],
            ],
            'send' => [
                [150.00, 0.58, 0.00], [300.00, 1.10, 0.00], [500.00, 1.20, 0.00], [1000.00, 2.00, 0.00],
                [3000.00, 3.80, 0.00], [5000.00, 5.00, 0.00], [10000.00, 7.00, 0.00],
            ],
        ],
    ];

    /**
     * Direction of a transaction for the business's books.
     * @return 'income'|'expense'
     */
    public static function direction(bool $isAgent, string $operation): string
    {
        // Send and Payment are always money out (expense), regardless of line.
        if ($operation === 'Send' || $operation === 'Payment') {
            return 'expense';
        }
        if ($isAgent) {
            return $operation === 'Withdraw' ? 'income' : 'expense';
        }
        return $operation === 'Deposit' ? 'income' : 'expense';
    }

    /**
     * The kind of charge to use: the requested one when the operation allows it
     * and the network has a table for it, otherwise the operation's default.
     */
    public static function resolveKind(string $operation, ?string $kind, ?string $provider): string
    {
        $allowed = self::KINDS_BY_OPERATION[$operation] ?? ['none'];
        $key = self::providerKey($provider);
        if ($kind !== null && in_array($kind, $allowed, true)
            && ($kind === 'none' || ($key !== null && isset(self::TARIFFS[$key][$kind])))) {
            return $kind;
        }
        return $allowed[0];
    }

    /** The charge "kind" for an operation: Withdraw->withdraw, Send->send, else free. */
    public static function kindForOperation(string $operation): string
    {
        return (self::KINDS_BY_OPERATION[$operation] ?? ['none'])[0];
    }

    /**
     * The charge for a transaction, from the embedded tables:
     * ['fee' => total charged (network charge + levy), 'levy' => the levy part].
     * @return array{fee: float, levy: float}
     */
    public static function parts(?string $provider, string $kind, float $amount): array
    {
        $bands = self::bands($provider, $kind);
        if ($bands === null || $amount <= 0) {
            return ['fee' => 0.00, 'levy' => 0.00];
        }
        $row = $bands[count($bands) - 1];
        foreach ($bands as $b) {
            if ($amount <= $b[0]) {
                $row = $b;
                break;
            }
        }
        return ['fee' => round($row[1] + $row[2], 2), 'levy' => round($row[2], 2)];
    }

    /** The total charge (network charge + levy) for a transaction. */
    public static function charge(?string $provider, string $kind, float $amount): float
    {
        return self::parts($provider, $kind, $amount)['fee'];
    }

    /**
     * Split an amount that already contains the charge into [amount, fee, levy],
     * so amount + fee = what the statement debited. Used for Airtel's current
     * statement, which debits amount + charge as one figure (K40.74 = a K40 send
     * + K0.74). Free kinds come back unchanged with a K0 fee. Returns null when
     * no band fits (BizFlow then flags the row to check).
     * @return array{0: float, 1: float, 2: float}|null
     */
    public static function splitIncluded(?string $provider, string $kind, float $gross): ?array
    {
        $gross = round($gross, 2);
        if ($kind === 'none') {
            return [$gross, 0.00, 0.00];
        }
        $bands = self::bands($provider, $kind);
        if ($bands === null || $gross <= 0) {
            return null;
        }
        // The band is chosen by the amount BEFORE the charge: find the one band
        // whose fee, taken off the debit, leaves an amount inside that band.
        $lower = 0.00;
        foreach ($bands as $b) {
            $fee = round($b[1] + $b[2], 2);
            $amount = round($gross - $fee, 2);
            if ($amount > $lower && $amount <= $b[0]) {
                return [$amount, $fee, round($b[2], 2)];
            }
            $lower = (float) $b[0];
        }
        return null;
    }

    /** Where a network's charges come from. */
    public static function tariffSource(string $key): string
    {
        return self::TARIFFS[$key]['source'] ?? '';
    }

    /** The sentence printed on every report saying where the fees come from. */
    public static function feeNote(): string
    {
        return 'Network fees are the Airtel Money and MTN MoMo charges, including the government '
            . 'mobile money levy. They come from the statement where it shows them; otherwise BizFlow '
            . 'works them out from the ' . self::tariffSource('Airtel') . ', and from '
            . self::tariffSource('MTN') . '. Prices may change.';
    }

    /** Map a provider label ("Airtel Money") to a table key ("Airtel"), or null. */
    public static function providerKey(?string $provider): ?string
    {
        if (!$provider) {
            return null;
        }
        $p = strtolower($provider);
        if (str_contains($p, 'airtel')) {
            return 'Airtel';
        }
        if (str_contains($p, 'mtn') || str_contains($p, 'momo')) {
            return 'MTN';
        }
        return null;
    }

    /** Tables as JSON for the browser (live charge preview on the form). */
    public static function toJson(): string
    {
        $tariffs = [];
        foreach (self::TARIFFS as $key => $t) {
            unset($t['source']);
            $tariffs[$key] = $t;
        }
        return json_encode([
            'tariffs' => $tariffs,
            'kinds'   => self::KINDS_BY_OPERATION,
            'labels'  => self::KIND_LABELS,
        ], JSON_UNESCAPED_SLASHES);
    }

    /** @return list<array{0: float, 1: float, 2: float}>|null */
    private static function bands(?string $provider, string $kind): ?array
    {
        $key = self::providerKey($provider);
        if ($key === null || $kind === 'none' || !isset(self::TARIFFS[$key][$kind])) {
            return null;
        }
        return self::TARIFFS[$key][$kind];
    }
}
