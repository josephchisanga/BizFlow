<?php
$__adminUser = \App\AdminAuth::user();
$__success = flash('success');
$__error = flash('error');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>" />
  <meta name="theme-color" content="#0a4f4a" />
  <title><?= e($title ?? 'BizFlow administration') ?></title>
  <link rel="icon" type="image/png" href="<?= e(asset('assets/img/favicon.png')) ?>" />
  <link rel="stylesheet" href="<?= e(asset('assets/css/styles.css')) ?>" />
</head>
<body class="admin-body">
  <header class="admin-header">
    <a class="admin-brand" href="<?= e(url($__adminUser ? 'admin' : 'admin/login')) ?>">
      <img src="<?= e(asset('assets/img/logo.png')) ?>" width="134" height="32" alt="BizFlow administration" />
    </a>
    <?php if ($__adminUser): ?>
      <nav class="admin-nav" aria-label="Administration">
        <?php
        $__path = rtrim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');
        foreach ([
            'admin' => 'Dashboard',
            'admin/users' => 'Traders',
            'admin/recovery' => 'Recovery',
            'admin/incidents' => 'Incidents',
            'admin/audit' => 'Audit log',
            'admin/settings' => 'Settings',
        ] as $__route => $__label):
            $__current = str_ends_with($__path, '/' . $__route) || ($__route === 'admin/incidents' && str_contains($__path, '/admin/incidents/'));
        ?>
          <a href="<?= e(url($__route)) ?>"<?= $__current ? ' class="is-current" aria-current="page"' : '' ?>><?= e($__label) ?></a>
        <?php endforeach; ?>
      </nav>
      <div class="admin-header__identity">
        <?php
        $__initials = '';
        foreach (array_slice(preg_split('/\s+/', trim((string) $__adminUser['name'])) ?: [], 0, 2) as $__part) {
            $__initials .= mb_strtoupper(mb_substr($__part, 0, 1));
        }
        ?>
        <div class="admin-account">
          <span class="admin-account__avatar" aria-hidden="true"><?= e($__initials ?: 'A') ?></span>
          <span class="admin-account__text">
            <strong><?= e($__adminUser['name']) ?></strong>
            <small><?= ($__adminUser['role'] ?? '') === 'owner' ? 'Owner' : 'Co-admin' ?></small>
          </span>
        </div>
        <form method="post" action="<?= e(url('admin/logout')) ?>">
          <?= csrf_field() ?>
          <button class="btn btn--secondary btn--sm" type="submit">Sign out</button>
        </form>
      </div>
    <?php endif; ?>
  </header>
  <?php if ($__success || $__error): ?>
    <div class="admin-flash">
      <?php if ($__success): ?><div class="alert alert--success" role="status"><?= e($__success) ?></div><?php endif; ?>
      <?php if ($__error): ?><div class="alert alert--error" role="alert"><?= e($__error) ?></div><?php endif; ?>
    </div>
  <?php endif; ?>
  <main class="admin-main">
    <?= $content ?>
  </main>
</body>
</html>
