<?php use App\Models\AdminData; ?>
<div class="admin-page">
  <div class="admin-page__heading"><h1>Audit log</h1></div>
  <section class="admin-panel">
    <div class="admin-tabs">
      <?php foreach (['' => 'All', 'sign_in' => 'Sign-ins', 'accounts' => 'Trader accounts', 'administrators' => 'Administrators', 'incidents' => 'Incidents'] as $key => $label): ?>
        <a class="<?= $group === $key ? 'is-current' : '' ?>" href="<?= e(url('admin/audit') . ($key === '' ? '' : '?group=' . $key)) ?>"<?= $group === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
    <?php if (!$events): ?><p class="admin-empty">No administrator activity has been recorded here.</p><?php else: ?>
      <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Time</th><th>Administrator</th><th>Action</th><th>Trader account</th></tr></thead>
        <tbody><?php foreach ($events as $event): ?>
          <tr>
            <td><?= e(date('M j, Y H:i:s', strtotime($event['created_at']))) ?></td>
            <td><?= e($event['admin_email'] ?? 'Unverified sign-in') ?></td>
            <td><?= e(AdminData::auditLabel((string) $event['event_type'])) ?></td>
            <td><?php if ($event['target_user_id'] === null): ?>—<?php else: ?><?= e((string) ($event['target_name'] ?? 'Deleted account')) ?><small>#<?= (int) $event['target_user_id'] ?></small><?php endif; ?></td>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php endif; ?>
  </section>
</div>
