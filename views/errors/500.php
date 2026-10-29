<?php /** @var string $message @var ?string $trace */ ?>
<section class="section">
  <div class="container narrow center">
    <p class="error-code">500</p>
    <h1 class="section__title">Something went wrong</h1>
    <p class="section__text"><?= e($message ?? 'An unexpected error occurred.') ?></p>
    <?php if (!empty($trace)): ?>
      <pre class="error-stack"><?= e($trace) ?></pre>
    <?php endif; ?>
    <a class="btn btn--primary" href="<?= e(url('/')) ?>">Back to home</a>
  </div>
</section>
