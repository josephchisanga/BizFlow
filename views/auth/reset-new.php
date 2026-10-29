<?php /** @var array $errors  Forgot password, step 3: a new password (after the right code). */ ?>
<section class="section auth">
  <div class="container auth__container">
    <div class="auth-card">
      <div class="auth-card__head">
        <h1 class="auth-card__title">Choose a new password</h1>
        <p class="auth-card__subtitle">Your code was right. Set your new password now; this page works for 10 minutes.</p>
      </div>

      <form method="post" action="<?= e(url('reset-password/new')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="field">
          <label class="field__label" for="password">New password</label>
          <div class="pw-field">
            <input class="field__input <?= isset($errors['password']) ? 'field__input--error' : '' ?>"
                   type="password" id="password" name="password" autocomplete="new-password" required minlength="8" />
            <button class="pw-field__toggle" type="button" aria-controls="password" aria-pressed="false">Show</button>
          </div>
          <?php if (isset($errors['password'])): ?>
            <p class="field__error"><?= e($errors['password']) ?></p>
          <?php else: ?>
            <p class="field__hint">At least 8 letters or numbers.</p>
          <?php endif; ?>
        </div>
        <div class="field">
          <label class="field__label" for="password_confirm">Confirm password</label>
          <div class="pw-field">
            <input class="field__input <?= isset($errors['password_confirm']) ? 'field__input--error' : '' ?>"
                   type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" required minlength="8" />
            <button class="pw-field__toggle" type="button" aria-controls="password_confirm" aria-pressed="false">Show</button>
          </div>
          <?php if (isset($errors['password_confirm'])): ?><p class="field__error"><?= e($errors['password_confirm']) ?></p><?php endif; ?>
        </div>
        <button class="btn btn--primary btn--lg btn--block" type="submit">Save new password</button>
      </form>
    </div>
  </div>
</section>
<script>
// "Show" / "Hide" so the trader can check the password they typed.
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
