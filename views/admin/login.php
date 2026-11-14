<section class="admin-auth">
  <div class="admin-panel admin-auth__panel">
    <h1>Administrator sign in</h1>
    <p>Use your administrator account. Administrator access requires your password and authenticator code.</p>
    <?php if (!empty($errors['_general'])): ?><div class="alert alert--error" role="alert"><?= e($errors['_general']) ?></div><?php endif; ?>
    <form method="post" action="<?= e(url('admin/login')) ?>">
      <?= csrf_field() ?>
      <div class="field">
        <label class="field__label" for="email">Administrator email</label>
        <input class="field__input" type="email" name="email" id="email" autocomplete="username" maxlength="190" required />
        <?php if (isset($errors['email'])): ?><p class="field__error"><?= e($errors['email']) ?></p><?php endif; ?>
      </div>
      <div class="field">
        <label class="field__label" for="password">Password</label>
        <input class="field__input" type="password" name="password" id="password" autocomplete="current-password" required />
      </div>
      <button class="btn btn--primary btn--lg btn--block" type="submit">Continue</button>
    </form>
  </div>
</section>
