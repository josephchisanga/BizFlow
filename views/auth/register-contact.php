<?php /** @var array $errors @var string $email @var string $phone @var string $method @var array $available ['email' => bool, 'phone' => bool]
 *  Sign up, step 2 of 3: email, phone number, and where the code should go. */
$choices = [
    'email' => ['Email', 'We email you a 4-digit code.'],
    'phone' => ['SMS to my phone', 'We text you a 4-digit code.'],
];
// Pick the only working way, if just one works.
if ($method === '' && $available['email'] !== $available['phone']) {
    $method = $available['email'] ? 'email' : 'phone';
}
?>
<section class="section auth">
  <div class="container auth__container">
    <div class="auth-card">
      <div class="auth-card__head">
        <p class="auth-card__step">Step 2 of 3</p>
        <h1 class="auth-card__title">Your email and phone</h1>
        <p class="auth-card__subtitle">We send a code to one of them to check it is really yours. You sign in with your email.</p>
      </div>

      <?php if (!empty($errors['_general'])): ?>
        <div class="alert alert--error"><?= e($errors['_general']) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(url('register/contact')) ?>" novalidate>
        <?= csrf_field() ?>

        <div class="field">
          <label class="field__label" for="email">Email</label>
          <input class="field__input <?= isset($errors['email']) ? 'field__input--error' : '' ?>"
                 type="email" id="email" name="email" value="<?= e($email) ?>"
                 autocomplete="email" required maxlength="190" autofocus />
          <?php if (isset($errors['email'])): ?><p class="field__error"><?= e($errors['email']) ?></p><?php endif; ?>
        </div>

        <div class="field">
          <label class="field__label" for="phone">Phone number</label>
          <input class="field__input <?= isset($errors['phone']) ? 'field__input--error' : '' ?>"
                 type="tel" id="phone" name="phone" value="<?= e($phone) ?>"
                 autocomplete="tel" inputmode="tel" required maxlength="30" placeholder="0971234567" />
          <?php if (isset($errors['phone'])): ?>
            <p class="field__error"><?= e($errors['phone']) ?></p>
          <?php else: ?>
            <p class="field__hint">Your Airtel or MTN number, for example 0971234567.</p>
          <?php endif; ?>
        </div>

        <fieldset class="field verify-choice">
          <legend class="field__label">Where should we send your code?</legend>
          <?php foreach ($choices as $value => [$label, $hint]): $off = !$available[$value]; ?>
            <label class="verify-choice__option <?= $off ? 'is-off' : '' ?>">
              <input type="radio" name="method" value="<?= e($value) ?>"
                     <?= $method === $value && !$off ? 'checked' : '' ?> <?= $off ? 'disabled' : '' ?> required />
              <span>
                <strong><?= e($label) ?></strong>
                <small><?= $off ? 'Not available right now.' : e($hint) ?></small>
              </span>
            </label>
          <?php endforeach; ?>
          <?php if (isset($errors['method'])): ?><p class="field__error"><?= e($errors['method']) ?></p><?php endif; ?>
        </fieldset>

        <button class="btn btn--primary btn--lg btn--block" type="submit">Send my code</button>
      </form>

      <p class="auth-card__alt">
        <a href="<?= e(url('register')) ?>">Back</a> · Already have an account? <a href="<?= e(url('login')) ?>">Sign in</a>
      </p>
    </div>
  </div>
</section>
