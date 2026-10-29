<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Validator;
use App\Models\StatementCheck;
use App\Models\Transaction;

/**
 * Full CRUD for mobile-money transactions.
 * Every action is authenticated and scoped to the signed-in user.
 */
final class TransactionController
{
    /* ------------------------------- List ------------------------------- */

    public function index(): void
    {
        require_auth();
        $userId = (int) Auth::id();

        // Read & sanitise filters from the query string.
        $filters = [
            'type'     => $_GET['type']     ?? '',
            'scope'    => $_GET['scope']    ?? '',
            'category' => $_GET['category'] ?? '',
            'provider' => $_GET['provider'] ?? '',
            'from'     => $_GET['from']     ?? '',
            'to'       => $_GET['to']       ?? '',
            'q'        => $_GET['q']        ?? '',
        ];
        // Ignore malformed dates in filters (don't break the query).
        foreach (['from', 'to'] as $d) {
            if ($filters[$d] !== '' && !$this->isValidDate($filters[$d])) {
                $filters[$d] = '';
            }
        }

        // One "Period" choice sets the dates (Custom keeps the trader's own).
        $period = (string) ($_GET['period'] ?? '');
        if (!isset(self::PERIODS[$period])) {
            $period = ($filters['from'] !== '' || $filters['to'] !== '') ? 'custom' : 'all';
        }
        if ($period !== 'custom') {
            [$filters['from'], $filters['to']] = $this->periodDates($period);
        }

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $result = Transaction::paginate($userId, $filters, $page, 15);
        $totals = Transaction::totals($userId, $filters);

        view_app('transactions/index', [
            'title'      => 'Transactions, BizFlow',
            'result'     => $result,
            'totals'     => $totals,
            'filters'    => $filters,
            'period'     => $period,
            'periods'    => self::PERIODS,
            'hasFilters' => $period !== 'all' || $this->hasActiveFilters(array_diff_key($filters, ['from' => 1, 'to' => 1])),
            'categories' => Transaction::OPERATIONS,
            'providers'  => Transaction::PROVIDERS,
        ]);
    }

    /** Periods offered on the Transactions page (key => label). */
    private const PERIODS = [
        'all'        => 'All time',
        'this-month' => 'This month',
        'last-month' => 'Last month',
        'last-3'     => 'Last 3 months',
        'this-year'  => 'This year',
        'custom'     => 'Custom dates…',
    ];

    /** [from, to] dates for a period ('' = no limit). */
    private function periodDates(string $period): array
    {
        switch ($period) {
            case 'this-month': return [date('Y-m-01'), date('Y-m-t')];
            case 'last-month': return [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))];
            case 'last-3':     return [date('Y-m-01', strtotime('first day of -2 months')), date('Y-m-t')];
            case 'this-year':  return [date('Y-01-01'), date('Y-12-31')];
            default:           return ['', ''];
        }
    }

    /* ------------------------------ Create ------------------------------ */

    public function create(): void
    {
        require_auth();
        clear_old();
        view_app('transactions/form', [
            'title'     => 'Add transaction, BizFlow',
            'mode'      => 'create',
            'action'    => url('transactions'),
            'txn'       => $this->blank(),
            'errors'    => [],
        ] + $this->formOptions());
    }

    public function store(): void
    {
        require_auth();
        require_csrf('transactions/create');
        $userId = (int) Auth::id();

        [$v, $data] = $this->validate($_POST);
        if ($v->fails()) {
            set_old($_POST);
            view_app('transactions/form', [
                'title'     => 'Add transaction, BizFlow',
                'mode'      => 'create',
                'action'    => url('transactions'),
                'txn'       => $this->blank(),
                'errors'    => $v->errors(),
            ] + $this->formOptions(), 422);
            return;
        }

        Transaction::create($userId, $data);
        clear_old();
        flash('success', 'Transaction recorded.');
        redirect('transactions');
    }

    /* ------------------------------- Edit ------------------------------- */

    public function edit(array $params): void
    {
        require_auth();
        $userId = (int) Auth::id();
        $txn = Transaction::find((int) $params['id'], $userId);
        if ($txn === null) {
            $this->notFound();
            return;
        }
        clear_old();
        view_app('transactions/form', [
            'title'  => 'Edit transaction, BizFlow',
            'mode'   => 'edit',
            'action' => url('transactions/' . $txn['id'] . '/update'),
            'txn'    => $txn,
            'errors' => [],
        ] + $this->formOptions($txn['category']));
    }

    public function update(array $params): void
    {
        require_auth();
        $userId = (int) Auth::id();
        $id = (int) $params['id'];
        require_csrf('transactions/' . $id . '/edit');

        $txn = Transaction::find($id, $userId);
        if ($txn === null) {
            $this->notFound();
            return;
        }

        [$v, $data] = $this->validate($_POST);
        if ($v->fails()) {
            set_old($_POST);
            view_app('transactions/form', [
                'title'  => 'Edit transaction, BizFlow',
                'mode'   => 'edit',
                'action' => url('transactions/' . $id . '/update'),
                'txn'    => $txn,
                'errors' => $v->errors(),
            ] + $this->formOptions($txn['category']), 422);
            return;
        }

        // Keep the fee a statement proved (MoMo's printed fee, Airtel's fee inside
        // the debit) unless the edit changes what the fee depends on.
        $oldKind = $txn['charge_kind'] ?? \App\MobileMoneyCharges::kindForOperation($txn['category']);
        if (abs((float) $txn['amount'] - (float) $data['amount']) < 0.005
            && $txn['category'] === $data['category']
            && (string) ($txn['provider'] ?? '') === (string) ($data['provider'] ?? '')
            && $oldKind === $data['charge_kind']) {
            $data['fee'] = (float) $txn['fee'];
            $data['levy'] = (float) ($txn['levy'] ?? 0);
            $data['charge_kind'] = $txn['charge_kind'];
            $data['source_fee'] = (float) ($txn['source_fee'] ?? 0);
        }

        Transaction::update($id, $userId, $data);
        clear_old();
        flash('success', 'Transaction updated.');
        redirect('transactions');
    }

    /* ------------------------------ Delete ------------------------------ */

    public function destroy(array $params): void
    {
        require_auth();
        $userId = (int) Auth::id();
        $id = (int) $params['id'];
        require_csrf('transactions');

        $deleted = Transaction::delete($id, $userId);
        flash($deleted ? 'success' : 'error', $deleted ? 'Transaction deleted.' : 'Transaction not found.');
        redirect('transactions');
    }

    /* ------------------ PDF statement import (browser-parsed) ----------- */

    /** GET /transactions/import, the old upload address (forwards to the photos screen). */
    public function importForm(): void
    {
        // Older address: the upload choice now lives in the "Add transaction" menu.
        require_auth();
        redirect('transactions/upload-photos');
    }

    /** GET /transactions/upload-photos, pictures only (read on the phone, then reviewed). */
    public function uploadPhotos(): void
    {
        require_auth();
        view_app('transactions/import', [
            'title' => 'Upload photos, BizFlow',
            'mode'  => 'photo',
        ] + $this->formOptions());
    }

    /** GET /transactions/upload-pdf, PDF statements only (imported straight away). */
    public function uploadPdf(): void
    {
        require_auth();
        view_app('transactions/import', [
            'title'  => 'Upload PDF statement, BizFlow',
            'mode'   => 'pdf',
            'checks' => StatementCheck::recent((int) Auth::id(), 5),
        ] + $this->formOptions());
    }

    /**
     * POST /transactions/import, save the rows the browser parsed from an
     * uploaded PDF statement (via pdf.js) and the user reviewed. The provider
     * charge for each row is calculated automatically, same as manual entry.
     */
    public function importSave(): void
    {
        require_auth();
        // Go back to the screen the rows came from if anything is wrong.
        $back = ($_POST['source'] ?? '') === 'pdf' ? 'transactions/upload-pdf' : 'transactions/upload-photos';
        require_csrf($back);
        $userId = (int) Auth::id();

        $rows = $_POST['rows'] ?? [];
        if (!is_array($rows) || $rows === []) {
            flash('error', 'There was nothing to import.');
            redirect($back);
        }

        $saved = 0;
        $skipped = 0;
        $repeats = 0;
        $personal = 0;   // saved as Personal (kept out of business figures)
        $movement = 0.0; // money in - money out - fees, over the rows BizFlow holds
        foreach ($rows as $row) {
            if (!is_array($row) || empty($row['include'])) {
                continue; // row unchecked
            }
            [$v, $data] = $this->validate($row, true);
            if ($v->fails()) {
                $skipped++;
                continue;
            }
            // The row as BizFlow's Statement counts it: money in adds, money out
            // and the fee take away. Checking this against the statement's own
            // balance also catches a row saved the wrong way round.
            $movement += ($data['type'] === 'income' ? $data['amount'] : -$data['amount']) - $data['fee'];
            // The same screenshot or statement uploaded again: never count it twice.
            $oldNote = is_scalar($row['match_note'] ?? null) ? (string) $row['match_note'] : '';
            if (Transaction::alreadyRecorded($userId, $data, $oldNote)) {
                $repeats++;
                continue;
            }
            Transaction::create($userId, $data);
            $saved++;
            if ($data['scope'] === 'personal') {
                $personal++;
            }
        }
        $plural = static fn (int $n, string $one, string $many): string => $n . ' ' . ($n === 1 ? $one : $many);
        $check = $this->statementCheck($userId, $_POST['statement'] ?? null, $saved + $repeats, $movement);

        if ($saved === 0 && $repeats > 0 && $skipped === 0) {
            flash('success', 'Nothing new to add: ' . ($repeats === 1 ? 'this transaction is' : "all {$repeats} transactions are")
                . ' already recorded in BizFlow.' . $check);
            redirect('reports/statement?period=all');
        }
        if ($saved === 0) {
            flash('error', 'No valid transactions were imported. Please check the rows and try again.'
                . ($repeats > 0 ? ' ' . $plural($repeats, 'was', 'were') . ' already recorded.' : ''));
            redirect($back);
        }

        $msg = 'Imported ' . $plural($saved, 'transaction', 'transactions') . ', charges added automatically.';
        if ($repeats > 0) {
            $msg .= ' ' . $plural($repeats, 'was already recorded and was', 'were already recorded and were') . ' skipped.';
        }
        if ($skipped > 0) {
            $msg .= ' ' . $plural($skipped, 'row was', 'rows were') . ' skipped because of a problem.';
        }
        if ($personal > 0) {
            // Personal rows are not on the business Statement: show them in the list instead.
            flash('success', $msg . ' ' . ($personal === $saved ? 'They were' : $plural($personal, 'was', 'were'))
                . ' saved as Personal, so they are kept out of your business figures. Change any of them with Edit.' . $check);
            redirect('transactions?scope=personal');
        }
        flash('success', $msg . $check);
        redirect('reports/statement?period=all');
    }

    /**
     * Check BizFlow's figures against the statement's own balances and save the
     * result: opening balance + what BizFlow recorded should give the closing
     * balance the statement prints. Returns a sentence for the import message,
     * or '' when the statement prints no balances (older Airtel layout, photos).
     */
    private function statementCheck(int $userId, mixed $stmt, int $rows, float $movement): string
    {
        if (!is_array($stmt) || $rows === 0) {
            return '';
        }
        // Plain text values only (a list sent instead counts as missing).
        $get = static fn (string $k): string => is_scalar($stmt[$k] ?? null) ? trim((string) $stmt[$k]) : '';
        $num = static fn (string $v): ?float => is_numeric($n = str_replace(',', '', $v)) ? (float) $n : null;
        $opening = $num($get('opening'));
        $closing = $num($get('closing'));
        $provider = $get('provider');
        if ($opening === null || $closing === null || !in_array($provider, Transaction::PROVIDERS, true)) {
            return '';
        }
        $period = mb_substr($get('period'), 0, 60);
        $c = StatementCheck::record($userId, $provider, $period, $rows, $opening, $closing, $movement);
        $network = str_replace(' Money', '', $provider);
        if ($c['matches']) {
            return " Checked against the {$network} statement: its closing balance of " . money($c['statement_closing'])
                . ' matches BizFlow ✓';
        }
        return " Please check: the {$network} statement closes at " . money($c['statement_closing'])
            . ', but the rows in BizFlow give ' . money($c['bizflow_closing'])
            . ' (a difference of ' . money(abs($c['statement_closing'] - $c['bizflow_closing'])) . '). Look for rows marked "check" or missing rows.';
    }

    /* ------------------- Offline entry (sync from phone) ---------------- */

    /**
     * GET /api/csrf, a fresh form token for the phone's offline queue (the
     * token inside a page saved for offline use may be out of date).
     */
    public function csrfToken(): void
    {
        if (!Auth::check() || current_user() === null) {
            json(['error' => 'signed_out'], 401);
        }
        header('Cache-Control: no-store');
        json(['token' => csrf_token(), 'user_id' => (int) Auth::id()]);
    }

    /**
     * POST /transactions/sync, save one transaction entered on the phone
     * (online or offline). Uses the same validation and automatic charges as
     * the normal form. `client_ref` is an id made on the phone, so a retry on
     * a weak connection never saves the same transaction twice.
     */
    public function sync(): void
    {
        if (!Auth::check() || current_user() === null) {
            json(['error' => 'signed_out'], 401);
        }
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            json(['error' => 'csrf'], 403);
        }
        $userId = (int) Auth::id();

        // The queue on the phone belongs to one account; never save it into another.
        if ((int) ($_POST['user_id'] ?? 0) !== $userId) {
            json(['error' => 'wrong_user'], 409);
        }

        $ref = (string) ($_POST['client_ref'] ?? '');
        if (!preg_match('/^[A-Za-z0-9-]{8,40}$/', $ref)) {
            json(['error' => 'invalid', 'errors' => ['client_ref' => 'Missing entry id.']], 422);
        }

        $existing = Transaction::findByClientRef($userId, $ref);
        if ($existing !== null) {
            json(['ok' => true, 'id' => (int) $existing['id'], 'duplicate' => true]);
        }

        [$v, $data] = $this->validate($_POST);
        if ($v->fails()) {
            json(['error' => 'invalid', 'errors' => $v->errors()], 422);
        }
        $data['client_ref'] = $ref;

        try {
            $id = Transaction::create($userId, $data);
        } catch (\PDOException $ex) {
            // Two retries arrived at once: the unique key kept only one.
            $existing = Transaction::findByClientRef($userId, $ref);
            if ($existing === null) {
                throw $ex;
            }
            json(['ok' => true, 'id' => (int) $existing['id'], 'duplicate' => true]);
        }

        // A normal online save from the form shows the usual message on the next page.
        if (($_POST['direct'] ?? '') === '1') {
            clear_old();
            flash('success', 'Transaction recorded.');
        }
        json(['ok' => true, 'id' => $id]);
    }

    /* ----------------------------- Helpers ------------------------------ */

    /**
     * Validate & normalise a transaction. The income/expense direction and the
     * provider charge are DERIVED here (never entered by hand):
     *   - direction from (is_agent, operation)
     *   - charge = the exact provider fee: manual entries derive it from the
     *     operation (Withdraw -> withdrawal fee, Deposit -> free); imports pass
     *     a per-row kind so free items (airtime, merchant/bill payments) stay K0
     * $import: the row comes from a statement import, so its fee_basis is used.
     * @return array{0:Validator,1:array}
     */
    private function validate(array $input, bool $import = false): array
    {
        $v = new Validator($input);
        $v->required('category', 'Operation')->in('category', Transaction::OPERATIONS, 'operation');
        $v->required('amount', 'Amount')->numeric('amount', 0, 99999999.99, 'Amount');
        $v->required('provider', 'The network (Airtel or MTN)')->max('provider', 40, 'Provider');
        $v->max('reference', 80, 'Reference');
        $v->max('note', 255, 'Note');
        $v->required('occurred_on', 'Date')->date('occurred_on', 'Y-m-d', true, 'date');

        if ($v->value('provider') !== '') {
            $v->in('provider', Transaction::PROVIDERS, 'provider');
        }

        // Business or personal. Missing (e.g. PDF import rows) means business.
        if ($v->value('scope') !== '') {
            $v->in('scope', Transaction::SCOPES, 'kind of money (business, owner, transfer or personal)');
        }
        $scope = in_array($v->value('scope'), Transaction::SCOPES, true) ? $v->value('scope') : 'business';

        $operation = $v->value('category');
        $isAgent   = !empty($input['is_agent']);
        $amount    = round((float) str_replace(',', '', $v->value('amount')), 2);
        $provider  = $v->value('provider');

        // Direction: agent line flips the meaning of withdraw/deposit.
        $type = in_array($operation, Transaction::OPERATIONS, true)
            ? \App\MobileMoneyCharges::direction($isAgent, $operation)
            : 'expense';

        // Charge = exactly what the provider charged. The kind of charge comes
        // from the form's "Sent to" / "Paid for" choice or the importer (e.g. a
        // bank transfer, a shop payment, free airtime); anything not allowed for
        // the operation or network falls back to the operation's default
        // (Withdraw -> cash-out fee, Send -> same-network send, else free).
        $kind = \App\MobileMoneyCharges::resolveKind($operation, isset($input['kind']) ? (string) $input['kind'] : null, $provider);
        // On an agent till, deposits and cash-outs are the agent serving a
        // customer: the customer pays the network's fee, not the agent.
        if ($isAgent && ($operation === 'Deposit' || $operation === 'Withdraw')) {
            $kind = 'none';
        }
        ['fee' => $fee, 'levy' => $levy] = \App\MobileMoneyCharges::parts($provider, $kind, $amount);

        // source_fee = the fee the statement itself printed (MoMo shows a fee/tax
        // column; Airtel and manual entries show none, so it stays 0). We keep it
        // verbatim to reconcile against the expected fee above.
        $sourceFee = isset($input['source_fee'])
            ? round((float) str_replace(',', '', (string) $input['source_fee']), 2)
            : 0.0;
        if ($sourceFee < 0) {
            $sourceFee = 0.0;
        }

        // Data-quality flag from the importer (never guess silently).
        $dataFlag = in_array(($input['data_flag'] ?? ''), Transaction::DATA_FLAGS, true)
            ? $input['data_flag']
            : null;

        // Imports only: use the fee the statement itself proves, never add it twice.
        //   printed  - MoMo prints the fee (and tax) in its own column, next to an
        //              amount that excludes it: the printed fee IS the charge.
        //   included - Airtel's current statement debits amount + charge as one
        //              figure: split it so amount + fee = the debit.
        // Anything else (manual entries, older Airtel statements, photos) keeps
        // the tariff fee worked out above.
        $basis = $import ? (string) ($input['fee_basis'] ?? '') : '';
        if ($basis === 'printed') {
            // MoMo's Tax column is the levy part of the printed fee.
            $fee = $sourceFee;
            $levy = min($fee, max(0.0, round((float) str_replace(',', '', (string) ($input['source_levy'] ?? '0')), 2)));
        } elseif ($basis === 'included') {
            $split = \App\MobileMoneyCharges::splitIncluded($provider, $kind, $amount);
            if ($split !== null) {
                [$amount, $fee, $levy] = $split;
            } else {
                // No tariff band explains the debit: keep it whole, flag it.
                $fee = 0.00;
                $levy = 0.00;
                $dataFlag = $dataFlag ?? 'fee_unknown';
            }
        }

        $data = [
            'type'        => $type,
            'category'    => $operation,
            'is_agent'    => $isAgent ? 1 : 0,
            'scope'       => $scope,
            'amount'      => $amount,
            'fee'         => $fee,
            'levy'        => $levy,
            'charge_kind' => $kind,
            'source_fee'  => $sourceFee,
            'provider'    => $provider,
            'reference'   => $v->value('reference'),
            'note'        => $v->value('note'),
            'data_flag'   => $dataFlag,
            'occurred_on' => $v->value('occurred_on'),
        ];

        return [$v, $data];
    }

    /**
     * Choices for the transaction form (MobileMoneyCharges::MANUAL_OPERATIONS).
     * When editing a transaction of another known type, that type is offered
     * too, so saving never changes it.
     */
    private function formOptions(?string $currentOperation = null): array
    {
        $operations = \App\MobileMoneyCharges::MANUAL_OPERATIONS;
        if ($currentOperation !== null
            && in_array($currentOperation, Transaction::OPERATIONS, true)
            && !in_array($currentOperation, $operations, true)) {
            $operations[] = $currentOperation;
        }
        return [
            'operations'  => $operations,
            'providers'   => Transaction::PROVIDERS,
            'chargesJson' => \App\MobileMoneyCharges::toJson(),
        ];
    }

    private function blank(): array
    {
        return [
            'id' => null, 'category' => 'Deposit', 'is_agent' => 0, 'scope' => 'business', 'amount' => '',
            'provider' => '', 'reference' => '', 'note' => '', 'occurred_on' => date('Y-m-d'),
        ];
    }

    private function hasActiveFilters(array $f): bool
    {
        foreach ($f as $v) {
            if (trim((string) $v) !== '') {
                return true;
            }
        }
        return false;
    }

    private function isValidDate(string $val): bool
    {
        $dt = \DateTime::createFromFormat('Y-m-d', $val);
        return $dt && $dt->format('Y-m-d') === $val;
    }

    private function notFound(): void
    {
        view_app('errors/404-app', ['title' => 'Not found, BizFlow'], 404);
    }
}
