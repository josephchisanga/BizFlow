<section class="section auth">
  <div class="container auth__container">
    <div class="auth-card">
      <div class="auth-card__head">
        <h1 class="auth-card__title">Account support</h1>
        <p class="auth-card__subtitle">Ask BizFlow support for help signing in or resetting your password.</p>
      </div>
      <?php if (!empty($errors['_general'])): ?>
        <div class="alert alert--error" role="alert"><?= e($errors['_general']) ?></div>
      <?php endif; ?>
      <form method="post" action="<?= e(url('account-recovery')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="field">
          <label class="field__label" for="email">Account email</label>
          <input class="field__input<?= isset($errors['email']) ? ' field__input--error' : '' ?>"
                 type="email" id="email" name="email" value="<?= e(old('email')) ?>"
                 autocomplete="email" maxlength="190" required />
          <?php if (isset($errors['email'])): ?><p class="field__error"><?= e($errors['email']) ?></p><?php endif; ?>
        </div>
        <div class="field">
          <label class="field__label" for="request_type">What do you need help with?</label>
          <select class="field__input<?= isset($errors['request_type']) ? ' field__input--error' : '' ?>" id="request_type" name="request_type" required>
            <option value="password_reset">Password reset</option>
            <option value="sign_in">Signing in</option>
          </select>
          <?php if (isset($errors['request_type'])): ?><p class="field__error"><?= e($errors['request_type']) ?></p><?php endif; ?>
        </div>
        <p class="auth-card__subtitle">Do not include transaction details, statement information, or financial data in support requests.</p>
        <button class="btn btn--primary btn--lg btn--block" type="submit">Request support</button>
      </form>
      <p class="auth-card__alt"><a href="<?= e(url('login')) ?>">Back to sign in</a></p>
    </div>
  </div>
</section>
