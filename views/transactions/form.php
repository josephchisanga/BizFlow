<?php
/** @var string $mode @var string $action @var array $txn @var array $errors
 *  @var array $operations @var array $providers @var string $chargesJson */
$val = static function (string $key, $default = '') use ($txn) {
    $o = old($key);
    return $o !== '' ? $o : (string) ($txn[$key] ?? $default);
};
$curOp    = $val('category', 'Deposit');
$curProv  = $val('provider');
$oldAgent = old('is_agent');
$curAgent = $oldAgent !== '' ? $oldAgent : (string) ($txn['is_agent'] ?? '0');
$curScope = in_array($val('scope', 'business'), \App\Models\Transaction::SCOPES, true) ? $val('scope', 'business') : 'business';
// Which charge applies ("Sent to" / "Paid for"); older rows have none stored.
$oldKind  = old('kind');
$curKind  = $oldKind !== '' ? $oldKind : (string) ($txn['charge_kind'] ?? '');
$kindOpts = \App\MobileMoneyCharges::KINDS_BY_OPERATION[$curOp] ?? ['none'];
?>
<div class="page-head">
  <div>
    <h1 class="page-head__title"><?= $mode === 'edit' ? 'Edit transaction' : 'Add transaction' ?></h1>
  </div>
  <a class="btn btn--ghost" href="<?= e(url('transactions')) ?>">&larr; Back to list</a>
</div>

<div class="panel form-panel">
  <form method="post" action="<?= e($action) ?>" novalidate<?= $mode === 'create' ? ' data-offline="1"' : '' ?> data-charges='<?= e($chargesJson) ?>' id="txn-form">
    <?= csrf_field() ?>

    <!-- Operation: Deposit, Withdraw, Send or Payment (bills, airtime, shops; no network fee) -->
    <?php $opLabel = static fn (string $op): string => \App\Models\Transaction::label($op, true); ?>
    <div class="field">
      <label class="field__label" for="category">What happened?</label>
      <select class="field__input <?= isset($errors['category']) ? 'field__input--error' : '' ?>" id="category" name="category">
        <?php foreach ($operations as $op): ?>
          <option value="<?= e($op) ?>" <?= $curOp === $op ? 'selected' : '' ?>><?= e($opLabel($op)) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if (isset($errors['category'])): ?><p class="field__error"><?= e($errors['category']) ?></p><?php endif; ?>
    </div>

    <!-- What is this money? Only Business counts as income or spending in profit;
         owner money and own transfers still show on the Statement. -->
    <div class="field">
      <label class="field__label" for="scope">What is this money?</label>
      <select class="field__input" id="scope" name="scope">
        <option value="business" <?= $curScope === 'business' ? 'selected' : '' ?>>Business (sales, stock, business costs)</option>
        <option value="owner" <?= $curScope === 'owner' ? 'selected' : '' ?>>Owner money (my own money put in, or taken out for myself)</option>
        <option value="transfer" <?= $curScope === 'transfer' ? 'selected' : '' ?>>Moving money between my own wallets or bank</option>
        <option value="personal" <?= $curScope === 'personal' ? 'selected' : '' ?>>Personal (for myself or family, not the business)</option>
      </select>
      <p class="field__hint">Only Business money counts in your profit. Owner money and moving between your wallets still show on the Statement.</p>
      <?php if (isset($errors['scope'])): ?><p class="field__error"><?= e($errors['scope']) ?></p><?php endif; ?>
    </div>

    <!-- Agent line? -->
    <div class="field">
      <label class="field__label" for="is_agent">Is this an agent number?</label>
      <select class="field__input" id="is_agent" name="is_agent">
        <option value="0" <?= $curAgent !== '1' ? 'selected' : '' ?>>No</option>
        <option value="1" <?= $curAgent === '1' ? 'selected' : '' ?>>Yes, it is an agent till</option>
      </select>
    </div>

    <div class="form-row">
      <!-- Provider -->
      <div class="field">
        <label class="field__label" for="provider">Which network?</label>
        <select class="field__input <?= isset($errors['provider']) ? 'field__input--error' : '' ?>" id="provider" name="provider">
          <option value="">Choose Airtel or MTN</option>
          <?php foreach ($providers as $p): ?>
            <option value="<?= e($p) ?>" <?= $curProv === $p ? 'selected' : '' ?>><?= e($p) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (isset($errors['provider'])): ?><p class="field__error"><?= e($errors['provider']) ?></p><?php endif; ?>
      </div>

      <!-- Amount -->
      <div class="field">
        <label class="field__label" for="amount">How much? (Kwacha)</label>
        <input class="field__input <?= isset($errors['amount']) ? 'field__input--error' : '' ?>"
               type="number" step="0.01" min="0.01" inputmode="decimal"
               id="amount" name="amount" value="<?= e($val('amount')) ?>" required />
        <?php if (isset($errors['amount'])): ?><p class="field__error"><?= e($errors['amount']) ?></p><?php endif; ?>
      </div>
    </div>

    <!-- Sent to / Paid for: sets which fee applies. Shown for Send and Payment;
         the options are filtered to what the chosen network charges for. -->
    <div class="field" id="kind-field"<?= count($kindOpts) > 1 ? '' : ' hidden' ?>>
      <label class="field__label" for="kind" id="kind-label"><?= $curOp === 'Payment' ? 'Paid for' : 'Sent to' ?></label>
      <select class="field__input" id="kind" name="kind" data-current="<?= e($curKind) ?>">
        <?php foreach ($kindOpts as $k): ?>
          <option value="<?= e($k) ?>" <?= $curKind === $k ? 'selected' : '' ?>><?= e(\App\MobileMoneyCharges::KIND_LABELS[$k] ?? $k) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- Auto-derived: income/expense + provider charge -->
    <div class="charge-box" id="charge-box">
      <span class="charge-box__label">This counts as</span>
      <span class="charge-box__value" id="direction-value">Income</span>
      <span class="charge-box__label" style="margin-top:.3rem">Network fee</span>
      <span class="charge-box__value" id="charge-value">K 0.00</span>
      <span class="charge-box__hint" id="levy-note" hidden></span>
    </div>

    <div class="form-row">
      <!-- Date -->
      <div class="field">
        <label class="field__label" for="occurred_on_btn">Date</label>
        <?php $dfName = 'occurred_on'; $dfValue = $val('occurred_on', date('Y-m-d')); $dfId = 'occurred_on_btn';
              $dfMonth = false; $dfSubmit = false; $dfError = isset($errors['occurred_on']); $dfLabel = '';
              include BASE_DIR . '/views/partials/date-field.php'; ?>
        <?php if (isset($errors['occurred_on'])): ?><p class="field__error"><?= e($errors['occurred_on']) ?></p><?php endif; ?>
      </div>

      <!-- Reference -->
      <div class="field">
        <label class="field__label" for="reference">Reference <span class="field__optional">(optional)</span></label>
        <input class="field__input <?= isset($errors['reference']) ? 'field__input--error' : '' ?>"
               type="text" id="reference" name="reference" maxlength="80"
               value="<?= e($val('reference')) ?>" placeholder="e.g. transaction ID" />
        <?php if (isset($errors['reference'])): ?><p class="field__error"><?= e($errors['reference']) ?></p><?php endif; ?>
      </div>
    </div>

    <!-- Note -->
    <div class="field">
      <label class="field__label" for="note">Note <span class="field__optional">(optional)</span></label>
      <input class="field__input <?= isset($errors['note']) ? 'field__input--error' : '' ?>"
             type="text" id="note" name="note" maxlength="255"
             value="<?= e($val('note')) ?>" placeholder="Who / what it was for" />
      <?php if (isset($errors['note'])): ?><p class="field__error"><?= e($errors['note']) ?></p><?php endif; ?>
    </div>

    <div class="form-actions">
      <button class="btn btn--primary" type="submit"><?= $mode === 'edit' ? 'Save changes' : 'Add transaction' ?></button>
      <a class="btn btn--ghost" href="<?= e(url('transactions')) ?>">Cancel</a>
    </div>
  </form>
  <?php if ($mode === 'edit'): ?>
    <!-- Delete lives here too, so it can be reached from the phone list. -->
    <form class="form-delete" method="post" action="<?= e(url('transactions/' . $txn['id'] . '/delete')) ?>"
          onsubmit="return confirm('Delete this transaction? This cannot be undone.');">
      <?= csrf_field() ?>
      <button class="btn btn--danger-ghost" type="submit">Delete this transaction</button>
    </form>
  <?php endif; ?>
</div>

<script src="<?= e(asset('assets/js/txn-form.js')) ?>"></script>
<script src="<?= e(asset('assets/js/date-picker.js')) ?>"></script>
