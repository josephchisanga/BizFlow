<?php /** Main HTML layout. Expects $title and $content (captured view output). */ ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta name="theme-color" content="#0a4f4a" />
  <meta name="description" content="BizFlow: log mobile-money transactions, generate financial reports, and get practical marketing guidance for urban traders and small businesses." />
  <title><?= e($title ?? 'BizFlow') ?></title>
  <link rel="icon" type="image/png" href="<?= e(asset('assets/img/favicon.png')) ?>" />
  <link rel="apple-touch-icon" href="<?= e(asset('assets/img/logo-mark.png')) ?>" />
  <link rel="stylesheet" href="<?= e(asset('assets/css/styles.css')) ?>" />
</head>
<body>
  <?php require BASE_DIR . '/views/partials/header.php'; ?>

  <main id="main">
    <?= $content ?>
  </main>

  <?php require BASE_DIR . '/views/partials/footer.php'; ?>
</body>
</html>
