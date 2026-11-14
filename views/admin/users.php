<?php
$query = static fn (array $extra = []): string => url('admin/users') . '?' . http_build_query(array_filter([
    'q' => $search, 'status' => $status, 'contact' => $contact,
] + $extra, static fn ($v) => $v !== '' && $v !== null));
?>
<div class="admin-page">
  <div class="admin-page__heading"><h1>Traders</h1></div>
  <section class="admin-panel">
    <form class="admin-filters" method="get" action="<?= e(url('admin/users')) ?>">
      <label class="sr-only" for="user-search">Search accounts</label>
      <input class="field__input" type="search" id="user-search" name="q" value="<?= e($search) ?>" placeholder="Search name or email" />
      <label class="sr-only" for="user-status">Filter by status</label>
      <select class="field__input" id="user-status" name="status">
        <option value="">All statuses</option>
        <?php foreach (['active', 'suspended', 'deactivated'] as $option): ?>
          <option value="<?= e($option) ?>"<?= $status === $option ? ' selected' : '' ?>><?= e(ucfirst($option)) ?></option>
        <?php endforeach; ?>
      </select>
      <label class="sr-only" for="user-contact">Filter by follow-up</label>
      <select class="field__input" id="user-contact" name="contact">
        <option value="">Everyone</option>
        <option value="none"<?= $contact === 'none' ? ' selected' : '' ?>>No verified contact</option>
        <option value="never"<?= $contact === 'never' ? ' selected' : '' ?>>Never signed in</option>
      </select>
      <button class="btn btn--primary" type="submit">Apply filters</button>
    </form>
    <p class="admin-results"><?= (int) $count ?> account(s)</p>
    <?php if (!$users): ?><p class="admin-empty">No accounts match your search.</p><?php else: ?>
      <div class="admin-table-wrap"><table class="admin-table admin-users-table">
        <thead><tr><th>Account</th><th>Registered</th><th>Last sign-in</th><th>Verified contact</th><th>Terms</th><th>Status</th><th>Account actions</th></tr></thead>
        <tbody><?php foreach ($users as $user):
          $hasEmail = (int) $user['email_verified'] === 1;
          $hasPhone = (int) $user['phone_verified'] === 1;
          $verified = $hasEmail && $hasPhone ? 'Email and phone' : ($hasEmail ? 'Email' : ($hasPhone ? 'Phone' : 'None'));
        ?>
          <tr>
            <td><strong><?= e($user['name']) ?></strong><small><?= e($user['email']) ?></small></td>
            <td><?= e(date('M j, Y', strtotime($user['created_at']))) ?></td>
            <td><?= $user['last_login_at'] ? e(date('M j, Y H:i', strtotime($user['last_login_at']))) : 'Never' ?></td>
            <td><span class="admin-badge admin-badge--<?= $verified === 'None' ? 'suspended' : 'active' ?>"><?= e($verified) ?></span></td>
            <td><?php if ($user['terms_accepted_at']): ?><?= e((string) $user['terms_version']) ?><small><?= e(date('M j, Y', strtotime($user['terms_accepted_at']))) ?></small><?php else: ?><small>Not recorded</small><?php endif; ?></td>
            <td><span class="admin-badge admin-badge--<?= e($user['account_status']) ?>"><?= e(ucfirst($user['account_status'])) ?></span></td>
            <td><div class="admin-actions">
              <form method="post" action="<?= e(url('admin/users/' . (int) $user['id'] . '/status')) ?>" onsubmit="var s=this.status.value; return s==='active' || confirm(s==='suspended' ? 'Suspend this account? The trader is signed out and cannot sign in until you reactivate it.' : 'Deactivate this account? The trader cannot sign in. Their records are kept.');">
                <?= csrf_field() ?>
                <label class="sr-only" for="status-<?= (int) $user['id'] ?>">Set status for <?= e($user['name']) ?></label>
                <select class="field__input" id="status-<?= (int) $user['id'] ?>" name="status">
                  <?php foreach (['active', 'suspended', 'deactivated'] as $option): ?>
                    <option value="<?= e($option) ?>"<?= $user['account_status'] === $option ? ' selected' : '' ?>><?= e(ucfirst($option)) ?></option>
                  <?php endforeach; ?>
                </select>
                <button class="btn btn--secondary btn--sm" type="submit">Save</button>
              </form>
              <form method="post" action="<?= e(url('admin/users/' . (int) $user['id'] . '/reset-password')) ?>">
                <?= csrf_field() ?>
                <?php if ($verified === 'None'): ?>
                  <button class="btn btn--secondary btn--sm" type="submit" disabled title="No verified email or phone to send a code to">Send reset code</button>
                <?php else: ?>
                  <button class="btn btn--secondary btn--sm" type="submit">Send reset code</button>
                <?php endif; ?>
              </form>
            </div></td>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <?php if ($pages > 1): ?>
        <nav class="admin-pagination" aria-label="Trader pages">
          <?php for ($p = 1; $p <= $pages; $p++): ?>
            <a class="<?= $p === $page ? 'is-current' : '' ?>" href="<?= e($query(['page' => $p])) ?>"<?= $p === $page ? ' aria-current="page"' : '' ?>><?= $p ?></a>
          <?php endfor; ?>
        </nav>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</div>
