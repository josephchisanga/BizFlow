<?php /** @var array $errors @var string $method @var array $available ['email' => bool, 'phone' => bool]
 *  Forgot password, step 1: how to get the code, and the account's email or mobile number. */
$choices = [
    'email' => ['Email', 'We email a 4-digit code to the email you signed up with.'],
    'phone' => ['SMS to my phone', 'We text a 4-digit code to the mobile number on your account.'],
];
// Pick the only working way, if just one works; otherwise email.
if (!in_array($method, ['email', 'phone'], true) || !$available[$method]) {
    $method = $available['email'] ? 'email' : ($available['phone'] ? 'phone' : '');
}
?>
<section class="section auth">
  <div class="container auth__container">
    <div class="auth-card">
      <div class="auth-card__head">
        <h1 class="auth-card__title">Forgot your password?</h1>
        <p class="auth-card__subtitle">Choose how to get a 4-digit code, then use it to set a new password.</p>
      </div>

      <?php if (!$available['email'] && !$available['phone']): ?>
        <div class="alert alert--error" role="alert">
          Resetting your password is not available right now. Please ask the BizFlow administrator:
          <a href="mailto:josephchisanga72@gmail.com?subject=BizFlow%20password%20reset">josephchisanga72@gmail.com</a>.
        </div>
      <?php else: ?>
        <form method="post" action="<?= e(url('forgot-password')) ?>" novalidate id="forgot-form">
          <?= csrf_field() ?>

          <fieldset class="field verify-choice">
            <legend class="field__label">How should we send your code?</legend>
            <?php foreach ($choices as $value => [$label, $hint]): $off = !$available[$value]; ?>
              <label class="verify-choice__option <?= $off ? 'is-off' : '' ?>">
                <input type="radio" name="method" value="<?= e($value) ?>"
                       <?= $method === $value ? 'checked' : '' ?> <?= $off ? 'disabled' : '' ?> required />
                <span>
                  <strong><?= e($label) ?></strong>
                  <small><?= $off ? 'Not available right now.' : e($hint) ?></small>
                </span>
              </label>
            <?php endforeach; ?>
            <?php if (isset($errors['method'])): ?><p class="field__error"><?= e($errors['method']) ?></p><?php endif; ?>
          </fieldset>

          <div class="field" data-for="email">
            <label class="field__label" for="email">Email</label>
            <input class="field__input <?= isset($errors['email']) ? 'field__input--error' : '' ?>"
                   type="email" id="email" name="email" value="<?= e(old('email')) ?>"
                   autocomplete="email" maxlength="190" />
            <?php if (isset($errors['email'])): ?><p class="field__error"><?= e($errors['email']) ?></p><?php endif; ?>
          </div>

          <div class="field" data-for="phone">
            <label class="field__label" for="phone">Mobile number</label>
            <input class="field__input <?= isset($errors['phone']) ? 'field__input--error' : '' ?>"
                   type="tel" id="phone" name="phone" value="<?= e(old('phone')) ?>"
                   autocomplete="tel" inputmode="tel" maxlength="30" placeholder="0971234567" />
            <?php if (isset($errors['phone'])): ?>
              <p class="field__error"><?= e($errors['phone']) ?></p>
            <?php else: ?>
              <p class="field__hint">The number on your account, for example 0971234567.</p>
            <?php endif; ?>
          </div>

          <button class="btn btn--primary btn--lg btn--block" type="submit">Send code</button>
        </form>
      <?php endif; ?>

      <p class="auth-card__alt">
        Remembered it? <a href="<?= e(url('login')) ?>">Sign in</a>
      </p>
      <p class="auth-card__alt">
        Have a code from support? <a href="<?= e(url('reset-password/support')) ?>">Use your support code</a>
      </p>
    </div>
  </div>
</section>
<script>
// Show only the box for the chosen way (both show without JavaScript).
(function () {
  var form = document.getElementById('forgot-form');
  if (!form) return;
  var boxes = form.querySelectorAll('[data-for]');
  function update() {
    var picked = form.querySelector('input[name="method"]:checked');
    boxes.forEach(function (box) { box.hidden = !picked || box.getAttribute('data-for') !== picked.value; });
  }
  form.addEventListener('change', update);
  update();
})();
</script>
