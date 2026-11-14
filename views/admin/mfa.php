<section class="admin-auth">
  <div class="admin-panel admin-auth__panel">
    <h1>Verify it’s you</h1>
    <p>Enter the current six-digit code from your authenticator app. This step expires after five minutes.</p>
    <?php if (!empty($errors['_general'])): ?><div class="alert alert--error" role="alert"><?= e($errors['_general']) ?></div><?php endif; ?>
    <form method="post" action="<?= e(url('admin/login')) ?>">
      <?= csrf_field() ?>
      <div class="field">
        <label class="field__label" for="code">Authenticator code</label>
        <input class="field__input" type="text" name="code" id="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" autofocus required />
      </div>
      <button class="btn btn--primary btn--lg btn--block" type="submit">Verify and sign in</button>
    </form>
  </div>
</section>
