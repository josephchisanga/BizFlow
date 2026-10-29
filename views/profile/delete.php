<?php /** @var array $user @var array $errors  Delete my account, opened from Profile. */ ?>
<div class="page-head page-head--narrow">
  <h1 class="page-head__title">Delete my account</h1>
  <a class="btn btn--ghost" href="<?= e(url('profile')) ?>">&larr; Profile</a>
</div>

<div class="panel form-panel profile-panel danger-zone">
  <p>
    This <strong>permanently</strong> deletes your account and <strong>all your transactions</strong>.
    It cannot be undone. If you need your records, download your statement first
    (<a href="<?= e(url('reports/statement?period=all')) ?>">Reports &rarr; Statement</a>).
  </p>
  <form method="post" action="<?= e(url('profile/delete')) ?>" novalidate
        onsubmit="return confirm('Delete your account and all your transactions? This cannot be undone.');">
    <?= csrf_field() ?>
    <div class="field">
      <label class="field__label" for="delete_password">Enter your password to confirm</label>
      <input class="field__input <?= isset($errors['delete_password']) ? 'field__input--error' : '' ?>"
             type="password" id="delete_password" name="delete_password" autocomplete="current-password" required />
      <?php if (isset($errors['delete_password'])): ?><p class="field__error"><?= e($errors['delete_password']) ?></p><?php endif; ?>
    </div>
    <div class="field">
      <label class="danger-zone__check">
        <input type="checkbox" name="confirm_delete" value="1" />
        I understand that my account and all my records will be deleted forever.
      </label>
      <?php if (isset($errors['confirm_delete'])): ?><p class="field__error"><?= e($errors['confirm_delete']) ?></p><?php endif; ?>
    </div>
    <div class="form-actions">
      <button class="btn btn--danger" type="submit">Delete my account</button>
    </div>
  </form>
</div>
