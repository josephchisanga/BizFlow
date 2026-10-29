<?php /** @var array $user @var array $errors  Change password, opened from Profile. */ ?>
<div class="page-head page-head--narrow">
  <h1 class="page-head__title">Change password</h1>
  <a class="btn btn--ghost" href="<?= e(url('profile')) ?>">&larr; Profile</a>
</div>

<div class="panel form-panel profile-panel" id="change-password">
  <form method="post" action="<?= e(url('profile/password')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="field">
      <label class="field__label" for="current_password">Current password</label>
      <div class="pw-field">
        <input class="field__input <?= isset($errors['current_password']) ? 'field__input--error' : '' ?>"
               type="password" id="current_password" name="current_password" autocomplete="current-password" required />
        <button class="pw-field__toggle" type="button" aria-controls="current_password" aria-pressed="false">Show</button>
      </div>
      <?php if (isset($errors['current_password'])): ?><p class="field__error"><?= e($errors['current_password']) ?></p><?php endif; ?>
    </div>
    <div class="field">
      <label class="field__label" for="new_password">New password</label>
      <div class="pw-field">
        <input class="field__input <?= isset($errors['new_password']) ? 'field__input--error' : '' ?>"
               type="password" id="new_password" name="new_password" autocomplete="new-password" required minlength="8" />
        <button class="pw-field__toggle" type="button" aria-controls="new_password" aria-pressed="false">Show</button>
      </div>
      <?php if (isset($errors['new_password'])): ?>
        <p class="field__error"><?= e($errors['new_password']) ?></p>
      <?php else: ?>
        <p class="field__hint">At least 8 letters or numbers.</p>
      <?php endif; ?>
    </div>
    <div class="form-actions">
      <button class="btn btn--primary" type="submit">Change password</button>
    </div>
  </form>
</div>

<script>
// "Show" / "Hide" so traders can check the password they typed.
document.querySelectorAll('.pw-field__toggle').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var input = document.getElementById(btn.getAttribute('aria-controls'));
    var show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.textContent = show ? 'Hide' : 'Show';
    btn.setAttribute('aria-pressed', show ? 'true' : 'false');
  });
});
</script>
