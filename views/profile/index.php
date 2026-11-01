<?php
/** @var array $user @var array $errors
 *  Profile: one column. The trader's details, then a list of account options
 *  that each open their own page (How we handle your data comes last). */
$val = static function (string $key, $default = '') use ($user) {
    $o = old($key);
    return $o !== '' ? $o : (string) ($user[$key] ?? $default);
};
$chevron = '<svg class="option-list__chevron" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M9 6l6 6-6 6"/></svg>';
$options = [
    ['profile/password', 'Change password', 'Update the password you sign in with', ''],
    ['profile/delete', 'Delete my account', 'Permanently remove your account and all records', ' option-list__item--danger'],
    ['privacy', 'How we handle your data', 'What BizFlow keeps, and what it never asks for', ''],
];
?>
<h1 class="sr-only">Profile</h1>

<div class="panel form-panel profile-panel">
  <form class="profile-form" method="post" action="<?= e(url('profile/update')) ?>" novalidate>
    <?= csrf_field() ?>

    <div class="field">
      <label class="field__label" for="name">Full name</label>
      <input class="field__input <?= isset($errors['name']) ? 'field__input--error' : '' ?>"
             type="text" id="name" name="name" value="<?= e($val('name')) ?>" maxlength="120" required />
      <?php if (isset($errors['name'])): ?><p class="field__error"><?= e($errors['name']) ?></p><?php endif; ?>
    </div>

    <div class="field">
      <label class="field__label" for="business_name">Business name <span class="field__optional">(optional)</span></label>
      <input class="field__input <?= isset($errors['business_name']) ? 'field__input--error' : '' ?>"
             type="text" id="business_name" name="business_name" value="<?= e($val('business_name')) ?>" maxlength="160" />
      <?php if (isset($errors['business_name'])): ?><p class="field__error"><?= e($errors['business_name']) ?></p><?php endif; ?>
    </div>

    <div class="field">
      <label class="field__label" for="phone">Mobile number <span class="field__optional">(optional)</span></label>
      <input class="field__input <?= isset($errors['phone']) ? 'field__input--error' : '' ?>"
             type="tel" id="phone" name="phone" value="<?= e($val('phone')) ?>"
             maxlength="30" placeholder="e.g. 097 000 0000" />
      <?php if (isset($errors['phone'])): ?>
        <p class="field__error"><?= e($errors['phone']) ?></p>
      <?php else: ?>
        <p class="field__hint">Kept private: it is not shown on your statements or reports. If you forget your password, we can text a code to it.</p>
      <?php endif; ?>
    </div>

    <div class="field">
      <label class="field__label" for="profile-email">Email</label>
      <input class="field__input" type="email" id="profile-email" value="<?= e($user['email']) ?>" disabled />
    </div>

    <div class="form-actions">
      <button class="btn btn--primary" type="submit">Save changes</button>
    </div>
  </form>
</div>

<nav class="panel option-list profile-panel" aria-label="Account">
  <?php foreach ($options as [$path, $title, $desc, $mod]): ?>
    <a class="option-list__item<?= $mod ?>" href="<?= e(url($path)) ?>">
      <span class="option-list__text">
        <span class="option-list__title"><?= e($title) ?></span>
        <span class="option-list__desc"><?= e($desc) ?></span>
      </span>
      <?= $chevron ?>
    </a>
  <?php endforeach; ?>
</nav>
