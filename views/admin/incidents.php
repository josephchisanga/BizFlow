<?php
use App\Models\AdminData;

$old += ['title' => '', 'what_happened' => '', 'discovered_at' => date('Y-m-d\TH:i'), 'data' => [], 'risk' => '', 'actions_taken' => '', 'affected' => ''];
$statusLabels = ['open' => 'Open', 'contained' => 'Contained', 'closed' => 'Closed'];
?>
<div class="admin-page">
  <div class="admin-page__heading">
    <h1>Security incidents</h1>
  </div>

  <section class="admin-panel admin-procedure" aria-labelledby="procedure-heading">
    <h2 id="procedure-heading">If you think data has been exposed</h2>
    <ol>
      <li><strong>Stop it.</strong> Suspend affected accounts, change passwords or keys, or take the server offline.</li>
      <li><strong>Record it here</strong> straight away, even if you do not know everything yet.</li>
      <li><strong>Work out the harm:</strong> what data, which traders, and whether it could hurt them.</li>
      <li><strong>Tell the Data Protection Commissioner within <?= AdminData::COMMISSIONER_HOURS ?> hours</strong> of finding it (Data Protection Act No. 3 of 2021), and record the date here.</li>
      <li><strong>Tell the affected traders</strong> what happened and what they should do. The owner sends this from the incident page.</li>
      <li><strong>Close it</strong> once it is fixed, with notes on what changed so it does not happen again.</li>
    </ol>
  </section>

  <section class="admin-panel">
    <div class="admin-tabs">
      <?php foreach (['active' => 'Open and contained', 'closed' => 'Closed', 'all' => 'All'] as $key => $label): ?>
        <a class="<?= $tab === $key ? 'is-current' : '' ?>" href="<?= e(url('admin/incidents') . '?tab=' . $key) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
    <?php if (!$incidents): ?>
      <p class="admin-empty"><?= $tab === 'closed' ? 'No closed incidents.' : ($tab === 'all' ? 'No incidents have ever been recorded.' : 'No open incidents.') ?></p>
    <?php else: ?>
      <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Incident</th><th>Found</th><th>Status</th><th>Commissioner</th><th>Traders told</th></tr></thead>
        <tbody><?php foreach ($incidents as $incident):
          $hours = (time() - strtotime((string) $incident['discovered_at'])) / 3600;
          $overdue = $incident['commissioner_notified_at'] === null && $incident['status'] !== 'closed' && $hours > AdminData::COMMISSIONER_HOURS;
        ?>
          <tr>
            <td><a href="<?= e(url('admin/incidents/' . (int) $incident['id'])) ?>"><strong><?= e($incident['title']) ?></strong></a><small>#<?= (int) $incident['id'] ?>, recorded by <?= e($incident['recorded_by_email'] ?? 'unknown') ?></small></td>
            <td><?= e(date('M j, Y H:i', strtotime((string) $incident['discovered_at']))) ?></td>
            <td><span class="admin-badge admin-badge--incident-<?= e($incident['status']) ?>"><?= e($statusLabels[$incident['status']] ?? $incident['status']) ?></span></td>
            <td><?php if ($incident['commissioner_notified_at'] !== null): ?>Told <?= e(date('M j, Y', strtotime((string) $incident['commissioner_notified_at']))) ?>
              <?php elseif ($overdue): ?><span class="admin-badge admin-badge--suspended">Overdue</span>
              <?php else: ?>Not yet<?php endif; ?></td>
            <td><?= (int) $incident['notified_count'] ?> of <?= (int) $incident['affected_count'] ?></td>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php endif; ?>
  </section>

  <section class="admin-panel" aria-labelledby="record-heading" id="record">
    <h2 id="record-heading">Record an incident</h2>
    <form class="admin-form" method="post" action="<?= e(url('admin/incidents')) ?>" novalidate>
      <?= csrf_field() ?>
      <div class="field">
        <label class="field__label" for="incident-title">Short title</label>
        <input class="field__input<?= isset($errors['title']) ? ' field__input--error' : '' ?>" id="incident-title" name="title" value="<?= e($old['title']) ?>" maxlength="160" placeholder="For example: Laptop with database backup lost" required />
        <?php if (isset($errors['title'])): ?><p class="field__error"><?= e($errors['title']) ?></p><?php endif; ?>
      </div>
      <div class="field">
        <label class="field__label" for="incident-what">What happened</label>
        <textarea class="field__input<?= isset($errors['what_happened']) ? ' field__input--error' : '' ?>" id="incident-what" name="what_happened" rows="4" maxlength="5000" required><?= e($old['what_happened']) ?></textarea>
        <?php if (isset($errors['what_happened'])): ?><p class="field__error"><?= e($errors['what_happened']) ?></p><?php endif; ?>
      </div>
      <div class="field">
        <label class="field__label" for="incident-discovered">When it was found</label>
        <input class="field__input<?= isset($errors['discovered_at']) ? ' field__input--error' : '' ?>" type="datetime-local" id="incident-discovered" name="discovered_at" value="<?= e($old['discovered_at']) ?>" required />
        <?php if (isset($errors['discovered_at'])): ?><p class="field__error"><?= e($errors['discovered_at']) ?></p><?php endif; ?>
      </div>
      <fieldset class="field admin-checks">
        <legend class="field__label">Data involved</legend>
        <?php foreach (AdminData::INCIDENT_DATA as $key => $label): ?>
          <label><input type="checkbox" name="data[]" value="<?= e($key) ?>"<?= in_array($key, $old['data'], true) ? ' checked' : '' ?> /> <?= e($label) ?></label>
        <?php endforeach; ?>
        <?php if (isset($errors['data'])): ?><p class="field__error"><?= e($errors['data']) ?></p><?php endif; ?>
      </fieldset>
      <fieldset class="field admin-checks">
        <legend class="field__label">Could it harm traders (fraud, scams, loss of money or privacy)?</legend>
        <?php foreach (['high' => 'Yes, likely', 'low' => 'Unlikely', 'unknown' => 'Not yet known'] as $key => $label): ?>
          <label><input type="radio" name="risk" value="<?= e($key) ?>"<?= $old['risk'] === $key ? ' checked' : '' ?> /> <?= e($label) ?></label>
        <?php endforeach; ?>
        <?php if (isset($errors['risk'])): ?><p class="field__error"><?= e($errors['risk']) ?></p><?php endif; ?>
      </fieldset>
      <fieldset class="field admin-checks">
        <legend class="field__label">Which traders are affected?</legend>
        <label><input type="radio" name="affected" value="all"<?= $old['affected'] === 'all' ? ' checked' : '' ?> /> Every trader account</label>
        <label><input type="radio" name="affected" value="none"<?= $old['affected'] === 'none' ? ' checked' : '' ?> /> Only some, or not yet known (add them on the next page)</label>
        <?php if (isset($errors['affected'])): ?><p class="field__error"><?= e($errors['affected']) ?></p><?php endif; ?>
      </fieldset>
      <div class="field">
        <label class="field__label" for="incident-actions">What has been done so far (optional)</label>
        <textarea class="field__input<?= isset($errors['actions_taken']) ? ' field__input--error' : '' ?>" id="incident-actions" name="actions_taken" rows="3" maxlength="5000"><?= e($old['actions_taken']) ?></textarea>
        <?php if (isset($errors['actions_taken'])): ?><p class="field__error"><?= e($errors['actions_taken']) ?></p><?php endif; ?>
      </div>
      <button class="btn btn--primary" type="submit">Record incident</button>
    </form>
  </section>
</div>
