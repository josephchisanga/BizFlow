<section class="section">
  <div class="container narrow center">
    <p class="error-code">404</p>
    <h1 class="section__title">Page not found</h1>
    <p class="section__text">
      We couldn't find <code><?= e($_SERVER['REQUEST_URI'] ?? '') ?></code>.
      It may have moved or never existed.
    </p>
    <a class="btn btn--primary" href="<?= e(url('/')) ?>">Back to home</a>
  </div>
</section>
