<?php
$stats = $dashboard['stats'];
$o = $dashboard['overview'] + [
    'new_this_month' => 0, 'signed_in_30d' => 0, 'never_signed_in' => 0, 'no_verified_contact' => 0,
    'no_terms_record' => 0, 'records_30d' => 0, 'recording_users_30d' => 0, 'statement_checks_30d' => 0,
    'statement_mismatches_30d' => 0, 'trader_failed_logins_24h' => 0, 'admin_failed_logins_24h' => 0,
];
$system = $dashboard['system'];
$backup = $system['backup'];
$backupOld = $backup['days'] === null || $backup['days'] > 7;

// Things an administrator should look at, most urgent first.
$alerts = [];
$incidents = $dashboard['incidents'] ?? ['open_incidents' => 0, 'overdue' => 0, 'traders_waiting' => 0];
if ($incidents['overdue'] > 0) {
    $alerts[] = ['url' => 'admin/incidents', 'text' => $incidents['overdue'] . ' security incident(s) found more than ' . \App\Models\AdminData::COMMISSIONER_HOURS . ' hours ago have no record of telling the Data Protection Commissioner.'];
}
if ($incidents['traders_waiting'] > 0) {
    $alerts[] = ['url' => 'admin/incidents', 'text' => $incidents['traders_waiting'] . ' security incident(s) have affected traders who have not been told yet.'];
}
if ($incidents['open_incidents'] > 0 && $incidents['overdue'] === 0 && $incidents['traders_waiting'] === 0) {
    $alerts[] = ['url' => 'admin/incidents', 'text' => $incidents['open_incidents'] . ' security incident(s) are still open.'];
}
if ($stats['pending_recovery'] > 0) {
    $alerts[] = ['url' => 'admin/recovery', 'text' => $stats['pending_recovery'] . ' account recovery request(s) are waiting for a reply.'];
}
if ($o['admin_failed_logins_24h'] >= 3) {
    $alerts[] = ['url' => 'admin/audit?group=sign_in', 'text' => $o['admin_failed_logins_24h'] . ' failed administrator sign-in(s) in the last 24 hours. Check the audit log.'];
}
if ($o['trader_failed_logins_24h'] >= 10) {
    $alerts[] = ['url' => null, 'text' => $o['trader_failed_logins_24h'] . ' failed trader sign-ins in the last 24 hours. This can mean someone is guessing passwords.'];
}
if ($system['email'] !== 'configured' && $system['sms'] !== 'configured') {
    $alerts[] = ['url' => null, 'text' => 'Neither email nor SMS is set up, so no reset codes can be sent.'];
}
if ($backupOld) {
    $alerts[] = ['url' => null, 'text' => $backup['days'] === null
        ? 'No database backup has been made yet. Run php bin/backup-db.php.'
        : 'The last database backup is ' . $backup['days'] . ' days old. Run php bin/backup-db.php.'];
}
if ($o['no_verified_contact'] > 0) {
    $alerts[] = ['url' => 'admin/users?contact=none', 'text' => $o['no_verified_contact'] . ' trader(s) have no verified email or phone, so they cannot get a reset code.'];
}
if ($stats['suspended_users'] > 0) {
    $alerts[] = ['url' => 'admin/users?status=suspended', 'text' => $stats['suspended_users'] . ' trader account(s) are suspended.'];
}
?>
<div class="admin-page">
  <div class="admin-page__heading">
    <h1>Dashboard</h1>
    <a class="btn btn--primary" href="<?= e(url('admin/users')) ?>">Manage traders</a>
  </div>

  <section class="admin-panel admin-alerts<?= $alerts ? '' : ' admin-alerts--clear' ?>" aria-labelledby="alerts-heading">
    <h2 id="alerts-heading"><?= $alerts ? 'Needs attention' : 'All clear' ?></h2>
    <?php if (!$alerts): ?>
      <p>Nothing needs attention right now.</p>
    <?php else: ?>
      <ul><?php foreach ($alerts as $alert): ?>
        <li><?php if ($alert['url']): ?><a href="<?= e(url($alert['url'])) ?>"><?= e($alert['text']) ?></a><?php else: ?><?= e($alert['text']) ?><?php endif; ?></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>
  </section>

  <section aria-labelledby="accounts-heading">
    <h2 id="accounts-heading" class="admin-group-title">Trader accounts</h2>
    <div class="admin-stat-grid">
      <?php foreach ([
        ['Registered', $stats['total_users'], 'admin/users', $o['new_this_month'] . ' new this month'],
        ['Active', $stats['active_users'], 'admin/users?status=active', ''],
        ['Suspended', $stats['suspended_users'], 'admin/users?status=suspended', ''],
        ['Deactivated', $stats['deactivated_users'], 'admin/users?status=deactivated', ''],
      ] as [$label, $value, $link, $note]): ?>
        <a class="admin-panel admin-stat" href="<?= e(url($link)) ?>"><span><?= e($label) ?></span><strong><?= (int) $value ?></strong><?php if ($note !== ''): ?><small><?= e($note) ?></small><?php endif; ?></a>
      <?php endforeach; ?>
    </div>
  </section>

  <section aria-labelledby="usage-heading">
    <h2 id="usage-heading" class="admin-group-title">Last 30 days</h2>
    <div class="admin-stat-grid">
      <?php foreach ([
        ['Signed in', $o['signed_in_30d'], $o['never_signed_in'] . ' never signed in'],
        ['Recording money', $o['recording_users_30d'], ''],
        ['Records added', $o['records_30d'], ''],
        ['Statement checks', $o['statement_checks_30d'], $o['statement_mismatches_30d'] . ' did not match'],
      ] as [$label, $value, $note]): ?>
        <article class="admin-panel admin-stat"><span><?= e($label) ?></span><strong><?= (int) $value ?></strong><?php if ($note !== ''): ?><small><?= e($note) ?></small><?php endif; ?></article>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="admin-panel admin-system" aria-labelledby="system-heading">
    <h2 id="system-heading">System status</h2>
    <ul>
      <li><span class="admin-status-dot"></span> Admin data connection: <strong><?= e($system['database']) ?></strong></li>
      <li><span class="admin-status-dot<?= $system['email'] === 'configured' ? '' : ' admin-status-dot--warning' ?>"></span> Email: <strong><?= e($system['email']) ?></strong></li>
      <li><span class="admin-status-dot<?= $system['sms'] === 'configured' ? '' : ' admin-status-dot--warning' ?>"></span> SMS: <strong><?= e($system['sms']) ?></strong></li>
      <li><span class="admin-status-dot"></span> Admin two-step sign-in: <strong><?= e($system['multi_factor_authentication']) ?></strong></li>
      <li><span class="admin-status-dot<?= $backupOld ? ' admin-status-dot--warning' : '' ?>"></span> Last backup: <strong><?= $backup['at'] === null ? 'none yet' : e(date('M j, Y H:i', strtotime($backup['at']))) ?></strong></li>
      <li><span class="admin-status-dot<?= $o['admin_failed_logins_24h'] >= 3 ? ' admin-status-dot--warning' : '' ?>"></span> Failed admin sign-ins (24 h): <strong><?= (int) $o['admin_failed_logins_24h'] ?></strong></li>
    </ul>
  </section>

  <div class="admin-columns">
    <section class="admin-panel">
      <div class="admin-section-heading"><h2>Recent registrations</h2><a href="<?= e(url('admin/users')) ?>">All traders</a></div>
      <?php if (!$dashboard['registrations']): ?><p class="admin-empty">No registrations yet.</p><?php else: ?>
        <div class="admin-table-wrap"><table class="admin-table">
          <thead><tr><th>Account</th><th>Status</th><th>Registered</th></tr></thead>
          <tbody><?php foreach ($dashboard['registrations'] as $user): ?>
            <tr><td><strong><?= e($user['name']) ?></strong><small><?= e($user['email']) ?></small></td><td><span class="admin-badge admin-badge--<?= e($user['account_status']) ?>"><?= e(ucfirst($user['account_status'])) ?></span></td><td><?= e(date('M j, Y', strtotime($user['created_at']))) ?></td></tr>
          <?php endforeach; ?></tbody>
        </table></div>
      <?php endif; ?>
    </section>

    <section class="admin-panel">
      <div class="admin-section-heading"><h2>Recent account activity</h2></div>
      <?php if (!$dashboard['activity']): ?><p class="admin-empty">No account activity yet.</p><?php else: ?>
        <ul class="admin-activity"><?php foreach ($dashboard['activity'] as $activity): ?>
          <li><span class="admin-activity__event"><?= e(ucwords(str_replace('_', ' ', $activity['event_type']))) ?></span><strong><?= e($activity['name']) ?></strong><small><?= e($activity['email']) ?> · <?= e(date('M j, Y H:i', strtotime($activity['activity_at']))) ?></small></li>
        <?php endforeach; ?></ul>
      <?php endif; ?>
    </section>
  </div>
</div>
