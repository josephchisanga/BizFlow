<?php /** @var array $errors @var bool $updated
 *  Shown after sign-in until the trader agrees to the current Terms. */ ?>
<section class="section auth">
  <div class="container auth__container">
    <div class="auth-card">
      <div class="auth-card__head">
        <h1 class="auth-card__title"><?= $updated ? 'Our Terms have changed' : 'Agree to our Terms to continue' ?></h1>
        <p class="auth-card__subtitle">
          <?= $updated
            ? 'We have updated the Terms and Conditions. Please read them and agree before you carry on using BizFlow.'
            : 'Your account was made before BizFlow asked for this. Please read the Terms and Conditions and agree before you carry on.' ?>
        </p>
      </div>

      <ul class="terms-summary">
        <li>BizFlow keeps your records only to help you run your business. We do not sell or share them.</li>
        <li>Codes are sent through Gmail and Bluepeak SMS. They get your email or number and the code, never your records.</li>
        <li>You can see, correct and delete your information at any time (Data Protection Act No. 3 of 2021).</li>
      </ul>

      <form method="post" action="<?= e(url('terms/accept')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="field terms-check <?= isset($errors['terms']) ? 'terms-check--error' : '' ?>">
          <label class="terms-check__label" for="terms">
            <input class="terms-check__box" type="checkbox" id="terms" name="terms" value="1" required
                   <?= isset($errors['terms']) ? 'aria-describedby="terms-error"' : '' ?> />
            <span>
              I have read and agree to the
              <a href="<?= e(url('terms')) ?>" target="_blank" rel="noopener">Terms and Conditions</a>
              and the <a href="<?= e(url('privacy')) ?>" target="_blank" rel="noopener">Privacy Notice</a>.
            </span>
          </label>
          <?php if (isset($errors['terms'])): ?><p class="field__error" id="terms-error"><?= e($errors['terms']) ?></p><?php endif; ?>
        </div>
        <button class="btn btn--primary btn--lg btn--block" type="submit" id="terms-agree">Agree and continue</button>
      </form>

      <form method="post" action="<?= e(url('logout')) ?>" class="auth-card__alt">
        <?= csrf_field() ?>
        Do not agree? <button class="link-button" type="submit">Sign out</button>
      </form>
    </div>
  </div>
</section>
<script>
// "Agree and continue" stays off until the box is ticked (the server checks it too).
(function () {
  var box = document.getElementById('terms');
  var next = document.getElementById('terms-agree');
  var sync = function () { next.disabled = !box.checked; };
  box.addEventListener('change', sync);
  sync();
})();
</script>
