<?php /** @var array $errors */ ?>
<section class="section auth">
  <div class="container auth__container">
    <div class="auth-card">
      <div class="auth-card__head">
        <h1 class="auth-card__title">Welcome back</h1>
        <p class="auth-card__subtitle">Sign in to manage your transactions and reports.</p>
      </div>

      <?php if (!empty($deleted)): ?>
        <div class="alert alert--success" role="status">Your account and all its records have been permanently deleted.</div>
        <script>
          // Remove anything BizFlow kept on this device for the deleted account.
          try { Object.keys(localStorage).forEach(function (k) { if (k.indexOf('bizflow-') === 0) localStorage.removeItem(k); }); } catch (e) {}
          try { if (window.caches) caches.delete('bizflow-offline-v1'); } catch (e) {}
        </script>
      <?php endif; ?>
      <?php if (!empty($errors['_general'])): ?>
        <div class="alert alert--error" role="alert"><?= e($errors['_general']) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(url('login')) ?>" novalidate>
        <?= csrf_field() ?>

        <div class="field">
          <label class="field__label" for="email">Email</label>
          <input class="field__input <?= isset($errors['email']) ? 'field__input--error' : '' ?>"
                 type="email" id="email" name="email" value="<?= e(old('email')) ?>"
                 autocomplete="email" required />
          <?php if (isset($errors['email'])): ?><p class="field__error"><?= e($errors['email']) ?></p><?php endif; ?>
        </div>

        <div class="field">
          <label class="field__label" for="password">Password</label>
          <input class="field__input <?= isset($errors['password']) ? 'field__input--error' : '' ?>"
                 type="password" id="password" name="password" autocomplete="current-password" required />
          <?php if (isset($errors['password'])): ?><p class="field__error"><?= e($errors['password']) ?></p><?php endif; ?>
        </div>

        <button class="btn btn--primary btn--lg btn--block" type="submit">Sign in</button>
      </form>

      <p class="auth-card__forgot">
        <a href="<?= e(url('forgot-password')) ?>">Forgot your password?</a>
      </p>
      <p class="auth-card__forgot">
        <a href="<?= e(url('account-recovery')) ?>">Need help accessing your account?</a>
      </p>

      <p class="auth-card__alt">
        New to BizFlow? <a href="<?= e(url('register')) ?>">Create an account</a>
      </p>
    </div>
  </div>
</section>
