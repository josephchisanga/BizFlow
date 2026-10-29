<?php /** @var array $errors @var bool $available  Forgot password, step 1: the account's email. */ ?>
<section class="section auth">
  <div class="container auth__container">
    <div class="auth-card">
      <div class="auth-card__head">
        <h1 class="auth-card__title">Forgot your password?</h1>
        <p class="auth-card__subtitle">Enter the email you signed up with. We will email you a 4-digit code to set a new password.</p>
      </div>

      <?php if (!$available): ?>
        <div class="alert alert--error" role="alert">
          Resetting your password by email is not available right now. Please ask the BizFlow administrator:
          <a href="mailto:josephchisanga72@gmail.com?subject=BizFlow%20password%20reset">josephchisanga72@gmail.com</a>.
        </div>
      <?php else: ?>
        <form method="post" action="<?= e(url('forgot-password')) ?>" novalidate>
          <?= csrf_field() ?>
          <div class="field">
            <label class="field__label" for="email">Email</label>
            <input class="field__input <?= isset($errors['email']) ? 'field__input--error' : '' ?>"
                   type="email" id="email" name="email" value="<?= e(old('email')) ?>"
                   autocomplete="email" required maxlength="190" />
            <?php if (isset($errors['email'])): ?><p class="field__error"><?= e($errors['email']) ?></p><?php endif; ?>
          </div>
          <button class="btn btn--primary btn--lg btn--block" type="submit">Send code</button>
        </form>
      <?php endif; ?>

      <p class="auth-card__alt">
        Remembered it? <a href="<?= e(url('login')) ?>">Sign in</a>
      </p>
    </div>
  </div>
</section>
