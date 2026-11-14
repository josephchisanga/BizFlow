<?php
/** Authenticated app layout with sidebar navigation. Expects $title, $content. */
$__user = \App\Auth::user();
$__nav = [
    ['path' => 'dashboard',    'label' => 'Dashboard',      'icon' => 'grid'],
    ['path' => 'transactions', 'label' => 'Transactions',   'icon' => 'wallet'],
    ['path' => 'reports',      'label' => 'Reports',        'icon' => 'chart'],
    ['path' => 'marketing',    'label' => 'Marketing tips', 'icon' => 'megaphone'],
    ['path' => 'profile',      'label' => 'Profile',        'icon' => 'user'],
];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta name="theme-color" content="#0a4f4a" />
  <title><?= e($title ?? 'BizFlow') ?></title>
  <link rel="icon" type="image/png" href="<?= e(asset('assets/img/favicon.png')) ?>" />
  <link rel="apple-touch-icon" href="<?= e(asset('assets/img/logo-mark.png')) ?>" />
  <link rel="stylesheet" href="<?= e(asset('assets/css/styles.css')) ?>" />
</head>
<body class="app-body" data-user-id="<?= (int) ($__user['id'] ?? 0) ?>" data-base="<?= e(BASE_PATH) ?>">
  <div class="app-shell">
    <aside class="app-sidebar" id="sidebar">
      <a class="app-sidebar__brand" href="<?= e(url('dashboard')) ?>">
        <img class="brand__logo brand__logo--on-light" src="<?= e(asset('assets/img/logo.png')) ?>" loading="lazy" width="134" height="32" alt="BizFlow" />
        <img class="brand__logo brand__logo--on-dark" src="<?= e(asset('assets/img/logo-light.png')) ?>" loading="lazy" width="134" height="32" alt="BizFlow" />
      </a>
      <nav class="app-nav" aria-label="Dashboard">
        <?php foreach ($__nav as $item): ?>
          <a class="app-nav__link<?= nav_active($item['path']) ?>" href="<?= e(url($item['path'])) ?>">
            <?php include BASE_DIR . '/views/partials/icons/' . $item['icon'] . '.php'; ?>
            <span><?= e($item['label']) ?></span>
          </a>
        <?php endforeach; ?>
      </nav>
      <div class="app-sidebar__foot">
        <form method="post" action="<?= e(url('logout')) ?>" id="logout-form">
          <?= csrf_field() ?>
          <button class="app-nav__link app-nav__logout" type="submit">
            <?php include BASE_DIR . '/views/partials/icons/logout.php'; ?>
            <span>Sign out</span>
          </button>
        </form>
        <!-- The owner's name, shown once, under Sign out. -->
        <p class="app-sidebar__owner"><?= e($__user['name'] ?? '') ?></p>
      </div>
    </aside>

    <div class="app-main">
      <header class="app-topbar">
        <button class="app-topbar__toggle" type="button" aria-controls="sidebar" aria-expanded="false"
                onclick="var o = document.getElementById('sidebar').classList.toggle('is-open'); this.setAttribute('aria-expanded', o ? 'true' : 'false');">
          <span class="app-topbar__bars" aria-hidden="true"><span></span><span></span><span></span></span>
          <span class="app-topbar__menu">Menu</span>
        </button>
        <!-- Logo in the top bar on phones (the side menu, with its logo, is hidden there). -->
        <a class="app-topbar__brand" href="<?= e(url('dashboard')) ?>" aria-label="BizFlow home">
          <img class="brand__logo brand__logo--on-light" src="<?= e(asset('assets/img/logo.png')) ?>" loading="lazy" width="117" height="28" alt="" />
          <img class="brand__logo brand__logo--on-dark" src="<?= e(asset('assets/img/logo-light.png')) ?>" loading="lazy" width="117" height="28" alt="" />
        </a>
        <div class="app-topbar__spacer"></div>
        <?php if (!empty($__user['business_name'])): /* only the business name at the top right */ ?>
          <a class="app-topbar__user" href="<?= e(url('profile')) ?>" title="Edit profile">
            <span class="app-topbar__name"><?= e($__user['business_name']) ?></span>
          </a>
        <?php endif; ?>
      </header>

      <?php $__success = flash('success'); $__error = flash('error'); ?>
      <?php if ($__success || $__error): ?>
        <div class="app-flash">
          <?php if ($__success): ?><div class="alert alert--success" role="status"><?= e($__success) ?></div><?php endif; ?>
          <?php if ($__error): ?><div class="alert alert--error" role="alert"><?= e($__error) ?></div><?php endif; ?>
        </div>
      <?php endif; ?>

      <!-- Offline / waiting-to-send status (filled by offline-queue.js) -->
      <div class="offline-status" id="offline-status" role="status" aria-live="polite" hidden></div>

      <main class="app-content" id="main">
        <?php foreach ($__user ? \App\Models\SecurityNotice::unread((int) $__user['id']) : [] as $__notice): ?>
          <section class="security-notice" role="alert" aria-labelledby="security-notice-<?= (int) $__notice['id'] ?>">
            <h2 id="security-notice-<?= (int) $__notice['id'] ?>">Security notice from BizFlow: <?= e($__notice['title']) ?></h2>
            <p class="security-notice__meta">Sent <?= e(date('j M Y', strtotime((string) $__notice['notified_at']))) ?>. BizFlow will never ask for your PIN or password.</p>
            <p class="security-notice__body"><?= e((string) $__notice['trader_message']) ?></p>
            <form method="post" action="<?= e(url('security-notices/' . (int) $__notice['id'] . '/read')) ?>">
              <?= csrf_field() ?>
              <button class="btn btn--secondary btn--sm" type="submit">I have read this</button>
            </form>
          </section>
        <?php endforeach; ?>
        <?= $content ?>
      </main>
    </div>
  </div>

  <!-- Phone bottom menu bar. "More" opens the side menu (Statement, Profile, Sign out). -->
  <nav class="bottom-nav" aria-label="Main menu">
    <?php foreach ([['dashboard', 'Home', 'home'], ['transactions', 'Transactions', 'wallet'], ['reports', 'Reports', 'chart'], ['marketing', 'Marketing tips', 'megaphone']] as [$__p, $__l, $__i]): ?>
      <a class="bottom-nav__link<?= nav_active($__p) ?>" href="<?= e(url($__p)) ?>"<?= nav_active($__p) ? ' aria-current="page"' : '' ?>>
        <?php include BASE_DIR . '/views/partials/icons/' . $__i . '.php'; ?>
        <span><?= e($__l) ?></span>
      </a>
    <?php endforeach; ?>
    <button class="bottom-nav__link" type="button" id="bottom-more" aria-controls="sidebar" aria-expanded="false">
      <?php include BASE_DIR . '/views/partials/icons/dots.php'; ?>
      <span>More</span>
    </button>
  </nav>
  <script>
  // "More" opens/closes the side menu; tapping outside it closes it.
  (function () {
    var more = document.getElementById('bottom-more'), side = document.getElementById('sidebar');
    if (!more || !side) return;
    function set(open) { side.classList.toggle('is-open', open); more.setAttribute('aria-expanded', open ? 'true' : 'false'); }
    more.addEventListener('click', function (e) { e.stopPropagation(); set(!side.classList.contains('is-open')); });
    document.addEventListener('click', function (e) { if (side.classList.contains('is-open') && !side.contains(e.target) && !e.target.closest('.app-topbar__toggle')) set(false); });
  })();
  // Drop-down menus (e.g. "Add transaction"): close on a tap elsewhere or Escape.
  (function () {
    function closeAll(except) {
      document.querySelectorAll('details[data-menu][open]').forEach(function (d) { if (d !== except) d.open = false; });
    }
    document.addEventListener('click', function (e) { closeAll(e.target.closest('details[data-menu]')); });
    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Escape') return;
      var open = document.querySelector('details[data-menu][open]');
      if (open) { open.open = false; open.querySelector('summary').focus(); }
    });
  })();
  </script>
  <script src="<?= e(asset('assets/js/offline-queue.js')) ?>" defer></script>
</body>
</html>
