<div class="admin-page">
  <div class="admin-page__heading"><h1>Recovery requests</h1></div>
  <section class="admin-panel">
    <div class="admin-tabs">
      <a class="<?= $status === 'pending' ? 'is-current' : '' ?>" href="<?= e(url('admin/recovery') . '?status=pending') ?>">Pending</a>
      <a class="<?= $status === 'resolved' ? 'is-current' : '' ?>" href="<?= e(url('admin/recovery') . '?status=resolved') ?>">Resolved</a>
    </div>
    <?php if (!$requests): ?><p class="admin-empty">No <?= e($status) ?> requests.</p><?php else: ?>
      <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Account</th><th>Request</th><th>Submitted</th><th>Status</th><th></th></tr></thead>
        <tbody><?php foreach ($requests as $request): ?>
          <tr>
            <td><strong><?= e($request['name']) ?></strong><small><?= e($request['email']) ?></small></td>
            <td><?= $request['request_type'] === 'password_reset' ? 'Password reset' : 'Sign-in help' ?></td>
            <td><?= e(date('M j, Y H:i', strtotime($request['created_at']))) ?></td>
            <td><span class="admin-badge admin-badge--<?= e($request['request_status']) ?>"><?= e(ucfirst($request['request_status'])) ?></span></td>
            <td><?php if ($request['request_status'] === 'pending'): ?>
              <form method="post" action="<?= e(url('admin/recovery/' . (int) $request['request_id'] . '/resolve')) ?>">
                <?= csrf_field() ?><button class="btn btn--secondary btn--sm" type="submit">Mark resolved</button>
              </form>
            <?php endif; ?></td>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php endif; ?>
  </section>
</div>
