<?php
use App\Models\AdminData;

$i = $incident;
$id = (int) $i['id'];
$closed = $i['status'] === 'closed';
$told = $i['traders_notified_at'] !== null;
$statusLabels = ['open' => 'Open', 'contained' => 'Contained', 'closed' => 'Closed'];
$riskLabels = ['high' => 'Yes, likely to harm traders', 'low' => 'Unlikely to harm traders', 'unknown' => 'Not yet known'];
$dataKeys = array_filter(explode(',', (string) $i['data_involved']));
$deadline = strtotime((string) $i['discovered_at']) + AdminData::COMMISSIONER_HOURS * 3600;
// Whole hours left, or whole hours overdue (negative), never rounded up.
$secondsLeft = $deadline - time();
$hoursLeft = $secondsLeft >= 0 ? (int) floor($secondsLeft / 3600) : -(int) floor(-$secondsLeft / 3600);
$waiting = 0;
foreach ($traders as $t) {
    if ($t['notified_at'] === null) {
        $waiting++;
    }
}
$channelLabels = ['email' => 'Email', 'sms' => 'SMS', 'in_app' => 'In BizFlow only'];
$fmt = static fn (?string $v): string => $v === null ? '—' : date('M j, Y H:i', strtotime($v));
?>
<div class="admin-page">
  <div class="admin-page__heading">
    <div>
      <p class="admin-eyebrow"><a href="<?= e(url('admin/incidents')) ?>">Security incidents</a> / #<?= $id ?></p>
      <h1><?= e($i['title']) ?></h1>
      <p><span class="admin-badge admin-badge--incident-<?= e($i['status']) ?>"><?= e($statusLabels[$i['status']] ?? $i['status']) ?></span>
        Found <?= e($fmt($i['discovered_at'])) ?>, recorded <?= e($fmt($i['created_at'])) ?> by <?= e($i['recorded_by_email'] ?? 'unknown') ?><?= $closed ? ', closed ' . e($fmt($i['closed_at'])) : '' ?>.</p>
    </div>
  </div>

  <div class="admin-columns">
    <section class="admin-panel" aria-labelledby="facts-heading">
      <h2 id="facts-heading">What happened</h2>
      <p class="admin-prewrap"><?= e($i['what_happened']) ?></p>
      <dl class="admin-facts">
        <dt>Data involved</dt>
        <dd><?= e(implode('; ', array_map(static fn ($k) => AdminData::INCIDENT_DATA[$k] ?? $k, $dataKeys)) ?: '—') ?></dd>
        <dt>Could it harm traders?</dt>
        <dd><?= e($riskLabels[$i['risk']] ?? $i['risk']) ?></dd>
        <dt>Traders affected</dt>
        <dd><?= (int) $i['affected_count'] ?> (<?= (int) $i['notified_count'] ?> told, <?= (int) $i['seen_count'] ?> have read the notice)</dd>
      </dl>
    </section>

    <section class="admin-panel admin-deadline<?= $i['commissioner_notified_at'] === null && !$closed && $secondsLeft < 0 ? ' admin-deadline--overdue' : '' ?>" aria-labelledby="commissioner-heading">
      <h2 id="commissioner-heading">Data Protection Commissioner</h2>
      <?php if ($i['commissioner_notified_at'] !== null): ?>
        <p>Told on <strong><?= e($fmt($i['commissioner_notified_at'])) ?></strong><?= $i['commissioner_reference'] ? ', reference <strong>' . e($i['commissioner_reference']) . '</strong>' : '' ?>.</p>
      <?php else: ?>
        <p>Not told yet. The Act expects this within <?= AdminData::COMMISSIONER_HOURS ?> hours of finding the breach, so by <strong><?= e(date('M j, Y H:i', $deadline)) ?></strong>
          <?php if (!$closed): ?>(<?= $secondsLeft >= 0 ? e((string) $hoursLeft) . ' hour(s) left' : 'overdue by ' . e((string) -$hoursLeft) . ' hour(s)' ?>)<?php endif; ?>.</p>
      <?php endif; ?>
      <?php if (!$closed && $is_owner): ?>
        <form class="admin-form" method="post" action="<?= e(url('admin/incidents/' . $id . '/commissioner')) ?>">
          <?= csrf_field() ?>
          <div class="field">
            <label class="field__label" for="commissioner-at">When the Commissioner was told</label>
            <input class="field__input" type="datetime-local" id="commissioner-at" name="notified_at" value="<?= e(date('Y-m-d\TH:i', $i['commissioner_notified_at'] !== null ? strtotime((string) $i['commissioner_notified_at']) : time())) ?>" required />
          </div>
          <div class="field">
            <label class="field__label" for="commissioner-ref">Reference or how it was sent (optional)</label>
            <input class="field__input" id="commissioner-ref" name="reference" maxlength="120" value="<?= e((string) $i['commissioner_reference']) ?>" placeholder="For example: email to the ODPC, ref 2026/14" />
          </div>
          <button class="btn btn--secondary" type="submit">Save Commissioner notification</button>
        </form>
      <?php elseif (!$closed): ?>
        <p class="admin-empty">Only the owner administrator records this.</p>
      <?php endif; ?>
    </section>
  </div>

  <section class="admin-panel" aria-labelledby="progress-heading">
    <h2 id="progress-heading">Progress and message to traders</h2>
    <?php if ($closed): ?>
      <dl class="admin-facts">
        <dt>What was done</dt><dd class="admin-prewrap"><?= e((string) ($i['actions_taken'] ?? '—')) ?></dd>
        <dt>Message to traders</dt><dd class="admin-prewrap"><?= e((string) ($i['trader_message'] ?? '—')) ?></dd>
      </dl>
    <?php else: ?>
      <form class="admin-form" method="post" action="<?= e(url('admin/incidents/' . $id . '/update')) ?>">
        <?= csrf_field() ?>
        <div class="field">
          <label class="field__label" for="incident-status">Status</label>
          <select class="field__input" id="incident-status" name="status">
            <option value="open"<?= $i['status'] === 'open' ? ' selected' : '' ?>>Open: still happening or not understood</option>
            <option value="contained"<?= $i['status'] === 'contained' ? ' selected' : '' ?>>Contained: stopped, follow-up still to do</option>
            <?php if ($is_owner): ?><option value="closed">Closed: finished (cannot be changed after)</option><?php endif; ?>
          </select>
        </div>
        <div class="field">
          <label class="field__label" for="incident-actions">What has been done to stop it and prevent it again</label>
          <textarea class="field__input" id="incident-actions" name="actions_taken" rows="4" maxlength="5000"><?= e((string) $i['actions_taken']) ?></textarea>
        </div>
        <div class="field">
          <label class="field__label" for="incident-message">Message to affected traders</label>
          <textarea class="field__input" id="incident-message" name="trader_message" rows="5" maxlength="2000"<?= $told ? ' readonly' : '' ?> placeholder="Say in plain words what happened, what information was involved, what BizFlow has done, and what the trader should do (for example: change your password, watch for calls asking for your PIN)."><?= e((string) $i['trader_message']) ?></textarea>
          <p class="field__hint"><?= $told ? 'Traders have been told, so this message is now fixed. Traders added later get the same message.' : 'Traders see this in BizFlow and by email or SMS. Do not include other traders\' details.' ?></p>
        </div>
        <button class="btn btn--primary" type="submit">Save progress</button>
      </form>
    <?php endif; ?>
  </section>

  <section class="admin-panel" aria-labelledby="traders-heading">
    <div class="admin-section-heading">
      <div><h2 id="traders-heading">Affected traders</h2><p><?= count($traders) ?> listed, <?= $waiting ?> not told yet.</p></div>
    </div>
    <?php if (!$traders): ?>
      <p class="admin-empty">No traders are listed as affected yet.</p>
    <?php else: ?>
      <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Trader</th><th>Verified contact</th><th>Told</th><th>How</th><th>Read in BizFlow</th></tr></thead>
        <tbody><?php foreach ($traders as $t): ?>
          <tr>
            <td><strong><?= e($t['name']) ?></strong><small><?= e($t['email']) ?></small></td>
            <td><?= (int) $t['email_verified'] ? 'Email' : ((int) $t['phone_verified'] ? 'Phone' : 'None') ?></td>
            <td><?= e($fmt($t['notified_at'])) ?></td>
            <td><?= e($t['channel'] === null ? '—' : ($channelLabels[$t['channel']] ?? $t['channel'])) ?></td>
            <td><?= e($fmt($t['seen_at'])) ?></td>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php endif; ?>

    <?php if (!$closed): ?>
      <div class="admin-columns admin-incident-actions">
        <form class="admin-form" method="post" action="<?= e(url('admin/incidents/' . $id . '/traders')) ?>">
          <?= csrf_field() ?>
          <h3>Add affected traders</h3>
          <div class="field">
            <label class="field__label" for="incident-emails">Trader email addresses, one per line</label>
            <textarea class="field__input" id="incident-emails" name="emails" rows="3"></textarea>
          </div>
          <div class="admin-form__row">
            <button class="btn btn--secondary" type="submit">Add these traders</button>
            <button class="btn btn--ghost" type="submit" name="all" value="1">Add every trader</button>
          </div>
        </form>

        <?php if ($is_owner): ?>
          <form class="admin-form" method="post" action="<?= e(url('admin/incidents/' . $id . '/notify')) ?>" onsubmit="return confirm('Send the notice to <?= (int) $waiting ?> trader(s)? This cannot be undone.');">
            <?= csrf_field() ?>
            <h3>Tell the traders</h3>
            <p>Sends the saved message to the <?= $waiting ?> trader(s) not told yet: by email if their email is verified, otherwise by SMS if their phone is verified. Every one of them also sees it in BizFlow when they sign in.</p>
            <?php if (trim((string) $i['trader_message']) === ''): ?>
              <p class="field__error">Write and save the message to traders first.</p>
            <?php else: ?>
              <div class="field">
                <label class="field__label" for="notify-password">Your current password</label>
                <input class="field__input" type="password" id="notify-password" name="current_password" autocomplete="current-password" required />
              </div>
              <div class="field">
                <label class="field__label" for="notify-code">Authenticator code</label>
                <input class="field__input" type="text" id="notify-code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required />
              </div>
              <button class="btn btn--primary" type="submit"<?= $waiting === 0 ? ' disabled' : '' ?>>Tell <?= $waiting ?> trader(s)</button>
            <?php endif; ?>
          </form>
        <?php else: ?>
          <div><h3>Tell the traders</h3><p class="admin-empty">Only the owner administrator sends notices to traders.</p></div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </section>
</div>
