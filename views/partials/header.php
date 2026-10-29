<?php
$__user = \App\Auth::user();
// On the landing page the header floats over the full-bleed hero slideshow.
$__overlay = ($__view ?? '') === 'landing';
?>
<header class="site-header<?= $__overlay ? ' site-header--overlay' : '' ?>">
  <div class="container site-header__inner">
    <a class="brand" href="<?= e(url($__user ? 'dashboard' : '/')) ?>" aria-label="BizFlow home">
      <?php /* Two versions of the logo: normal colours for light backgrounds,
               white "Biz" for dark ones; CSS shows the right one. */ ?>
      <img class="brand__logo brand__logo--on-light" src="<?= e(asset('assets/img/logo.png')) ?>" loading="lazy" width="134" height="32" alt="BizFlow" />
      <img class="brand__logo brand__logo--on-dark" src="<?= e(asset('assets/img/logo-light.png')) ?>" loading="lazy" width="134" height="32" alt="BizFlow" />
    </a>
    <nav class="site-nav" aria-label="Primary">
      <?php if ($__user): ?>
        <a class="site-nav__link" href="<?= e(url('dashboard')) ?>">Dashboard</a>
        <span class="site-nav__user">Hi, <?= e(explode(' ', $__user['name'])[0]) ?></span>
        <form method="post" action="<?= e(url('logout')) ?>" class="site-nav__logout">
          <?= csrf_field() ?>
          <button class="btn btn--ghost" type="submit">Sign out</button>
        </form>
      <?php else: ?>
        <a class="site-nav__link" href="<?= e(url('/')) ?>#features">Features</a>
        <a class="site-nav__link" href="<?= e(url('/')) ?>#who">Who it's for</a>
        <a class="site-nav__link" href="<?= e(url('/')) ?>#how">How it works</a>
        <a class="btn btn--ghost btn--pair" href="<?= e(url('login')) ?>">Log in</a>
        <?php if (!$__overlay): /* on the landing page, Sign up sits in the middle of the photos */ ?>
          <a class="btn btn--primary btn--pair" href="<?= e(url('register')) ?>">Sign up</a>
        <?php endif; ?>
      <?php endif; ?>
    </nav>
  </div>
</header>

<?php $__success = flash('success'); $__error = flash('error'); ?>
<?php if ($__success || $__error): ?>
  <div class="flash-wrap container">
    <?php if ($__success): ?><div class="alert alert--success" role="status"><?= e($__success) ?></div><?php endif; ?>
    <?php if ($__error): ?><div class="alert alert--error" role="alert"><?= e($__error) ?></div><?php endif; ?>
  </div>
<?php endif; ?>
