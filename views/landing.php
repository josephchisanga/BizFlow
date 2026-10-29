<?php
/**
 * Landing page. The hero slideshow doubles as the feature tour: each photo
 * carries one of BizFlow's three core functions.
 */
$heroSlides = [
    [
        'src'   => 'assets/img/hero/hero-1-trader-phone.jpg',
        'alt'   => 'A carpenter in his workshop smiling as he checks a payment on his phone',
        'focus' => '50% 70%',
        'tag'   => 'Mobile money logging',
        'title' => 'Every kwacha, on record.',
        'text'  => 'Log and categorise each mobile-money payment in seconds. Checked, saved, never lost.',
    ],
    [
        'src'   => 'assets/img/hero/hero-2-bizflow-app.jpg',
        'alt'   => 'A smiling man holding up his phone showing his BizFlow reports for the year',
        // Square photo: show it whole on the right, on its own grey backdrop.
        'fit'   => 'whole',
        'bg'    => '#cdd0d4',
        'focus' => '92% 50%',
        'tag'   => 'Financial reporting',
        'title' => 'Your numbers, made clear.',
        'text'  => 'Income, spending and cash flow, worked out from your real transactions.',
    ],
    [
        'src'   => 'assets/img/hero/hero-3-marketing.jpg',
        'alt'   => 'A young woman showing a product to her phone camera to promote it online',
        'focus' => '50% 30%',
        'tag'   => 'Marketing guidance',
        'title' => 'Grow where your customers are.',
        'text'  => 'Simple, step-by-step marketing tips for the social platforms you already use.',
    ],
];
?>
<style>
  /* Core slideshow layering, inlined so the photos can never render stacked
     one after another, even if an old cached stylesheet is in use. */
  .hero { position: relative; overflow: hidden; }
  .hero__slides { position: absolute; inset: 0; z-index: -2; overflow: hidden; }
  .hero-slide { position: absolute; inset: 0; margin: 0; opacity: 0; }
  .hero-slide.is-active { opacity: 1; z-index: 1; }
  .hero-slide__img { width: 100%; height: 100%; object-fit: cover; }
</style>
<!-- HERO: full-bleed photo slideshow (behind the overlay header); each slide
     presents one core feature. -->
<section class="hero" id="features" data-hero-slideshow aria-roledescription="carousel" aria-label="What BizFlow does">
  <h1 class="sr-only">BizFlow, business records and growth tools for Zambian SMEs</h1>

  <div class="hero__slides">
    <?php foreach ($heroSlides as $i => $s): ?>
      <figure class="hero-slide<?= $i === 0 ? ' is-active' : '' ?><?= ($s['fit'] ?? '') === 'whole' ? ' hero-slide--whole' : '' ?>"
              <?= isset($s['bg']) ? 'style="background: ' . e($s['bg']) . '"' : '' ?>
              <?= $i === 0 ? '' : 'aria-hidden="true"' ?>>
        <?php
          // Phones get the 900px copy. Only the first photo loads with the page;
          // hero-slideshow.js loads the others once the page is ready.
          $srcset = asset_srcset($s['src'], 900);
          $first = $i === 0;
        ?>
        <img class="hero-slide__img"
             <?= $first ? 'src' : 'data-src' ?>="<?= e(asset($s['src'])) ?>"
             <?php if ($srcset !== ''): ?><?= $first ? 'srcset' : 'data-srcset' ?>="<?= e($srcset) ?>" sizes="100vw"<?php endif; ?>
             alt="<?= e($s['alt']) ?>"
             style="object-position: <?= e($s['focus']) ?>"
             width="1800" height="1200"
             decoding="async"
             <?= $first ? 'fetchpriority="high"' : '' ?> />
      </figure>
    <?php endforeach; ?>
  </div>
  <div class="hero__shade" aria-hidden="true"></div>

  <a class="btn btn--ghost btn--pair hero__cta" href="<?= e(url('register')) ?>">Sign up</a>

  <button type="button" class="hero__nav hero__nav--prev" aria-label="Previous slide">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15.5 3.5 7 12l8.5 8.5"/></svg>
  </button>
  <button type="button" class="hero__nav hero__nav--next" aria-label="Next slide">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8.5 3.5 17 12l-8.5 8.5"/></svg>
  </button>

  <div class="container hero__inner">
    <div class="hero-msgs" aria-live="polite">
      <?php foreach ($heroSlides as $i => $s): ?>
        <div class="hero-msg<?= $i === 0 ? ' is-active' : '' ?>"
             aria-roledescription="slide"
             aria-label="<?= $i + 1 ?> of <?= count($heroSlides) ?>"
             <?= $i === 0 ? '' : 'aria-hidden="true"' ?>>
          <p class="hero__kicker"><?= e($s['tag']) ?></p>
          <h2 class="hero__title"><?= $s['title'] /* trusted static markup above */ ?></h2>
          <p class="hero__lead"><?= e($s['text']) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- PROBLEM / WHO -->
<section class="lp-section" id="who">
  <div class="container lp-split">
    <div class="lp-split__main">
      <h2 class="lp-title">Your money moves by phone. Your records shouldn't be lost in SMS.</h2>
      <p class="lp-text">
        BizFlow gathers every mobile-money payment in one place and turns it
        into numbers you can actually plan with: profit, stock, growth.
      </p>
    </div>
    <aside class="who">
      <h3 class="who__title">Made for</h3>
      <dl class="who__list">
        <div class="who__row">
          <dt>Market &amp; shop traders</dt>
          <dd>paid through mobile money.</dd>
        </div>
        <div class="who__row">
          <dt>Small business owners</dt>
          <dd>who want clear records, not accounting software.</dd>
        </div>
        <div class="who__row">
          <dt>Vendors &amp; side-hustlers</dt>
          <dd>selling on social media.</dd>
        </div>
      </dl>
    </aside>
  </div>
</section>

<!-- SAMPLE WEEK -->
<section class="week" aria-labelledby="weekTitle">
  <div class="container week__inner">
    <div class="week__copy">
      <h2 class="lp-title lp-title--light" id="weekTitle">Your whole week, read in ten seconds.</h2>
      <p class="lp-text lp-text--light">
        Every entry feeds a running statement. No guesswork, just your real numbers.
      </p>
    </div>
    <figure class="slip" aria-label="Example weekly summary">
      <div class="slip__head">
        <span>Weekly summary</span>
        <span>Example</span>
      </div>
      <div class="slip__net">
        <span class="slip__label">Net position</span>
        <span class="slip__value">+ K 1,420</span>
      </div>
      <div class="slip__bars" aria-hidden="true">
        <div class="slip__bar" style="--h: 62%"><span>Mon</span></div>
        <div class="slip__bar" style="--h: 40%"><span>Tue</span></div>
        <div class="slip__bar" style="--h: 78%"><span>Wed</span></div>
        <div class="slip__bar" style="--h: 55%"><span>Thu</span></div>
        <div class="slip__bar" style="--h: 90%"><span>Fri</span></div>
      </div>
      <dl class="slip__lines">
        <div><dt>Income</dt><dd class="is-in">K 4,860</dd></div>
        <div><dt>Money spent</dt><dd class="is-out">K 3,440</dd></div>
      </dl>
    </figure>
  </div>
</section>

<!-- HOW IT WORKS: four real BizFlow screens, one per step (captured by bin/capture-screens.mjs
     from the running app with a fictional demo account). -->
<?php
$howSteps = [
    [
        'title' => 'Sign up free',
        'text'  => 'Your name, email and a password. Done in a minute.',
        'img'   => 'assets/img/how/step-1-signup.webp',
        'alt'   => 'The BizFlow signup form with fields for full name, email and password',
    ],
    [
        'title' => 'Record a payment',
        'text'  => 'Choose what happened, the network and the amount. BizFlow marks it money in or out and adds the network fee.',
        'img'   => 'assets/img/how/step-2-record.webp',
        'alt'   => 'The BizFlow Add transaction form showing K1,450 received on Airtel Money, counted as income with its network fee',
    ],
    [
        'title' => 'See your reports',
        'text'  => 'Income, spending, charges and monthly cash flow, worked out from your own records.',
        'img'   => 'assets/img/how/step-3-reports.webp',
        'alt'   => 'The BizFlow Reports page, Summary tab, with money left after costs, money in, spent, network fees and a monthly chart',
    ],
    [
        'title' => 'Grow your business',
        'text'  => '18 practical marketing tips, from thanking customers to selling on WhatsApp and Facebook.',
        'img'   => 'assets/img/how/step-4-marketing.webp',
        'alt'   => 'The BizFlow marketing tips page showing a tip card in a carousel of 18 tips',
    ],
];
?>
<section class="lp-section how" id="how">
  <div class="container">
    <div class="lp-head">
      <h2 class="lp-title">From sign-up to growth in four steps.</h2>
    </div>
    <ol class="how-grid">
      <?php foreach ($howSteps as $i => $step): ?>
        <li class="how-card">
          <?php $shotSet = asset_srcset($step['img'], 800); ?>
          <img class="how-card__shot" src="<?= e(asset($step['img'])) ?>" alt="<?= e($step['alt']) ?>"
               <?php if ($shotSet !== ''): ?>srcset="<?= e($shotSet) ?>" sizes="(max-width: 700px) 100vw, 480px"<?php endif; ?>
               width="1600" height="1200" loading="lazy" decoding="async" />
          <h3 class="how-card__title"><span class="how-card__num"><?= $i + 1 ?>.</span> <?= e($step['title']) ?></h3>
          <p class="how-card__text"><?= e($step['text']) ?></p>
        </li>
      <?php endforeach; ?>
    </ol>
  </div>
</section>

<script src="<?= e(asset('assets/js/hero-slideshow.js')) ?>" defer></script>
