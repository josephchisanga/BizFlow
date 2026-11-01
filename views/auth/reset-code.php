<?php /** @var array $errors @var string $via "email" or "phone" @var string $to where the code went
 *  @var string $masked $to with most of it hidden @var int $wait seconds before a new code may be asked for
 *  Forgot password, step 2: the 4-digit code from the email or text message. */
$byText = $via === 'phone'; ?>
<section class="section auth">
  <div class="container auth__container">
    <div class="auth-card">
      <div class="auth-card__head">
        <h1 class="auth-card__title">Enter your code</h1>
        <p class="auth-card__subtitle">We sent a 4-digit code <?= $byText ? 'by SMS' : '' ?> to <strong><?= e($masked) ?></strong>, if an account uses that <?= $byText ? 'number' : 'email' ?>.</p>
      </div>

      <form method="post" action="<?= e(url('reset-password')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="field">
          <label class="field__label" for="code">4-digit code</label>
          <input class="field__input otp-input <?= isset($errors['code']) ? 'field__input--error' : '' ?>"
                 type="text" id="code" name="code" inputmode="numeric" pattern="[0-9]{4}" maxlength="4"
                 autocomplete="one-time-code" required autofocus />
          <?php if (isset($errors['code'])): ?>
            <p class="field__error" role="alert"><?= e($errors['code']) ?></p>
          <?php else: ?>
            <p class="field__hint">The code works for 10 minutes and only once.</p>
          <?php endif; ?>
        </div>
        <button class="btn btn--primary btn--lg btn--block" type="submit">Continue</button>
      </form>

      <form class="auth-card__resend" method="post" action="<?= e(url('forgot-password')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="method" value="<?= e($via) ?>" />
        <input type="hidden" name="<?= $byText ? 'phone' : 'email' ?>" value="<?= e($to) ?>" />
        <span><?= $byText ? 'No text after a few minutes?' : 'No email after a few minutes? Check your spam folder, or' ?></span>
        <button class="link-button" type="submit" id="resend" <?= $wait > 0 ? 'disabled data-wait="' . (int) $wait . '"' : '' ?>>
          send a new code<?= $wait > 0 ? ' (' . (int) $wait . 's)' : '' ?>
        </button>
      </form>

      <p class="auth-card__alt">
        <a href="<?= e(url('forgot-password')) ?>">Use a different email or number</a> · <a href="<?= e(url('login')) ?>">Sign in</a>
      </p>
    </div>
  </div>
</section>
<script>
// Only digits in the code box, and count down before "send a new code" works.
(function () {
  var code = document.getElementById('code');
  if (code) code.addEventListener('input', function () { code.value = code.value.replace(/\D/g, '').slice(0, 4); });
  var btn = document.getElementById('resend');
  var left = btn ? parseInt(btn.getAttribute('data-wait') || '0', 10) : 0;
  if (!btn || left <= 0) return;
  var t = setInterval(function () {
    left -= 1;
    if (left <= 0) { clearInterval(t); btn.disabled = false; btn.textContent = 'send a new code'; }
    else { btn.textContent = 'send a new code (' + left + 's)'; }
  }, 1000);
})();
</script>
