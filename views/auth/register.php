<?php /** @var array $errors @var string $fullName @var bool $terms
 *  Sign up, step 1 of 3: name and password. */ ?>
<section class="section auth">
  <div class="container auth__container">
    <div class="auth-card">
      <div class="auth-card__head">
        <p class="auth-card__step">Step 1 of 3</p>
        <h1 class="auth-card__title">Create your account</h1>
        <p class="auth-card__subtitle">Your name and a password. You can add your business name later.</p>
      </div>

      <?php if (!empty($errors['_general'])): ?>
        <div class="alert alert--error"><?= e($errors['_general']) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(url('register')) ?>" novalidate>
        <?= csrf_field() ?>

        <div class="field">
          <label class="field__label" for="name">Full name</label>
          <input class="field__input <?= isset($errors['name']) ? 'field__input--error' : '' ?>"
                 type="text" id="name" name="name" value="<?= e($fullName) ?>"
                 autocomplete="name" required maxlength="120" />
          <?php if (isset($errors['name'])): ?><p class="field__error"><?= e($errors['name']) ?></p><?php endif; ?>
        </div>

        <div class="field">
          <label class="field__label" for="password">Password</label>
          <div class="pw-field">
            <input class="field__input <?= isset($errors['password']) ? 'field__input--error' : '' ?>"
                   type="password" id="password" name="password" autocomplete="new-password" required minlength="8" />
            <button class="pw-field__toggle" type="button" aria-controls="password" aria-pressed="false">Show</button>
          </div>
          <?php if (isset($errors['password'])): ?>
            <p class="field__error"><?= e($errors['password']) ?></p>
          <?php else: ?>
            <p class="field__hint">At least 8 letters or numbers. Tap "Show" to check what you typed.</p>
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

        <p class="auth-card__trust">
          We never ask for your mobile money PIN. Only you can see your records.
          <a href="<?= e(url('privacy')) ?>">How we handle your data</a>
        </p>

        <div class="field terms-check <?= isset($errors['terms']) ? 'terms-check--error' : '' ?>">
          <label class="terms-check__label" for="terms">
            <input class="terms-check__box" type="checkbox" id="terms" name="terms" value="1"
                   <?= $terms ? 'checked' : '' ?> required
                   <?= isset($errors['terms']) ? 'aria-describedby="terms-error"' : '' ?> />
            <span>
              I have read and agree to the
              <a href="<?= e(url('terms')) ?>" target="_blank" rel="noopener">Terms and Conditions</a>
              and the <a href="<?= e(url('privacy')) ?>" target="_blank" rel="noopener">Privacy Notice</a>.
            </span>
          </label>
          <?php if (isset($errors['terms'])): ?><p class="field__error" id="terms-error"><?= e($errors['terms']) ?></p><?php endif; ?>
        </div>

        <button class="btn btn--primary btn--lg btn--block" type="submit" id="register-next">Next</button>
      </form>

      <p class="auth-card__alt">
        Already have an account? <a href="<?= e(url('login')) ?>">Sign in</a>
      </p>
    </div>
  </div>
</section>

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

// "Next" stays off until the Terms box is ticked (the server checks it too).
(function () {
  var box = document.getElementById('terms');
  var next = document.getElementById('register-next');
  var sync = function () { next.disabled = !box.checked; };
  box.addEventListener('change', sync);
  sync();
})();
</script>
