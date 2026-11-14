<section class="section auth">
  <div class="container auth__container">
    <div class="auth-card">
      <div class="auth-card__head">
        <h1 class="auth-card__title">Use your support code</h1>
        <p class="auth-card__subtitle">Enter the account email associated with the one-time code sent to your verified contact.</p>
      </div>
      <?php if (!empty($errors['_general'])): ?><div class="alert alert--error" role="alert"><?= e($errors['_general']) ?></div><?php endif; ?>
      <form method="post" action="<?= e(url('reset-password/support')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="field">
          <label class="field__label" for="email">Account email</label>
          <input class="field__input<?= isset($errors['email']) ? ' field__input--error' : '' ?>"
                 type="email" name="email" id="email" value="<?= e(old('email')) ?>"
                 autocomplete="email" maxlength="190" required />
          <?php if (isset($errors['email'])): ?><p class="field__error"><?= e($errors['email']) ?></p><?php endif; ?>
        </div>
        <button class="btn btn--primary btn--lg btn--block" type="submit">Continue to code</button>
      </form>
      <p class="auth-card__alt"><a href="<?= e(url('forgot-password')) ?>">Request a new code</a></p>
    </div>
  </div>
</section>
